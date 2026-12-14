<?php

namespace Comhon\JobTracking\Tests;

use App\Models\User;
use Carbon\CarbonInterval;
use Comhon\JobTracking\Enums\BackgroundTaskStatus;
use Comhon\JobTracking\Jobs\Middleware\TrackBackgroundTask;
use Comhon\JobTracking\Models\BackgroundTask;
use Comhon\JobTracking\Tests\Support\CleaningUpBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\CompletingBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\ConstructorMiddlewareBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\CustomFailureMessageBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\CustomRetentionBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\DebouncedBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\DisabledDebounceBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\FailingBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\FailingWithoutExceptionBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\InheritedDebounceBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\InvalidResultBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\JsonSerializableResultBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\ManuallyFailingBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\MediaProducingBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\MediaThenFailingBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\MediaThenReleasingBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\PreparedNotToDispatchBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\PropertyDebouncedBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\ReleasingBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\SelfDeletingBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\SkippedBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\TraitBasedBackgroundTaskJob;
use Comhon\JobTracking\Tests\Support\UniqueBackgroundTaskJob;
use Illuminate\Contracts\Queue\PreparesForDispatch;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\Attributes\DebounceFor;
use Illuminate\Queue\Middleware\Skip;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use UnexpectedValueException;

class BackgroundTaskTest extends TestCase
{
    public function test_show_completed_background_task_success()
    {
        $consumer = User::factory()->create();
        $backgroundTask = BackgroundTask::factory()->completed(['count' => 12])->create(['causer_id' => $consumer->id]);

        $this->actingAs($consumer)->getJson("background-tasks/{$backgroundTask->uuid}")
            ->assertOk()
            ->assertJson([
                'data' => [
                    'uuid' => $backgroundTask->uuid,
                    'type' => $backgroundTask->type,
                    'status' => BackgroundTaskStatus::Completed->value,
                    'result' => ['count' => 12],
                    'error' => null,
                ],
            ]);
    }

    public function test_show_failed_background_task_success()
    {
        $consumer = User::factory()->create();
        $backgroundTask = BackgroundTask::factory()->failed('boom')->create(['causer_id' => $consumer->id]);

        $this->actingAs($consumer)->getJson("background-tasks/{$backgroundTask->uuid}")
            ->assertOk()
            ->assertJson([
                'data' => [
                    'status' => BackgroundTaskStatus::Failed->value,
                    'result' => null,
                    'error' => 'boom',
                ],
            ]);
    }

    public function test_show_pending_background_task()
    {
        $consumer = User::factory()->create();
        $backgroundTask = BackgroundTask::factory()->create(['causer_id' => $consumer->id]);

        $this->actingAs($consumer)->getJson("background-tasks/{$backgroundTask->uuid}")
            ->assertOk()
            ->assertJson([
                'data' => [
                    'uuid' => $backgroundTask->uuid,
                    'status' => BackgroundTaskStatus::Pending->value,
                    'result' => null,
                    'error' => null,
                    'started_at' => null,
                    'finished_at' => null,
                    'expires_at' => null,
                ],
            ]);
    }

    public function test_background_task_routes_unauthenticated()
    {
        $uuid = fake()->uuid();

        $this->getJson("background-tasks/{$uuid}")
            ->assertUnauthorized();

        $this->getJson("background-tasks/{$uuid}/media/1")
            ->assertUnauthorized();
    }

    public function test_background_task_without_causer_forbidden_for_everyone()
    {
        $backgroundTask = BackgroundTask::factory()->completed()->create(['causer_id' => null]);
        $consumer = User::factory()->create();

        $this->actingAs($consumer)->getJson("background-tasks/{$backgroundTask->uuid}")
            ->assertForbidden();
    }

    public function test_show_background_task_forbidden_for_other_user()
    {
        $backgroundTask = BackgroundTask::factory()->create();
        $consumer = User::factory()->create();

        $this->actingAs($consumer)->getJson("background-tasks/{$backgroundTask->uuid}")
            ->assertForbidden();
    }

