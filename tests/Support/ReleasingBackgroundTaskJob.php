<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Jobs\AbstractTrackedJob;

class ReleasingBackgroundTaskJob extends AbstractTrackedJob
{
    public function handle(): void
    {
        $this->release(30);
    }
}
