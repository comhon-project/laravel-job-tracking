<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Jobs\AbstractTrackedJob;
use RuntimeException;

class ManuallyFailingBackgroundTaskJob extends AbstractTrackedJob
{
    public function handle(): void
    {
        $this->fail(new RuntimeException('Manual failure'));
    }
}
