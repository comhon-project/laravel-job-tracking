<?php

namespace Comhon\JobTracking\Tests\Support;

class DisabledDebounceBackgroundTaskJob extends DebouncedBackgroundTaskJob
{
    public $debounceFor = null;
}
