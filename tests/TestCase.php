<?php

namespace Comhon\JobTracking\Tests;

use Comhon\JobTracking\JobTrackingServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\MediaLibrary\MediaLibraryServiceProvider;
use Workbench\App\Models\User;

class TestCase extends Orchestra
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('media-library.disk_name'));
    }

    protected function getPackageProviders($app)
    {
        return [
            MediaLibraryServiceProvider::class,
            JobTrackingServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app)
    {
        $connection = env('DB_CONNECTION', 'sqlite');

        // the CI matrix provides real database services; sqlite falls back to testbench in-memory
        if (! in_array($connection, ['sqlite', 'testing'])) {
            $app['config']->set("database.connections.{$connection}", [
                'driver' => $connection,
                'host' => env('DB_HOST', '127.0.0.1'),
                'port' => env('DB_PORT') ?? ($connection === 'pgsql' ? 5432 : 3306),
                'database' => env('DB_DATABASE', 'testing'),
                'username' => env('DB_USERNAME', 'test'),
                'password' => env('DB_PASSWORD', 'password'),
            ]);
            $app['config']->set('database.default', $connection);
        }

        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('job-tracking.causer_model', User::class);
        $app['config']->set('job-tracking.api.active', true);
    }

    /**
     * Built once and kept: the persistent databases of the CI matrix cannot drop
     * users while background_tasks still points at it. Isolation comes from the
     * transaction wrapping each test, not from rebuilding the schema.
     */
    protected function defineDatabaseMigrations()
    {
        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->string('password');
                $table->rememberToken();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('media')) {
            (include __DIR__.'/../vendor/spatie/laravel-medialibrary/database/migrations/create_media_table.php.stub')->up();
        }

        if (! Schema::hasTable(config('job-tracking.table_name'))) {
            (include __DIR__.'/../database/migrations/create_background_tasks_table.php.stub')->up();
        }
    }
}
