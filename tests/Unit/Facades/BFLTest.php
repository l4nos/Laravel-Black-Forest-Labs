<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL\Tests\Unit\Facades;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Lanos\LaravelBFL\Facades\BFL;
use Lanos\LaravelBFL\Models\BFLJob;
use Lanos\LaravelBFL\Services\BFLService;
use Lanos\LaravelBFL\Tests\TestCase;
use Lanos\PHPBFL\FluxClient;
use Mockery;

class BFLTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Create a mock BFLJob for createManualJob
        $mockJob = new BFLJob([
            'bfl_task_id' => 'task-123',
            'status' => BFLJob::STATUS_PENDING,
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'A beautiful sunset',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
        ]);
        $mockJob->id = 1;

        // Create a completed job for checkJobStatus
        $completedJob = new BFLJob([
            'bfl_task_id' => 'task-123',
            'status' => BFLJob::STATUS_COMPLETED,
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
        ]);
        $completedJob->id = 1;

        // Create a user job for getUserJobs test
        $userJob = new BFLJob([
            'bfl_task_id' => 'user-job',
            'status' => BFLJob::STATUS_COMPLETED,
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'user_id' => 1,
        ]);
        $userJob->id = 2;

        // Mock FluxClient to return from getClient
        $mockClient = new FluxClient('fake-api-key');

        // Create fake storage disk
        $fakeDisk = Storage::fake('local');

        // Mock the BFLService directly instead of trying to mock final FluxClient
        $mockService = Mockery::mock(BFLService::class);
        $mockService->allows('createManualJob')
            ->with(BFLJob::MODEL_FLUX_1_PRO, 'A beautiful sunset')
            ->andReturn($mockJob);
        $mockService->allows('checkJobStatus')
            ->andReturn($completedJob);
        $mockService->allows('getClient')
            ->andReturn($mockClient);
        $mockService->allows('getConfig')
            ->andReturn([
                'storage' => ['disk' => 'local'],
                'jobs' => ['cleanup_after_days' => 30],
            ]);
        $mockService->allows('getStorageDisk')
            ->andReturn($fakeDisk);
        $mockService->allows('getFileUrl')
            ->with('/path/to/file.jpg')
            ->andReturn('http://example.com/file.jpg');
        $mockService->allows('cleanupOldJobs')
            ->andReturn(1);
        $mockService->allows('getUserJobs')
            ->andReturn(new \Illuminate\Database\Eloquent\Collection([$userJob]));

        // Override the BFLService binding with our mocked version
        $this->app->singleton(BFLService::class, fn () => $mockService);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /** @test */
    public function it_resolves_to_bfl_service(): void
    {
        $service = BFL::getFacadeRoot();

        $this->assertInstanceOf(BFLService::class, $service);
    }

    /** @test */
    public function it_can_create_manual_job_through_facade(): void
    {
        $job = BFL::createManualJob(
            BFLJob::MODEL_FLUX_1_PRO,
            'A beautiful sunset'
        );

        $this->assertInstanceOf(BFLJob::class, $job);
        $this->assertEquals('task-123', $job->bfl_task_id);
        $this->assertEquals(BFLJob::STATUS_PENDING, $job->status);
    }

    /** @test */
    public function it_can_check_job_status_through_facade(): void
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_PENDING,
        ]);

        $result = BFL::checkJobStatus($job);

        $this->assertInstanceOf(BFLJob::class, $result);
        $this->assertEquals(BFLJob::STATUS_COMPLETED, $result->status);
    }

    /** @test */
    public function it_can_get_client_through_facade(): void
    {
        $client = BFL::getClient();

        $this->assertInstanceOf(FluxClient::class, $client);
    }

    /** @test */
    public function it_can_get_config_through_facade(): void
    {
        $config = BFL::getConfig();

        $this->assertIsArray($config);
        $this->assertArrayHasKey('storage', $config);
        $this->assertArrayHasKey('jobs', $config);
    }

    /** @test */
    public function it_can_get_storage_disk_through_facade(): void
    {
        $disk = BFL::getStorageDisk();

        $this->assertInstanceOf(\Illuminate\Contracts\Filesystem\Filesystem::class, $disk);
    }

    /** @test */
    public function it_can_get_file_url_through_facade(): void
    {
        $url = BFL::getFileUrl('/path/to/file.jpg');

        $this->assertIsString($url);
    }

    /** @test */
    public function it_can_cleanup_old_jobs_through_facade(): void
    {
        // Since we're testing the facade, we just need to verify it calls the service
        // and returns the expected result from our mock
        $deletedCount = BFL::cleanupOldJobs();

        $this->assertEquals(1, $deletedCount);
    }

    /** @test */
    public function it_can_get_user_jobs_through_facade(): void
    {
        $user = new class () {
            public function getKey(): int
            {
                return 1;
            }
        };

        BFLJob::create([
            'bfl_task_id' => 'user-job',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_COMPLETED,
            'user_id' => 1,
            'user_type' => get_class($user),
        ]);

        $jobs = BFL::getUserJobs($user);

        $this->assertCount(1, $jobs);
        $firstJob = $jobs->first();
        $this->assertInstanceOf(BFLJob::class, $firstJob);
        $this->assertEquals('user-job', $firstJob->bfl_task_id);
    }
}
