<?php

namespace Comhon\JobTracking;

use Comhon\JobTracking\Models\BackgroundTask;
use Comhon\JobTracking\Policies\BackgroundTaskPolicy;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class JobTrackingServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('laravel-job-tracking')
            ->hasConfigFile()
            ->hasTranslations()
            ->hasMigration('create_background_tasks_table');
    }

    public function packageBooted(): void
    {
        if (config('job-tracking.api.active')) {
            $this->loadRoutesFrom(__DIR__.'/../routes/routes.php');
        }

        // required by medialibrary when the host enforces its morph map
        Relation::morphMap([config('job-tracking.morph_alias') => BackgroundTask::class]);

        // causer-only visibility is the security model: registered by default, overridable by the host
        if (! isset(Gate::policies()[BackgroundTask::class])) {
            Gate::policy(BackgroundTask::class, BackgroundTaskPolicy::class);
        }
    }
}
