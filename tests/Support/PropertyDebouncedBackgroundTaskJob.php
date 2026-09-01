<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Jobs\AbstractTrackedJob;

class PropertyDebouncedBackgroundTaskJob extends AbstractTrackedJob
{
    public $debounceFor = 30;

    public function handle(): void {}
}
