<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Lanos\LaravelBFL\BFLServiceProvider;
use Lanos\PHPBFL\FluxClient;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->artisan('migrate')->run();
    }

    protected function getPackageProviders($app): array
    {
        return [
            BFLServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        // Setup default database to use sqlite :memory:
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        // Setup BFL config
        $app['config']->set('bfl.api_key', 'test-api-key');
        $app['config']->set('bfl.storage.store_files', true);
        $app['config']->set('bfl.storage.disk', 'local');
        $app['config']->set('bfl.jobs.cleanup_after_days', 30);
    }

    /**
     * Create a mock FluxClient with predefined responses
     */
    protected function createMockFluxClient(array $responses = []): FluxClient
    {
        $mock = new MockHandler($responses);
        $handlerStack = HandlerStack::create($mock);
        
        // Create a Guzzle client with the mock handler
        $httpClient = new Client(['handler' => $handlerStack]);
        
        // Use reflection to inject the mock HTTP client into FluxClient
        $fluxClient = new FluxClient('test-api-key');
        $reflection = new \ReflectionClass($fluxClient);
        $property = $reflection->getProperty('httpClient');
        $property->setAccessible(true);
        $property->setValue($fluxClient, $httpClient);
        
        return $fluxClient;
    }

    /**
     * Create a successful image generation response
     */
    protected function createSuccessfulImageResponse(string $taskId = 'task-123'): Response
    {
        return new Response(200, [], json_encode([
            'id' => $taskId,
            'status' => 'pending',
        ]));
    }

    /**
     * Create a successful get result response  
     */
    protected function createSuccessfulResultResponse(string $taskId = 'task-123', string $status = 'completed'): Response
    {
        $body = [
            'id' => $taskId,
            'status' => $status,
        ];
        
        if ($status === 'completed') {
            $body['result'] = ['sample' => 'https://example.com/image.jpg'];
        } elseif ($status === 'pending') {
            $body['progress'] = 50.0;
        }
        
        return new Response(200, [], json_encode($body));
    }

    /**
     * Create a failed response
     */
    protected function createFailedResponse(string $message = 'Request failed'): Response
    {
        return new Response(500, [], json_encode([
            'error' => $message,
        ]));
    }
}
