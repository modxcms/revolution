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

use MODX\Revolution\modContentType;
use MODX\Revolution\MODxTestCase;

/**
 * Tests for modInstallVersion::columnExists().
 *
 * @package modx-test
 * @subpackage setup
 * @group Setup
 */
class modInstallVersionColumnExistsTest extends MODxTestCase
{
    /**
     * The setup class is loaded via require, not autoload.
     *
     * @before
     */
    public function loadVersionClass()
    {
        require_once dirname(__DIR__, 4) . '/setup/includes/modinstallversion.class.php';
    }

    /**
     * An existing column is detected.
     */
    public function testExistingColumn()
    {
        $this->assertTrue(
            \modInstallVersion::columnExists($this->modx, modContentType::class, 'icon'),
            'An existing column must be detected.'
        );
    }

    /**
     * A missing column is not reported as existing.
     */
    public function testMissingColumn()
    {
        $this->assertFalse(
            \modInstallVersion::columnExists($this->modx, modContentType::class, 'modx_missing_column'),
            'A missing column must not be reported as existing.'
        );
    }

    /**
     * A probe that cannot resolve the table reports null, not "missing".
     */
    public function testUnresolvableTableReturnsNull()
    {
        $this->assertNull(
            \modInstallVersion::columnExists($this->modx, 'No\\Such\\Class', 'x'),
            'An unresolvable class must return null instead of false.'
        );
    }

    /**
     * LIKE wildcards in the column name are matched literally.
     */
    public function testWildcardsAreEscaped()
    {
        $this->assertFalse(
            \modInstallVersion::columnExists($this->modx, modContentType::class, 'ico_'),
            'An underscore must not match any character.'
        );
        $this->assertFalse(
            \modInstallVersion::columnExists($this->modx, modContentType::class, 'ic%'),
            'A percent sign must not match any characters.'
        );
    }
}
