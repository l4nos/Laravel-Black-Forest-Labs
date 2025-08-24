<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL\Facades;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Facade;
use Lanos\LaravelBFL\Models\BFLJob;
use Lanos\LaravelBFL\Services\BFLService;
use Lanos\PHPBFL\FluxClient;

/**
 * BFL Facade
 *
 * @method static BFLJob createManualJob(string $modelType, string $prompt, array $parameters = [], array $metadata = [], mixed $user = null)
 * @method static BFLJob createSyncJob(string $modelType, string $prompt, array $parameters = [], array $metadata = [], mixed $user = null)
 * @method static BFLJob createQueueJob(string $modelType, string $prompt, array $parameters = [], array $metadata = [], mixed $user = null, string $queueConnection = null, string $queueName = null)
 * @method static BFLJob checkJobStatus(BFLJob $job)
 * @method static BFLJob completeJob(BFLJob $job, $result)
 * @method static Filesystem getStorageDisk()
 * @method static string getFileUrl(string $filePath)
 * @method static int cleanupOldJobs()
 * @method static Collection getUserJobs(mixed $user, array $filters = [])
 * @method static FluxClient getClient()
 * @method static array getConfig()
 *
 * @see BFLService
 */
class BFL extends Facade
{
    /**
     * Get the registered name of the component.
     */
    protected static function getFacadeAccessor(): string
    {
        return 'bfl';
    }
}
