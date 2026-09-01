# Job Tracking

[![Latest Version on Packagist](https://img.shields.io/packagist/v/comhon-project/laravel-job-tracking.svg?style=flat-square)](https://packagist.org/packages/comhon-project/laravel-job-tracking)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/comhon-project/laravel-job-tracking/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/comhon-project/laravel-job-tracking/actions?query=workflow%3Arun-tests+branch%3Amain)
[![Code Coverage](https://img.shields.io/codecov/c/github/comhon-project/laravel-job-tracking?label=coverage&style=flat-square)](https://codecov.io/gh/comhon-project/laravel-job-tracking)
[![GitHub Code Style Action Status](https://img.shields.io/github/actions/workflow/status/comhon-project/laravel-job-tracking/fix-php-code-style-issues.yml?branch=main&label=code%20style&style=flat-square)](https://github.com/comhon-project/laravel-job-tracking/actions?query=workflow%3A"Fix+PHP+code+style+issues"+branch%3Amain)
[![Total Downloads](https://img.shields.io/packagist/dt/comhon-project/laravel-job-tracking.svg?style=flat-square)](https://packagist.org/packages/comhon-project/laravel-job-tracking)

Job Tracking turns queued Laravel jobs into pollable **background tasks**: dispatch a job with tracking, hand the returned uuid to your client, let it poll the task status, then read the result and download the produced files.

## Table of Contents

-   [Installation](#installation)
-   [Explanation](#explanation)
-   [Models and objects](#models-and-objects)
    -   [BackgroundTask model](#backgroundtask-model)
    -   [AbstractTrackedJob](#abstracttrackedjob)
    -   [PendingBackgroundTaskDispatch](#pendingbackgroundtaskdispatch)
-   [Usage](#usage)
    -   [Writing a tracked job](#writing-a-tracked-job)
    -   [Dispatching](#dispatching)
    -   [Result contract](#result-contract)
    -   [Failure messages](#failure-messages)
    -   [Attaching files](#attaching-files)
    -   [Retention and pruning](#retention-and-pruning)
    -   [Authorization](#authorization)
    -   [Config](#config)
    -   [API](#api)
-   [Tips](#tips)
-   [Test](#test)

## Installation

Install dependency

```bash
composer require comhon-project/laravel-job-tracking
```

The package depends on `spatie/laravel-medialibrary`: if your application does not use it yet, publish and run its `media` table migration first (see the medialibrary documentation).

You can publish the config file with:

```bash
php artisan vendor:publish --tag="job-tracking-config"
```

Warning! Before running the database migration, you should ensure that the `causer_model` and `table_name` configs are correctly defined: the migration creates the `table_name` table and derives the `causer_id` foreign key from the causer model's table.

You can publish and run the migrations with:

```bash
php artisan vendor:publish --tag="job-tracking-migrations"
php artisan migrate
```

**Warning! Schedule the pruning explicitly.** `model:prune` only discovers models living in `app/Models`, so a bare call will silently never prune the package model. Add to your scheduler:

```php
use Comhon\JobTracking\Models\BackgroundTask;

Schedule::command('model:prune', ['--model' => [BackgroundTask::class]])->everyFifteenMinutes();
```

Without it, expired tasks (and their attached files) accumulate forever.

## Explanation

A client triggers a long-running process through one of your endpoints. Instead of making the HTTP request wait, your controller dispatches a **tracked job** and immediately returns the uuid of a `BackgroundTask` row. The client polls `GET background-tasks/{uuid}` until the task reaches a terminal status, then reads the free-form json `result` (or the public `error` message) and downloads the files the job attached.

The tracking lifecycle is fully automatic: the task is created `pending` at dispatch, marked `processing` when the job actually starts, then `completed` with the `handle()` return value stored as result — or `failed` with a client-safe message. A job that fails itself (`$this->fail()`) is `failed`, one that discards itself (`$this->delete()`) is `cancelled`. Released jobs (lock contention, `$this->release()`) and gated jobs (`Skip`, rate limiters) never produce a false terminal state.

## Models and objects

### BackgroundTask model

-   `uuid`: public identifier, used by the API routes
-   `type`: kebab-case name of the job class (override `getBackgroundTaskType()` to change it)
-   `status`: `pending`, `processing`, `completed`, `failed`, `cancelled` (`BackgroundTaskStatus` enum)
-   `result` (json, nullable): the `handle()` return value, set on completion
-   `error` (nullable): client-safe failure message, set on failure
-   `causer_id` (nullable): the user who dispatched the task, the only one allowed to consult it
-   `started_at` / `finished_at` / `expires_at`: lifecycle timestamps; past `expires_at` the task answers 404 and gets pruned
-   media: files attached by the job through medialibrary

### AbstractTrackedJob

The base class your queued jobs extend. It brings the whole queue boilerplate (`Queueable`) and the tracking plumbing; `failed()` is `final` so the tracking cannot be accidentally lost — use the `getFailureMessage()` and `onFailure()` hooks instead (see below).

If a job must extend another base class, implement the `Comhon\JobTracking\Contracts\TrackedJobInterface` interface and use the `Comhon\JobTracking\Jobs\TracksBackgroundTaskTrait` trait instead — plus `HasBackgroundTaskMediaInterface` / `HasBackgroundTaskMediaTrait` if the job attaches files. `AbstractTrackedJob` is nothing more than those two pairs.

### PendingBackgroundTaskDispatch

Returned by `dispatchWithTracking()`. It behaves like a regular `PendingDispatch` (`onQueue()`, `delay()`... still chainable) and exposes:

-   `getBackgroundTask(): BackgroundTask` — the task to return to your client
-   `causedBy(Model $causer)` — assign the task to another causer than the authenticated user (must be an instance of the configured `causer_model`)

## Usage

### Writing a tracked job

```php
use Comhon\JobTracking\Jobs\AbstractTrackedJob;

class GenerateReport extends AbstractTrackedJob
{
    public function __construct(private readonly int $companyId)
    {
    }

    public function handle(): array
    {
        // ... long-running work ...

        return ['generated' => $count];
    }
}
```

### Dispatching

```php
$task = GenerateReport::dispatchWithTracking($companyId)->getBackgroundTask();

return (new BackgroundTaskResource($task))->response()->setStatusCode(202);
```

`dispatchWithTracking()` accepts the same arguments as the job constructor. The regular `GenerateReport::dispatch()` still works and runs the job **untracked** (no task row, nothing to poll) — useful for schedulers.

Without an authenticated user (console, scheduler) the task is created without causer and is viewable by nobody until you assign one:

```php
GenerateReport::dispatchWithTracking($companyId)->causedBy($user);
```

The dispatch is `afterCommit()` by design: inside a database transaction, the job is only pushed once the transaction commits (and never pushed on rollback).

### Result contract

`handle()` must return `array|JsonSerializable|null`. The value is stored as the task `result` on completion; anything else throws an explicit `UnexpectedValueException` naming the job and the returned type. Note that `result` mirrors what the value serializes to: a `JsonSerializable` producing a scalar (e.g. `Illuminate\Support\Stringable`) yields a scalar `result`, not an array.

### Failure messages

While the job retries, the task stays `processing`; `failed` only appears on the definitive failure. The task `error` then receives a **client-safe** message — never the raw exception message (the real error stays in `failed_jobs`). Default: a translated "An unexpected error occurred". Override per job:

```php
protected function getFailureMessage(?Throwable $exception): string
{
    return __('The source file is missing.');
}
```

You can publish the package translations with `php artisan vendor:publish --tag="job-tracking-translations"`.

To clean up on definitive failure (temp files, locks...), override `onFailure(?Throwable $exception)` — called in every case, even when the task was pruned or the job ran untracked.

Warning! Laravel rebuilds the job from its queue payload before calling `onFailure()`, so only the properties set in the constructor are available there: anything `handle()` assigned to `$this` is back to its initial value. Derive what you need to clean up from the constructor arguments (a path built from an id, a lock name), or record it outside the job instance.

### Attaching files

Attach files from `handle()`:

```php
public function handle(): array
{
    $this->addMediaToBackgroundTask($path, 'report');

    return ['exported' => true];
}
```

The first argument is a path or an `UploadedFile`, the optional second one names the media. The call is a no-op when the job runs untracked (or when the task was pruned before a manual `queue:retry`). Files only become visible when the task turns `completed`, and only the files of the execution that completed it: a duplicate execution (`retry_after` shorter than the runtime, a manual `queue:retry`) can never add or expose files on a task your client already consumed. Attached files are listed in the API resource and served by the download route; they are deleted with the task at pruning.

Don't call `addMedia()` on the task yourself from a job — a direct attachment is treated as manual (always visible) and gets none of the guarantees above.

### Retention and pruning

A finished task stays consultable for `default_retention_minutes` (10 by default), then answers 404 and is physically pruned. Override per job when a result must live longer:

```php
public function getBackgroundTaskRetention(): DateInterval
{
    return CarbonInterval::days(3);
}
```

Tasks that never reach a terminal state are pruned after `unfinished_retention_days`.

### Authorization

Only the causer can consult a task: the package registers a `BackgroundTaskPolicy` (causer-only `view`) by default. To use your own rule, register a policy for `BackgroundTask` in your application — the package only registers its own when none is bound:

```php
// AppServiceProvider::boot()
Gate::policy(BackgroundTask::class, YourBackgroundTaskPolicy::class);
```

Warning! The call is required. Laravel discovers policies from the namespace of the model, so a policy dropped in `app/Policies` is never picked up for a package model, and the package's own rule silently stays in force.

### Config

-   `causer_model`: eloquent model owning the tasks (used by the FK, the policy and the factory)
-   `table_name`: name of the table storing the tasks (must be set before running the migration)
-   `api.active`: enable the built-in routes; when `false` you declare routes yourself towards `BackgroundTaskController`
-   `api.domain` / `api.prefix` / `api.middleware`: routing options of the built-in routes
-   Warning! after changing any `api.*` value, rebuild your route cache (`php artisan route:cache`) — under a cached route table the change is inert
-   `morph_alias`: morph alias registered for the model (required by the media table; compatible with a host `enforceMorphMap`)
-   `default_retention_minutes` / `unfinished_retention_days`: see above

### API

#### GET background-tasks/{uuid}

Returns the task:

```json
{
    "data": {
        "uuid": "…",
        "type": "generate-report",
        "status": "completed",
        "result": {"generated": 12},
        "error": null,
        "media": [{"id": 1, "name": "export", "collection_name": "default", "mime_type": "…", "created_at": "…", "updated_at": "…"}],
        "created_at": "…",
        "started_at": "…",
        "finished_at": "…",
        "expires_at": "…"
    }
}
```

`result` is free-form json: the client interprets it according to `type`.

-   `403`: the authenticated user is not the causer
-   `404`: unknown uuid **or expired task** (indistinguishable on purpose)

#### GET background-tasks/{uuid}/media/{media}

Downloads one attached file. Query parameter `disposition=inline` serves it inline; default is attachment. `404` when the media belongs to another task, the id is not numeric, or the task is expired/unknown.

## Tips

-   **`ShouldBeUnique` and `#[DebounceFor]` jobs cannot be tracked**: their dispatches can be silently dropped by the framework, which would leave orphan tasks and dead uuids — `dispatchWithTracking()` throws a `LogicException` upfront. Their regular `dispatch()` remains allowed.
-   Deleting tasks must go through Eloquent (the prune does): a bulk SQL delete would leave the attached media files on disk. Same reason the `causer_id` FK is `nullOnDelete` and not a cascade.

## Test

```bash
composer test
```

The test suite runs on testbench with an in-memory sqlite by default.
