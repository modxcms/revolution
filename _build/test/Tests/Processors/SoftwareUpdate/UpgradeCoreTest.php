<?php

/*
 * This file is part of the MODX Revolution package.
 *
 * Copyright (c) MODX, LLC. All Rights Reserved.
 *
 * For complete copyright and license information, see the COPYRIGHT and LICENSE
 * files found in the top-level directory of this distribution.
 *
 * @package modx-test
 */
namespace MODX\Revolution\Tests\Processors\SoftwareUpdate;

use MODX\Revolution\Processors\ProcessorResponse;
use MODX\Revolution\Processors\SoftwareUpdate\UpgradeCore;
use MODX\Revolution\MODxTestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Tests for SoftwareUpdate/UpgradeCore processor (validation and permission).
 *
 * @package modx-test
 * @subpackage Processors
 * @group Processors
 * @group SoftwareUpdate
 * @group SoftwareUpdateProcessors
 */
class UpgradeCoreTest extends MODxTestCase
{
    /**
     * Test that UpgradeCore fails with empty downloadId.
     */
    public function testUpgradeCoreFailsWithEmptyDownloadId()
    {
        $result = $this->modx->runProcessor(UpgradeCore::class, [
            'downloadId' => '',
        ]);
        $this->assertInstanceOf(ProcessorResponse::class, $result);
        $this->assertTrue($result->isError());
        $this->assertStringContainsStringIgnoringCase('download', $result->getMessage());
    }

    /**
     * Test that UpgradeCore fails with invalid downloadId format (not a UUID).
     */
    public function testUpgradeCoreFailsWithInvalidDownloadId()
    {
        $result = $this->modx->runProcessor(UpgradeCore::class, [
            'downloadId' => 'not-a-valid-uuid',
        ]);
        $this->assertInstanceOf(ProcessorResponse::class, $result);
        $this->assertTrue($result->isError());
        $this->assertStringContainsStringIgnoringCase('download', $result->getMessage());
    }

    /**
     * Test that UpgradeCore fails with malformed downloadId.
     */
    public function testUpgradeCoreFailsWithMalformedDownloadId()
    {
        $result = $this->modx->runProcessor(UpgradeCore::class, [
            'downloadId' => 'abc',
        ]);
        $this->assertInstanceOf(ProcessorResponse::class, $result);
        $this->assertTrue($result->isError());
        $this->assertStringContainsStringIgnoringCase('download', $result->getMessage());
    }

    /**
     * UpgradeCore must be gated by the upgrade_core permission.
     *
     * The suite runs as a sudo admin, so a functional call would pass regardless
     * of the permission; this structural check asserts the processor declares it.
     */
    public function testUpgradeCoreRequiresPermission()
    {
        $defaults = (new ReflectionClass(UpgradeCore::class))->getDefaultProperties();

        $this->assertArrayHasKey('permission', $defaults);
        $this->assertSame('upgrade_core', $defaults['permission']);

        $method = new ReflectionMethod(UpgradeCore::class, 'checkPermissions');
        $this->assertSame(UpgradeCore::class, $method->getDeclaringClass()->getName());
    }

    public function testDownloadIdValidationRejectsNonUuid()
    {
        $method = new ReflectionMethod(UpgradeCore::class, 'isValidDownloadId');
        $processor = new UpgradeCore($this->modx);

        $this->assertTrue($method->invoke($processor, '11111111-1111-1111-1111-111111111111'));
        $this->assertFalse($method->invoke($processor, str_repeat('-', 36)));
        $this->assertFalse($method->invoke($processor, 'not-a-valid-uuid'));
    }

    public function testConfigFilesAreExcludedFromCopy()
    {
        $method = new ReflectionMethod(UpgradeCore::class, 'isPathExcluded');
        $processor = new UpgradeCore($this->modx);

        $this->assertTrue($method->invoke($processor, 'config.core.php', ['config.core.php']));
        $this->assertTrue($method->invoke(
            $processor,
            'includes' . DIRECTORY_SEPARATOR . 'config.core.php',
            ['includes' . DIRECTORY_SEPARATOR . 'config.core.php']
        ));
        $this->assertFalse($method->invoke($processor, 'index.php', ['config.core.php']));
    }
}
