<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL\Jobs;

use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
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

            // Get the FluxClient and poll for completion
            $client = $bflService->getClient();
            $config = $bflService->getConfig();

            $result = $client->utility()->pollResult(
                $this->bflJob->bfl_task_id,
                $config['jobs']['polling']['max_attempts'],
                $config['jobs']['polling']['delay_seconds']
            );

            if ($result->isSuccessful()) {
                // Complete the job using the service
                $bflService->completeJob($this->bflJob, $result);
            } elseif ($result->isFailed()) {
                $this->bflJob->markAsFailed("BFL API reported failure: {$result->status->value}");
                $this->fail(new Exception("BFL job failed: {$result->status->value}"));
            } else {
                // Still in progress, re-queue for later
                $this->release(30); // Release for 30 seconds
            }
        } catch (Exception $e) {
            $this->bflJob->markAsFailed("Queue job processing error: {$e->getMessage()}");

            // Re-throw to trigger Laravel's failure handling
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
    public function retryUntil(): \DateTime
    {
        return now()->addMinutes(15);
    }
}
