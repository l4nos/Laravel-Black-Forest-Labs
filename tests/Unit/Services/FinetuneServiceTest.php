<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL\Tests\Unit\Services;

use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Lanos\LaravelBFL\Enums\FinetuneMode;
use Lanos\LaravelBFL\Models\BFLJob;
use Lanos\LaravelBFL\Services\FinetuneService;
use Lanos\LaravelBFL\Tests\TestCase;
use Lanos\PHPBFL\Exceptions\AuthenticationException;
use Lanos\PHPBFL\Exceptions\FluxApiException;

class FinetuneServiceTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function it_can_get_finetune_details(): void
    {
        $client = $this->createMockFluxClient([
            $this->createFinetuneDetailsResponse(),
        ]);

        $service = new FinetuneService($client, config('bfl'));

        $details = $service->getDetails('ft-123');

        $this->assertIsArray($details);
        $this->assertEquals('ft-123', $details['id']);
        $this->assertEquals('completed', $details['status']);
        $this->assertEquals('MYSTYLE', $details['trigger_word']);
        $this->assertEquals('style', $details['mode']);
        $this->assertEquals(500, $details['iterations']);
    }

    /** @test */
    public function it_throws_exception_for_empty_finetune_id(): void
    {
        $client = $this->createMockFluxClient();
        $service = new FinetuneService($client, config('bfl'));

        $this->expectException(FluxApiException::class);
        $this->expectExceptionMessage('Finetune ID cannot be empty');

        $service->getDetails('');
    }

    /** @test */
    public function it_can_list_my_finetunes(): void
    {
        $client = $this->createMockFluxClient([
            $this->createListFinetunesResponse(),
        ]);

        $service = new FinetuneService($client, config('bfl'));

        $result = $service->listMyFinetunes();

        $this->assertIsArray($result);
        $this->assertArrayHasKey('finetunes', $result);
        $this->assertCount(2, $result['finetunes']);
        $this->assertEquals('ft-123', $result['finetunes'][0]['id']);
        $this->assertEquals('ft-456', $result['finetunes'][1]['id']);
    }

    /** @test */
    public function it_can_delete_finetune(): void
    {
        $client = $this->createMockFluxClient([
            $this->createDeleteFinetuneResponse(),
        ]);

        $service = new FinetuneService($client, config('bfl'));

        $result = $service->delete('ft-123');

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);
        $this->assertEquals('Finetune deleted successfully', $result['message']);
    }

    /** @test */
    public function it_throws_exception_for_empty_finetune_id_on_delete(): void
    {
        $client = $this->createMockFluxClient();
        $service = new FinetuneService($client, config('bfl'));

        $this->expectException(FluxApiException::class);
        $this->expectExceptionMessage('Finetune ID cannot be empty');

        $service->delete('');
    }

    /** @test */
    public function it_can_create_finetune_with_correct_parameters(): void
    {
        $client = $this->createMockFluxClient([
            $this->createFinetuneCreateResponse(),
        ]);

        $service = new FinetuneService($client, config('bfl'));

        // Use vendor's exact required parameters
        $result = $service->create([
            'file_data' => 'base64_encoded_zip_data',
            'finetune_comment' => 'My custom style training',
            'mode' => 'style',
            'trigger_word' => 'MYSTYLE',
            'iterations' => 500,
        ]);

        $this->assertIsArray($result);
        $this->assertEquals('ft-123', $result['id']);
        $this->assertEquals('training', $result['status']);
    }

    /** @test */
    public function it_validates_required_parameters_for_create(): void
    {
        $client = $this->createMockFluxClient();
        $service = new FinetuneService($client, config('bfl'));

        $this->expectException(Exception::class);
        $this->expectExceptionMessage("Required field 'file_data' is missing");

        // Missing file_data parameter
        $service->create([
            'finetune_comment' => 'My custom style',
            'mode' => 'style',
            'trigger_word' => 'MYSTYLE',
            'iterations' => 500,
        ]);
    }

    /** @test */
    public function it_validates_iterations_parameter_is_required(): void
    {
        $client = $this->createMockFluxClient();
        $service = new FinetuneService($client, config('bfl'));

        $this->expectException(Exception::class);
        $this->expectExceptionMessage("Required field 'iterations' is missing");

        // Missing iterations parameter (was missing in original implementation)
        $service->create([
            'file_data' => 'base64_data',
            'finetune_comment' => 'My custom style',
            'mode' => 'style',
            'trigger_word' => 'MYSTYLE',
            // 'iterations' => 500, // Missing!
        ]);
    }

    /** @test */
    public function it_converts_finetune_mode_enum_to_string(): void
    {
        $client = $this->createMockFluxClient([
            $this->createFinetuneCreateResponse(),
        ]);

        $service = new FinetuneService($client, config('bfl'));

        // Pass FinetuneMode enum
        $result = $service->create([
            'file_data' => 'base64_encoded_zip_data',
            'finetune_comment' => 'My custom style training',
            'mode' => FinetuneMode::STYLE,  // Enum instead of string
            'trigger_word' => 'MYSTYLE',
            'iterations' => 500,
        ]);

        $this->assertIsArray($result);
        $this->assertEquals('ft-123', $result['id']);
    }

    /** @test */
    public function it_validates_finetune_mode_values(): void
    {
        $client = $this->createMockFluxClient();
        $service = new FinetuneService($client, config('bfl'));

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Invalid finetune mode. Must be one of: general, character, style, product');

        $service->create([
            'file_data' => 'base64_data',
            'finetune_comment' => 'My custom style',
            'mode' => 'invalid_mode',  // Invalid mode
            'trigger_word' => 'MYSTYLE',
            'iterations' => 500,
        ]);
    }

    /** @test */
    public function it_can_create_zip_from_files(): void
    {
        // Create temp test files
        $tempDir = sys_get_temp_dir() . '/bfl_test_' . uniqid();
        mkdir($tempDir);

        $file1 = $tempDir . '/image1.jpg';
        $file2 = $tempDir . '/image2.jpg';
        file_put_contents($file1, 'test image 1');
        file_put_contents($file2, 'test image 2');

        $client = $this->createMockFluxClient([
            $this->createFinetuneCreateResponse(),
        ]);

        $service = new FinetuneService($client, config('bfl'));

        // Use 'files' convenience feature to auto-zip and encode
        $result = $service->create([
            'files' => [$file1, $file2],  // Array of file paths
            'finetune_comment' => 'My custom style training',
            'mode' => 'style',
            'trigger_word' => 'MYSTYLE',
            'iterations' => 500,
        ]);

        $this->assertIsArray($result);
        $this->assertEquals('ft-123', $result['id']);

        // Clean up
        unlink($file1);
        unlink($file2);
        rmdir($tempDir);
    }

    /** @test */
    public function it_throws_exception_for_missing_file_in_files_array(): void
    {
        $client = $this->createMockFluxClient();
        $service = new FinetuneService($client, config('bfl'));

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('File not found: /nonexistent/file.jpg');

        $service->create([
            'files' => ['/nonexistent/file.jpg'],
            'finetune_comment' => 'My custom style',
            'mode' => 'style',
            'trigger_word' => 'MYSTYLE',
            'iterations' => 500,
        ]);
    }

    /** @test */
    public function it_can_generate_with_finetuned_pro(): void
    {
        $client = $this->createMockFluxClient([
            $this->createSuccessfulImageResponse(),
        ]);

        $service = new FinetuneService($client, config('bfl'));

        $job = $service->generateWithFinetunedPro(
            'ft-123',
            'A beautiful sunset in MYSTYLE',
            ['width' => 1024, 'height' => 768]
        );

        $this->assertInstanceOf(BFLJob::class, $job);
        $this->assertEquals('task-123', $job->bfl_task_id);
        $this->assertEquals('flux-pro-finetuned', $job->model_type);
        $this->assertEquals('A beautiful sunset in MYSTYLE', $job->prompt);
        $this->assertEquals(BFLJob::MODE_MANUAL, $job->processing_mode);
    }

    /** @test */
    public function it_can_generate_with_finetuned_ultra(): void
    {
        $client = $this->createMockFluxClient([
            $this->createSuccessfulImageResponse(),
        ]);

        $service = new FinetuneService($client, config('bfl'));

        $job = $service->generateWithFinetunedUltra(
            'ft-123',
            'A beautiful sunset in MYSTYLE',
            ['raw' => true]
        );

        $this->assertInstanceOf(BFLJob::class, $job);
        $this->assertEquals('task-123', $job->bfl_task_id);
        $this->assertEquals('flux-1.1-pro-ultra-finetuned', $job->model_type);
    }

    /** @test */
    public function it_can_generate_with_finetuned_depth(): void
    {
        $client = $this->createMockFluxClient([
            $this->createSuccessfulImageResponse(),
        ]);

        $service = new FinetuneService($client, config('bfl'));

        $job = $service->generateWithFinetunedDepth(
            'ft-123',
            'A beautiful sunset in MYSTYLE',
            'base64_encoded_control_image'
        );

        $this->assertInstanceOf(BFLJob::class, $job);
        $this->assertEquals('task-123', $job->bfl_task_id);
        $this->assertEquals('flux-1-depth-finetuned', $job->model_type);
    }

    /** @test */
    public function it_can_generate_with_finetuned_canny(): void
    {
        $client = $this->createMockFluxClient([
            $this->createSuccessfulImageResponse(),
        ]);

        $service = new FinetuneService($client, config('bfl'));

        $job = $service->generateWithFinetunedCanny(
            'ft-123',
            'A beautiful sunset in MYSTYLE',
            'base64_encoded_control_image',
            ['canny_low_threshold' => 50, 'canny_high_threshold' => 200]
        );

        $this->assertInstanceOf(BFLJob::class, $job);
        $this->assertEquals('task-123', $job->bfl_task_id);
        $this->assertEquals('flux-1-canny-finetuned', $job->model_type);
    }

    /** @test */
    public function it_can_generate_with_finetuned_fill(): void
    {
        $client = $this->createMockFluxClient([
            $this->createSuccessfulImageResponse(),
        ]);

        $service = new FinetuneService($client, config('bfl'));

        $job = $service->generateWithFinetunedFill(
            'ft-123',
            'base64_encoded_image',
            ['mask' => 'base64_encoded_mask', 'prompt' => 'Fill with MYSTYLE']
        );

        $this->assertInstanceOf(BFLJob::class, $job);
        $this->assertEquals('task-123', $job->bfl_task_id);
        $this->assertEquals('flux-1-fill-finetuned', $job->model_type);
    }

    /** @test */
    public function it_throws_exception_on_vendor_error(): void
    {
        $client = $this->createMockFluxClient([
            $this->createFailedHttpResponse(400, 'Bad Request'),
        ]);

        $service = new FinetuneService($client, config('bfl'));

        $this->expectException(FluxApiException::class);

        $service->getDetails('ft-123');
    }

    /** @test */
    public function it_handles_authentication_exception(): void
    {
        $client = $this->createMockFluxClient([
            $this->createAuthErrorResponse(),
        ]);

        $service = new FinetuneService($client, config('bfl'));

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Invalid API key');

        $service->listMyFinetunes();
    }

    /** @test */
    public function it_can_get_finetune_mode_options(): void
    {
        $client = $this->createMockFluxClient();
        $service = new FinetuneService($client, config('bfl'));

        $options = $service->getFinetuneModesOptions();

        $this->assertIsArray($options);
        $this->assertContains('general', $options);
        $this->assertContains('character', $options);
        $this->assertContains('style', $options);
        $this->assertContains('product', $options);
        $this->assertCount(4, $options);
    }

    /** @test */
    public function it_can_create_finetune_mode_enum(): void
    {
        $client = $this->createMockFluxClient();
        $service = new FinetuneService($client, config('bfl'));

        $mode = $service->createFinetuneMode('style');

        $this->assertInstanceOf(FinetuneMode::class, $mode);
        $this->assertEquals('style', $mode->value);
    }

    /** @test */
    public function it_can_get_client_and_config(): void
    {
        $client = $this->createMockFluxClient();
        $service = new FinetuneService($client, config('bfl'));

        $this->assertSame($client, $service->getClient());
        $this->assertEquals(config('bfl'), $service->getConfig());
    }

    /** @test */
    public function it_only_passes_snake_case_parameters_to_vendor(): void
    {
        $client = $this->createMockFluxClient([
            $this->createSuccessfulImageResponse(),
        ]);

        $service = new FinetuneService($client, config('bfl'));

        // Try to pass both correct and incorrect parameter names
        $job = $service->generateWithFinetunedPro(
            'ft-123',
            'Test prompt',
            [
                'width' => 1024,              // Correct
                'height' => 768,               // Correct
                'safety_tolerance' => 2,       // Correct snake_case
                'safetyTolerance' => 5,        // Incorrect camelCase (should be ignored)
                'output_format' => 'jpeg',     // Correct snake_case
                'outputFormat' => 'png',       // Incorrect camelCase (should be ignored)
            ]
        );

        // The service should only pass the correctly named parameters
        $params = $job->parameters;

        // These should be included
        $this->assertArrayHasKey('finetune_id', $params);
        $this->assertArrayHasKey('prompt', $params);
        $this->assertArrayHasKey('width', $params);
        $this->assertArrayHasKey('height', $params);
        $this->assertArrayHasKey('safety_tolerance', $params);
        $this->assertArrayHasKey('output_format', $params);

        // These should NOT be included (camelCase)
        $this->assertArrayNotHasKey('safetyTolerance', $params);
        $this->assertArrayNotHasKey('outputFormat', $params);
    }

    /** @test */
    public function it_correctly_maps_webhook_parameters(): void
    {
        $client = $this->createMockFluxClient([
            $this->createFinetuneCreateResponse(),
        ]);

        $service = new FinetuneService($client, config('bfl'));

        $result = $service->create([
            'file_data' => 'base64_data',
            'finetune_comment' => 'Test',
            'mode' => 'style',
            'trigger_word' => 'TEST',
            'iterations' => 100,
            'webhook_url' => 'https://example.com/webhook',     // Correct snake_case
            'webhook_secret' => 'secret123',                    // Correct snake_case
        ]);

        $this->assertIsArray($result);
        $this->assertEquals('ft-123', $result['id']);
    }
}
