<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL\Tests\Unit\Services;

use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Lanos\LaravelBFL\Jobs\ProcessBFLJob;
use Lanos\LaravelBFL\Models\BFLJob;
use Lanos\LaravelBFL\Services\BFLService;
use Lanos\LaravelBFL\Tests\TestCase;
use Lanos\PHPBFL\DTOs\Responses\GetResultResponse;
use Lanos\PHPBFL\Exceptions\AuthenticationException;

class BFLServiceTest extends TestCase
{
    use RefreshDatabase;

    private BFLService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** @test */
    public function it_can_create_manual_job(): void
    {
        $client = $this->createMockFluxClient([
            $this->createSuccessfulImageResponse('task-123'),
        ]);

        $service = new BFLService($client, config('bfl'));

        $job = $service->createManualJob(
            BFLJob::MODEL_FLUX_1_PRO,
            'A beautiful sunset',
            ['width' => 1024, 'height' => 768],
            ['user_data' => 'test']
        );

        $this->assertInstanceOf(BFLJob::class, $job);
        $this->assertEquals('task-123', $job->bfl_task_id);
        $this->assertEquals(BFLJob::STATUS_PENDING, $job->status);
        $this->assertEquals(BFLJob::MODE_MANUAL, $job->processing_mode);
        $this->assertEquals('A beautiful sunset', $job->prompt);
        $this->assertEquals(['width' => 1024, 'height' => 768], $job->parameters);
        $this->assertEquals(['user_data' => 'test'], $job->metadata);
    }

    /** @test */
    public function it_can_create_sync_job(): void
    {
        $client = $this->createMockFluxClient([
            $this->createSuccessfulImageResponse('task-123'),
            // Use vendor's exact status values
            $this->createSuccessfulResultResponse('task-123', 'Pending'),
            $this->createSuccessfulResultResponse('task-123', 'Ready'),
        ]);

        $service = new BFLService($client, config('bfl'));

        $job = $service->createSyncJob(
            BFLJob::MODEL_FLUX_1_PRO,
            'A beautiful sunset',
            ['width' => 1024, 'height' => 768]
        );

        $this->assertInstanceOf(BFLJob::class, $job);
        $this->assertEquals('task-123', $job->bfl_task_id);
        $this->assertEquals(BFLJob::STATUS_COMPLETED, $job->status);
        $this->assertEquals(BFLJob::MODE_SYNC, $job->processing_mode);
        $this->assertNotNull($job->started_at);
        $this->assertNotNull($job->completed_at);
    }

    /** @test */
    public function it_can_create_queue_job(): void
    {
        Queue::fake();

        $client = $this->createMockFluxClient([
            $this->createSuccessfulImageResponse('task-123'),
        ]);

        $service = new BFLService($client, config('bfl'));

        $job = $service->createQueueJob(
            BFLJob::MODEL_FLUX_1_PRO,
            'A beautiful sunset',
            ['width' => 1024, 'height' => 768]
        );

        $this->assertInstanceOf(BFLJob::class, $job);
        $this->assertEquals('task-123', $job->bfl_task_id);
        $this->assertEquals(BFLJob::STATUS_PENDING, $job->status);
        $this->assertEquals(BFLJob::MODE_QUEUE, $job->processing_mode);

        Queue::assertPushed(ProcessBFLJob::class, function ($queuedJob) use ($job) {
            return $queuedJob->bflJob->id === $job->id;
        });
    }

