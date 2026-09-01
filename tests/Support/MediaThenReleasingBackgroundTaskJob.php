<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Jobs\AbstractTrackedJob;
use Illuminate\Http\UploadedFile;

class MediaThenReleasingBackgroundTaskJob extends AbstractTrackedJob
{
    public function handle(): void
    {
        $this->addMediaToBackgroundTask(UploadedFile::fake()->create('partial.xlsx', 10), 'partial');

        $this->release(30);
    }
}
