<?php

namespace Comhon\JobTracking\Tests\Support;

use Comhon\JobTracking\Jobs\AbstractTrackedJob;
use Illuminate\Http\UploadedFile;

class MediaProducingBackgroundTaskJob extends AbstractTrackedJob
{
    public function handle(): array
    {
        $this->addMediaToBackgroundTask(UploadedFile::fake()->create('export.xlsx', 100), 'export');

        return ['exported' => true];
    }
}
