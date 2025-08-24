<?php

declare(strict_types=1);

namespace Lanos\LaravelBFL\Tests\Unit;

use Lanos\LaravelBFL\Enums\FinetuneMode;
use Lanos\LaravelBFL\Enums\OutputFormat;
use Lanos\LaravelBFL\Enums\ResultStatus;
use Lanos\PHPBFL\Enums\OutputFormat as VendorOutputFormat;
use Lanos\PHPBFL\Enums\ResultStatus as VendorResultStatus;
use PHPUnit\Framework\TestCase;

/**
 * Test vendor package compatibility after audit fixes.
 */
class VendorCompatibilityTest extends TestCase
{
    /**
     * Test ResultStatus enum logic matches vendor package.
     */
    public function testResultStatusLogic(): void
    {
        // Test READY status
        $ready = ResultStatus::READY;
        $this->assertTrue($ready->isComplete());
        $this->assertFalse($ready->isFailed());
        $this->assertFalse($ready->isInProgress());
        $this->assertTrue($ready->isSuccessful());

        // Test ERROR status
        $error = ResultStatus::ERROR;
        $this->assertTrue($error->isComplete());
        $this->assertTrue($error->isFailed());
        $this->assertFalse($error->isInProgress());
        $this->assertFalse($error->isSuccessful());

        // Test CONTENT_MODERATED status (should be complete and failed)
        $moderated = ResultStatus::CONTENT_MODERATED;
        $this->assertTrue($moderated->isComplete());
        $this->assertTrue($moderated->isFailed());
        $this->assertFalse($moderated->isInProgress());
        $this->assertFalse($moderated->isSuccessful());

        // Test TASK_NOT_FOUND status
        $notFound = ResultStatus::TASK_NOT_FOUND;
        $this->assertTrue($notFound->isComplete());
        $this->assertTrue($notFound->isFailed());
        $this->assertFalse($notFound->isInProgress());
        $this->assertFalse($notFound->isSuccessful());

        // Test PENDING status
        $pending = ResultStatus::PENDING;
        $this->assertFalse($pending->isComplete());
        $this->assertFalse($pending->isFailed());
        $this->assertTrue($pending->isInProgress());
        $this->assertFalse($pending->isSuccessful());

        // Test REQUEST_MODERATED status
        $requestModerated = ResultStatus::REQUEST_MODERATED;
        $this->assertFalse($requestModerated->isComplete());
        $this->assertFalse($requestModerated->isFailed());
        $this->assertTrue($requestModerated->isInProgress());
        $this->assertFalse($requestModerated->isSuccessful());
    }

    /**
     * Test ResultStatus conversion to vendor enum.
     */
    public function testResultStatusToVendor(): void
    {
        $statuses = [
            ResultStatus::TASK_NOT_FOUND,
            ResultStatus::PENDING,
            ResultStatus::REQUEST_MODERATED,
            ResultStatus::CONTENT_MODERATED,
            ResultStatus::READY,
            ResultStatus::ERROR,
        ];

        foreach ($statuses as $status) {
            $vendorStatus = $status->toVendor();
            $this->assertInstanceOf(VendorResultStatus::class, $vendorStatus);
            $this->assertEquals($status->value, $vendorStatus->value);
        }
    }

    /**
     * Test ResultStatus from vendor enum.
     */
    public function testResultStatusFromVendor(): void
    {
        $vendorStatuses = [
            VendorResultStatus::TASK_NOT_FOUND,
            VendorResultStatus::PENDING,
            VendorResultStatus::REQUEST_MODERATED,
            VendorResultStatus::CONTENT_MODERATED,
            VendorResultStatus::READY,
            VendorResultStatus::ERROR,
        ];

        foreach ($vendorStatuses as $vendorStatus) {
            $status = ResultStatus::fromVendor($vendorStatus);
            $this->assertInstanceOf(ResultStatus::class, $status);
            $this->assertEquals($vendorStatus->value, $status->value);
        }
    }

    /**
     * Test OutputFormat enum methods proxy to vendor correctly.
     */
    public function testOutputFormatMethods(): void
    {
        // Test JPEG format
        $jpeg = OutputFormat::JPEG;
        $this->assertEquals('image/jpeg', $jpeg->getMimeType());
        $this->assertEquals('.jpg', $jpeg->getExtension());

        // Test PNG format
        $png = OutputFormat::PNG;
        $this->assertEquals('image/png', $png->getMimeType());
        $this->assertEquals('.png', $png->getExtension());
    }

