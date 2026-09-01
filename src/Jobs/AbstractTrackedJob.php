<?php

namespace Comhon\JobTracking\Jobs;

use Comhon\JobTracking\Contracts\HasBackgroundTaskMediaInterface;
use Comhon\JobTracking\Contracts\TrackedJobInterface;

abstract class AbstractTrackedJob implements HasBackgroundTaskMediaInterface, TrackedJobInterface
{
    use HasBackgroundTaskMediaTrait;
    use TracksBackgroundTaskTrait;
}
