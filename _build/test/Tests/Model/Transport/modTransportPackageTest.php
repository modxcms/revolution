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

namespace MODX\Revolution\Tests\Model\Transport;

use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Transport\modTransportPackage;
use MODX\Revolution\Transport\mysql\modTransportPackage as modTransportPackageMysql;

/**
 * Tests related to the modTransportPackage class.
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group Transport
 * @group modTransportPackage
 */
class modTransportPackageTest extends MODxTestCase
{
    public function testExample()
    {
        $this->assertTrue(true);
    }

    /**
     * Test base modTransportPackage::listPackages with filter parameter (returns empty array).
     */
    public function testListPackagesBaseWithFilter()
    {
        $result = modTransportPackage::listPackages($this->modx, 1, 10, 0, '', 'uninstalled');
        $this->assertIsArray($result);
        $this->assertArrayHasKey('collection', $result);
        $this->assertArrayHasKey('total', $result);
        $this->assertSame([], $result['collection']);
        $this->assertSame(0, $result['total']);
    }

    /**
     * Test mysql modTransportPackage::listPackages without filter.
     */
    public function testListPackagesMysqlWithoutFilter()
    {
        $result = modTransportPackageMysql::listPackages($this->modx, 1, 10, 0, '', '');
        $this->assertIsArray($result);
        $this->assertArrayHasKey('collection', $result);
        $this->assertArrayHasKey('total', $result);
        $this->assertIsArray($result['collection']);
        $this->assertIsInt($result['total']);
    }

    /**
     * Test mysql modTransportPackage::listPackages with filter=uninstalled
     * only returns packages without an install date.
     */
    public function testListPackagesMysqlWithFilterUninstalled()
    {
        $installed = $this->createPackage('modx-test-installed-1.0.0-pl', '2026-01-01 00:00:00');
        $uninstalled = $this->createPackage('modx-test-uninstalled-1.0.0-pl', null);
        try {
            $result = modTransportPackageMysql::listPackages($this->modx, 1, 0, 0, '', 'uninstalled');
            $this->assertIsArray($result);
            $this->assertArrayHasKey('collection', $result);
            $this->assertArrayHasKey('total', $result);
            $this->assertIsInt($result['total']);
            $signatures = [];
            foreach ($result['collection'] as $package) {
                $signatures[] = $package->get('signature');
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
