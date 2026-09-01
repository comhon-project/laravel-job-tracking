<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Jobs\AbstractTrackedJob;
use RuntimeException;

class FailingBackgroundTaskJob extends AbstractTrackedJob
{
    public function handle(): void
    {
        throw new RuntimeException('Simulated failure');
    }
}
