<?php

use Comhon\JobTracking\Http\Controllers\BackgroundTaskController;
use Illuminate\Support\Facades\Route;

Route::middleware(config('job-tracking.api.middleware'))
    ->domain(config('job-tracking.api.domain'))
    ->prefix(config('job-tracking.api.prefix'))
    ->group(function () {
        Route::get('background-tasks/{background_task:uuid}', [BackgroundTaskController::class, 'show']);
        Route::get('background-tasks/{background_task:uuid}/media/{media}', [BackgroundTaskController::class, 'downloadMedia'])
            ->whereNumber('media');
    });
