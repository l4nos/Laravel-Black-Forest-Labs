<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL\Services;

use Exception;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Lanos\LaravelBFL\Enums\OutputFormat;
use Lanos\LaravelBFL\Enums\ResultStatus;
use Lanos\LaravelBFL\Jobs\ProcessBFLJob;
use Lanos\LaravelBFL\Models\BFLJob;
use Lanos\PHPBFL\Builders\ImageRequestBuilder;
use Lanos\PHPBFL\DTOs\Responses\GetResultResponse;
use Lanos\PHPBFL\DTOs\Responses\ImageGenerationResponse;
use Lanos\PHPBFL\Exceptions\AuthenticationException;
use Lanos\PHPBFL\Exceptions\FluxApiException;
use Lanos\PHPBFL\FluxClient;

class BFLService
{
    public function __construct(
        private FluxClient $client,
        private array $config
    ) {
    }

    /**
     * Create a new BFL job in manual mode.
     * User must manually check status and complete the job.
     */
    public function createManualJob(
        string $modelType,
        string $prompt,
        array $parameters = [],
        array $metadata = [],
        ?object $user = null
    ): BFLJob {
        try {
            // Generate the image request
            $response = $this->generateImage($modelType, $prompt, $parameters);

            // Create job record
            $job = BFLJob::create([
                'bfl_task_id' => $response->id,
                'status' => BFLJob::STATUS_PENDING,
                'model_type' => $modelType,
                'prompt' => $prompt,
                'parameters' => $parameters,
                'processing_mode' => BFLJob::MODE_MANUAL,
                'metadata' => $metadata,
                'user_id' => $user !== null && method_exists($user, 'getKey') ? $user->getKey() : null,
                'user_type' => $user !== null ? get_class($user) : null,
            ]);

            return $job;
        } catch (AuthenticationException|FluxApiException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new Exception("Failed to create manual BFL job: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Create a new BFL job in synchronous mode.
     * Waits for completion using polling.
     */
    public function createSyncJob(
        string $modelType,
        string $prompt,
        array $parameters = [],
        array $metadata = [],
        ?object $user = null
    ): BFLJob {
        try {
            // Generate the image request
            $response = $this->generateImage($modelType, $prompt, $parameters);

            // Create job record
            $job = BFLJob::create([
                'bfl_task_id' => $response->id,
                'status' => BFLJob::STATUS_PROCESSING,
                'model_type' => $modelType,
                'prompt' => $prompt,
                'parameters' => $parameters,
                'processing_mode' => BFLJob::MODE_SYNC,
                'metadata' => $metadata,
                'user_id' => $user !== null && method_exists($user, 'getKey') ? $user->getKey() : null,
                'user_type' => $user !== null ? get_class($user) : null,
                'started_at' => now(),
            ]);

            try {
                // Wait for completion using SDK's polling
                $result = $this->client->utility()->waitForCompletion($response->id);

                // Complete the job
                $this->completeJob($job, $result);
            } catch (AuthenticationException|FluxApiException $e) {
                $job->markAsFailed("BFL API error: {$e->getMessage()}");
                throw $e;
            } catch (Exception $e) {
                $job->markAsFailed("Sync processing failed: {$e->getMessage()}");
                throw $e;
            }

            return $job->fresh();
        } catch (AuthenticationException|FluxApiException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new Exception("Failed to create sync BFL job: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Create a new BFL job in queue mode.
     * Creates a Laravel queue job to handle processing.
     */
    public function createQueueJob(
        string $modelType,
        string $prompt,
        array $parameters = [],
        array $metadata = [],
        ?object $user = null,
        ?string $queueConnection = null,
        ?string $queueName = null
    ): BFLJob {
        try {
            // Generate the image request
            $response = $this->generateImage($modelType, $prompt, $parameters);

            // Create job record
            $job = BFLJob::create([
                'bfl_task_id' => $response->id,
                'status' => BFLJob::STATUS_PENDING,
                'model_type' => $modelType,
                'prompt' => $prompt,
                'parameters' => $parameters,
                'processing_mode' => BFLJob::MODE_QUEUE,
                'metadata' => $metadata,
                'user_id' => $user !== null && method_exists($user, 'getKey') ? $user->getKey() : null,
                'user_type' => $user !== null ? get_class($user) : null,
            ]);

            // Dispatch queue job
            $queueJob = new ProcessBFLJob($job);

            $queueConnection = $queueConnection ?? $this->config['jobs']['queue_connection'];
            $queueName = $queueName ?? $this->config['jobs']['queue_name'];

            $dispatchedJob = Queue::connection($queueConnection)
                ->pushOn($queueName, $queueJob);

            // Store queue job ID if available
            if (is_object($dispatchedJob) && method_exists($dispatchedJob, 'getId')) {
                /* @var object{getId(): string} $dispatchedJob */
                $job->update(['queue_job_id' => $dispatchedJob->getId()]);
            }

            return $job;
        } catch (AuthenticationException|FluxApiException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new Exception("Failed to create queue BFL job: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Check the status of a BFL job and update it if completed.
     */
    public function checkJobStatus(BFLJob $job): BFLJob
    {
        if ($job->isFinished()) {
            return $job;
        }

        try {
            $result = $this->client->utility()->getResult($job->bfl_task_id);

            // Convert vendor status to our ResultStatus enum
            $vendorStatus = ResultStatus::fromVendor($result->status);

            if ($vendorStatus->isInProgress()) {
                $progress = $result->getProgressPercentage();
                if ($progress !== null) {
                    $job->updateProgress($progress);

                    if (!$job->isProcessing()) {
                        $job->markAsProcessing();
                    }
                }
            } elseif ($vendorStatus->isSuccessful()) {
                $this->completeJob($job, $result);
            } elseif ($vendorStatus->isFailed()) {
                $job->markAsFailed("BFL API reported failure: {$vendorStatus->value}");
            }
        } catch (AuthenticationException|FluxApiException $e) {
            $job->markAsFailed("BFL API error: {$e->getMessage()}");
        } catch (Exception $e) {
            $job->markAsFailed("Error checking job status: {$e->getMessage()}");
        }

        return $job->fresh() ?? $job;
    }

    /**
     * Complete a BFL job by downloading files and updating the database.
     */
    public function completeJob(BFLJob $job, GetResultResponse $result): BFLJob
    {
        try {
            // Update job with result
            $resultArray = $result->getResultAsArray();
            $job->update(['result' => $resultArray]);

            // Download and store files if enabled
            $filePaths = null;
            if ($this->config['storage']['store_files']) {
                $resultUrls = $this->extractResultUrls($result);
                $filePaths = $this->downloadAndStoreFiles($job, $resultUrls);
            }

            // Mark as completed
            $job->markAsCompleted($resultArray, $filePaths);
        } catch (Exception $e) {
            $job->markAsFailed("Error completing job: {$e->getMessage()}");
            throw $e;
        }

        return $job;
    }

    /**
     * Extract result URLs from GetResultResponse.
     * Fixed to use actual vendor methods instead of non-existent getResultUrls().
     */
    private function extractResultUrls(GetResultResponse $result): array
    {
        // Use actual vendor methods that exist
        $resultArray = $result->getResultAsArray();
        if ($resultArray !== null && is_array($resultArray)) {
            // Handle array results - extract URLs if they exist
            return array_filter($resultArray, 'is_string');
        }

        // Try string result
        $resultString = $result->getResultAsString();
        if ($resultString !== null) {
            return [$resultString];
        }

        return [];
    }

    /**
     * Download and store result files.
     */
    private function downloadAndStoreFiles(BFLJob $job, array $urls): array
    {
        if (empty($urls)) {
            return [];
        }

        $disk = Storage::disk($this->config['storage']['disk']);
        $pathPrefix = $this->config['storage']['path_prefix'];
        $filePaths = [];

        foreach ($urls as $index => $url) {
            try {
                // Download the file content
                $content = file_get_contents($url);

                if ($content === false) {
                    throw new Exception("Failed to download file from URL: {$url}");
                }

                // Determine file extension from URL or default to jpg
                $extension = $this->getFileExtensionFromUrl($url) ?? 'jpg';

                // Generate file path
                $fileName = 'image' . ($index + 1) . ".{$extension}";
                $filePath = "{$pathPrefix}/{$job->bfl_task_id}/{$fileName}";

                // Store the file
                if (!$disk->put($filePath, $content)) {
                    throw new Exception("Failed to store file: {$filePath}");
                }

                // Set public visibility if configured
                if ($this->config['storage']['public']) {
                    $disk->setVisibility($filePath, 'public');
                }

                $filePaths[] = $filePath;
            } catch (Exception $e) {
                // Log error but continue with other files
                if (isset($this->config['logging']['channel'])) {
                    logger()->channel($this->config['logging']['channel'])
                        ->error('Failed to download BFL result file', [
                            'job_id' => $job->id,
                            'bfl_task_id' => $job->bfl_task_id,
                            'url' => $url,
                            'error' => $e->getMessage(),
                        ]);
                }
            }
        }

        return $filePaths;
    }

    /**
     * Get file extension from URL.
     */
    private function getFileExtensionFromUrl(string $url): ?string
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (!$path) {
            return null;
        }

        return pathinfo($path, PATHINFO_EXTENSION) ?: null;
    }

    /**
     * Generate image using appropriate model.
     */
    private function generateImage(string $modelType, string $prompt, array $parameters): ImageGenerationResponse
    {
        // Validate model-specific requirements
        $this->validateModelRequirements($modelType, $prompt, $parameters);

        return match ($modelType) {
            BFLJob::MODEL_FLUX_1_PRO => $this->generateFlux1Pro($prompt, $parameters),
            BFLJob::MODEL_FLUX_1_DEV => $this->generateFlux1Dev($prompt, $parameters),
            BFLJob::MODEL_FLUX_11_PRO => $this->generateFlux11Pro($prompt, $parameters),
            BFLJob::MODEL_FLUX_11_PRO_ULTRA => $this->generateFlux11ProUltra($prompt, $parameters),
            BFLJob::MODEL_FLUX_1_FILL => $this->generateFlux1Fill($prompt, $parameters),
            BFLJob::MODEL_FLUX_1_EXPAND => $this->generateFlux1Expand($prompt, $parameters),
            BFLJob::MODEL_FLUX_1_CANNY => $this->generateFlux1Canny($prompt, $parameters),
            BFLJob::MODEL_FLUX_1_DEPTH => $this->generateFlux1Depth($prompt, $parameters),
            BFLJob::MODEL_FLUX_KONTEXT_PRO => $this->generateFluxKontextPro($prompt, $parameters),
            BFLJob::MODEL_FLUX_KONTEXT_MAX => $this->generateFluxKontextMax($prompt, $parameters),
            default => throw new Exception("Unsupported model type: {$modelType}"),
        };
    }

    /**
     * Validate model-specific requirements based on vendor package constraints.
     */
    private function validateModelRequirements(string $modelType, string $prompt, array $parameters): void
    {
        switch ($modelType) {
            case BFLJob::MODEL_FLUX_1_FILL:
            case BFLJob::MODEL_FLUX_1_EXPAND:
                if (!isset($parameters['image'])) {
                    throw new Exception("Parameter 'image' is required for model {$modelType}");
                }
                break;

            case BFLJob::MODEL_FLUX_1_CANNY:
            case BFLJob::MODEL_FLUX_1_DEPTH:
                if (empty($prompt)) {
                    throw new Exception("Prompt is required for model {$modelType}");
                }
                break;
        }
    }

    /**
     * Generate FLUX 1 Pro image.
     * ONLY this method uses DTO request object via builder.
     */
    private function generateFlux1Pro(string $prompt, array $parameters): ImageGenerationResponse
    {
        $builder = ImageRequestBuilder::create()
            ->withPrompt($prompt);

        // Apply parameters using correct vendor names
        $this->applyBuilderParameters($builder, $parameters);

        // ONLY flux1Pro uses buildFlux1Pro() method
        $request = $builder->buildFlux1Pro();

        return $this->client->imageGeneration()->flux1Pro($request);
    }

    /**
     * Generate FLUX 1 Dev image.
     * Uses raw array parameters with snake_case names.
     */
    private function generateFlux1Dev(string $prompt, array $parameters): ImageGenerationResponse
    {
        $params = $this->prepareArrayParameters($prompt, $parameters);
        return $this->client->imageGeneration()->flux1Dev($params);
    }

    /**
     * Generate FLUX 1.1 Pro image.
     * Uses raw array parameters with snake_case names.
     */
    private function generateFlux11Pro(string $prompt, array $parameters): ImageGenerationResponse
    {
        $params = $this->prepareArrayParameters($prompt, $parameters);
        return $this->client->imageGeneration()->flux11Pro($params);
    }

    /**
     * Generate FLUX 1.1 Pro Ultra image.
     * Uses raw array parameters with snake_case names.
     */
    private function generateFlux11ProUltra(string $prompt, array $parameters): ImageGenerationResponse
    {
        $params = $this->prepareArrayParameters($prompt, $parameters);
        return $this->client->imageGeneration()->flux11ProUltra($params);
    }

    /**
     * Generate FLUX 1 Fill image.
     * Uses raw array parameters with snake_case names.
     */
    private function generateFlux1Fill(string $prompt, array $parameters): ImageGenerationResponse
    {
        $params = $this->prepareArrayParameters($prompt, $parameters);
        return $this->client->imageGeneration()->flux1Fill($params);
    }

    /**
     * Generate FLUX 1 Expand image.
     * Uses raw array parameters with snake_case names.
     */
    private function generateFlux1Expand(string $prompt, array $parameters): ImageGenerationResponse
    {
        $params = $this->prepareArrayParameters($prompt, $parameters);
        return $this->client->imageGeneration()->flux1Expand($params);
    }

    /**
     * Generate FLUX 1 Canny image.
     * Uses raw array parameters with snake_case names.
     */
    private function generateFlux1Canny(string $prompt, array $parameters): ImageGenerationResponse
    {
        $params = $this->prepareArrayParameters($prompt, $parameters);
        return $this->client->imageGeneration()->flux1Canny($params);
    }

    /**
     * Generate FLUX 1 Depth image.
     * Uses raw array parameters with snake_case names.
     */
    private function generateFlux1Depth(string $prompt, array $parameters): ImageGenerationResponse
    {
        $params = $this->prepareArrayParameters($prompt, $parameters);
        return $this->client->imageGeneration()->flux1Depth($params);
    }

    /**
     * Generate FLUX Kontext Pro image.
     * Uses raw array parameters with snake_case names.
     */
    private function generateFluxKontextPro(string $prompt, array $parameters): ImageGenerationResponse
    {
        $params = $this->prepareArrayParameters($prompt, $parameters);
        return $this->client->imageGeneration()->fluxKontextPro($params);
    }

    /**
     * Generate FLUX Kontext Max image.
     * Uses raw array parameters with snake_case names.
     */
    private function generateFluxKontextMax(string $prompt, array $parameters): ImageGenerationResponse
    {
        $params = $this->prepareArrayParameters($prompt, $parameters);
        return $this->client->imageGeneration()->fluxKontextMax($params);
    }

    /**
     * Prepare array parameters with correct snake_case naming for all non-flux1Pro models.
     */
    private function prepareArrayParameters(string $prompt, array $parameters): array
    {
        $params = ['prompt' => $prompt];

        // Only accept properly snake_cased parameters as per vendor API
        $allowedParameters = [
            'width',
            'height',
            'steps',
            'guidance',
            'seed',
            'safety_tolerance',
            'image_prompt',
            'prompt_upsampling',
            'output_format',
            'webhook_url',
            'webhook_secret',
            'image', // For fill/expand models
            'mask', // For fill model
            'interval', // For animated generation
            'aspect_ratio', // For dimension control
            'raw', // For FLUX 1.1 Pro Ultra
            'control_image', // For control models
            'canny_low_threshold', // For canny model
            'canny_high_threshold', // For canny model
            'top', // For expand model
            'bottom', // For expand model
            'left', // For expand model
            'right', // For expand model
            'finetune_id', // For finetune models
            'finetune_strength', // For finetune models
        ];

        foreach ($allowedParameters as $param) {
            if (isset($parameters[$param])) {
                $params[$param] = $parameters[$param];
            }
        }

        // Handle output format enum conversion
        if (isset($params['output_format']) && is_string($params['output_format'])) {
            $outputFormat = OutputFormat::from($params['output_format']);
            $params['output_format'] = $outputFormat->toVendor()->value;
        }

        return $params;
    }

    /**
     * Apply parameters to ImageRequestBuilder for flux1Pro ONLY.
     * Uses correct vendor method names and default values.
     */
    private function applyBuilderParameters(ImageRequestBuilder $builder, array $parameters): void
    {
        if (isset($parameters['width'], $parameters['height'])) {
            $builder->withDimensions($parameters['width'], $parameters['height']);
        } elseif (isset($parameters['aspect_ratio'])) {
            $baseSize = $parameters['base_size'] ?? 1024;
            $builder->withAspectRatio($parameters['aspect_ratio'], $baseSize);
        }

        if (isset($parameters['steps'])) {
            $builder->withSteps($parameters['steps']);
        }

        if (isset($parameters['guidance'])) {
            $builder->withGuidance($parameters['guidance']);
        }

        if (isset($parameters['seed'])) {
            $builder->withSeed($parameters['seed']);
        } elseif (isset($parameters['random_seed']) && $parameters['random_seed']) {
            $builder->withRandomSeed();
        }

        if (isset($parameters['safety_tolerance'])) {
            $builder->withSafetyTolerance($parameters['safety_tolerance']);
        }

        // Handle output format with enum conversion
        if (isset($parameters['output_format'])) {
            if (is_string($parameters['output_format'])) {
                $outputFormat = OutputFormat::from($parameters['output_format']);
                $builder->withOutputFormat($outputFormat->toVendor());
            }
        }

        // Support convenience methods
        if (isset($parameters['format'])) {
            if ($parameters['format'] === 'png') {
                $builder->asPng();
            } else {
                $builder->asJpeg();
            }
        }

        if (isset($parameters['image_prompt'])) {
            $builder->withImagePrompt($parameters['image_prompt']);
        }

        if (isset($parameters['prompt_upsampling'])) {
            $builder->withPromptUpsampling($parameters['prompt_upsampling']);
        }

        // Support interval parameter for animated generation
        if (isset($parameters['interval'])) {
            $builder->withInterval($parameters['interval']);
        }

        if (isset($parameters['webhook_url'])) {
            $builder->withWebhook($parameters['webhook_url'], $parameters['webhook_secret'] ?? null);
        }
    }

    /**
     * Get the storage disk for BFL files.
     */
    public function getStorageDisk(): Filesystem
    {
        return Storage::disk($this->config['storage']['disk']);
    }

    /**
     * Get file URL for a stored file path.
     */
    public function getFileUrl(string $filePath): string
    {
        $disk = $this->getStorageDisk();

        if (method_exists($disk, 'url')) {
            return $disk->url($filePath);
        }

        return $filePath;
    }

    /**
     * Clean up old completed jobs.
     */
    public function cleanupOldJobs(): int
    {
        $days = $this->config['jobs']['cleanup_after_days'];

        if (!$days) {
            return 0;
        }

        return BFLJob::forCleanup($days)->delete();
    }

    /**
     * Get BFL jobs for a user.
     */
    public function getUserJobs(object $user, array $filters = []): \Illuminate\Database\Eloquent\Collection
    {
        if (!method_exists($user, 'getKey')) {
            return new \Illuminate\Database\Eloquent\Collection([]);
        }

        $query = BFLJob::where([
            'user_id' => $user->getKey(),
            'user_type' => get_class($user),
        ]);

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['model_type'])) {
            $query->where('model_type', $filters['model_type']);
        }

        if (isset($filters['processing_mode'])) {
            $query->where('processing_mode', $filters['processing_mode']);
        }

        return $query->latest()->get();
    }

    /**
     * Get the underlying FluxClient instance.
     */
    public function getClient(): FluxClient
    {
        return $this->client;
    }

    /**
     * Get the configuration array.
     */
    public function getConfig(): array
    {
        return $this->config;
    }
}
