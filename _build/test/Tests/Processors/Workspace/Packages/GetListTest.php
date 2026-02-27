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
use MODX\Revolution\Processors\ProcessorResponse;
use MODX\Revolution\Processors\Workspace\Packages\GetList;
use MODX\Revolution\Transport\modTransportPackage;

/**
 * Tests for Workspace Packages GetList processor.
 *
 * @package modx-test
 * @subpackage modx
 * @group Processors
 * @group Workspace
 * @group Packages
 */
class GetListTest extends MODxTestCase
{
    /**
     * Test GetList processor without filter.
     */
    public function testGetListWithoutFilter()
    {
        $result = $this->modx->runProcessor(GetList::class, [
            'workspace' => 1,
            'limit' => 10,
            'start' => 0,
        ]);
        if (empty($result)) {
            $this->fail('Could not load ' . GetList::class . ' processor');
        }
        $this->assertInstanceOf(ProcessorResponse::class, $result);
        $this->assertFalse($result->isError(), 'GetList failed: ' . $result->getMessage());
    }

    /**
     * Test GetList processor with filter=uninstalled.
     */
    public function testGetListWithFilterUninstalled()
    {
        $installed = $this->createPackage('modx-test-gl-installed-1.0.0-pl', '2026-01-01 00:00:00');
        $uninstalled = $this->createPackage('modx-test-gl-uninstalled-1.0.0-pl', null);
        try {
            $result = $this->modx->runProcessor(GetList::class, [
                'workspace' => 1,
                'limit' => 10,
                'start' => 0,
                'filter' => 'uninstalled',
            ]);
            if (empty($result)) {
                $this->fail('Could not load ' . GetList::class . ' processor');
            }
            $this->assertInstanceOf(ProcessorResponse::class, $result);
            $this->assertFalse($result->isError(), 'GetList with filter=uninstalled failed: ' . $result->getMessage());
            $signatures = [];
            foreach ($this->getResults($result) as $row) {
                $this->assertFalse(
                    $row['isInstalled'],
                    'filter=uninstalled returned an installed package: ' . $row['signature']
                );
                $signatures[] = $row['signature'];
            }
            $this->assertContains($uninstalled, $signatures);
            $this->assertNotContains($installed, $signatures);
        } finally {
            $this->removePackage($installed);
            $this->removePackage($uninstalled);
        }
    }

    /**
     * Create a transport package row for the test.
     *
     * @param string $signature
     * @param string|null $installed
     * @return string The signature of the created package.
     */
    protected function createPackage($signature, $installed)
    {
        /** @var modTransportPackage $package */
        $package = $this->modx->newObject(modTransportPackage::class);
        $package->fromArray([
            'signature' => $signature,
            'package_name' => substr($signature, 0, strlen($signature) - strlen('-1.0.0-pl')),
            'created' => date('Y-m-d H:i:s'),
            'installed' => $installed,
            'workspace' => 1,
            'provider' => 0,
            'metadata' => ['description' => 'Test package'],
        ], '', true);
        $this->assertTrue($package->save());

        return $signature;
    }

    /**
     * Remove a transport package row created by the test.
     *
     * @param string $signature
     */
    protected function removePackage($signature)
    {
        $package = $this->modx->getObject(modTransportPackage::class, $signature);
        if ($package) {
            $package->remove();
        }
    }
}
