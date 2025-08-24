<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Application;
use Lanos\LaravelBFL\BFLServiceProvider;
use Lanos\PHPBFL\FluxClient;
use Orchestra\Testbench\TestCase as BaseTestCase;
use ReflectionClass;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->artisan('migrate');
    }

    /**
     * @param Application $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            BFLServiceProvider::class,
        ];
    }

    /**
     * @param Application $app
     * @return void
     */
    protected function getEnvironmentSetUp($app): void
    {
        // Setup default database to use sqlite :memory:
        /** @var \Illuminate\Config\Repository $config */
        $config = $app['config'];

        $config->set('database.default', 'testing');
        $config->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        // Setup BFL config
        $config->set('bfl.api_key', 'test-api-key');
        $config->set('bfl.storage.store_files', true);
        $config->set('bfl.storage.disk', 'local');
        $config->set('bfl.jobs.cleanup_after_days', 30);

        // Set test-friendly polling configuration
        $config->set('bfl.jobs.polling.max_attempts', 10);
        $config->set('bfl.jobs.polling.delay_seconds', 0); // No delay in tests
    }

    /**
     * Create a mock FluxClient with predefined responses
     * @param array<Response> $responses
     */
    protected function createMockFluxClient(array $responses = []): FluxClient
    {
        $mock = new MockHandler($responses);
        $handlerStack = HandlerStack::create($mock);

        // Create a Guzzle client with the mock handler
        $httpClient = new Client(['handler' => $handlerStack]);

        // Use reflection to inject the mock HTTP client into FluxClient
        $fluxClient = new FluxClient('test-api-key');
        $reflection = new ReflectionClass($fluxClient);
        $property = $reflection->getProperty('httpClient');
        $property->setAccessible(true);
        $property->setValue($fluxClient, $httpClient);

        return $fluxClient;
    }

    /**
     * Create a successful image generation response matching vendor format
     */
    protected function createSuccessfulImageResponse(string $taskId = 'task-123'): Response
    {
        // Match vendor's ImageGenerationResponse structure
        $body = json_encode([
            'id' => $taskId,
        ]);

        return new Response(200, [], $body === false ? '{}' : $body);
    }

    /**
     * Create a successful get result response matching vendor's GetResultResponse format
     * @param array<string, mixed>|null $result
     */
    protected function createSuccessfulResultResponse(
        string $taskId = 'task-123',
        string $status = 'Ready',
        ?array $result = null
    ): Response {
        // Match vendor's GetResultResponse structure
        // Status values must match vendor's ResultStatus enum exactly
        $bodyArray = [
            'id' => $taskId,
            'status' => $status, // Use vendor's exact status strings
        ];

        if ($status === 'Ready' && $result !== null) {
            $bodyArray['result'] = $result;
        } elseif ($status === 'Ready' && $result === null) {
            // Default result for completed status
            $bodyArray['result'] = ['sample' => 'https://example.com/image.jpg'];
        } elseif ($status === 'Pending') {
            // Add progress for pending status
            $bodyArray['progress'] = 50.0;
        } elseif ($status === 'Error') {
            // Add error message for error status
            $bodyArray['error'] = 'Processing failed';
        } elseif ($status === 'Content Moderated') {
            // Content moderation failure
            $bodyArray['error'] = 'Content was moderated';
        } elseif ($status === 'Task not found') {
            // Task not found error
            $bodyArray['error'] = 'Task not found';
        }

        $body = json_encode($bodyArray);
        return new Response(200, [], $body === false ? '{}' : $body);
    }

    /**
     * Create a failed HTTP response
     */
    protected function createFailedHttpResponse(
        int $statusCode = 500,
        string $message = 'Internal Server Error'
    ): Response {
        $body = json_encode([
            'message' => $message,
            'error' => $message,
        ]);
        return new Response($statusCode, [], $body === false ? '{}' : $body);
    }

    /**
     * Create an authentication error response
     */
    protected function createAuthErrorResponse(): Response
    {
        $body = json_encode([
            'message' => 'Invalid API key',
        ]);
        return new Response(401, [], $body === false ? '{}' : $body);
    }

    /**
     * Create a rate limit error response
     */
    protected function createRateLimitResponse(): Response
    {
        $body = json_encode([
            'message' => 'Rate limit exceeded',
        ]);
        return new Response(429, [], $body === false ? '{}' : $body);
    }

    /**
     * Create a successful finetune creation response
     */
    protected function createFinetuneCreateResponse(string $finetuneId = 'ft-123'): Response
    {
        $body = json_encode([
            'id' => $finetuneId,
            'status' => 'training',
        ]);
        return new Response(200, [], $body === false ? '{}' : $body);
    }

    /**
     * Create a successful finetune details response
     */
    protected function createFinetuneDetailsResponse(string $finetuneId = 'ft-123'): Response
    {
        $body = json_encode([
            'id' => $finetuneId,
            'status' => 'completed',
            'trigger_word' => 'MYSTYLE',
            'mode' => 'style',
            'iterations' => 500,
        ]);
        return new Response(200, [], $body === false ? '{}' : $body);
    }

    /**
     * Create a successful list finetunes response
     */
    protected function createListFinetunesResponse(): Response
    {
        $body = json_encode([
            'finetunes' => [
                [
                    'id' => 'ft-123',
                    'status' => 'completed',
                    'trigger_word' => 'MYSTYLE',
                ],
                [
                    'id' => 'ft-456',
                    'status' => 'training',
                    'trigger_word' => 'CUSTOM',
                ],
            ],
        ]);
        return new Response(200, [], $body === false ? '{}' : $body);
    }

    /**
     * Create a successful delete finetune response
     */
    protected function createDeleteFinetuneResponse(): Response
    {
        $body = json_encode([
            'success' => true,
            'message' => 'Finetune deleted successfully',
        ]);
        return new Response(200, [], $body === false ? '{}' : $body);
    }
}
