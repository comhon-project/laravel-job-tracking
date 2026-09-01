<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Jobs\AbstractTrackedJob;
use Illuminate\Queue\Attributes\DebounceFor;

#[DebounceFor(30)]
class DebouncedBackgroundTaskJob extends AbstractTrackedJob
{
    public function handle(): void {}
}
