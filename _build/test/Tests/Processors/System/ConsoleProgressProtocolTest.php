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

namespace MODX\Revolution\Tests\Processors\System;

use MODX\Revolution\modX;
use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Processors\Processor;

/**
 * Contract for the Processor console progress protocol (#16296).
 *
 * @group Processors
 * @group System
 */
class ConsoleProgressProtocolTest extends MODxTestCase
{
    /**
     * @dataProvider providerParseProgress
     *
     * @param string $message
     * @param array|null $expected
     */
    public function testParseProgressMessage($message, $expected)
    {
        $this->assertSame($expected, Processor::parseProgressMessage($message));
    }

    /**
     * @return array
     */
    public function providerParseProgress()
    {
        return [
            'plain log line' => ['Just a log line', null],
            'old style prefix' => ['PROGRESS:1:5', null],
            'indeterminate' => [Processor::PROGRESS_PREFIX . 'indeterminate', ['indeterminate' => true]],
            'determinate' => [Processor::PROGRESS_PREFIX . '2:5', ['current' => 2, 'total' => 5]],
            'current clamped to total' => [Processor::PROGRESS_PREFIX . '9:5', ['current' => 5, 'total' => 5]],
            'zero total rejected' => [Processor::PROGRESS_PREFIX . '1:0', null],
            'non numeric rejected' => [Processor::PROGRESS_PREFIX . 'a:b', null],
            'missing total rejected' => [Processor::PROGRESS_PREFIX . '3', null],
            'extra colon rejected' => [Processor::PROGRESS_PREFIX . '1:2:3', null],
        ];
    }

    public function testLogProgressWritesProtocolMessages()
    {
        $stub = new class ($this->modx) extends Processor {
            public function process()
            {
                return $this->success();
            }
        };

        $level = $this->modx->getLogLevel();
        $target = $this->modx->getLogTarget();
        $this->modx->setLogLevel(modX::LOG_LEVEL_INFO);
        $this->modx->setLogTarget('ECHO');
        ob_start();
        try {
            $stub->logProgress(0, 0);
            $stub->logProgress(9, 5);
            $stub->logProgress(-1, 4);
        } finally {
            $output = ob_get_clean();
            $this->modx->setLogLevel($level);
            $this->modx->setLogTarget($target);
        }

        $this->assertStringContainsString(Processor::PROGRESS_PREFIX . 'indeterminate', $output);
        $this->assertStringContainsString(Processor::PROGRESS_PREFIX . '5:5', $output);
        $this->assertStringContainsString(Processor::PROGRESS_PREFIX . '0:4', $output);
    }
}
