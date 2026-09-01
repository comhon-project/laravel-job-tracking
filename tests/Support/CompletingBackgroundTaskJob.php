<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Jobs\AbstractTrackedJob;

class CompletingBackgroundTaskJob extends AbstractTrackedJob
{
    public function handle(): array
    {
        return ['processed' => 3];
    }
}
