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

namespace MODX\Revolution\Tests\Model\Element;

use MODX\Revolution\modTemplateVar;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the URL prefix handling of the URL template variable input type.
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group Element
 * @group modTemplateVar
 */
class modTemplateVarUrlPrefixTest extends TestCase
{
    /**
     * Ensures URL prefixes are stripped from a value.
     *
     * @param string $value
     * @param string $expected
     * @dataProvider providerStripUrlPrefix
     */
    public function testStripUrlPrefix($value, $expected)
    {
        $this->assertSame($expected, modTemplateVar::stripUrlPrefix($value));
    }

    /**
     * @return array
     */
    public function providerStripUrlPrefix()
    {
        return [
            'http' => ['http://example.com', 'example.com'],
            'https' => ['https://example.com', 'example.com'],
            'ftp' => ['ftp://example.com/file.jpg', 'example.com/file.jpg'],
            'mailto' => ['mailto:user@example.com', 'user@example.com'],
            'no prefix' => ['example.com', 'example.com'],
            'empty value' => ['', ''],
            'uppercase scheme' => ['HTTPS://Example.com', 'Example.com'],
            'prefix not at the start' => [
                'example.com/?redirect=http://example.com',
                'example.com/?redirect=http://example.com',
            ],
            'repeated prefixes are stripped' => [
                'https://https://example.com',
                'example.com',
            ],
            'mixed prefixes are stripped' => [
                'http://https://example.com',
                'example.com',
            ],
        ];
    }

    /**
     * Ensures applying a prefix after stripping only applies it once.
     *
     * @param string $value
     * @param string $prefix
     * @param string $expected
     * @dataProvider providerPrefixAppliedOnce
     */
    public function testPrefixAppliedOnce($value, $prefix, $expected)
    {
        $this->assertSame($expected, $prefix . modTemplateVar::stripUrlPrefix($value));
    }

    /**
     * @return array
     */
    public function providerPrefixAppliedOnce()
    {
        return [
            'https value with https prefix' => ['https://example.com', 'https://', 'https://example.com'],
            'mailto value with mailto prefix' => ['mailto:user@example.com', 'mailto:', 'mailto:user@example.com'],
            'http value with http prefix' => ['http://example.com', 'http://', 'http://example.com'],
            'https value with http prefix' => ['https://example.com', 'http://', 'http://example.com'],
            'plain value with https prefix' => ['example.com', 'https://', 'https://example.com'],
            'doubled value is healed' => ['https://https://example.com', 'https://', 'https://example.com'],
            'mixed value is healed' => ['http://https://example.com', 'https://', 'https://example.com'],
        ];
    }

    /**
     * Ensures the shared prefix list matches the options offered in the manager.
     */
    public function testUrlPrefixesMatchInputOptions()
    {
        $this->assertSame(
            ['--', 'http://', 'https://', 'ftp://', 'mailto:'],
            array_values(modTemplateVar::URL_PREFIXES)
        );
    }
}
