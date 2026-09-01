<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Jobs\AbstractTrackedJob;

class InvalidResultBackgroundTaskJob extends AbstractTrackedJob
{
    public function handle(): string
    {
        return 'not a valid result';
    }
}