    public function test_show_background_task_not_found_with_unknown_uuid()
    {
        $consumer = User::factory()->create();

        $this->actingAs($consumer)->getJson('background-tasks/'.fake()->uuid())
            ->assertNotFound();
    }

    public function test_show_expired_background_task_not_found()
    {
        $consumer = User::factory()->create();
        $backgroundTask = BackgroundTask::factory()->completed()->create([
            'causer_id' => $consumer->id,
            'expires_at' => now()->subMinute(),
        ]);

        $this->actingAs($consumer)->getJson("background-tasks/{$backgroundTask->uuid}")
            ->assertNotFound();
    }

    public function test_download_media_of_expired_background_task_not_found()
    {
        $consumer = User::factory()->create();
        $backgroundTask = BackgroundTask::factory()->completed()->create([
            'causer_id' => $consumer->id,
            'expires_at' => now()->subMinute(),
        ]);
        $media = $this->attachFakeMedia($backgroundTask);

        $this->actingAs($consumer)->getJson("background-tasks/{$backgroundTask->uuid}/media/{$media->id}")
            ->assertNotFound();
    }

    public function test_show_background_task_includes_media_info()
    {
        $consumer = User::factory()->create();
        $backgroundTask = BackgroundTask::factory()->completed()->create(['causer_id' => $consumer->id]);
        $media = $this->attachFakeMedia($backgroundTask);

        $this->actingAs($consumer)->getJson("background-tasks/{$backgroundTask->uuid}")
            ->assertOk()
            ->assertJson([
                'data' => [
                    'media' => [
                        [
                            'id' => $media->id,
                            'name' => $media->name,
                            'mime_type' => $media->mime_type,
                        ],
                    ],
                ],
            ]);
    }

    public function test_download_media_success()
    {
        $consumer = User::factory()->create();
        $backgroundTask = BackgroundTask::factory()->completed()->create(['causer_id' => $consumer->id]);
        $media = $this->attachFakeMedia($backgroundTask);

        $this->actingAs($consumer)->getJson("background-tasks/{$backgroundTask->uuid}/media/{$media->id}")
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename="export.xlsx"');
    }

    public function test_download_media_inline_when_requested_by_client()
    {
        $consumer = User::factory()->create();
        $backgroundTask = BackgroundTask::factory()->completed()->create(['causer_id' => $consumer->id]);
        $media = $this->attachFakeMedia($backgroundTask);

        $this->actingAs($consumer)
            ->getJson("background-tasks/{$backgroundTask->uuid}/media/{$media->id}?disposition=inline")
            ->assertOk()
            ->assertHeader('content-disposition', 'inline; filename="export.xlsx"');
    }

    public function test_download_media_not_found_when_wrong_background_task()
    {
        $consumer = User::factory()->create();
        $backgroundTask = BackgroundTask::factory()->completed()->create(['causer_id' => $consumer->id]);
        $otherBackgroundTask = BackgroundTask::factory()->completed()->create(['causer_id' => $consumer->id]);
        $media = $this->attachFakeMedia($otherBackgroundTask);

        $this->actingAs($consumer)->getJson("background-tasks/{$backgroundTask->uuid}/media/{$media->id}")
            ->assertNotFound();
    }

    public function test_download_media_not_found_with_non_numeric_id()
    {
        $consumer = User::factory()->create();
        $backgroundTask = BackgroundTask::factory()->completed()->create(['causer_id' => $consumer->id]);

        $this->actingAs($consumer)->getJson("background-tasks/{$backgroundTask->uuid}/media/abc")
            ->assertNotFound();
    }

    public function test_download_media_forbidden_for_other_user()
    {
        $backgroundTask = BackgroundTask::factory()->completed()->create();
        $media = $this->attachFakeMedia($backgroundTask);

        $consumer = User::factory()->create();

        $this->actingAs($consumer)->getJson("background-tasks/{$backgroundTask->uuid}/media/{$media->id}")
            ->assertForbidden();
    }

