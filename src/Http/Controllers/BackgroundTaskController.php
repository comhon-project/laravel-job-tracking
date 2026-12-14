<?php

namespace Comhon\JobTracking\Http\Controllers;

use Comhon\JobTracking\Http\Resources\BackgroundTaskResource;
use Comhon\JobTracking\Models\BackgroundTask;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class BackgroundTaskController
{
    public function show(BackgroundTask $backgroundTask): BackgroundTaskResource
    {
        // an expired task must be indistinguishable from a pruned one
        if ($backgroundTask->isExpired()) {
            throw new NotFoundHttpException;
        }

        Gate::authorize('view', $backgroundTask);

        return new BackgroundTaskResource($backgroundTask->load('media'));
    }

    public function downloadMedia(Request $request, BackgroundTask $backgroundTask, Media $media): StreamedResponse
    {
        if ($backgroundTask->isExpired()) {
            throw new NotFoundHttpException;
        }

        Gate::authorize('view', $backgroundTask);

        $media->loadMissing('model');

        if (! $backgroundTask->is($media->model)) {
            throw new NotFoundHttpException;
        }

        // a draft left by a running, duplicate or crashed run is not part of the task's outcome
        if (BackgroundTask::isDraftMedia($media)) {
            throw new NotFoundHttpException;
        }

        return $request->input('disposition') === 'inline'
            ? $media->toInlineResponse($request)
            : $media->toResponse($request);
    }
}
