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

use MODX\Revolution\modWorkspace;
use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Transport\modTransportPackage;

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
    /** @var string */
    private $signature = 'unittest-large-metadata-0.0.1-pl';

    /** @var string Readme larger than the old TEXT limit (65535 bytes). */
    private $readme;

    /** @var string Changelog larger than the old TEXT limit. */
    private $changelog;

    /**
     * @before
     */
    public function setUpFixtures()
    {
        parent::setUpFixtures();
        $this->readme = str_repeat('A', 100000);
        $this->changelog = str_repeat('B', 70000);
        $this->removeFixture();
    }

    /**
     * @after
     */
    public function tearDownFixtures()
    {
        $this->removeFixture();
        parent::tearDownFixtures();
    }

    /**
     * #17174: provider metadata larger than the 64 KB TEXT limit must round-trip.
     */
    public function testMetadataLargerThanTextLimitRoundTrips()
    {
        /** @var modWorkspace $workspace */
        $workspace = $this->modx->getObject(modWorkspace::class, ['active' => true]);
        if (!$workspace) {
            $this->markTestSkipped('No active workspace in the test database.');
        }

        $this->assertGreaterThan(65535, strlen($this->readme));

        /** @var modTransportPackage $package */
        $package = $this->modx->newObject(modTransportPackage::class);
        $package->fromArray([
            'signature' => $this->signature,
            'created' => date('Y-m-d H:i:s'),
            'installed' => null,
            'state' => 1,
            'workspace' => (int)$workspace->get('id'),
            'provider' => 0,
            'disabled' => false,
            'source' => $this->signature . '.transport.zip',
            'package_name' => 'unittest-large-metadata',
            'version_major' => 0,
            'version_minor' => 0,
            'version_patch' => 1,
            'release' => 'pl',
            'release_index' => 0,
        ], '', true, true);
        $package->set('metadata', [
            'readme' => $this->readme,
            'changelog' => $this->changelog,
        ]);

        $this->assertTrue((bool)$package->save(), 'Metadata larger than TEXT must save into MEDIUMTEXT.');

        /** @var modTransportPackage $reloaded */
        $reloaded = $this->modx->getObject(modTransportPackage::class, ['signature' => $this->signature]);
        $this->assertInstanceOf(modTransportPackage::class, $reloaded);
        $this->assertSame($this->readme, $reloaded->get('metadata')['readme']);
        $this->assertSame($this->changelog, $reloaded->get('metadata')['changelog']);
    }

    private function removeFixture()
    {
        $package = $this->modx->getObject(modTransportPackage::class, ['signature' => $this->signature]);
        if ($package) {
            $package->remove();
        }
    }
}
