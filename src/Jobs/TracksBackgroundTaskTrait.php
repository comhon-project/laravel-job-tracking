<?php

namespace Comhon\JobTracking\Jobs;

use Carbon\CarbonInterval;
use Comhon\JobTracking\Bus\PendingBackgroundTaskDispatch;
use Comhon\JobTracking\Enums\BackgroundTaskStatus;
use Comhon\JobTracking\Jobs\Middleware\TrackBackgroundTask;
use Comhon\JobTracking\Models\BackgroundTask;
use DateInterval;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DebounceFor;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Support\Traits\ReadsClassAttributes;
use LogicException;
use Throwable;

trait TracksBackgroundTaskTrait
{
    use Queueable;

    protected ?int $backgroundTaskId = null;

    protected ?BackgroundTask $backgroundTask = null;

    /**
     * Dispatch with a BackgroundTask attached so the client can poll the outcome.
     * Without an authenticated user the task has no causer and is viewable
     * by nobody until causedBy() assigns one.
     */
    final public static function dispatchWithTracking(mixed ...$arguments): PendingBackgroundTaskDispatch
    {
        // each job has its own constructor, same as Dispatchable::dispatch()
        $job = new static(...$arguments); // @phpstan-ignore new.static

        // a unique or debounced dispatch can be silently dropped, leaving an orphan task
        if ($job instanceof ShouldBeUnique || self::isDebounced($job)) {
            throw new LogicException(sprintf(
                '%s cannot be dispatched with tracking: unique and debounced jobs are not supported.',
                static::class,
            ));
        }

        $backgroundTask = BackgroundTask::create([
            'type' => $job->getBackgroundTaskType(),
            'status' => BackgroundTaskStatus::Pending,
            'causer_id' => Auth::id(),
        ]);

        $job->backgroundTaskId = $backgroundTask->id;
        $job->middleware = [...$job->middleware, new TrackBackgroundTask];

        return (new PendingBackgroundTaskDispatch($job, $backgroundTask))->afterCommit();
    }

    /**
     * True when PendingDispatch would debounce this job (same reader as the framework).
     */
    private static function isDebounced(self $job): bool
    {
        // short-circuit: the reader binds a trait that does not exist before Laravel 13.5
        return class_exists(DebounceFor::class) && self::getDebounceValue($job) !== null;
    }

    private static function getDebounceValue(self $job): mixed
    {
        $reader = new class
        {
            use ReadsClassAttributes;

            public function read(object $job): mixed
            {
                return $this->getAttributeValue($job, DebounceFor::class, 'debounceFor');
            }
        };

        return $reader->read($job);
    }

    /**
     * Cached for the execution; null when the job runs untracked or the task was pruned.
     */
    final public function getBackgroundTask(): ?BackgroundTask
    {
        if ($this->backgroundTaskId === null) {
            return null;
        }

        return $this->backgroundTask ??= BackgroundTask::find($this->backgroundTaskId);
    }

    final public function getQueueJob(): ?Job
    {
        return $this->job;
    }

    public function getBackgroundTaskType(): string
    {
        return Str::kebab(class_basename(static::class));
    }

    /**
     * How long the outcome stays available after the job finishes.
     */
    public function getBackgroundTaskRetention(): DateInterval
    {
        return CarbonInterval::minutes(config('job-tracking.default_retention_minutes'));
    }

    /**
     * Re-appends the tracker so it stays the innermost middleware
     * (gates run before the tracking).
     *
     * @param  array<int, object>|object  $middleware
     * @return $this
     */
    final public function through($middleware)
    {
        $this->middleware = [...Arr::wrap($middleware), new TrackBackgroundTask];

        return $this;
    }

    final public function failed(?Throwable $exception): void
    {
        $this->getBackgroundTask()?->markFailed($this->getFailureMessage($exception), $this->getBackgroundTaskRetention());

        $this->onFailure($exception);
    }

    /**
     * Override this to clean up on definitive failure (temp files, locks...);
     * called even when the task was pruned or runs untracked.
     * The job is rebuilt from its payload beforehand: only constructor
     * properties are set, whatever handle() assigned to $this is gone.
     */
    protected function onFailure(?Throwable $exception): void {}

    /**
     * Client-facing failure message; the real error stays in failed_jobs.
     */
    protected function getFailureMessage(?Throwable $exception): string
    {
        return __('job-tracking::job-tracking.unexpected_error');
    }
}