    public function test_dispatch_with_tracking_creates_pending_task_and_queues_job()
    {
        Queue::fake();

        $consumer = User::factory()->create();
        $this->actingAs($consumer);

        $backgroundTask = CompletingBackgroundTaskJob::dispatchWithTracking()->getBackgroundTask();

        $this->assertNotNull($backgroundTask->uuid);
        $this->assertEquals(BackgroundTaskStatus::Pending, $backgroundTask->status);
        $this->assertEquals('completing-background-task-job', $backgroundTask->type);
        $this->assertTrue($backgroundTask->causer()->is($consumer));

        Queue::assertPushed(CompletingBackgroundTaskJob::class, function (CompletingBackgroundTaskJob $job) use ($backgroundTask) {
            return $job->getBackgroundTask()->is($backgroundTask);
        });
    }

    public function test_dispatch_with_tracking_can_be_caused_by_another_user()
    {
        Queue::fake();

        $this->actingAs(User::factory()->create());
        $owner = User::factory()->create();

        $backgroundTask = CompletingBackgroundTaskJob::dispatchWithTracking()
            ->causedBy($owner)
            ->getBackgroundTask();

        $this->assertTrue($backgroundTask->causer()->is($owner));
    }

    public function test_caused_by_rejects_a_model_that_is_not_the_configured_causer()
    {
        Queue::fake();

        $this->expectException(InvalidArgumentException::class);

        CompletingBackgroundTaskJob::dispatchWithTracking()->causedBy(new BackgroundTask);
    }

    public function test_dispatch_with_tracking_without_auth_nor_caused_by_leaves_causer_null()
    {
        Queue::fake();

        $backgroundTask = CompletingBackgroundTaskJob::dispatchWithTracking()->getBackgroundTask();

        $this->assertNull($backgroundTask->causer_id);
    }

    public function test_job_execution_marks_task_completed_with_result()
    {
        $this->freezeSecond();
        $this->actingAs(User::factory()->create());

        $backgroundTask = CompletingBackgroundTaskJob::dispatchWithTracking()->getBackgroundTask();

        $backgroundTask->refresh();

        $this->assertEquals(BackgroundTaskStatus::Completed, $backgroundTask->status);
        $this->assertEquals(['processed' => 3], $backgroundTask->result);
        $this->assertNotNull($backgroundTask->started_at);
        $this->assertNotNull($backgroundTask->finished_at);
        $this->assertEquals(now()->addMinutes(config('job-tracking.default_retention_minutes')), $backgroundTask->expires_at);
        $this->assertNull($backgroundTask->error);
    }

    public function test_json_serializable_result_is_stored_as_array()
    {
        $this->actingAs(User::factory()->create());

        $backgroundTask = JsonSerializableResultBackgroundTaskJob::dispatchWithTracking()->getBackgroundTask();

        $backgroundTask->refresh();

        $this->assertEquals(BackgroundTaskStatus::Completed, $backgroundTask->status);
        $this->assertEquals(['count' => 3], $backgroundTask->result);
    }

    public function test_job_with_pruned_task_runs_untracked()
    {
        Queue::fake();

        $backgroundTask = CompletingBackgroundTaskJob::dispatchWithTracking()->getBackgroundTask();
        $job = Queue::pushed(CompletingBackgroundTaskJob::class)->sole();

        $restored = unserialize(serialize($job));
        $this->assertTrue($restored->getBackgroundTask()->is($backgroundTask));

        $backgroundTask->delete();

        // a retry unserializes a fresh instance: its task is gone, it runs untracked
        $restored = unserialize(serialize($job));
        $this->assertNull($restored->getBackgroundTask());
        $this->assertSame(['processed' => 3], $restored->handle());
    }

