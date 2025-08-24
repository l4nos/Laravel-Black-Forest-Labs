<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL\Jobs;

use DateTime;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Lanos\LaravelBFL\Enums\ResultStatus;
use Lanos\LaravelBFL\Models\BFLJob;
use Lanos\LaravelBFL\Services\BFLService;

class ProcessBFLJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The maximum number of seconds the job can run before timing out.
     */
    public int $timeout = 600; // 10 minutes

    /**
     * Create a new job instance.
     */
    public function __construct(
        public BFLJob $bflJob
    ) {
    }

    /**
     * Execute the job.
     */
    public function handle(BFLService $bflService): void
    {
        // Refresh the job to get latest state
        $this->bflJob->refresh();

        // Skip if job is already finished
        if ($this->bflJob->isFinished()) {
            return;
        }

        try {
            // Mark job as processing if not already
            if ($this->bflJob->isPending()) {
                $this->bflJob->markAsProcessing();
            }

            // Get the FluxClient and config for polling
            $client = $bflService->getClient();
            $config = $bflService->getConfig();

            $maxAttempts = $config['jobs']['polling']['max_attempts'] ?? 20;
            $delaySeconds = $config['jobs']['polling']['delay_seconds'] ?? 5;

            // Poll for completion with timeout
            $attempts = 0;
            while ($attempts < $maxAttempts) {
                // Use correct vendor method: getResult() not pollResult()
                $result = $client->utility()->getResult($this->bflJob->bfl_task_id);

                // Convert vendor status to our ResultStatus enum
                $vendorStatus = ResultStatus::fromVendor($result->status);

                if ($vendorStatus->isSuccessful()) {
                    // Complete the job using the service
                    $bflService->completeJob($this->bflJob, $result);
                    return;
                } elseif ($vendorStatus->isFailed()) {
                    $this->bflJob->markAsFailed("BFL API reported failure: {$vendorStatus->value}");
                    // Use fail() to mark job as failed AND throw exception
                    $exception = new Exception("BFL job failed: {$vendorStatus->value}");
                    $this->fail($exception);
                    throw $exception; // Explicitly throw for immediate handling
                } elseif ($vendorStatus->isInProgress()) {
                    // Update progress if available
                    $progress = $result->getProgressPercentage();
                    if ($progress !== null) {
                        $this->bflJob->updateProgress($progress);

                        // Make sure job is marked as processing if it has progress
                        if (!$this->bflJob->isProcessing()) {
                            $this->bflJob->markAsProcessing();
                        }
                    }

                    // Only sleep in non-test environments to avoid slowing down tests
                    if ($attempts < $maxAttempts - 1 && !app()->environment('testing')) {
                        sleep($delaySeconds);
                    }
                }

                $attempts++;
            }

            // If we get here, polling timed out
            throw new Exception("BFL job polling timed out after {$maxAttempts} attempts");
        } catch (Exception $e) {
            // Check if it's already a "BFL job failed" exception from the fail() call above
            if (str_contains($e->getMessage(), 'BFL job failed')) {
                // This is from the fail() call, just re-throw without wrapping
                throw $e;
            }

            // For other exceptions (HTTP errors, etc.), mark as failed and wrap
            $this->bflJob->markAsFailed("Queue job processing error: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(Exception $exception): void
    {
        // Refresh the job to get latest state
        $this->bflJob->refresh();

        // Mark as failed if not already
        if (!$this->bflJob->isFailed()) {
            $this->bflJob->markAsFailed("Queue job failed after {$this->tries} attempts: {$exception->getMessage()}");
        }
    }

    /**
     * Get the tags that should be assigned to the job.
     */
    public function tags(): array
    {
        return [
            'bfl-job',
            'bfl-task-' . $this->bflJob->bfl_task_id,
            'model-' . $this->bflJob->model_type,
        ];
    }

    /**
     * Determine the time at which the job should timeout.
     */
    public function retryUntil(): DateTime
    {
        return now()->addMinutes(15);
    }
}
