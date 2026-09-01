<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Jobs\AbstractTrackedJob;

class SelfDeletingBackgroundTaskJob extends AbstractTrackedJob
{
    public function handle(): void
    {
        $this->delete();
    }
}
