<?php
/*
 * This file is part of MODX Revolution.
 *
 * Copyright (c) MODX, LLC. All Rights Reserved.
 *
 * For complete copyright and license information, see the COPYRIGHT and LICENSE
 * files found in the top-level directory of this distribution.
 */

/**
 * Tests for modInstallRunner::escapeConfigValue().
 *
 * Values collected during setup are substituted into single-quoted PHP strings in
 * config.inc.tpl, so each value must be escaped for that context. These tests verify
 * that escaped values embed correctly and round-trip back to the original, including
 * values that contain quotes, backslashes, and other syntax characters.
 *
 * @package modx-test
 * @subpackage setup
 * @group Setup
 */
class modInstallRunnerConfigEscapeTest extends MODxTestCase {
    /**
     * The runner is loaded via require, not an autoloader.
     */
    public function setUp() {
        parent::setUp();
        require_once dirname(dirname(dirname(dirname(__DIR__)))) . '/setup/includes/runner/modinstallrunner.class.php';
    }

    /**
     * Values are escaped exactly as needed for a single-quoted PHP string.
     *
     * @dataProvider providerExactEscape
     * @param string $input    The raw value.
     * @param string $expected The escaped value.
     */
    public function testEscapesForSingleQuotedContext($input, $expected) {
        $this->assertSame($expected, modInstallRunner::escapeConfigValue($input));
    }

    public function providerExactEscape() {
        return array(
            'clean value untouched' => array('modx_', 'modx_'),
            'single quote escaped' => array("a'b", "a\\'b"),
            'backslash escaped' => array("a\\b", "a\\\\b"),
            'double quotes preserved' => array('say "hi"', 'say "hi"'),
        );
    }

    /**
     * An escaped value embedded in a single-quoted PHP string must evaluate back to
     * exactly the original input, whatever characters the value contains.
     *
     * @dataProvider providerRoundTrip
     * @param string $input The raw value to round-trip through a single-quoted string.
     */
    public function testRoundTripsThroughSingleQuotedString($input) {
        eval('$actual = \'' . modInstallRunner::escapeConfigValue($input) . '\';');
        $this->assertSame($input, $actual);
    }

    public function providerRoundTrip() {
        return array(
            'plain prefix' => array('modx_'),
            'quotes and syntax characters' => array("O'Reilly; \$total = 100 * [qty];"),
            'embedded single quote' => array("O'Brien"),
            'backslash' => array('back\\slash'),
            'trailing backslash' => array('trailing\\'),
            'quote and backslash' => array("mix'\\end"),
            'newline' => array("line1\nline2"),
            'double quotes preserved' => array('say "hi" now'),
        );
    }
}
