<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Jobs\AbstractTrackedJob;
use Illuminate\Contracts\Queue\PreparesForDispatch;

class PreparedNotToDispatchBackgroundTaskJob extends AbstractTrackedJob implements PreparesForDispatch
{
    public function prepareForDispatch(): bool
    {
        return false;
    }

    public function handle(): void {}
}
