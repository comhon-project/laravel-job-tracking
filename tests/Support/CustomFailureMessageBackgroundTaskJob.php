<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Jobs\AbstractTrackedJob;
use RuntimeException;
use Throwable;

class CustomFailureMessageBackgroundTaskJob extends AbstractTrackedJob
{
    public function handle(): void
    {
        throw new RuntimeException('Simulated failure');
    }

    protected function getFailureMessage(?Throwable $exception): string
    {
        return 'The source file is missing.';
    }
}
