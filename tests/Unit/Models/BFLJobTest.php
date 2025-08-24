<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL\Tests\Unit\Models;

use Carbon\Carbon;
use Lanos\LaravelBFL\Models\BFLJob;
use Lanos\LaravelBFL\Tests\TestCase;

class BFLJobTest extends TestCase
{
    /** @test */
    public function it_can_create_a_bfl_job()
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'test-task-123',
            'status' => BFLJob::STATUS_PENDING,
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'A beautiful sunset',
            'parameters' => ['width' => 1024, 'height' => 768],
            'processing_mode' => BFLJob::MODE_MANUAL,
        ]);

        $this->assertInstanceOf(BFLJob::class, $job);
        $this->assertEquals('test-task-123', $job->bfl_task_id);
        $this->assertEquals(BFLJob::STATUS_PENDING, $job->status);
        $this->assertEquals('A beautiful sunset', $job->prompt);
        $this->assertEquals(['width' => 1024, 'height' => 768], $job->parameters);
        $this->assertDatabaseHas('bfl_jobs', [
            'bfl_task_id' => 'test-task-123',
            'status' => BFLJob::STATUS_PENDING,
        ]);
    }

    /** @test */
    public function it_casts_parameters_to_array()
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'test-task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test prompt',
            'parameters' => ['width' => 1024, 'height' => 768],
            'processing_mode' => BFLJob::MODE_MANUAL,
        ]);

        $this->assertIsArray($job->parameters);
        $this->assertEquals(1024, $job->parameters['width']);
    }

    /** @test */
    public function it_casts_result_to_array()
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'test-task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test prompt',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'result' => ['sample' => 'https://example.com/image.jpg'],
        ]);

        $this->assertIsArray($job->result);
        $this->assertEquals(['sample' => 'https://example.com/image.jpg'], $job->result);
    }

    /** @test */
    public function it_has_status_check_methods()
    {
        $job = new BFLJob(['status' => BFLJob::STATUS_PENDING]);
        $this->assertTrue($job->isPending());
        $this->assertFalse($job->isProcessing());
        $this->assertFalse($job->isCompleted());
        $this->assertFalse($job->isFailed());

        $job->status = BFLJob::STATUS_PROCESSING;
        $this->assertFalse($job->isPending());
        $this->assertTrue($job->isProcessing());
        $this->assertFalse($job->isCompleted());
        $this->assertFalse($job->isFailed());

        $job->status = BFLJob::STATUS_COMPLETED;
        $this->assertFalse($job->isPending());
        $this->assertFalse($job->isProcessing());
        $this->assertTrue($job->isCompleted());
        $this->assertFalse($job->isFailed());

        $job->status = BFLJob::STATUS_FAILED;
        $this->assertFalse($job->isPending());
        $this->assertFalse($job->isProcessing());
        $this->assertFalse($job->isCompleted());
        $this->assertTrue($job->isFailed());
    }

    /** @test */
    public function it_can_check_if_job_is_finished()
    {
        $job = new BFLJob(['status' => BFLJob::STATUS_PENDING]);
        $this->assertFalse($job->isFinished());

        $job->status = BFLJob::STATUS_PROCESSING;
        $this->assertFalse($job->isFinished());

        $job->status = BFLJob::STATUS_COMPLETED;
        $this->assertTrue($job->isFinished());

        $job->status = BFLJob::STATUS_FAILED;
        $this->assertTrue($job->isFinished());

        $job->status = BFLJob::STATUS_CANCELLED;
        $this->assertTrue($job->isFinished());
    }

    /** @test */
    public function it_can_mark_job_as_processing()
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'test-task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test prompt',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_PENDING,
        ]);

        $job->markAsProcessing();

        $this->assertEquals(BFLJob::STATUS_PROCESSING, $job->status);
        $this->assertNotNull($job->started_at);
        $this->assertInstanceOf(Carbon::class, $job->started_at);
    }

    /** @test */
    public function it_can_mark_job_as_completed()
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'test-task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test prompt',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_PROCESSING,
        ]);

        $result = ['sample' => 'https://example.com/image.jpg'];
        $filePaths = ['/path/to/file1.jpg', '/path/to/file2.jpg'];

        $job->markAsCompleted($result, $filePaths);

        $this->assertEquals(BFLJob::STATUS_COMPLETED, $job->status);
        $this->assertEquals($result, $job->result);
        $this->assertEquals($filePaths, $job->file_paths);
        $this->assertEquals(100.0, $job->progress);
        $this->assertNotNull($job->completed_at);
        $this->assertInstanceOf(Carbon::class, $job->completed_at);
    }

    /** @test */
    public function it_can_mark_job_as_failed()
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'test-task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test prompt',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_PROCESSING,
        ]);

        $errorMessage = 'API error occurred';
        $job->markAsFailed($errorMessage);

        $this->assertEquals(BFLJob::STATUS_FAILED, $job->status);
        $this->assertEquals($errorMessage, $job->error_message);
        $this->assertNotNull($job->failed_at);
        $this->assertInstanceOf(Carbon::class, $job->failed_at);
    }

    /** @test */
    public function it_can_update_progress()
    {
        $job = BFLJob::create([
            'bfl_task_id' => 'test-task-123',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test prompt',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_PROCESSING,
        ]);

        $job->updateProgress(75.5);

        $this->assertEquals(75.5, $job->progress);
    }

    /** @test */
    public function it_can_get_result_urls_from_string_result()
    {
        $job = new BFLJob(['result' => 'https://example.com/image.jpg']);

        $urls = $job->getResultUrls();

        $this->assertEquals(['https://example.com/image.jpg'], $urls);
    }

    /** @test */
    public function it_can_get_result_urls_from_array_with_sample()
    {
        $job = new BFLJob(['result' => ['sample' => 'https://example.com/image.jpg']]);

        $urls = $job->getResultUrls();

        $this->assertEquals(['https://example.com/image.jpg'], $urls);
    }

    /** @test */
    public function it_can_get_result_urls_from_array_with_samples()
    {
        $job = new BFLJob(['result' => ['samples' => ['https://example.com/image1.jpg', 'https://example.com/image2.jpg']]]);

        $urls = $job->getResultUrls();

        $this->assertEquals(['https://example.com/image1.jpg', 'https://example.com/image2.jpg'], $urls);
    }

    /** @test */
    public function it_returns_empty_array_for_null_result()
    {
        $job = new BFLJob(['result' => null]);

        $urls = $job->getResultUrls();

        $this->assertEquals([], $urls);
    }

    /** @test */
    public function it_can_get_first_result_url()
    {
        $job = new BFLJob(['result' => ['samples' => ['https://example.com/image1.jpg', 'https://example.com/image2.jpg']]]);

        $firstUrl = $job->getFirstResultUrl();

        $this->assertEquals('https://example.com/image1.jpg', $firstUrl);
    }

    /** @test */
    public function it_returns_null_for_first_result_url_when_no_results()
    {
        $job = new BFLJob(['result' => null]);

        $firstUrl = $job->getFirstResultUrl();

        $this->assertNull($firstUrl);
    }

    /** @test */
    public function it_can_get_stored_file_paths()
    {
        $job = new BFLJob(['file_paths' => ['/path/to/file1.jpg', '/path/to/file2.jpg']]);

        $paths = $job->getStoredFilePaths();

        $this->assertEquals(['/path/to/file1.jpg', '/path/to/file2.jpg'], $paths);
    }

    /** @test */
    public function it_can_get_first_stored_file_path()
    {
        $job = new BFLJob(['file_paths' => ['/path/to/file1.jpg', '/path/to/file2.jpg']]);

        $firstPath = $job->getFirstStoredFilePath();

        $this->assertEquals('/path/to/file1.jpg', $firstPath);
    }

    /** @test */
    public function it_can_calculate_job_duration()
    {
        $startTime = now()->subMinutes(5);
        $endTime = now();

        $job = new BFLJob([
            'started_at' => $startTime,
            'completed_at' => $endTime,
        ]);

        $duration = $job->getDurationInSeconds();

        $this->assertEquals(300, $duration); // 5 minutes = 300 seconds
    }

    /** @test */
    public function it_returns_null_duration_when_not_started()
    {
        $job = new BFLJob(['started_at' => null]);

        $duration = $job->getDurationInSeconds();

        $this->assertNull($duration);
    }

    /** @test */
    public function it_can_get_formatted_duration()
    {
        $startTime = now()->subMinutes(5)->subSeconds(30);
        $endTime = now();

        $job = new BFLJob([
            'started_at' => $startTime,
            'completed_at' => $endTime,
        ]);

        $formatted = $job->getFormattedDuration();

        $this->assertEquals('5m 30s', $formatted);
    }

    /** @test */
    public function it_formats_duration_in_seconds_only_when_under_minute()
    {
        $startTime = now()->subSeconds(45);
        $endTime = now();

        $job = new BFLJob([
            'started_at' => $startTime,
            'completed_at' => $endTime,
        ]);

        $formatted = $job->getFormattedDuration();

        $this->assertEquals('45s', $formatted);
    }

    /** @test */
    public function it_has_scopes_for_status_filtering()
    {
        BFLJob::create([
            'bfl_task_id' => 'pending-job',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_PENDING,
        ]);

        BFLJob::create([
            'bfl_task_id' => 'completed-job',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
            'status' => BFLJob::STATUS_COMPLETED,
        ]);

        $this->assertEquals(1, BFLJob::pending()->count());
        $this->assertEquals(1, BFLJob::completed()->count());
        $this->assertEquals(0, BFLJob::failed()->count());
    }

    /** @test */
    public function it_has_scope_for_processing_mode()
    {
        BFLJob::create([
            'bfl_task_id' => 'manual-job',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
        ]);

        BFLJob::create([
            'bfl_task_id' => 'queue-job',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_QUEUE,
        ]);

        $this->assertEquals(1, BFLJob::withProcessingMode(BFLJob::MODE_MANUAL)->count());
        $this->assertEquals(1, BFLJob::withProcessingMode(BFLJob::MODE_QUEUE)->count());
        $this->assertEquals(0, BFLJob::withProcessingMode(BFLJob::MODE_SYNC)->count());
    }

    /** @test */
    public function it_has_scope_for_model_type()
    {
        BFLJob::create([
            'bfl_task_id' => 'pro-job',
            'model_type' => BFLJob::MODEL_FLUX_1_PRO,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
        ]);

        BFLJob::create([
            'bfl_task_id' => 'dev-job',
            'model_type' => BFLJob::MODEL_FLUX_1_DEV,
            'prompt' => 'Test',
            'parameters' => [],
            'processing_mode' => BFLJob::MODE_MANUAL,
        ]);

        $this->assertEquals(1, BFLJob::withModelType(BFLJob::MODEL_FLUX_1_PRO)->count());
        $this->assertEquals(1, BFLJob::withModelType(BFLJob::MODEL_FLUX_1_DEV)->count());
    }

    /** @test */
    public function it_has_scope_for_cleanup()
    {
        // Create old completed job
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

        // Force the updated_at to be old (bypass Laravel's automatic timestamp update)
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

        $this->assertEquals(1, BFLJob::forCleanup(30)->count());
    }
}
