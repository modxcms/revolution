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

namespace MODX\Revolution\Tests\Setup;

use MODX\Revolution\MODxTestCase;

/**
 * Tests for modInstallContextKey.
 *
 * @package modx-test
 * @subpackage setup
 * @group Setup
 */
class modInstallContextKeyTest extends MODxTestCase
{
    /**
     * The helper lives in the global namespace and is loaded via require, not autoload.
     *
     * @before
     */
    public function loadContextKeyClass()
    {
        require_once dirname(__DIR__, 4) . '/setup/includes/modinstallcontextkey.class.php';
    }

    /**
     * @dataProvider providerIsValid
     * @param mixed $key
     * @param bool $expected
     */
    public function testIsValid($key, $expected)
    {
        $this->assertSame($expected, \MODX\Setup\modInstallContextKey::isValid($key));
    }

    /**
     * @return array
     */
    public static function providerIsValid()
    {
        return [
            'default web' => ['web', true],
            'simple' => ['site', true],
            'model charset' => ['my-site.v2/sub', true],
            'uppercase' => ['SITE', true],
            'starts with digit' => ['1site', false],
            'starts with underscore' => ['_site', false],
            'reserved mgr' => ['mgr', false],
            'reserved root case-insensitive' => ['ROOT', false],
            'empty' => ['', false],
            'too long' => [str_repeat('a', 101), false],
            'array' => [['site'], false],
            'null' => [null, false],
        ];
    }

    /**
     * An existing config key is returned verbatim, even when it uses characters
     * a new key may not use, so an installation is never rewritten with another key.
     */
    public function testGetExistingReadsConfigFile()
    {
        $dir = sys_get_temp_dir() . '/modx-context-key-' . uniqid();
        mkdir($dir);
        file_put_contents($dir . '/config.context.php', "<?php\nreturn 'pt-BR';\n");
        try {
            $this->assertSame('pt-BR', \MODX\Setup\modInstallContextKey::getExisting($dir));
        } finally {
            unlink($dir . '/config.context.php');
            rmdir($dir);
        }
    }

    /**
     * A non-string config value is ignored.
     */
    public function testGetExistingReturnsNullForInvalidConfig()
    {
        $dir = sys_get_temp_dir() . '/modx-context-key-' . uniqid();
        mkdir($dir);
        file_put_contents($dir . '/config.context.php', "<?php\nreturn ['nope'];\n");
        try {
            $this->assertNull(\MODX\Setup\modInstallContextKey::getExisting($dir));
        } finally {
            unlink($dir . '/config.context.php');
            rmdir($dir);
        }
    }

    /**
     * Without config.context.php there is nothing to read.
     */
    public function testGetExistingReturnsNullWithoutFile()
    {
        $this->assertNull(
            \MODX\Setup\modInstallContextKey::getExisting(sys_get_temp_dir() . '/modx-no-context-' . uniqid())
        );
    }
}
