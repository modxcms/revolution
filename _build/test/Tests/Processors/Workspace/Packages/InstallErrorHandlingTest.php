<?php

/*
 * This file is part of the MODX Revolution package.
 *
 * Copyright (c) MODX, LLC
 *
 * For complete copyright and license information, see the COPYRIGHT and LICENSE
 * files found in the top-level directory of this distribution.
 *
 * @package modx-test
 */

namespace MODX\Revolution\Tests\Processors\Workspace\Packages;

use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Processors\Workspace\Packages\Install;
use ReflectionMethod;

/**
 * Contract for corrupted package zip error handling (#16454).
 *
 * @group Processors
 * @group Workspace
 */
class InstallErrorHandlingTest extends MODxTestCase
{
    /**
     * @dataProvider providerInstallErrors
     *
     * @param \Throwable $error
     * @param string $expectedKey
     */
    public function testInstallErrorMessage(\Throwable $error, string $expectedKey)
    {
        $this->modx->lexicon->load('workspace');
        $this->assertNotSame(
            'package_err_zip_invalid',
            $this->modx->lexicon('package_err_zip_invalid'),
            'The workspace lexicon must define package_err_zip_invalid.'
        );

        $processor = new Install($this->modx);
        $method = new ReflectionMethod(Install::class, 'getInstallErrorMessage');
        $this->assertSame(
            $this->modx->lexicon($expectedKey),
            $method->invoke($processor, $error)
        );
    }

    /**
     * @return array
     */
    public function providerInstallErrors()
    {
        return [
            'zip ValueError' => [
                new \ValueError('Invalid or uninitialized Zip object'),
                'package_err_zip_invalid',
            ],
            'wrapped zip ValueError' => [
                new \RuntimeException('Transport failed', 0, new \ValueError('Invalid or uninitialized Zip object')),
                'package_err_zip_invalid',
            ],
            'generic error' => [
                new \RuntimeException('Something else failed'),
                'package_err_install_gen',
            ],
            'unrelated zip mention' => [
                new \RuntimeException('package.zip not found'),
                'package_err_install_gen',
            ],
        ];
    }
}