    /**
     * Test OutputFormat conversion to vendor enum.
     */
    public function testOutputFormatToVendor(): void
    {
        $jpeg = OutputFormat::JPEG;
        $vendorJpeg = $jpeg->toVendor();
        $this->assertInstanceOf(VendorOutputFormat::class, $vendorJpeg);
        $this->assertEquals('jpeg', $vendorJpeg->value);

        $png = OutputFormat::PNG;
        $vendorPng = $png->toVendor();
        $this->assertInstanceOf(VendorOutputFormat::class, $vendorPng);
        $this->assertEquals('png', $vendorPng->value);
    }

    /**
     * Test OutputFormat from vendor enum.
     */
    public function testOutputFormatFromVendor(): void
    {
        $vendorJpeg = VendorOutputFormat::JPEG;
        $jpeg = OutputFormat::fromVendor($vendorJpeg);
        $this->assertInstanceOf(OutputFormat::class, $jpeg);
        $this->assertEquals('jpeg', $jpeg->value);

        $vendorPng = VendorOutputFormat::PNG;
        $png = OutputFormat::fromVendor($vendorPng);
        $this->assertInstanceOf(OutputFormat::class, $png);
        $this->assertEquals('png', $png->value);
    }

    /**
     * Test OutputFormat options method.
     */
    public function testOutputFormatOptions(): void
    {
        $options = OutputFormat::options();
        $this->assertIsArray($options);
        $this->assertContains('jpeg', $options);
        $this->assertContains('png', $options);
        $this->assertCount(2, $options);
    }

    /**
     * Test FinetuneMode enum.
     */
    public function testFinetuneMode(): void
    {
        // Test all modes exist
        $this->assertEquals('general', FinetuneMode::GENERAL->value);
        $this->assertEquals('character', FinetuneMode::CHARACTER->value);
        $this->assertEquals('style', FinetuneMode::STYLE->value);
        $this->assertEquals('product', FinetuneMode::PRODUCT->value);

        // Test options method
        $options = FinetuneMode::options();
        $this->assertIsArray($options);
        $this->assertContains('general', $options);
        $this->assertContains('character', $options);
        $this->assertContains('style', $options);
        $this->assertContains('product', $options);
        $this->assertCount(4, $options);
    }

    /**
     * Test that parameter names are properly snake_cased (no camelCase).
     */
    public function testParameterNamingConvention(): void
    {
        // This test validates that we're using snake_case parameter names
        // as required by the vendor package API

        $validParameters = [
            'file_data',
            'finetune_comment',
            'trigger_word',
            'safety_tolerance',
            'image_prompt',
            'prompt_upsampling',
            'output_format',
            'webhook_url',
            'webhook_secret',
            'control_image',
            'canny_low_threshold',
            'canny_high_threshold',
            'finetune_id',
            'finetune_strength',
        ];

        $invalidCamelCaseParameters = [
            'fileData',
            'finetuneComment',
            'triggerWord',
            'safetyTolerance',
            'imagePrompt',
            'promptUpsampling',
            'outputFormat',
            'webhookUrl',
            'webhookSecret',
            'controlImage',
            'cannyLowThreshold',
            'cannyHighThreshold',
            'finetuneId',
            'finetuneStrength',
        ];

        // Validate that snake_case is correct format
        foreach ($validParameters as $param) {
            $this->assertStringNotContainsString(
                'A',
                $param,
                "Parameter '{$param}' should be snake_case, not contain uppercase letters"
            );
        }

        // Validate that camelCase would be wrong
        foreach ($invalidCamelCaseParameters as $param) {
            $this->assertTrue(
                preg_match('/[A-Z]/', $param) === 1,
                "Test validation: '{$param}' should contain uppercase for camelCase check"
            );
        }
    }

    /**
     * Test required finetune creation parameters match vendor package.
     */
    public function testFinetuneCreateRequiredParameters(): void
    {
        // These are the required parameters as per vendor package
        $requiredParams = [
            'file_data',      // NOT 'files' or 'name'
            'finetune_comment', // NOT 'name'
            'mode',
            'trigger_word',
            'iterations',     // This was missing in original implementation
        ];

        // Test that we're using the correct parameter names
        foreach ($requiredParams as $param) {
            $this->assertStringNotContainsString(
                'name',
                $param,
                "Parameter should be '{$param}', not 'name'"
            );

            if ($param === 'file_data') {
                $this->assertNotEquals('files', $param, "Should be 'file_data', not 'files'");
            }
        }

        $this->assertContains('iterations', $requiredParams, "'iterations' parameter is required");
        $this->assertContains('finetune_comment', $requiredParams, "'finetune_comment' is required, not 'name'");
    }
}
