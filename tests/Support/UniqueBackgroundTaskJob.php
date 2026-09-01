<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Jobs\AbstractTrackedJob;
use Illuminate\Contracts\Queue\ShouldBeUnique;

class UniqueBackgroundTaskJob extends AbstractTrackedJob implements ShouldBeUnique
{
    public function handle(): void {}
}
