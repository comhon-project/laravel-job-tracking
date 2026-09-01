<?php

namespace Comhon\JobTracking\Jobs;

use Comhon\JobTracking\Models\BackgroundTask;
use Illuminate\Http\UploadedFile;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

trait HasBackgroundTaskMediaTrait
{
    /** @var Media[] media attached by this execution, still drafts */
    protected array $backgroundTaskMedia = [];

    /**
     * Attach a file to the task. The media is created as a draft, invisible
     * to the API until this execution wins the completion: a duplicate run
     * can never expose files on a consumed task.
     */
    final public function addMediaToBackgroundTask(string|UploadedFile $file, ?string $name = null): void
    {
        $task = $this->getBackgroundTask();

        if ($task === null) {
            return;
        }

        $adder = $task->addMedia($file)
            ->withCustomProperties([BackgroundTask::DRAFT_PROPERTY => true]);

        if ($name !== null) {
            $adder->usingName($name);
        }

        $this->backgroundTaskMedia[] = $adder->toMediaCollection();
    }

    /**
     * The media attached by this execution.
     *
     * @return Media[]
     */
    final public function getBackgroundTaskMedia(): array
    {
        return $this->backgroundTaskMedia;
    }
}
