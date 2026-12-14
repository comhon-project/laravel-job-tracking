<?php

namespace Comhon\JobTracking\Database\Factories;

use Comhon\JobTracking\Enums\BackgroundTaskStatus;
use Comhon\JobTracking\Models\BackgroundTask;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BackgroundTask>
 */
class BackgroundTaskFactory extends Factory
{
    protected $model = BackgroundTask::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition()
    {
        return [
            'type' => $this->faker->slug(2),
            'status' => BackgroundTaskStatus::Pending,
            'causer_id' => fn () => config('job-tracking.causer_model')::factory(),
        ];
    }

    /**
     * @param  array<array-key, mixed>|null  $result
     */
    public function completed(?array $result = null): static
    {
        return $this->state([
            'status' => BackgroundTaskStatus::Completed,
            'result' => $result ?? ['count' => $this->faker->randomNumber()],
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
            'expires_at' => now()->addMinutes(10),
        ]);
    }

    public function failed(string $error = 'Something went wrong'): static
    {
        return $this->state([
            'status' => BackgroundTaskStatus::Failed,
            'error' => $error,
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
            'expires_at' => now()->addMinutes(10),
        ]);
    }
}
