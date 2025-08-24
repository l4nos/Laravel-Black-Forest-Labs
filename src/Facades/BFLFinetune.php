<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL\Facades;

use Illuminate\Support\Facades\Facade;
use Lanos\LaravelBFL\Models\BFLJob;
use Lanos\LaravelBFL\Services\FinetuneService;
use Lanos\PHPBFL\FluxClient;

/**
 * BFL Finetune Facade
 *
 * @method static array getDetails(string $finetuneId)
 * @method static array listMyFinetunes()
 * @method static array delete(string $finetuneId)
 * @method static array create(array $params)
 * @method static BFLJob generateWithFinetunedPro(string $finetuneId, string $prompt, array $parameters = [], array $metadata = [], mixed $user = null)
 * @method static BFLJob generateWithFinetunedUltra(string $finetuneId, string $prompt, array $parameters = [], array $metadata = [], mixed $user = null)
 * @method static BFLJob generateWithFinetunedDepth(string $finetuneId, string $prompt, string $controlImage, array $parameters = [], array $metadata = [], mixed $user = null)
 * @method static BFLJob generateWithFinetunedCanny(string $finetuneId, string $prompt, string $controlImage, array $parameters = [], array $metadata = [], mixed $user = null)
 * @method static BFLJob generateWithFinetunedFill(string $finetuneId, string $image, array $parameters = [], array $metadata = [], mixed $user = null)
 * @method static FluxClient getClient()
 * @method static array getConfig()
 *
 * @see FinetuneService
 */
class BFLFinetune extends Facade
{
    /**
     * Get the registered name of the component.
     */
    protected static function getFacadeAccessor(): string
    {
        return 'bfl.finetune';
    }
}
