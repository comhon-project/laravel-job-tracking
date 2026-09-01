<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Contracts\TrackedJobInterface;
use Comhon\JobTracking\Jobs\TracksBackgroundTaskTrait;

class TraitBasedBackgroundTaskJob extends AppBaseJob implements TrackedJobInterface
{
    use TracksBackgroundTaskTrait;

    public function handle(): array
    {
        return ['via' => 'trait'];
    }
}
