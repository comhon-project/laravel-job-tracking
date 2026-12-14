<?php

namespace Comhon\JobTracking\Jobs\Middleware;

use Closure;
use Comhon\JobTracking\Contracts\HasBackgroundTaskMediaInterface;
use Comhon\JobTracking\Contracts\TrackedJobInterface;
use Comhon\JobTracking\Models\BackgroundTask;
use Illuminate\Support\Facades\DB;
use JsonSerializable;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;
use UnexpectedValueException;

class TrackBackgroundTask
{
    public function handle(TrackedJobInterface $job, Closure $next): mixed
    {
        $backgroundTask = $job->getBackgroundTask();

        if ($backgroundTask === null) {
            return $next($job);
        }

        $backgroundTask->markProcessing();

        try {
            $result = $next($job);
        } catch (Throwable $exception) {
            $this->deleteJobMedia($job);
            throw $exception;
        }

        // a released job will run again later: neither completed nor failed,
        // but its drafts are dead: the next attempt starts with an empty list
        if ($job->getQueueJob()?->isReleased()) {
            $this->deleteJobMedia($job);

            return $result;
        }

        // the job failed itself via $this->fail(): failed() already marked the task
        if ($job->getQueueJob()?->hasFailed()) {
            $this->deleteJobMedia($job);

            return $result;
        }

        // the job discarded itself via $this->delete(): its work was abandoned
        if ($job->getQueueJob()?->isDeleted()) {
            $backgroundTask->markCancelled($job->getBackgroundTaskRetention());
            $this->deleteJobMedia($job);

            return $result;
        }

        if ($result !== null && ! is_array($result) && ! $result instanceof JsonSerializable) {
            throw new UnexpectedValueException(sprintf(
                '%s::handle() must return array|JsonSerializable|null to be stored as the background task result, %s returned.',
                $job::class,
                get_debug_type($result),
            ));
        }

        // the conditional update elects a single winner: only its media are
        // promoted (draft mark removed), atomically with the completion
        $won = DB::transaction(function () use ($backgroundTask, $result, $job) {
            if (! $backgroundTask->markCompleted($result, $job->getBackgroundTaskRetention())) {
                return false;
            }

            if ($job instanceof HasBackgroundTaskMediaInterface) {
                foreach ($job->getBackgroundTaskMedia() as $media) {
                    $media->forgetCustomProperty(BackgroundTask::DRAFT_PROPERTY)->save();
                }
            }

            return true;
        });

        if ($won) {
            $this->sweepDrafts($backgroundTask);
        } else {
            $this->deleteJobMedia($job);
        }

        return $result;
    }

    /**
     * Delete this execution's media: it lost the completion, failed
     * or discarded itself. Best-effort, drafts are invisible anyway.
     */
    private function deleteJobMedia(TrackedJobInterface $job): void
    {
        if (! $job instanceof HasBackgroundTaskMediaInterface) {
            return;
        }

        try {
            foreach ($job->getBackgroundTaskMedia() as $media) {
                $media->delete();
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Winner-side cleanup of drafts left by duplicate or crashed runs.
     * Best-effort: anything missed is invisible and pruned with the task.
     */
    private function sweepDrafts(BackgroundTask $backgroundTask): void
    {
        try {
            $backgroundTask->media()->get()
                ->filter(fn (Media $media) => BackgroundTask::isDraftMedia($media))
                ->each(fn (Media $media) => $media->delete());
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