    public function test_invalid_result_type_fails_with_explicit_error()
    {
        $this->actingAs(User::factory()->create());

        $this->assertThrows(
            fn () => InvalidResultBackgroundTaskJob::dispatchWithTracking(),
            fn (UnexpectedValueException $exception) => str_contains($exception->getMessage(), 'string returned'),
        );

        $backgroundTask = BackgroundTask::sole();

        $this->assertEquals(BackgroundTaskStatus::Failed, $backgroundTask->status);
        $this->assertEquals('An unexpected error occurred', $backgroundTask->error);
    }

    public function test_unique_job_cannot_be_dispatched_with_tracking()
    {
        $this->actingAs(User::factory()->create());

        $this->assertThrows(
            fn () => UniqueBackgroundTaskJob::dispatchWithTracking(),
            fn (LogicException $exception) => str_contains($exception->getMessage(), 'UniqueBackgroundTaskJob'),
        );

        $this->assertDatabaseCount('background_tasks', 0);
    }

    public function test_debounced_job_cannot_be_dispatched_with_tracking()
    {
        if (! class_exists(DebounceFor::class)) {
            $this->markTestSkipped('DebounceFor does not exist before Laravel 13.6');
        }

        $this->actingAs(User::factory()->create());

        $this->assertThrows(
            fn () => DebouncedBackgroundTaskJob::dispatchWithTracking(),
            fn (LogicException $exception) => str_contains($exception->getMessage(), 'DebouncedBackgroundTaskJob'),
        );

        // the framework also honors the attribute inherited from a parent class...
        $this->assertThrows(
            fn () => InheritedDebounceBackgroundTaskJob::dispatchWithTracking(),
            LogicException::class,
        );

        // ...and a plain public $debounceFor property
        $this->assertThrows(
            fn () => PropertyDebouncedBackgroundTaskJob::dispatchWithTracking(),
            LogicException::class,
        );

        $this->assertDatabaseCount('background_tasks', 0);

        // whether a null property disables an inherited attribute depends on the
        // Laravel version (no longer since 13.x): the dispatch must be blocked
        // exactly when the framework itself debounces the job
        Queue::fake();
        $job = new DisabledDebounceBackgroundTaskJob;
        dispatch($job);
        $frameworkDebounces = $job->delay !== null;

        if ($frameworkDebounces) {
            $this->assertThrows(
                fn () => DisabledDebounceBackgroundTaskJob::dispatchWithTracking(),
                LogicException::class,
            );
            $this->assertDatabaseCount('background_tasks', 0);
        } else {
            DisabledDebounceBackgroundTaskJob::dispatchWithTracking();
            $this->assertDatabaseCount('background_tasks', 1);
        }
    }

    public function test_job_can_use_trait_and_interface_instead_of_abstract_class()
    {
        $this->actingAs(User::factory()->create());

        $backgroundTask = TraitBasedBackgroundTaskJob::dispatchWithTracking()->getBackgroundTask();

        $backgroundTask->refresh();

        $this->assertEquals(BackgroundTaskStatus::Completed, $backgroundTask->status);
        $this->assertEquals(['via' => 'trait'], $backgroundTask->result);
        $this->assertEquals('trait-based-background-task-job', $backgroundTask->type);
    }

    public function test_media_attached_from_job_are_promoted_on_completion()
    {
        $this->actingAs($user = User::factory()->create());

        $backgroundTask = MediaProducingBackgroundTaskJob::dispatchWithTracking()->getBackgroundTask();

        $backgroundTask->refresh();

        $this->assertEquals(BackgroundTaskStatus::Completed, $backgroundTask->status);

        $media = $backgroundTask->media()->sole();
        $this->assertNull($media->getCustomProperty(BackgroundTask::DRAFT_PROPERTY));
        $this->assertEquals('export', $media->name);

        $this->getJson("background-tasks/$backgroundTask->uuid")
            ->assertOk()
            ->assertJsonCount(1, 'data.media');
    }

