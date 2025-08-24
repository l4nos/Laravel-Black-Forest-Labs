<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL\Enums;

use Lanos\PHPBFL\Enums\ResultStatus as VendorResultStatus;

/**
 * Laravel wrapper for vendor ResultStatus enum.
 */
enum ResultStatus: string
{
    case TASK_NOT_FOUND = 'Task not found';
    case PENDING = 'Pending';
    case REQUEST_MODERATED = 'Request Moderated';
    case CONTENT_MODERATED = 'Content Moderated';
    case READY = 'Ready';
    case ERROR = 'Error';

    /**
     * Convert to vendor enum.
     */
    public function toVendor(): VendorResultStatus
    {
        return match ($this) {
            self::TASK_NOT_FOUND => VendorResultStatus::TASK_NOT_FOUND,
            self::PENDING => VendorResultStatus::PENDING,
            self::REQUEST_MODERATED => VendorResultStatus::REQUEST_MODERATED,
            self::CONTENT_MODERATED => VendorResultStatus::CONTENT_MODERATED,
            self::READY => VendorResultStatus::READY,
            self::ERROR => VendorResultStatus::ERROR,
        };
    }

    /**
     * Create from vendor enum.
     */
    public static function fromVendor(VendorResultStatus $vendorStatus): self
    {
        return match ($vendorStatus) {
            VendorResultStatus::TASK_NOT_FOUND => self::TASK_NOT_FOUND,
            VendorResultStatus::PENDING => self::PENDING,
            VendorResultStatus::REQUEST_MODERATED => self::REQUEST_MODERATED,
            VendorResultStatus::CONTENT_MODERATED => self::CONTENT_MODERATED,
            VendorResultStatus::READY => self::READY,
            VendorResultStatus::ERROR => self::ERROR,
        };
    }

    /**
     * Map to Laravel BFLJob status constants.
     */
    public function toBFLJobStatus(): string
    {
        return match ($this) {
            self::TASK_NOT_FOUND => \Lanos\LaravelBFL\Models\BFLJob::STATUS_FAILED,
            self::PENDING => \Lanos\LaravelBFL\Models\BFLJob::STATUS_PENDING,
            self::REQUEST_MODERATED, self::CONTENT_MODERATED => \Lanos\LaravelBFL\Models\BFLJob::STATUS_PROCESSING,
            self::READY => \Lanos\LaravelBFL\Models\BFLJob::STATUS_COMPLETED,
            self::ERROR => \Lanos\LaravelBFL\Models\BFLJob::STATUS_FAILED,
        };
    }

    /**
     * Check if this status indicates the task is complete.
     */
    public function isComplete(): bool
    {
        return match ($this) {
            self::READY, self::ERROR, self::CONTENT_MODERATED, self::TASK_NOT_FOUND => true,
            default => false,
        };
    }

    /**
     * Check if this status indicates the task failed.
     */
    public function isFailed(): bool
    {
        return match ($this) {
            self::ERROR, self::CONTENT_MODERATED, self::TASK_NOT_FOUND => true,
            default => false,
        };
    }

    /**
     * Check if this status indicates the task is still in progress.
     */
    public function isInProgress(): bool
    {
        return match ($this) {
            self::PENDING, self::REQUEST_MODERATED => true,
            default => false,
        };
    }

    /**
     * Check if this status indicates the task is successful.
     */
    public function isSuccessful(): bool
    {
        return $this === self::READY;
    }
}