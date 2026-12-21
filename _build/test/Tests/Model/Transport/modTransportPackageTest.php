<?php

// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses -- stream wrapper fixture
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
use ReflectionMethod;

/**
 * Stream wrapper used by the transfer test.
 * PHP stream wrapper interface requires exact method names: stream_open, stream_read, etc.
 */
class ModTransportPackageTestStreamWrapper
{
    /** @var string Content served by the wrapper */
    public static $streamContent = 'test';

    public $context;
    public $wrapper_data;
    private $position = 0;
    private $content = '';

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- PHP stream wrapper requires exact method name
    public function stream_open($path, $mode, $options, &$opened_path)
    {
        $this->content = self::$streamContent;
        $this->position = 0;
        $this->wrapper_data = ['Content-Length: 1'];
        return true;
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- PHP stream wrapper requires exact method name
    public function stream_stat()
    {
        return [];
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- PHP stream wrapper requires exact method name
    public function stream_read($count)
    {
        $ret = substr($this->content, $this->position, $count);
        $this->position += strlen($ret);
        return $ret;
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- PHP stream wrapper requires exact method name
    public function stream_eof()
    {
        return $this->position >= strlen($this->content);
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- PHP stream wrapper requires exact method name
    public function stream_seek($offset, $whence = SEEK_SET)
    {
        return true;
    }

    // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- PHP stream wrapper requires exact method name
    public function stream_tell()
    {
        return $this->position;
    }
}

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

    public function testBytesParsesMemoryLimit()
    {
        $pkg = $this->modx->newObject(modTransportPackage::class);
        $method = new ReflectionMethod(modTransportPackage::class, '_bytes');

        $this->assertSame(268435456, $method->invoke($pkg, '256M'));
        $this->assertSame(134217728, $method->invoke($pkg, '128M'));
        $this->assertSame(1073741824, $method->invoke($pkg, '1G'));
        $this->assertSame(524288, $method->invoke($pkg, '512K'));
        $this->assertSame(0, $method->invoke($pkg, '0'));
        $this->assertSame(-1, $method->invoke($pkg, '-1'));
    }

    /**
     * The PHP 8.1 fallback must match ini_parse_quantity() for common values.
     *
     * @dataProvider providerIniQuantity
     */
    public function testParseIniQuantityFallback($value, $expected)
    {
        $pkg = $this->modx->newObject(modTransportPackage::class);
        $method = new ReflectionMethod(modTransportPackage::class, 'parseIniQuantity');

        $this->assertSame($expected, $method->invoke($pkg, $value));
    }

    /**
     * @return array
     */
    public function providerIniQuantity()
    {
        return [
            '256M' => ['256M', 268435456],
            '128M' => ['128M', 134217728],
            '1G' => ['1G', 1073741824],
            '512K' => ['512K', 524288],
            'zero' => ['0', 0],
            'empty' => ['', 0],
            'unlimited' => ['-1', -1],
            'decimal gigabytes' => ['1.5G', 1610612736],
        ];
    }

    /**
     * #16068: transferPackage() must read the whole stream and raise no warnings.
     */
    public function testTransferPackageReadsWholeStream()
    {
        if (in_array('modxtest', stream_get_wrappers(), true)) {
            stream_wrapper_unregister('modxtest');
        }
        stream_wrapper_register('modxtest', ModTransportPackageTestStreamWrapper::class);
        ModTransportPackageTestStreamWrapper::$streamContent = "zip\x00binary\xF0\x9F\x9A\x80" . str_repeat('x', 5000);
        $target = sys_get_temp_dir() . '/modx-transfer-' . uniqid();
        mkdir($target, 0777, true);
        $targetFile = $target . '/unit-test-transfer-0.0.1-pl.transport.zip';

        $warnings = [];
        set_error_handler(function ($errorNumber, $errorString) use (&$warnings) {
            $warnings[] = $errorString;
            return true;
        });
        try {
            /** @var modTransportPackage $pkg */
            $pkg = $this->modx->newObject(modTransportPackage::class);
            $pkg->set('signature', 'unit-test-transfer-0.0.1-pl');
            $pkg->set('service_url', 'modxtest://');

            $this->assertTrue((bool)$pkg->transferPackage('file.zip', $target . '/'));
            $this->assertFileExists($targetFile);
            $this->assertSame(ModTransportPackageTestStreamWrapper::$streamContent, file_get_contents($targetFile));
            $this->assertSame([], $warnings, 'Downloading a package must not raise PHP warnings.');
        } finally {
            restore_error_handler();
            if (is_file($targetFile)) {
                unlink($targetFile);
            }
            @rmdir($target);
            stream_wrapper_unregister('modxtest');
        }
    }
}
