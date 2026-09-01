<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Jobs\AbstractTrackedJob;
use Illuminate\Queue\Middleware\Skip;

class SkippedBackgroundTaskJob extends AbstractTrackedJob
{
    public function handle(): void {}

    public function middleware(): array
    {
        return [Skip::when(true)];
    }
}
