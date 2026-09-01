<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Jobs\AbstractTrackedJob;
use Illuminate\Queue\Middleware\Skip;

class ConstructorMiddlewareBackgroundTaskJob extends AbstractTrackedJob
{
    public function __construct()
    {
        $this->middleware = [Skip::when(false)];
    }

    public function handle(): array
    {
        return ['processed' => 1];
    }
}
