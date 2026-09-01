<?php

namespace Comhon\JobTracking\Bus;

use Comhon\JobTracking\Contracts\TrackedJobInterface;
use Comhon\JobTracking\Models\BackgroundTask;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\PendingDispatch;
use InvalidArgumentException;

class PendingBackgroundTaskDispatch extends PendingDispatch
{
    public function __construct(TrackedJobInterface $job, protected BackgroundTask $backgroundTask)
    {
        parent::__construct($job);
    }

    public function getBackgroundTask(): BackgroundTask
    {
        return $this->backgroundTask;
    }

    /**
     * Assign the task to another causer than the authenticated user.
     */
    public function causedBy(Model $causer): static
    {
        $causerModel = config('job-tracking.causer_model');

        // the foreign key is not enough: an unrelated model sharing the key would pass it
        if (! $causer instanceof $causerModel) {
            throw new InvalidArgumentException(sprintf(
                'causer must be an instance of %s, %s given.',
                $causerModel,
                $causer::class,
            ));
        }

        $this->backgroundTask->update(['causer_id' => $causer->getKey()]);

        return $this;
    }

    protected function shouldDispatch()
    {
        if (parent::shouldDispatch()) {
            return true;
        }

        $this->backgroundTask->markCancelled($this->job->getBackgroundTaskRetention());

        return false;
    }
}