    /** @test */
    public function it_can_check_job_status_when_in_progress(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_PENDING,
        ]);

        $client = $this->createMockFluxClient([
            // Use vendor's exact status value 'Pending'
            $this->createSuccessfulResultResponse('task-123', 'Pending'),
        ]);

        $service = new BFLService($client, config('bfl'));

        $updatedJob = $service->checkJobStatus($job);

        $this->assertEquals(50.0, $updatedJob->progress);
        $this->assertEquals(BFLJob::STATUS_PROCESSING, $updatedJob->status);
    }

    /** @test */
    public function it_can_check_job_status_when_successful(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_PROCESSING,
        ]);

        $client = $this->createMockFluxClient([
            // Use vendor's exact status value 'Ready'
            $this->createSuccessfulResultResponse('task-123', 'Ready'),
        ]);

        $service = new BFLService($client, config('bfl'));

        $updatedJob = $service->checkJobStatus($job);

        $this->assertEquals(BFLJob::STATUS_COMPLETED, $updatedJob->status);
        $this->assertNotNull($updatedJob->completed_at);
        $this->assertEquals(100.0, $updatedJob->progress);
    }

    /** @test */
    public function it_can_check_job_status_when_failed(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_PROCESSING,
        ]);

        $client = $this->createMockFluxClient([
            // Use vendor's exact status value 'Error'
            $this->createSuccessfulResultResponse('task-123', 'Error'),
        ]);

        $service = new BFLService($client, config('bfl'));

        $updatedJob = $service->checkJobStatus($job);

        $this->assertEquals(BFLJob::STATUS_FAILED, $updatedJob->status);
        $this->assertNotNull($updatedJob->failed_at);
        $this->assertStringContainsString('BFL API reported failure', $updatedJob->error_message);
    }

    /** @test */
    public function it_can_check_job_status_when_content_moderated(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_PROCESSING,
        ]);

        $client = $this->createMockFluxClient([
            // Use vendor's exact status value 'Content Moderated'
            $this->createSuccessfulResultResponse('task-123', 'Content Moderated'),
        ]);

        $service = new BFLService($client, config('bfl'));

        $updatedJob = $service->checkJobStatus($job);

        $this->assertEquals(BFLJob::STATUS_FAILED, $updatedJob->status);
        $this->assertNotNull($updatedJob->failed_at);
        $this->assertStringContainsString('Content Moderated', $updatedJob->error_message);
    }

    /** @test */
    public function it_skips_checking_finished_jobs(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_COMPLETED,
        ]);

        // Mock client with no responses (should not be called)
        $client = $this->createMockFluxClient([]);
        $service = new BFLService($client, config('bfl'));

        $result = $service->checkJobStatus($job);

        $this->assertEquals(BFLJob::STATUS_COMPLETED, $result->status);
    }

    /** @test */
    public function it_handles_exceptions_during_status_check(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_PROCESSING,
        ]);

        $client = $this->createMockFluxClient([
            $this->createFailedHttpResponse(500, 'Server Error'),
        ]);

        $service = new BFLService($client, config('bfl'));

        $updatedJob = $service->checkJobStatus($job);

        $this->assertEquals(BFLJob::STATUS_FAILED, $updatedJob->status);
        $this->assertStringContainsString('BFL API error', $updatedJob->error_message);
    }

    /** @test */
    public function it_can_complete_job_with_file_storage_disabled(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_PROCESSING,
        ]);

        // Create service with storage disabled
        $config = config('bfl');
        $config['storage']['store_files'] = false;

        $client = $this->createMockFluxClient([]);
        $service = new BFLService($client, $config);

        // Create a real GetResultResponse using the DTO with vendor status
        $result = GetResultResponse::fromArray([
            'id' => 'task-123',
            'status' => 'Ready', // Use vendor's exact status value
            'result' => ['sample' => 'https://example.com/image.jpg'],
        ]);

        $completedJob = $service->completeJob($job, $result);

        $this->assertEquals(BFLJob::STATUS_COMPLETED, $completedJob->status);
        $this->assertEquals(['sample' => 'https://example.com/image.jpg'], $completedJob->result);
        $this->assertNull($completedJob->file_paths);
        $this->assertNotNull($completedJob->completed_at);
    }

    /** @test */
    public function it_can_generate_different_model_types(): void
    {
        $client = $this->createMockFluxClient([
            $this->createSuccessfulImageResponse('task-123'),
            $this->createSuccessfulImageResponse('task-124'),
            $this->createSuccessfulImageResponse('task-125'),
            $this->createSuccessfulImageResponse('task-126'),
        ]);

        $service = new BFLService($client, config('bfl'));

        // Test standard models
        $proJob = $service->createManualJob(BFLJob::MODEL_FLUX_1_PRO, 'Test prompt');
        $devJob = $service->createManualJob(BFLJob::MODEL_FLUX_1_DEV, 'Test prompt');
        $ultraJob = $service->createManualJob(BFLJob::MODEL_FLUX_11_PRO_ULTRA, 'Test prompt');

        // Test model that requires image parameter
        $fillJob = $service->createManualJob(
            BFLJob::MODEL_FLUX_1_FILL,
            'Test prompt',
            ['image' => 'base64_encoded_image_data']
        );

        $this->assertEquals(BFLJob::MODEL_FLUX_1_PRO, $proJob->model_type);
        $this->assertEquals(BFLJob::MODEL_FLUX_1_DEV, $devJob->model_type);
        $this->assertEquals(BFLJob::MODEL_FLUX_11_PRO_ULTRA, $ultraJob->model_type);
        $this->assertEquals(BFLJob::MODEL_FLUX_1_FILL, $fillJob->model_type);
    }

    /** @test */
    public function it_validates_model_specific_requirements(): void
    {
        $client = $this->createMockFluxClient([]);
        $service = new BFLService($client, config('bfl'));

        // Test FLUX_1_FILL requires image parameter
        $this->expectException(Exception::class);
        $this->expectExceptionMessage("Parameter 'image' is required for model flux-1-fill");

        $service->createManualJob(BFLJob::MODEL_FLUX_1_FILL, 'Test prompt');
    }

    /** @test */
    public function it_validates_canny_requires_prompt(): void
    {
        $client = $this->createMockFluxClient([]);
        $service = new BFLService($client, config('bfl'));

        // Test FLUX_1_CANNY requires prompt
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Prompt is required for model flux-1-canny');

        $service->createManualJob(BFLJob::MODEL_FLUX_1_CANNY, '', ['control_image' => 'base64_data']);
    }

    /** @test */
    public function it_throws_exception_for_unsupported_model_type(): void
    {
        $client = $this->createMockFluxClient([]);
        $service = new BFLService($client, config('bfl'));

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Unsupported model type: unsupported-model');

        $service->createManualJob('unsupported-model', 'Test prompt');
    }

    /** @test */
    public function it_handles_authentication_exception(): void
    {
        $client = $this->createMockFluxClient([
            $this->createAuthErrorResponse(),
        ]);

        $service = new BFLService($client, config('bfl'));

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Invalid API key');

        $service->createManualJob(BFLJob::MODEL_FLUX_1_PRO, 'Test prompt');
    }

    /** @test */
    public function it_can_get_storage_disk(): void
    {
        $client = $this->createMockFluxClient([]);
        $service = new BFLService($client, config('bfl'));

        $disk = $service->getStorageDisk();

        $this->assertInstanceOf(\Illuminate\Contracts\Filesystem\Filesystem::class, $disk);
    }

    /** @test */
    public function it_can_get_file_url(): void
    {
        $client = $this->createMockFluxClient([]);
        $service = new BFLService($client, config('bfl'));

        $url = $service->getFileUrl('/path/to/file.jpg');

        $this->assertIsString($url);
    }

    /** @test */
    public function it_can_cleanup_old_jobs(): void
    {
        // Create old job
        $oldJob = BFLJob::create([
            'bfl_task_id' => 'old-job',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_COMPLETED,
            'created_at' => now()->subDays(35),
            'updated_at' => now()->subDays(35),
        ]);

        // Force the updated_at to be old
        $oldJob->updated_at = now()->subDays(35);
        $oldJob->saveQuietly();

        // Create recent job
        BFLJob::create([
            'bfl_task_id' => 'recent-job',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_COMPLETED,
        ]);

        $this->assertEquals(2, BFLJob::count());

        $client = $this->createMockFluxClient([]);
        $service = new BFLService($client, config('bfl'));

        $deletedCount = $service->cleanupOldJobs();

        $this->assertEquals(1, $deletedCount);
        $this->assertEquals(1, BFLJob::count());
        $this->assertNull(BFLJob::find($oldJob->id));
    }

    /** @test */
    public function it_returns_zero_cleanup_when_disabled(): void
    {
        $config = config('bfl');
        $config['jobs']['cleanup_after_days'] = null;

        $client = $this->createMockFluxClient([]);
        $service = new BFLService($client, $config);

        $deletedCount = $service->cleanupOldJobs();

        $this->assertEquals(0, $deletedCount);
    }

    /** @test */
    public function it_can_get_client_and_config(): void
    {
        $client = $this->createMockFluxClient([]);
        $service = new BFLService($client, config('bfl'));

        $this->assertSame($client, $service->getClient());
        $this->assertEquals(config('bfl'), $service->getConfig());
    }

    /** @test */
    public function it_can_get_user_jobs(): void
    {
        $user = new class () {
            public function getKey()
            {
                return 1;
            }
        };

        BFLJob::create([
            'bfl_task_id' => 'user-job-1',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_COMPLETED,
            'user_id' => 1,
            'user_type' => get_class($user),
        ]);

        BFLJob::create([
            'bfl_task_id' => 'other-job',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_COMPLETED,
            'user_id' => 2,
            'user_type' => get_class($user),
        ]);

        $client = $this->createMockFluxClient([]);
        $service = new BFLService($client, config('bfl'));

        $jobs = $service->getUserJobs($user);

        $this->assertCount(1, $jobs);
        $this->assertEquals('user-job-1', $jobs->first()->bfl_task_id);
    }

    /** @test */
    public function it_can_filter_user_jobs(): void
    {
        $user = new class () {
            public function getKey()
            {
                return 1;
            }
        };

        BFLJob::create([
            'bfl_task_id' => 'completed-job',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_COMPLETED,
            'user_id' => 1,
            'user_type' => get_class($user),
        ]);

        BFLJob::create([
            'bfl_task_id' => 'pending-job',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_PENDING,
            'user_id' => 1,
            'user_type' => get_class($user),
        ]);

        $client = $this->createMockFluxClient([]);
        $service = new BFLService($client, config('bfl'));

        $completedJobs = $service->getUserJobs($user, ['status' => BFLJob::STATUS_COMPLETED]);

        $this->assertCount(1, $completedJobs);
        $this->assertEquals('completed-job', $completedJobs->first()->bfl_task_id);
    }
}
