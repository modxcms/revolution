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

use MODX\Revolution\Transport\modTransportPackage;
use MODX\Revolution\MODxTestCase;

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
    /**
     * Calls a protected method of modTransportPackage.
     *
     * @param modTransportPackage $package
     * @param string $method
     * @param array $arguments
     * @return mixed
     */
    private function callProtected(modTransportPackage $package, $method, array $arguments = [])
    {
        $reflection = new \ReflectionMethod(modTransportPackage::class, $method);

        return $reflection->invokeArgs($package, $arguments);
    }

    /**
     * @param array|null $metadata
     * @param array $expected
     * @dataProvider providerGetMetadata
     */
    public function testGetMetadata($metadata, array $expected)
    {
        /** @var modTransportPackage $package */
        $package = $this->modx->newObject(modTransportPackage::class);
        $package->set('metadata', $metadata);

        $this->assertSame($expected, $package->getMetadata());
    }

    /**
     * @return array
     */
    public static function providerGetMetadata()
    {
        $associative = [
            'id' => '123',
            'name' => 'pdoTools',
            'location' => 'https://example.com/download/?id=1',
            'file' => ['filename' => 'pdotools.transport.zip', 'location' => 'https://example.com/file.zip'],
        ];
        return [
            'associative provider metadata is returned unchanged' => [$associative, $associative],
            'flat list is returned unchanged' => [
                ['name' => 'x', 'version' => '1.0'],
                ['name' => 'x', 'version' => '1.0'],
            ],
            'list of nodes is keyed by name' => [
                [
                    ['name' => 'file', 'children' => [['name' => 'location', 'text' => 'https://example.com/a.zip']]],
                ],
                ['file' => ['children' => ['location' => ['text' => 'https://example.com/a.zip']]]],
            ],
            'empty metadata' => [null, []],
        ];
    }

    /**
     * @param array|null $metadata
     * @param string|null $expected
     * @dataProvider providerGetMetadataLocation
     */
    public function testGetMetadataLocation($metadata, $expected)
    {
        /** @var modTransportPackage $package */
        $package = $this->modx->newObject(modTransportPackage::class);
        $package->set('metadata', $metadata);

        $this->assertSame($expected, $this->callProtected($package, 'getMetadataLocation'));
    }

    /**
     * @return array
     */
    public static function providerGetMetadataLocation()
    {
        return [
            'top level location' => [
                ['location' => 'https://example.com/a.zip'],
                'https://example.com/a.zip',
            ],
            'location array' => [
                ['location' => ['text' => 'https://example.com/b.zip']],
                'https://example.com/b.zip',
            ],
            'file location' => [
                ['file' => ['location' => 'https://example.com/c.zip']],
                'https://example.com/c.zip',
            ],
            'legacy children location' => [
                [['name' => 'file', 'children' => [['name' => 'location', 'text' => 'https://example.com/d.zip']]]],
                'https://example.com/d.zip',
            ],
            'empty location' => [
                ['location' => ''],
                null,
            ],
            'no metadata' => [
                [],
                null,
            ],
        ];
    }

    /**
     * Only http(s) URLs with a host are accepted as download locations.
     */
    public function testIsValidDownloadUrl()
    {
        /** @var modTransportPackage $package */
        $package = $this->modx->newObject(modTransportPackage::class);

        $this->assertTrue($this->callProtected($package, 'isValidDownloadUrl', ['https://example.com/a.zip']));
        $this->assertTrue($this->callProtected($package, 'isValidDownloadUrl', ['http://example.com/a.zip']));
        $this->assertFalse($this->callProtected($package, 'isValidDownloadUrl', ['file:///etc/passwd']));
        $this->assertFalse($this->callProtected($package, 'isValidDownloadUrl', ['php://filter/resource=/etc/passwd']));
        $this->assertFalse($this->callProtected($package, 'isValidDownloadUrl', ['/local/path/file.zip']));
    }

    /**
     * An empty or missing unpacked package directory is not usable.
     */
    public function testIsUnpackedPackageDirUsable()
    {
        /** @var modTransportPackage $package */
        $package = $this->modx->newObject(modTransportPackage::class);
        $dir = sys_get_temp_dir() . '/modx-unpacked-' . uniqid();

        $this->assertFalse($this->callProtected($package, 'isUnpackedPackageDirUsable', [$dir]));

        mkdir($dir);
        $this->assertFalse($this->callProtected($package, 'isUnpackedPackageDirUsable', [$dir]));

        file_put_contents($dir . '/manifest.php', 'test');
        $this->assertTrue($this->callProtected($package, 'isUnpackedPackageDirUsable', [$dir]));

        unlink($dir . '/manifest.php');
        rmdir($dir);
    }
}