    public function test_draft_media_of_other_runs_are_hidden_and_not_downloadable()
    {
        $this->actingAs($user = User::factory()->create());

        $backgroundTask = MediaProducingBackgroundTaskJob::dispatchWithTracking()->getBackgroundTask();
        $backgroundTask->refresh();

        // leftover draft of a duplicate or crashed run
        $draft = $backgroundTask->addMedia(UploadedFile::fake()->create('stale.xlsx', 10))
            ->withCustomProperties([BackgroundTask::DRAFT_PROPERTY => true])
            ->toMediaCollection();

        $this->getJson("background-tasks/$backgroundTask->uuid")
            ->assertOk()
            ->assertJsonCount(1, 'data.media');

        $this->getJson("background-tasks/$backgroundTask->uuid/media/$draft->id")
            ->assertNotFound();
    }

    public function test_draft_media_are_deleted_when_the_job_throws()
    {
        $this->actingAs(User::factory()->create());

        $this->assertThrows(
            fn () => MediaThenFailingBackgroundTaskJob::dispatchWithTracking(),
            RuntimeException::class,
            'Simulated failure',
        );

        $this->assertEquals(0, BackgroundTask::sole()->media()->count());
    }

    public function test_draft_media_are_deleted_when_the_job_is_released()
    {
        $this->actingAs(User::factory()->create());

        $backgroundTask = MediaThenReleasingBackgroundTaskJob::dispatchWithTracking()->getBackgroundTask();

        $backgroundTask->refresh();

        $this->assertEquals(BackgroundTaskStatus::Processing, $backgroundTask->status);
        $this->assertEquals(0, $backgroundTask->media()->count());
    }

    public function test_winning_run_sweeps_drafts_of_dead_runs()
    {
        $this->actingAs($user = User::factory()->create());

        $pending = MediaProducingBackgroundTaskJob::dispatchWithTracking();
        $backgroundTask = $pending->getBackgroundTask();

        // draft left by a crashed run, present before the job executes
        $backgroundTask->addMedia(UploadedFile::fake()->create('stale.xlsx', 10))
            ->withCustomProperties([BackgroundTask::DRAFT_PROPERTY => true])
            ->toMediaCollection();

        unset($pending); // the job runs now and wins the completion

        $backgroundTask->refresh();

        $this->assertEquals(BackgroundTaskStatus::Completed, $backgroundTask->status);
        $media = $backgroundTask->media()->sole();
        $this->assertNull($media->getCustomProperty(BackgroundTask::DRAFT_PROPERTY));
    }

    public function test_untracked_job_runs_through_tracking_without_task()
    {
        MediaProducingBackgroundTaskJob::dispatch()->through([]);

        $this->assertDatabaseCount('background_tasks', 0);
        $this->assertEquals(0, Media::count());
    }

    public function test_duplicate_execution_discards_its_own_media()
    {
        Queue::fake();
        $this->actingAs(User::factory()->create());

        $backgroundTask = MediaProducingBackgroundTaskJob::dispatchWithTracking()->getBackgroundTask();
        $duplicate = Queue::pushed(MediaProducingBackgroundTaskJob::class)->sole();

        // another execution completed the task first
        $backgroundTask->markCompleted(['first' => true], CarbonInterval::minutes(10));

        (new TrackBackgroundTask)->handle($duplicate, fn ($job) => $job->handle());

        $backgroundTask->refresh();

        $this->assertEquals(['first' => true], $backgroundTask->result);
        $this->assertEquals(0, $backgroundTask->media()->count());
    }

