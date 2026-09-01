<?php

namespace Comhon\JobTracking\Policies;

use Comhon\JobTracking\Models\BackgroundTask;
use Illuminate\Contracts\Auth\Authenticatable;

class BackgroundTaskPolicy
{
    public function view(Authenticatable $user, BackgroundTask $backgroundTask): bool
    {
        return $backgroundTask->causer_id !== null
            && $backgroundTask->causer_id == $user->getAuthIdentifier();
    }
}
