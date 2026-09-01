<?php

namespace Comhon\JobTracking\Contracts;

use Illuminate\Http\UploadedFile;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

interface HasBackgroundTaskMediaInterface
{
    /**
     * Attach a file to the task, as a draft that only becomes visible
     * if this execution wins the completion.
     */
    public function addMediaToBackgroundTask(string|UploadedFile $file, ?string $name = null): void;

    /**
     * The media attached by this execution.
     *
     * @return Media[]
     */
    public function getBackgroundTaskMedia(): array;
}
