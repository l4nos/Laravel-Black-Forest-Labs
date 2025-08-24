<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL\Services;

use Exception;
use Lanos\LaravelBFL\Enums\FinetuneMode;
use Lanos\LaravelBFL\Models\BFLJob;
use Lanos\PHPBFL\DTOs\Responses\ImageGenerationResponse;
use Lanos\PHPBFL\Exceptions\AuthenticationException;
use Lanos\PHPBFL\Exceptions\FluxApiException;
use Lanos\PHPBFL\FluxClient;
use ZipArchive;

class FinetuneService
{
    public function __construct(
        private FluxClient $client,
        private array $config
    ) {
    }

    /**
     * Get details about a specific fine-tune.
     */
    public function getDetails(string $finetuneId): array
    {
        try {
            return $this->client->finetune()->getDetails($finetuneId);
        } catch (AuthenticationException|FluxApiException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new Exception("Failed to get finetune details: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * List all fine-tunes belonging to the authenticated user.
     */
    public function listMyFinetunes(): array
    {
        try {
            return $this->client->finetune()->listMyFinetunes();
        } catch (AuthenticationException|FluxApiException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new Exception("Failed to list finetunes: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Delete a previously created fine-tune.
     */
    public function delete(string $finetuneId): array
    {
        try {
            return $this->client->finetune()->delete($finetuneId);
        } catch (AuthenticationException|FluxApiException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new Exception("Failed to delete finetune: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Create a new fine-tuned model from a set of training images.
     *
     * @param array $params Parameters including:
     *   - string $file_data: Base64 encoded ZIP file containing training images (required)
     *   - string $finetune_comment: Comment/description for the fine-tune (required)
     *   - FinetuneMode|string $mode: Fine-tune mode (general, character, style, product) (required)
     *   - string $trigger_word: Trigger word for the fine-tune (required)
     *   - int $iterations: Number of training iterations (required)
     *   - string $webhook_url: Webhook URL for status updates (optional)
     *   - string $webhook_secret: Webhook secret for verification (optional)
     *
     * Convenience feature:
     *   - array $files: Array of file paths to be zipped and base64 encoded (converts to file_data)
     */
    public function create(array $params): array
    {
        try {
            // Handle files array convenience feature - zip and encode them
            if (isset($params['files']) && is_array($params['files']) && !isset($params['file_data'])) {
                $params['file_data'] = $this->createZipFromFiles($params['files']);
                unset($params['files']);
            }

            // Validate required parameters as per vendor package
            $requiredFields = ['file_data', 'finetune_comment', 'mode', 'trigger_word', 'iterations'];
            foreach ($requiredFields as $field) {
                if (!isset($params[$field])) {
                    throw new Exception("Required field '{$field}' is missing for finetune creation");
                }
            }

            // Convert FinetuneMode enum to string if needed
            if (isset($params['mode'])) {
                if ($params['mode'] instanceof FinetuneMode) {
                    $params['mode'] = $params['mode']->value;
                } elseif (is_string($params['mode']) && !in_array($params['mode'], FinetuneMode::options())) {
                    throw new Exception('Invalid finetune mode. Must be one of: ' . implode(', ', FinetuneMode::options()));
                }
            }

            // Ensure parameter names match vendor expectations (snake_case)
            $vendorParams = $this->prepareFinetuneParameters($params);

            return $this->client->finetune()->create($vendorParams);
        } catch (AuthenticationException|FluxApiException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new Exception("Failed to create finetune: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Create a base64 encoded ZIP from an array of file paths.
     *
     * @param array $files Array of file paths
     * @return string Base64 encoded ZIP content
     */
    private function createZipFromFiles(array $files): string
    {
        // Validate all files exist BEFORE creating ZIP archive
        foreach ($files as $file) {
            if (!file_exists($file)) {
                throw new Exception("File not found: {$file}");
            }
        }

        $zip = new ZipArchive();
        $tempFile = tempnam(sys_get_temp_dir(), 'finetune_');

        if ($zip->open($tempFile, ZipArchive::CREATE) !== true) {
            throw new Exception('Failed to create ZIP archive for finetune files');
        }

        // All files are validated, so we can safely add them
        foreach ($files as $file) {
            $zip->addFile($file, basename($file));
        }

        $zip->close();

        $content = file_get_contents($tempFile);
        unlink($tempFile);

        if ($content === false) {
            throw new Exception('Failed to read ZIP archive content');
        }

        return base64_encode($content);
    }

    /**
     * Generate an image with a fine-tuned FLUX Pro model.
     */
    public function generateWithFinetunedPro(
        string $finetuneId,
        string $prompt,
        array $parameters = [],
        array $metadata = [],
        ?object $user = null
    ): BFLJob {
        try {
            $params = $this->prepareGenerationParameters($finetuneId, $prompt, $parameters);
            $response = $this->client->finetune()->generateWithFinetunedPro($params);

            return $this->createFinetuneJob($response, 'flux-pro-finetuned', $prompt, $params, $metadata, $user);
        } catch (AuthenticationException|FluxApiException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new Exception("Failed to generate with finetuned Pro model: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Generate an image with a fine-tuned FLUX 1.1 Pro Ultra model.
     */
    public function generateWithFinetunedUltra(
        string $finetuneId,
        string $prompt,
        array $parameters = [],
        array $metadata = [],
        ?object $user = null
    ): BFLJob {
        try {
            $params = $this->prepareGenerationParameters($finetuneId, $prompt, $parameters);
            $response = $this->client->finetune()->generateWithFinetunedUltra($params);

            return $this->createFinetuneJob($response, 'flux-1.1-pro-ultra-finetuned', $prompt, $params, $metadata, $user);
        } catch (AuthenticationException|FluxApiException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new Exception("Failed to generate with finetuned Ultra model: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Generate an image with fine-tuned FLUX1 Depth Pro using a control image.
     */
    public function generateWithFinetunedDepth(
        string $finetuneId,
        string $prompt,
        string $controlImage,
        array $parameters = [],
        array $metadata = [],
        ?object $user = null
    ): BFLJob {
        try {
            $params = $this->prepareGenerationParameters($finetuneId, $prompt, array_merge($parameters, [
                'control_image' => $controlImage,
            ]));

            $response = $this->client->finetune()->generateWithFinetunedDepth($params);

            return $this->createFinetuneJob($response, 'flux-1-depth-finetuned', $prompt, $params, $metadata, $user);
        } catch (AuthenticationException|FluxApiException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new Exception("Failed to generate with finetuned Depth model: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Generate an image with fine-tuned FLUX1 Canny Pro using a control image.
     */
    public function generateWithFinetunedCanny(
        string $finetuneId,
        string $prompt,
        string $controlImage,
        array $parameters = [],
        array $metadata = [],
        ?object $user = null
    ): BFLJob {
        try {
            $params = $this->prepareGenerationParameters($finetuneId, $prompt, array_merge($parameters, [
                'control_image' => $controlImage,
            ]));

            $response = $this->client->finetune()->generateWithFinetunedCanny($params);

            return $this->createFinetuneJob($response, 'flux-1-canny-finetuned', $prompt, $params, $metadata, $user);
        } catch (AuthenticationException|FluxApiException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new Exception("Failed to generate with finetuned Canny model: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Generate an image with fine-tuned FLUX1 Fill Pro using an input image and mask.
     */
    public function generateWithFinetunedFill(
        string $finetuneId,
        string $image,
        array $parameters = [],
        array $metadata = [],
        ?object $user = null
    ): BFLJob {
        try {
            $params = $this->prepareGenerationParameters($finetuneId, $parameters['prompt'] ?? '', array_merge($parameters, [
                'image' => $image,
            ]));

            $response = $this->client->finetune()->generateWithFinetunedFill($params);

            return $this->createFinetuneJob($response, 'flux-1-fill-finetuned', $parameters['prompt'] ?? '', $params, $metadata, $user);
        } catch (AuthenticationException|FluxApiException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new Exception("Failed to generate with finetuned Fill model: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Prepare finetune creation parameters with correct naming.
     */
    private function prepareFinetuneParameters(array $params): array
    {
        $vendorParams = [];

        // Only accept properly named vendor parameters
        $allowedParameters = [
            'file_data',
            'finetune_comment',
            'mode',
            'trigger_word',
            'iterations',
            'webhook_url',
            'webhook_secret',
        ];

        foreach ($allowedParameters as $param) {
            if (isset($params[$param])) {
                $vendorParams[$param] = $params[$param];
            }
        }

        return $vendorParams;
    }

    /**
     * Prepare generation parameters with correct naming.
     */
    private function prepareGenerationParameters(string $finetuneId, string $prompt, array $parameters): array
    {
        $params = [
            'finetune_id' => $finetuneId,
            'prompt' => $prompt,
        ];

        // Only accept properly snake_cased parameters
        $allowedParameters = [
            'width',
            'height',
            'steps',
            'guidance',
            'seed',
            'safety_tolerance',
            'output_format',
            'webhook_url',
            'webhook_secret',
            'control_image',
            'image',
            'mask',
            'interval',
        ];

        foreach ($allowedParameters as $param) {
            if (isset($parameters[$param])) {
                $params[$param] = $parameters[$param];
            }
        }

        return $params;
    }

    /**
     * Create a BFLJob for finetune generation.
     */
    private function createFinetuneJob(
        ImageGenerationResponse $response,
        string $modelType,
        string $prompt,
        array $params,
        array $metadata,
        ?object $user
    ): BFLJob {
        return BFLJob::create([
            'bfl_task_id' => $response->id,
            'status' => BFLJob::STATUS_PENDING,
            'model_type' => $modelType,
            'prompt' => $prompt,
            'parameters' => $params,
            'processing_mode' => BFLJob::MODE_MANUAL,
            'metadata' => $metadata,
            'user_id' => $user !== null && method_exists($user, 'getKey') ? $user->getKey() : null,
            'user_type' => $user !== null ? get_class($user) : null,
        ]);
    }

    /**
     * Get all available finetune mode options.
     */
    public function getFinetuneModesOptions(): array
    {
        return FinetuneMode::options();
    }

    /**
     * Create FinetuneMode enum from string.
     */
    public function createFinetuneMode(string $mode): FinetuneMode
    {
        return FinetuneMode::from($mode);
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
