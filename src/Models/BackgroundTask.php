<?php

namespace Comhon\JobTracking\Models;

use Comhon\JobTracking\Database\Factories\BackgroundTaskFactory;
use Comhon\JobTracking\Enums\BackgroundTaskStatus;
use DateInterval;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use JsonSerializable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * @property int $id
 * @property string $uuid
 * @property string $type
 * @property BackgroundTaskStatus $status
 * @property array<array-key, mixed>|null $result
 * @property string|null $error
 * @property int|null $causer_id
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Model|null $causer
 */
class BackgroundTask extends Model implements HasMedia
{
    /** @use HasFactory<BackgroundTaskFactory> */
    use HasFactory;

    use HasUuids;
    use InteractsWithMedia;
    use Prunable;

    /**
     * Custom property marking a media as draft: attached by an execution
     * that has not (yet) won the completion — running, duplicate or crashed.
     */
    public const DRAFT_PROPERTY = 'draft';

    protected $fillable = [
        'type',
        'status',
        'result',
        'error',
        'causer_id',
        'started_at',
        'finished_at',
        'expires_at',
    ];

    protected $casts = [
        'status' => BackgroundTaskStatus::class,
        'result' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function getTable(): string
    {
        return config('job-tracking.table_name', parent::getTable());
    }

    /**
     * @return Factory<self>
     */
    protected static function newFactory(): Factory
    {
        return BackgroundTaskFactory::new();
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * Tasks that never reached a terminal state fall back to the default retention.
     * Conditions are grouped so the pagination constraint added by chunkById
     * applies to both branches.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where(function (Builder $query) {
            $query->where('expires_at', '<', now())
                ->orWhere(function (Builder $query) {
                    $query->whereNull('expires_at')
                        ->where('created_at', '<', now()->subDays(config('job-tracking.unfinished_retention_days')));
                });
        });
    }

    /**
     * @return BelongsTo<Model, $this>
     */
    public function causer(): BelongsTo
    {
        /** @var class-string<Model> $causerModel */
        $causerModel = config('job-tracking.causer_model');

        return $this->belongsTo($causerModel, 'causer_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at?->isPast() ?? false;
    }

    public function markProcessing(): void
    {
        $this->transition([
            'status' => BackgroundTaskStatus::Processing,
            'started_at' => now(),
        ]);
    }

    /**
     * @param  array<array-key, mixed>|JsonSerializable|null  $result
     */
    public function markCompleted(array|JsonSerializable|null $result, DateInterval $retention): bool
    {
        return $this->markFinished(BackgroundTaskStatus::Completed, ['result' => $result], $retention);
    }

    public function markFailed(string $error, DateInterval $retention): bool
    {
        return $this->markFinished(BackgroundTaskStatus::Failed, ['error' => $error], $retention);
    }

    public function markCancelled(DateInterval $retention): bool
    {
        return $this->markFinished(BackgroundTaskStatus::Cancelled, [], $retention);
    }

    /**
     * A draft belongs to a run that has not won the completion yet:
     * it is never part of the task's outcome. Single definition of the rule.
     */
    public static function isDraftMedia(Media $media): bool
    {
        return (bool) $media->getCustomProperty(self::DRAFT_PROPERTY);
    }

    /**
     * Media the API may expose: drafts are invisible.
     *
     * @return Collection<int, Media>
     */
    public function getOfficialMedia(): Collection
    {
        return $this->media
            ->reject(fn (Media $media) => self::isDraftMedia($media))
            ->values();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function markFinished(BackgroundTaskStatus $status, array $attributes, DateInterval $retention): bool
    {
        return $this->transition([
            'result' => null,
            'error' => null,
            ...$attributes,
            'status' => $status,
            'finished_at' => now(),
            'expires_at' => now()->add($retention),
        ]);
    }

    /**
     * Conditional update: terminal states are immutable, so a duplicate run
     * (retry_after shorter than the job, manual queue:retry) can never
     * regress or overwrite a published outcome.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function transition(array $attributes): bool
    {
        $updated = static::query()
            ->whereKey($this->getKey())
            ->whereIn('status', [BackgroundTaskStatus::Pending, BackgroundTaskStatus::Processing])
            // runs the model casts (array→json, enum, dates) without touching $this
            ->update($this->newInstance()->forceFill($attributes)->getAttributes());

        if ($updated !== 0) {
            $this->forceFill($attributes)->syncOriginal();
        }

        return (bool) $updated;
    }
}
