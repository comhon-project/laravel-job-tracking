<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Jobs\AbstractTrackedJob;

class FailingWithoutExceptionBackgroundTaskJob extends AbstractTrackedJob
{
    public function handle(): void
    {
        $this->fail();
    }
}
