<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL\Tests\Unit\Facades;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Lanos\LaravelBFL\Facades\BFL;
use Lanos\LaravelBFL\Models\BFLJob;
use Lanos\LaravelBFL\Services\BFLService;
use Lanos\LaravelBFL\Tests\TestCase;
use Lanos\PHPBFL\FluxClient;

class BFLTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function it_resolves_to_bfl_service(): void
    {
        $service = BFL::getFacadeRoot();

        $this->assertInstanceOf(BFLService::class, $service);
    }

    /** @test */
    public function it_can_create_manual_job_through_facade(): void
    {
        Http::fake([
            'api.bfl.ai/v1/flux-pro' => Http::response([
                'id' => 'task-123',
                'status' => 'pending',
            ], 200),
        ]);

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
            'status' => BFLJob::STATUS_COMPLETED,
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
        $this->assertArrayHasKey('api_key', $config);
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

        $deletedCount = BFL::cleanupOldJobs();

        $this->assertEquals(1, $deletedCount);
        $this->assertEquals(1, BFLJob::count());
    }

    /** @test */
    public function it_can_get_user_jobs_through_facade(): void
    {
        $user = new class {
            public function getKey() { return 1; }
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
        $this->assertEquals('user-job', $jobs->first()->bfl_task_id);
    }
}
