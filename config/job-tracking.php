<?php

use App\Models\User;

return [

    /*
     | eloquent model used as the task causer (owner allowed to consult it)
     */
    'causer_model' => User::class,

    /*
     | table name used to store background tasks.
     | Warning! must be defined before running the migration.
     */
    'table_name' => 'background_tasks',

    /*
     | all configs related to the background tasks API.
     | Warning! if you update any api config, don't forget to reset routes cache.
     */
    'api' => [
        /*
         | allow you to use the built-in API routes to consult background tasks.
         | if false, all other api configs are not taken in account.
         */
        'active' => false,

        /*
         | the domain of your api
         */
        'domain' => null,

        /*
         | prefix to apply on all background task routes
         */
        'prefix' => null,

        /*
         | middlewares to apply on all background task routes
         */
        'middleware' => ['api', 'auth'],
    ],

    /*
     | morph alias registered for the BackgroundTask model (used by the media table)
     */
    'morph_alias' => 'background-task',

    /*
     | how long (minutes) a finished task stays available by default;
     | each job can override it through getBackgroundTaskRetention()
     */
    'default_retention_minutes' => 10,

    /*
     | tasks that never reached a terminal state are pruned after this delay
     */
    'unfinished_retention_days' => 7,
];