    public function test_duplicate_execution_of_job_without_media_support()
    {
        Queue::fake();
        $this->actingAs(User::factory()->create());

        $backgroundTask = TraitBasedBackgroundTaskJob::dispatchWithTracking()->getBackgroundTask();
        $duplicate = Queue::pushed(TraitBasedBackgroundTaskJob::class)->sole();

        $backgroundTask->markCompleted(['first' => true], CarbonInterval::minutes(10));

        (new TrackBackgroundTask)->handle($duplicate, fn ($job) => $job->handle());

        $backgroundTask->refresh();

        $this->assertEquals(['first' => true], $backgroundTask->result);
    }

    public function test_media_cleanup_failure_is_reported_without_failing_the_job()
    {
        Exceptions::fake();
        Queue::fake();
        $this->actingAs(User::factory()->create());

        $backgroundTask = MediaProducingBackgroundTaskJob::dispatchWithTracking()->getBackgroundTask();
        $duplicate = Queue::pushed(MediaProducingBackgroundTaskJob::class)->sole();
        $backgroundTask->markCompleted(['first' => true], CarbonInterval::minutes(10));

        Event::listen('eloquent.deleting: '.Media::class, fn () => throw new RuntimeException('storage down'));

        (new TrackBackgroundTask)->handle($duplicate, fn ($job) => $job->handle());

        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_draft_sweep_failure_is_reported_without_failing_the_job()
    {
        Exceptions::fake();
        $this->actingAs(User::factory()->create());

        $pending = MediaProducingBackgroundTaskJob::dispatchWithTracking();
        $backgroundTask = $pending->getBackgroundTask();

        $backgroundTask->addMedia(UploadedFile::fake()->create('stale.xlsx', 10))
            ->withCustomProperties([BackgroundTask::DRAFT_PROPERTY => true])
            ->toMediaCollection();

        Event::listen('eloquent.deleting: '.Media::class, fn () => throw new RuntimeException('storage down'));

        unset($pending); // the job runs now and wins the completion

        $backgroundTask->refresh();

        $this->assertEquals(BackgroundTaskStatus::Completed, $backgroundTask->status);
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_through_keeps_tracking_innermost()
    {
        $this->actingAs(User::factory()->create());

        // tracking survives through(): the job runs and completes its task
        $backgroundTask = CompletingBackgroundTaskJob::dispatchWithTracking()->through([])->getBackgroundTask();

        $backgroundTask->refresh();

        $this->assertEquals(BackgroundTaskStatus::Completed, $backgroundTask->status);

        // gates passed through() run before the tracking: a skipped job leaves its task pending
        $backgroundTask = CompletingBackgroundTaskJob::dispatchWithTracking()->through([Skip::when(true)])->getBackgroundTask();

        $backgroundTask->refresh();

        $this->assertEquals(BackgroundTaskStatus::Pending, $backgroundTask->status);
    }

    public function test_job_middleware_defined_in_constructor_is_preserved()
    {
        $this->actingAs(User::factory()->create());

        Queue::fake();

        ConstructorMiddlewareBackgroundTaskJob::dispatchWithTracking();

        Queue::assertPushed(ConstructorMiddlewareBackgroundTaskJob::class, function ($job) {
            $this->assertCount(2, $job->middleware);
            $this->assertInstanceOf(Skip::class, $job->middleware[0]);
            $this->assertInstanceOf(TrackBackgroundTask::class, $job->middleware[1]);

            return true;
        });
    }

    public function test_dropped_dispatch_marks_task_cancelled()
    {
        if (! interface_exists(PreparesForDispatch::class)) {
            $this->markTestSkipped('PreparesForDispatch does not exist before Laravel 13.9');
        }

        $this->actingAs(User::factory()->create());

        $backgroundTask = PreparedNotToDispatchBackgroundTaskJob::dispatchWithTracking()->getBackgroundTask();

        $backgroundTask->refresh();

        $this->assertEquals(BackgroundTaskStatus::Cancelled, $backgroundTask->status);
        $this->assertNull($backgroundTask->started_at);
    }

    public function test_job_can_define_custom_retention()
    {
        $this->freezeSecond();
        $this->actingAs(User::factory()->create());

        $backgroundTask = CustomRetentionBackgroundTaskJob::dispatchWithTracking()->getBackgroundTask();

        $backgroundTask->refresh();

        $this->assertEquals(BackgroundTaskStatus::Completed, $backgroundTask->status);
        $this->assertEquals(now()->addMinutes(30), $backgroundTask->expires_at);
    }

    public function test_terminal_status_is_immutable()
    {
        $retention = CarbonInterval::minutes(10);

        $backgroundTask = BackgroundTask::factory()->create();
        // a duplicate run (retry_after shorter than the job, queue:retry) works on a stale instance
        $stale = BackgroundTask::find($backgroundTask->id);

        $backgroundTask->markProcessing();
        $backgroundTask->markCompleted(['count' => 3], $retention);

        $stale->markProcessing();
        $stale->markFailed('boom', $retention);

        $backgroundTask->refresh();

        $this->assertEquals(BackgroundTaskStatus::Completed, $backgroundTask->status);
        $this->assertEquals(['count' => 3], $backgroundTask->result);
        $this->assertNull($backgroundTask->error);
    }

    public function test_skipped_job_leaves_task_pending()
    {
        $this->actingAs(User::factory()->create());

        $backgroundTask = SkippedBackgroundTaskJob::dispatchWithTracking()->getBackgroundTask();

        $backgroundTask->refresh();

        $this->assertEquals(BackgroundTaskStatus::Pending, $backgroundTask->status);
        $this->assertNull($backgroundTask->started_at);
    }

    public function test_released_job_is_not_marked_completed()
    {
        $this->actingAs(User::factory()->create());

        $backgroundTask = ReleasingBackgroundTaskJob::dispatchWithTracking()->getBackgroundTask();

        $backgroundTask->refresh();

        $this->assertEquals(BackgroundTaskStatus::Processing, $backgroundTask->status);
        $this->assertNull($backgroundTask->result);
        $this->assertNull($backgroundTask->finished_at);
    }

    public function test_manually_failed_job_is_not_marked_completed()
    {
        $this->actingAs(User::factory()->create());

        $backgroundTask = ManuallyFailingBackgroundTaskJob::dispatchWithTracking()->getBackgroundTask();

        $backgroundTask->refresh();

        $this->assertEquals(BackgroundTaskStatus::Failed, $backgroundTask->status);
        $this->assertEquals('An unexpected error occurred', $backgroundTask->error);
        $this->assertNull($backgroundTask->result);
    }

    public function test_manually_failed_job_without_exception_marks_task_failed()
    {
        $this->actingAs(User::factory()->create());

        $backgroundTask = FailingWithoutExceptionBackgroundTaskJob::dispatchWithTracking()->getBackgroundTask();

        $backgroundTask->refresh();

        $this->assertEquals(BackgroundTaskStatus::Failed, $backgroundTask->status);
        $this->assertEquals('An unexpected error occurred', $backgroundTask->error);
        $this->assertNull($backgroundTask->result);
    }

    public function test_self_deleted_job_is_marked_cancelled()
    {
        $this->actingAs(User::factory()->create());

        $backgroundTask = SelfDeletingBackgroundTaskJob::dispatchWithTracking()->getBackgroundTask();

        $backgroundTask->refresh();

        $this->assertEquals(BackgroundTaskStatus::Cancelled, $backgroundTask->status);
        $this->assertNull($backgroundTask->result);
        $this->assertNull($backgroundTask->error);
        $this->assertNotNull($backgroundTask->finished_at);
        $this->assertNotNull($backgroundTask->expires_at);
    }

    public function test_on_failure_hook_is_called_on_definitive_failure()
    {
        CleaningUpBackgroundTaskJob::$cleanedUp = null;
        $this->actingAs(User::factory()->create());

        $this->assertThrows(
            fn () => CleaningUpBackgroundTaskJob::dispatchWithTracking(),
            RuntimeException::class,
        );

        $this->assertEquals('Simulated failure', CleaningUpBackgroundTaskJob::$cleanedUp);
        $this->assertEquals(BackgroundTaskStatus::Failed, BackgroundTask::sole()->status);
    }

    public function test_job_failure_marks_task_failed_with_error()
    {
        $this->actingAs(User::factory()->create());

        $this->assertThrows(
            fn () => FailingBackgroundTaskJob::dispatchWithTracking(),
            RuntimeException::class,
            'Simulated failure',
        );

        $backgroundTask = BackgroundTask::sole();

        $this->assertEquals(BackgroundTaskStatus::Failed, $backgroundTask->status);
        $this->assertEquals('An unexpected error occurred', $backgroundTask->error);
        $this->assertNull($backgroundTask->result);
        $this->assertNotNull($backgroundTask->finished_at);
        $this->assertNotNull($backgroundTask->expires_at);
    }

    public function test_custom_failure_message_is_exposed_in_error()
    {
        $this->actingAs(User::factory()->create());

        $this->assertThrows(
            fn () => CustomFailureMessageBackgroundTaskJob::dispatchWithTracking(),
            RuntimeException::class,
        );

        $backgroundTask = BackgroundTask::sole();

        $this->assertEquals(BackgroundTaskStatus::Failed, $backgroundTask->status);
        $this->assertEquals('The source file is missing.', $backgroundTask->error);
    }

    public function test_untracked_dispatch_runs_without_creating_task()
    {
        CompletingBackgroundTaskJob::dispatch();

        $this->assertDatabaseCount('background_tasks', 0);
    }

    public function test_untracked_job_failure_does_not_create_task()
    {
        $this->assertThrows(
            fn () => FailingBackgroundTaskJob::dispatch(),
            RuntimeException::class,
            'Simulated failure',
        );

        $this->assertDatabaseCount('background_tasks', 0);
    }

    public function test_prune_deletes_attached_media()
    {
        $backgroundTask = BackgroundTask::factory()->completed()->create([
            'expires_at' => now()->subMinute(),
        ]);
        $media = $this->attachFakeMedia($backgroundTask);

        $this->artisan('model:prune', ['--model' => BackgroundTask::class]);

        $this->assertModelMissing($backgroundTask);
        $this->assertModelMissing($media);
    }

    public function test_prune_deletes_expired_tasks()
    {
        $expiredTask = BackgroundTask::factory()->completed()->create([
            'expires_at' => now()->subMinute(),
        ]);
        $oldButNotExpiredTask = BackgroundTask::factory()->completed()->create([
            'created_at' => now()->subDays(config('job-tracking.unfinished_retention_days') + 1),
            'expires_at' => now()->addHour(),
        ]);

        $this->artisan('model:prune', ['--model' => BackgroundTask::class]);

        $this->assertModelMissing($expiredTask);
        $this->assertModelExists($oldButNotExpiredTask);
    }

    public function test_prune_falls_back_on_creation_date_for_unfinished_tasks()
    {
        $stuckTask = BackgroundTask::factory()->create([
            'created_at' => now()->subDays(config('job-tracking.unfinished_retention_days') + 1),
        ]);
        $recentTask = BackgroundTask::factory()->create();

        $this->artisan('model:prune', ['--model' => BackgroundTask::class]);

        $this->assertModelMissing($stuckTask);
        $this->assertModelExists($recentTask);
    }

    public function test_table_name_is_configurable()
    {
        $this->assertSame('background_tasks', (new BackgroundTask)->getTable());

        config(['job-tracking.table_name' => 'custom_background_tasks']);

        $this->assertSame('custom_background_tasks', (new BackgroundTask)->getTable());
    }

    private function attachFakeMedia(BackgroundTask $backgroundTask): Media
    {
        return $backgroundTask->addMedia(UploadedFile::fake()->create('export.xlsx', 100))
            ->toMediaCollection();
    }
}
