<?php

namespace Comhon\JobTracking\Contracts;

use Comhon\JobTracking\Bus\PendingBackgroundTaskDispatch;
use Comhon\JobTracking\Models\BackgroundTask;
use DateInterval;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Contracts\Queue\ShouldQueue;

interface TrackedJobInterface extends ShouldQueue
{
    public static function dispatchWithTracking(mixed ...$arguments): PendingBackgroundTaskDispatch;

    public function getBackgroundTask(): ?BackgroundTask;

    /**
     * The queue job currently running this instance; null outside a worker.
     */
    public function getQueueJob(): ?Job;

    public function getBackgroundTaskType(): string;

    public function getBackgroundTaskRetention(): DateInterval;
}
