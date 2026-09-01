<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Jobs\AbstractTrackedJob;
use Illuminate\Support\Collection;

class JsonSerializableResultBackgroundTaskJob extends AbstractTrackedJob
{
    public function handle(): Collection
    {
        return collect(['count' => 3]);
    }
}
