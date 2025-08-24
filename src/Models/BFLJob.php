<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * BFL Job Model
 *
 * @property int $id
 * @property string $bfl_task_id
 * @property string $status
 * @property float|null $progress
 * @property string|null $error_message
 * @property string $model_type
 * @property string $prompt
 * @property array $parameters
 * @property array|null $result
 * @property array|null $file_paths
 * @property string $processing_mode
 * @property string|null $queue_job_id
 * @property string|null $webhook_url
 * @property string|null $webhook_secret
 * @property array|null $metadata
 * @property int|null $user_id
 * @property string|null $user_type
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $failed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class BFLJob extends Model
{
    use HasFactory;

    protected $table = 'bfl_jobs';

    protected $fillable = [
        'bfl_task_id',
        'status',
        'progress',
        'error_message',
        'model_type',
        'prompt',
        'parameters',
        'result',
        'file_paths',
        'processing_mode',
        'queue_job_id',
        'webhook_url',
        'webhook_secret',
        'metadata',
        'user_id',
        'user_type',
        'started_at',
        'completed_at',
        'failed_at',
    ];

    protected $casts = [
        'parameters' => 'array',
        'result' => 'array',
        'file_paths' => 'array',
        'metadata' => 'array',
        'progress' => 'float',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    // Status constants
    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';

    // Processing mode constants
    public const MODE_MANUAL = 'manual';
    public const MODE_SYNC = 'sync';
    public const MODE_QUEUE = 'queue';

    // Model type constants
    public const MODEL_FLUX_1_PRO = 'flux-1-pro';
    public const MODEL_FLUX_1_DEV = 'flux-1-dev';
    public const MODEL_FLUX_11_PRO = 'flux-1.1-pro';
    public const MODEL_FLUX_11_PRO_ULTRA = 'flux-1.1-pro-ultra';
    public const MODEL_FLUX_1_FILL = 'flux-1-fill';
    public const MODEL_FLUX_1_EXPAND = 'flux-1-expand';
    public const MODEL_FLUX_1_CANNY = 'flux-1-canny';
    public const MODEL_FLUX_1_DEPTH = 'flux-1-depth';
    public const MODEL_FLUX_KONTEXT_PRO = 'flux-kontext-pro';
    public const MODEL_FLUX_KONTEXT_MAX = 'flux-kontext-max';
    
    // Finetuned model type constants
    public const MODEL_FLUX_PRO_FINETUNED = 'flux-pro-finetuned';
    public const MODEL_FLUX_11_PRO_ULTRA_FINETUNED = 'flux-1.1-pro-ultra-finetuned';
    public const MODEL_FLUX_1_DEPTH_FINETUNED = 'flux-1-depth-finetuned';
    public const MODEL_FLUX_1_CANNY_FINETUNED = 'flux-1-canny-finetuned';
    public const MODEL_FLUX_1_FILL_FINETUNED = 'flux-1-fill-finetuned';

    /**
     * Get the user that owns the job (polymorphic relationship).
     */
    public function user(): MorphTo
    {
        return $this->morphTo('user');
    }

    /**
     * Scope to get jobs by status.
     */
    public function scopeWithStatus(\Illuminate\Database\Eloquent\Builder $query, string $status): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('status', $status);
    }

    /**
     * Scope to get pending jobs.
     */
    public function scopePending(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    /**
     * Scope to get processing jobs.
     */
    public function scopeProcessing(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('status', self::STATUS_PROCESSING);
    }

    /**
     * Scope to get completed jobs.
     */
    public function scopeCompleted(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }

    /**
     * Scope to get failed jobs.
     */
    public function scopeFailed(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('status', self::STATUS_FAILED);
    }

    /**
     * Scope to get jobs by processing mode.
     */
    public function scopeWithProcessingMode(\Illuminate\Database\Eloquent\Builder $query, string $mode): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('processing_mode', $mode);
    }

    /**
     * Scope to get jobs by model type.
     */
    public function scopeWithModelType(\Illuminate\Database\Eloquent\Builder $query, string $modelType): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('model_type', $modelType);
    }

    /**
     * Scope to get jobs for cleanup (completed/failed and older than specified days).
     */
    public function scopeForCleanup(\Illuminate\Database\Eloquent\Builder $query, int $days): \Illuminate\Database\Eloquent\Builder
    {
        /** @var \Illuminate\Database\Eloquent\Builder $query */
        $query = $query->whereIn('status', [self::STATUS_COMPLETED, self::STATUS_FAILED])
            ->where('updated_at', '<', now()->subDays($days));

        return $query;
    }

    /**
     * Check if the job is pending.
     */
    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Check if the job is processing.
     */
    public function isProcessing(): bool
    {
        return $this->status === self::STATUS_PROCESSING;
    }

    /**
     * Check if the job is completed.
     */
    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    /**
     * Check if the job has failed.
     */
    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    /**
     * Check if the job is cancelled.
     */
    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    /**
     * Check if the job is finished (completed, failed, or cancelled).
     */
    public function isFinished(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_FAILED, self::STATUS_CANCELLED]);
    }

    /**
     * Mark the job as processing.
     */
    public function markAsProcessing(): self
    {
        $this->update([
            'status' => self::STATUS_PROCESSING,
            'started_at' => now(),
        ]);

        return $this;
    }

    /**
     * Mark the job as completed.
     */
    public function markAsCompleted(array $result = null, array $filePaths = null): self
    {
        $updateData = [
            'status' => self::STATUS_COMPLETED,
            'completed_at' => now(),
            'progress' => 100.0,
        ];

        if ($result !== null) {
            $updateData['result'] = $result;
        }

        if ($filePaths !== null) {
            $updateData['file_paths'] = $filePaths;
        }

        $this->update($updateData);

        return $this;
    }

    /**
     * Mark the job as failed.
     */
    public function markAsFailed(string $errorMessage = null): self
    {
        $this->update([
            'status' => self::STATUS_FAILED,
            'failed_at' => now(),
            'error_message' => $errorMessage,
        ]);

        return $this;
    }

    /**
     * Mark the job as cancelled.
     */
    public function markAsCancelled(): self
    {
        $this->update([
            'status' => self::STATUS_CANCELLED,
        ]);

        return $this;
    }

    /**
     * Update job progress.
     */
    public function updateProgress(float $progress): self
    {
        $this->update(['progress' => $progress]);

        return $this;
    }

    /**
     * Get the job's result URL(s) if available.
     * Fixed to properly handle actual vendor response format instead of guessing.
     */
    public function getResultUrls(): array
    {
        if (!$this->result) {
            return [];
        }

        if (is_string($this->result)) {
            return [$this->result];
        }

        if (is_array($this->result)) {
            // Extract URLs from the actual result array structure
            // Filter for strings that look like URLs
            $urls = array_filter($this->result, function ($value) {
                return is_string($value) && (
                    str_starts_with($value, 'http://') ||
                    str_starts_with($value, 'https://')
                );
            });

            return array_values($urls);
        }

        return [];
    }

    /**
     * Get the stored file paths if available.
     */
    public function getStoredFilePaths(): array
    {
        return $this->file_paths ?? [];
    }

    /**
     * Get the first result URL.
     */
    public function getFirstResultUrl(): ?string
    {
        $urls = $this->getResultUrls();
        return $urls[0] ?? null;
    }

    /**
     * Get the first stored file path.
     */
    public function getFirstStoredFilePath(): ?string
    {
        $paths = $this->getStoredFilePaths();
        return $paths[0] ?? null;
    }

    /**
     * Get job duration in seconds.
     */
    public function getDurationInSeconds(): ?int
    {
        if (!$this->started_at) {
            return null;
        }

        $endTime = $this->completed_at ?? $this->failed_at ?? now();

        return (int) $this->started_at->diffInSeconds($endTime);
    }

    /**
     * Get formatted job duration.
     */
    public function getFormattedDuration(): ?string
    {
        $seconds = $this->getDurationInSeconds();

        if ($seconds === null) {
            return null;
        }

        if ($seconds < 60) {
            return "{$seconds}s";
        }

        $minutes = intval($seconds / 60);
        $remainingSeconds = $seconds % 60;

        return "{$minutes}m {$remainingSeconds}s";
    }

    /**
     * Get all available status options.
     */
    public static function getStatusOptions(): array
    {
        return [
            self::STATUS_PENDING,
            self::STATUS_PROCESSING,
            self::STATUS_COMPLETED,
            self::STATUS_FAILED,
            self::STATUS_CANCELLED,
        ];
    }

    /**
     * Get all available processing mode options.
     */
    public static function getProcessingModeOptions(): array
    {
        return [
            self::MODE_MANUAL,
            self::MODE_SYNC,
            self::MODE_QUEUE,
        ];
    }

    /**
     * Get all available model type options.
     */
    public static function getModelTypeOptions(): array
    {
        return array_merge(
            self::getStandardModelTypeOptions(),
            self::getFinetunedModelTypeOptions()
        );
    }

    /**
     * Get standard (non-finetuned) model type options.
     */
    public static function getStandardModelTypeOptions(): array
    {
        return [
            self::MODEL_FLUX_1_PRO,
            self::MODEL_FLUX_1_DEV,
            self::MODEL_FLUX_11_PRO,
            self::MODEL_FLUX_11_PRO_ULTRA,
            self::MODEL_FLUX_1_FILL,
            self::MODEL_FLUX_1_EXPAND,
            self::MODEL_FLUX_1_CANNY,
            self::MODEL_FLUX_1_DEPTH,
            self::MODEL_FLUX_KONTEXT_PRO,
            self::MODEL_FLUX_KONTEXT_MAX,
        ];
    }

    /**
     * Get finetuned model type options.
     */
    public static function getFinetunedModelTypeOptions(): array
    {
        return [
            self::MODEL_FLUX_PRO_FINETUNED,
            self::MODEL_FLUX_11_PRO_ULTRA_FINETUNED,
            self::MODEL_FLUX_1_DEPTH_FINETUNED,
            self::MODEL_FLUX_1_CANNY_FINETUNED,
            self::MODEL_FLUX_1_FILL_FINETUNED,
        ];
    }

    /**
     * Check if this job uses a finetuned model.
     */
    public function isFinetunedModel(): bool
    {
        return in_array($this->model_type, self::getFinetunedModelTypeOptions());
    }
}
