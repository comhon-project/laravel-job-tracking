<?php

namespace Comhon\JobTracking\Contracts;

use Comhon\JobTracking\Bus\PendingBackgroundTaskDispatch;
use Comhon\JobTracking\Models\BackgroundTask;
use DateInterval;
use Illuminate\Contracts\Queue\ShouldQueue;

interface TrackedJobInterface extends ShouldQueue
{
    public static function dispatchWithTracking(...$arguments): PendingBackgroundTaskDispatch;

    public function getBackgroundTask(): ?BackgroundTask;

    public function getBackgroundTaskType(): string;

    public function getBackgroundTaskRetention(): DateInterval;
}
