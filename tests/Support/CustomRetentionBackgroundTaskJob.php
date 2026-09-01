<?php

namespace Comhon\JobTracking\Tests\Support;

use Carbon\CarbonInterval;
use Comhon\JobTracking\Jobs\AbstractTrackedJob;
use DateInterval;

class CustomRetentionBackgroundTaskJob extends AbstractTrackedJob
{
    public function handle(): void {}

    public function getBackgroundTaskRetention(): DateInterval
    {
        return CarbonInterval::minutes(30);
    }
}
