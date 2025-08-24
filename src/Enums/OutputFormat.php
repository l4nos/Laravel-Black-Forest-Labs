<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL\Enums;

use Lanos\PHPBFL\Enums\OutputFormat as VendorOutputFormat;

/**
 * Laravel wrapper for vendor OutputFormat enum.
 */
enum OutputFormat: string
{
    case JPEG = 'jpeg';
    case PNG = 'png';

    /**
     * Convert to vendor enum.
     */
    public function toVendor(): VendorOutputFormat
    {
        return match ($this) {
            self::JPEG => VendorOutputFormat::JPEG,
            self::PNG => VendorOutputFormat::PNG,
        };
    }

    /**
     * Create from vendor enum.
     */
    public static function fromVendor(VendorOutputFormat $vendorFormat): self
    {
        return match ($vendorFormat) {
            VendorOutputFormat::JPEG => self::JPEG,
            VendorOutputFormat::PNG => self::PNG,
        };
    }

    /**
     * Get MIME type for this format.
     * Proxies to vendor enum for consistency.
     */
    public function getMimeType(): string
    {
        return $this->toVendor()->getMimeType();
    }

    /**
     * Get file extension for this format.
     * Proxies to vendor enum which returns '.jpg' or '.png' with dot.
     */
    public function getExtension(): string
    {
        return $this->toVendor()->getExtension();
    }

    /**
     * Get output format options.
     */
    public static function options(): array
    {
        return array_column(self::cases(), 'value');
    }
}
