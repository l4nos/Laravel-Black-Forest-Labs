<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL\Tests\Unit\Jobs;

use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Lanos\LaravelBFL\Jobs\ProcessBFLJob;
use Lanos\LaravelBFL\Models\BFLJob;
use Lanos\LaravelBFL\Services\BFLService;
use Lanos\LaravelBFL\Tests\TestCase;

class ProcessBFLJobTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function it_can_be_instantiated_with_bfl_job(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_QUEUE,
        ]);

        $queueJob = new ProcessBFLJob($job);

        $this->assertInstanceOf(ProcessBFLJob::class, $queueJob);
        $this->assertEquals($job->id, $queueJob->bflJob->id);
    }

    /** @test */
    public function it_skips_finished_jobs(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_QUEUE,
            'status' => BFLJob::STATUS_COMPLETED,
        ]);

        $client = $this->createMockFluxClient([]);
        $service = new BFLService($client, config('bfl'));

        $queueJob = new ProcessBFLJob($job);
        $queueJob->handle($service);

        // Job should remain completed
        $this->assertEquals(BFLJob::STATUS_COMPLETED, $job->fresh()->status);
    }

    /** @test */
    public function it_marks_pending_job_as_processing(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_QUEUE,
            'status' => BFLJob::STATUS_PENDING,
        ]);

        $client = $this->createMockFluxClient([
            // Use vendor's exact status values
            $this->createSuccessfulResultResponse('task-123', 'Pending'),
            $this->createSuccessfulResultResponse('task-123', 'Ready'),
        ]);

        $service = new BFLService($client, config('bfl'));

        $queueJob = new ProcessBFLJob($job);
        $queueJob->handle($service);

        // Job should be completed
        $freshJob = $job->fresh();
        $this->assertNotNull($freshJob->started_at);
        $this->assertEquals(BFLJob::STATUS_COMPLETED, $freshJob->status);
    }

    /** @test */
    public function it_completes_successful_job(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_QUEUE,
            'status' => BFLJob::STATUS_PROCESSING,
        ]);

        $client = $this->createMockFluxClient([
            // Use vendor's exact status value 'Ready'
            $this->createSuccessfulResultResponse('task-123', 'Ready'),
        ]);

        $service = new BFLService($client, config('bfl'));

        $queueJob = new ProcessBFLJob($job);
        $queueJob->handle($service);

        $freshJob = $job->fresh();
        $this->assertEquals(BFLJob::STATUS_COMPLETED, $freshJob->status);
        $this->assertNotNull($freshJob->completed_at);
    }

    /** @test */
    public function it_handles_failed_job_from_api(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_QUEUE,
            'status' => BFLJob::STATUS_PROCESSING,
        ]);

        $client = $this->createMockFluxClient([
            // Use vendor's exact status value 'Error'
            $this->createSuccessfulResultResponse('task-123', 'Error'),
        ]);

        $service = new BFLService($client, config('bfl'));

        $queueJob = new ProcessBFLJob($job);

        try {
            $queueJob->handle($service);
            $this->fail('Expected exception was not thrown');
        } catch (Exception $e) {
            $this->assertStringContainsString('BFL job failed', $e->getMessage());
        }

        // Job should be marked as failed
        $freshJob = $job->fresh();
        $this->assertEquals(BFLJob::STATUS_FAILED, $freshJob->status);
        $this->assertStringContainsString('BFL API reported failure', $freshJob->error_message);
    }

    /** @test */
    public function it_handles_content_moderated_status(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_QUEUE,
            'status' => BFLJob::STATUS_PROCESSING,
        ]);

        $client = $this->createMockFluxClient([
            // Use vendor's exact status value 'Content Moderated'
            $this->createSuccessfulResultResponse('task-123', 'Content Moderated'),
        ]);

        $service = new BFLService($client, config('bfl'));

        $queueJob = new ProcessBFLJob($job);

        try {
            $queueJob->handle($service);
            $this->fail('Expected exception was not thrown');
        } catch (Exception $e) {
            $this->assertStringContainsString('BFL job failed', $e->getMessage());
        }

        // Job should be marked as failed
        $freshJob = $job->fresh();
        $this->assertEquals(BFLJob::STATUS_FAILED, $freshJob->status);
        $this->assertStringContainsString('Content Moderated', $freshJob->error_message);
    }

    /** @test */
    public function it_releases_job_when_still_in_progress(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_QUEUE,
            'status' => BFLJob::STATUS_PROCESSING,
        ]);

        // Create client that will timeout after 1 attempt
        $client = $this->createMockFluxClient([
            // Use vendor's exact status value 'Pending'
            $this->createSuccessfulResultResponse('task-123', 'Pending'),
        ]);

        // Modify config to have shorter polling
        $config = config('bfl');
        $config['jobs']['polling']['max_attempts'] = 1;
        $config['jobs']['polling']['delay_seconds'] = 1;

        $service = new BFLService($client, $config);

        $queueJob = new ProcessBFLJob($job);

        // This should trigger a release since job is still in progress
        try {
            $queueJob->handle($service);
            $this->fail('Expected exception was not thrown');
        } catch (Exception $e) {
            // Expected timeout exception
            $this->assertStringContainsString('polling timed out', $e->getMessage());
        }
    }

    /** @test */
    public function it_handles_request_moderated_status(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_QUEUE,
            'status' => BFLJob::STATUS_PROCESSING,
        ]);

        $client = $this->createMockFluxClient([
            // Use vendor's exact status value 'Request Moderated' (in progress)
            $this->createSuccessfulResultResponse('task-123', 'Request Moderated'),
            // Eventually completes
            $this->createSuccessfulResultResponse('task-123', 'Ready'),
        ]);

        $service = new BFLService($client, config('bfl'));

        $queueJob = new ProcessBFLJob($job);
        $queueJob->handle($service);

        $freshJob = $job->fresh();
        $this->assertEquals(BFLJob::STATUS_COMPLETED, $freshJob->status);
    }

    /** @test */
    public function it_handles_task_not_found_status(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_QUEUE,
            'status' => BFLJob::STATUS_PROCESSING,
        ]);

        $client = $this->createMockFluxClient([
            // Use vendor's exact status value 'Task not found'
            $this->createSuccessfulResultResponse('task-123', 'Task not found'),
        ]);

        $service = new BFLService($client, config('bfl'));

        $queueJob = new ProcessBFLJob($job);

        try {
            $queueJob->handle($service);
            $this->fail('Expected exception was not thrown');
        } catch (Exception $e) {
            $this->assertStringContainsString('BFL job failed', $e->getMessage());
        }

        // Job should be marked as failed
        $freshJob = $job->fresh();
        $this->assertEquals(BFLJob::STATUS_FAILED, $freshJob->status);
        $this->assertStringContainsString('Task not found', $freshJob->error_message);
    }

    /** @test */
    public function it_handles_exceptions_during_processing(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_QUEUE,
            'status' => BFLJob::STATUS_PROCESSING,
        ]);

        $client = $this->createMockFluxClient([
            $this->createFailedHttpResponse(500, 'Server Error'),
        ]);

        $service = new BFLService($client, config('bfl'));

        $queueJob = new ProcessBFLJob($job);

        try {
            $queueJob->handle($service);
            $this->fail('Expected exception was not thrown');
        } catch (Exception $e) {
            // Expected
        }

        // Job should be marked as failed
        $freshJob = $job->fresh();
        $this->assertEquals(BFLJob::STATUS_FAILED, $freshJob->status);
        $this->assertStringContainsString('Queue job processing error', $freshJob->error_message);
    }

    /** @test */
    public function it_handles_job_failure(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_QUEUE,
            'status' => BFLJob::STATUS_PROCESSING,
        ]);

        $exception = new Exception('Job failed after retries');
        $queueJob = new ProcessBFLJob($job);
        $queueJob->failed($exception);

        $freshJob = $job->fresh();
        $this->assertEquals(BFLJob::STATUS_FAILED, $freshJob->status);
        $this->assertStringContainsString('Queue job failed after 3 attempts', $freshJob->error_message);
    }

    /** @test */
    public function it_does_not_overwrite_already_failed_job_on_failure(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_QUEUE,
            'status' => BFLJob::STATUS_FAILED,
            'error_message' => 'Original error message',
        ]);

        $exception = new Exception('Job failed after retries');
        $queueJob = new ProcessBFLJob($job);
        $queueJob->failed($exception);

        $freshJob = $job->fresh();
        $this->assertEquals(BFLJob::STATUS_FAILED, $freshJob->status);
        $this->assertEquals('Original error message', $freshJob->error_message);
    }

    /** @test */
    public function it_has_proper_tags(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_QUEUE,
        ]);

        $queueJob = new ProcessBFLJob($job);
        $tags = $queueJob->tags();

        $this->assertEquals([
            'bfl-job',
            'bfl-task-task-123',
            'model-flux-1-pro',
        ], $tags);
    }

    /** @test */
    public function it_has_proper_timeout_configuration(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_QUEUE,
        ]);

        $queueJob = new ProcessBFLJob($job);

        $this->assertEquals(3, $queueJob->tries);
        $this->assertEquals(600, $queueJob->timeout);

        $retryUntil = $queueJob->retryUntil();
        $this->assertInstanceOf(\DateTime::class, $retryUntil);

        // Should be approximately 15 minutes from now
        $expectedTime = now()->addMinutes(15);
        $this->assertTrue(abs($retryUntil->getTimestamp() - $expectedTime->getTimestamp()) < 5);
    }
}
