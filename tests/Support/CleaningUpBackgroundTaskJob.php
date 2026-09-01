<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Jobs\AbstractTrackedJob;
use RuntimeException;
use Throwable;

class CleaningUpBackgroundTaskJob extends AbstractTrackedJob
{
    public static ?string $cleanedUp = null;

    public function handle(): void
    {
        throw new RuntimeException('Simulated failure');
    }

    protected function onFailure(?Throwable $exception): void
    {
        static::$cleanedUp = $exception?->getMessage();
    }
}
