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
namespace MODX\Revolution\Tests\Model\Error;

use MODX\Revolution\Error\modUncaughtErrorHandler;
use MODX\Revolution\modX;
use MODX\Revolution\MODxTestCase;

/**
 * Tests related to the modUncaughtErrorHandler class.
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group Error
 * @group modUncaughtErrorHandler
 */
class modUncaughtErrorHandlerTest extends MODxTestCase
{
    /**
     * @after
     */
    public function tearDownHandlerState()
    {
        modUncaughtErrorHandler::resetForTesting();
    }

    /**
     * @param int  $type
     * @param bool $expected
     * @dataProvider providerIsFatalErrorType
     */
    public function testIsFatalErrorType($type, $expected)
    {
        $this->assertSame($expected, modUncaughtErrorHandler::isFatalErrorType($type));
    }

    /**
     * @return array
     */
    public function providerIsFatalErrorType()
    {
        return [
            [E_ERROR, true],
            [E_PARSE, true],
            [E_CORE_ERROR, true],
            [E_COMPILE_ERROR, true],
            [E_WARNING, false],
            [E_NOTICE, false],
            [E_USER_ERROR, false],
            [E_USER_WARNING, false],
        ];
    }

    public function testFormatPhpError()
    {
        $formatted = modUncaughtErrorHandler::formatPhpError([
            'message' => 'Division by zero',
            'file' => '/tmp/example.php',
            'line' => 12,
        ]);

        $this->assertSame(
            'Fatal error: Division by zero in /tmp/example.php on line 12',
            $formatted
        );
    }

    /**
     * The setting is parsed as a boolean, not cast: the string "false" must disable it.
     *
     * @param mixed $value
     * @param bool  $expected
     * @dataProvider providerIsEnabled
     */
    public function testIsEnabledParsesSetting($value, $expected)
    {
        $modx = $this->createMock(modX::class);
        $modx->method('getOption')->with('send_http_500_on_error', null, true)->willReturn($value);

        $this->assertSame($expected, modUncaughtErrorHandler::isEnabled($modx));
    }

    /**
     * @return array
     */
    public function providerIsEnabled()
    {
        return [
            'bool true' => [true, true],
            'bool false' => [false, false],
            'string true' => ['true', true],
            'string false' => ['false', false],
            'int one' => [1, true],
            'int zero' => [0, false],
            'string zero' => ['0', false],
        ];
    }

    /**
     * @param array|null $error
     * @param bool       $isFatal
     * @dataProvider providerGetFatalError
     */
    public function testGetFatalError($error, $isFatal)
    {
        $fatal = modUncaughtErrorHandler::getFatalError($error);
        if (!$isFatal) {
            $this->assertNull($fatal);
            return;
        }

        $this->assertIsArray($fatal);
        $this->assertSame('/tmp/example.php', $fatal['file']);
        $this->assertSame(12, $fatal['line']);
        $this->assertStringStartsWith('Fatal error: ', $fatal['message']);
    }

    /**
     * @return array
     */
    public function providerGetFatalError()
    {
        return [
            'E_ERROR' => [
                ['type' => E_ERROR, 'message' => 'Division by zero', 'file' => '/tmp/example.php', 'line' => 12],
                true,
            ],
            'E_PARSE' => [
                ['type' => E_PARSE, 'message' => 'syntax error', 'file' => '/tmp/example.php', 'line' => 12],
                true,
            ],
            'warning' => [['type' => E_WARNING, 'message' => 'x'], false],
            'no error' => [null, false],
        ];
    }

    public function testRegisterInstallsExceptionHandlerForWebRequests()
    {
        $installed = $this->captureInstalledExceptionHandler(function () {
            modUncaughtErrorHandler::register($this->modx, false);
        });

        $this->assertIsArray($installed);
        $this->assertSame('handleException', $installed[1]);
    }

    public function testRegisterKeepsExistingHandlerWhenDisabled()
    {
        $modx = $this->createMock(modX::class);
        $modx->method('getOption')->with('send_http_500_on_error', null, true)->willReturn(false);

        $installed = $this->captureInstalledExceptionHandler(function () use ($modx) {
            modUncaughtErrorHandler::register($modx, false);
        });

        $this->assertNull($installed);
    }

    public function testRegisterKeepsExistingHandlerInCliMode()
    {
        $installed = $this->captureInstalledExceptionHandler(function () {
            modUncaughtErrorHandler::register($this->modx, true);
        });

        $this->assertNull($installed);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testHandleExceptionLogsFatal()
    {
        $modx = $this->getMockBuilder(modX::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['log'])
            ->getMock();
        $modx->expects($this->once())
            ->method('log')
            ->with(
                modX::LOG_LEVEL_FATAL,
                $this->stringContains('TypeError: Invalid argument type'),
                '',
                '',
                $this->anything(),
                $this->anything()
            );

        $handler = new modUncaughtErrorHandler($modx);
        $handler->handleException(new \TypeError('Invalid argument type'));
    }

    public function testHandleShutdownIgnoresNonFatalErrors()
    {
        $modx = $this->getMockBuilder(modX::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['log'])
            ->getMock();
        $modx->expects($this->never())->method('log');

        $handler = new modUncaughtErrorHandler($modx);

        $original = set_error_handler(function () {
            return true;
        });
        trigger_error('notice level', E_USER_NOTICE);
        restore_error_handler();

        $handler->handleShutdown();
    }

    public function testHandleShutdownIgnoresSyntheticNonFatalError()
    {
        $modx = $this->getMockBuilder(modX::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['log'])
            ->getMock();
        $modx->expects($this->never())->method('log');

        $handler = new modUncaughtErrorHandler($modx);
        $handler->handleShutdown(['type' => E_WARNING, 'message' => 'just a warning']);
    }

    /**
     * Runs the callback with no exception handler installed and returns the one it installed.
     *
     * @param callable $register
     * @return callable|null
     */
    private function captureInstalledExceptionHandler(callable $register)
    {
        modUncaughtErrorHandler::resetForTesting();
        $previous = set_exception_handler(null);
        try {
            $register();
            return set_exception_handler(null);
        } finally {
            set_exception_handler($previous);
            modUncaughtErrorHandler::resetForTesting();
        }
    }
}
