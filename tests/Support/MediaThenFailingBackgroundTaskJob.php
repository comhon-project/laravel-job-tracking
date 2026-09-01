<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Jobs\AbstractTrackedJob;
use Illuminate\Http\UploadedFile;
use RuntimeException;

class MediaThenFailingBackgroundTaskJob extends AbstractTrackedJob
{
    public function handle(): void
    {
        $this->addMediaToBackgroundTask(UploadedFile::fake()->create('partial.xlsx', 10), 'partial');

        throw new RuntimeException('Simulated failure');
    }
}
