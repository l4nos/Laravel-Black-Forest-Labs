<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL\Enums;

use Lanos\PHPBFL\Enums\FinetuneMode as VendorFinetuneMode;

/**
 * Laravel wrapper for vendor FinetuneMode enum.
 */
enum FinetuneMode: string
{
    case GENERAL = 'general';
    case CHARACTER = 'character';
    case STYLE = 'style';
    case PRODUCT = 'product';

    /**
     * Convert to vendor enum.
     */
    public function toVendor(): VendorFinetuneMode
    {
        return match ($this) {
            self::GENERAL => VendorFinetuneMode::GENERAL,
            self::CHARACTER => VendorFinetuneMode::CHARACTER,
            self::STYLE => VendorFinetuneMode::STYLE,
            self::PRODUCT => VendorFinetuneMode::PRODUCT,
        };
    }

    /**
     * Create from vendor enum.
     */
    public static function fromVendor(VendorFinetuneMode $vendorMode): self
    {
        return match ($vendorMode) {
            VendorFinetuneMode::GENERAL => self::GENERAL,
            VendorFinetuneMode::CHARACTER => self::CHARACTER,
            VendorFinetuneMode::STYLE => self::STYLE,
            VendorFinetuneMode::PRODUCT => self::PRODUCT,
        };
    }

    /**
     * Get all available options.
     */
    public static function options(): array
    {
        return [
            self::GENERAL->value,
            self::CHARACTER->value,
            self::STYLE->value,
            self::PRODUCT->value,
        ];
    }
}
