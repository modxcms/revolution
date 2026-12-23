<?php

/*
 * This file is part of the MODX Revolution package.
 *
 * Copyright (c) MODX, LLC
 *
 * For complete copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace MODX\Revolution\Error;

use MODX\Revolution\modX;
use Throwable;

/**
 * Catches uncaught exceptions and fatal PHP errors during web requests and
 * responds with an HTTP 500. The fatal is logged at LOG_LEVEL_FATAL, which
 * modX::_log() turns into modX::sendError('fatal').
 *
 * CLI requests are left alone. Memory is reserved on registration so the
 * shutdown handler can still run after memory exhaustion - if headers were
 * already sent by then, the fatal is only logged.
 *
 * @package MODX\Revolution\Error
 */
class modUncaughtErrorHandler
{
    /** @var modX */
    private $modx;

    /** @var bool */
    private static $responded = false;

    /** @var self|null */
    private static $instance = null;

    /** @var callable|null */
    private static $previousExceptionHandler = null;

    /** @var string|null Memory released in handleShutdown() so it can run after an OOM. */
    private static $memoryReserve = null;

    /**
     * @param modX $modx
     */
    public function __construct(modX $modx)
    {
        $this->modx = $modx;
    }

    /**
     * Register exception and shutdown handlers for the current web request.
     *
     * @param modX     $modx
     * @param bool|null $cliMode Explicit CLI mode; detected from XPDO_CLI_MODE when null.
     */
    public static function register(modX $modx, $cliMode = null)
    {
        if (!self::isWebRequest($cliMode) || !self::isEnabled($modx)) {
            return;
        }
        if (self::$instance !== null && self::$instance->modx === $modx) {
            return;
        }

        self::$instance = new self($modx);
        self::$memoryReserve = str_repeat('x', 65536);
        self::$previousExceptionHandler = set_exception_handler([self::$instance, 'handleException']);
        register_shutdown_function([self::$instance, 'handleShutdown']);
    }

    /**
     * @param bool|null $cliMode Explicit CLI mode; detected from XPDO_CLI_MODE when null.
     * @return bool
     */
    public static function isWebRequest($cliMode = null)
    {
        if ($cliMode === null) {
            $cliMode = defined('XPDO_CLI_MODE') && XPDO_CLI_MODE;
        }

        return !$cliMode;
    }

    /**
     * @param modX $modx
     * @return bool
     */
    public static function isEnabled(modX $modx)
    {
        $value = $modx->getOption('send_http_500_on_error', null, true);
        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $parsed === null ? (bool)$value : $parsed;
    }

    /**
     * @param int $type
     *
     * @return bool
     */
    public static function isFatalErrorType($type)
    {
        return in_array($type, [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true);
    }

    /**
     * Describes a fatal error from an error_get_last()-shaped array.
     *
     * @param array|null $error
     * @return array{message: string, file: string|null, line: int|null}|null Null for non-fatal errors.
     */
    public static function getFatalError($error = null)
    {
        if (!is_array($error) || !isset($error['type']) || !self::isFatalErrorType($error['type'])) {
            return null;
        }

        return [
            'message' => self::formatPhpError($error),
            'file' => isset($error['file']) ? $error['file'] : null,
            'line' => isset($error['line']) ? (int)$error['line'] : null,
        ];
    }

    /**
     * @param Throwable $throwable
     */
    public function handleException(Throwable $throwable)
    {
        if (is_callable(self::$previousExceptionHandler)) {
            call_user_func(self::$previousExceptionHandler, $throwable);
        }

        $this->respondWithFatalError(
            get_class($throwable) . ': ' . $throwable->getMessage(),
            $throwable->getFile(),
            $throwable->getLine()
        );
    }

    /**
     * Detect fatal errors that bypass set_error_handler.
     *
     * @param array|null $error Defaults to error_get_last().
     */
    public function handleShutdown($error = null)
    {
        self::$memoryReserve = null;

        if (self::$responded) {
            return;
        }

        $fatal = self::getFatalError($error === null ? error_get_last() : $error);
        if ($fatal === null) {
            return;
        }

        $this->respondWithFatalError($fatal['message'], $fatal['file'], $fatal['line']);
    }

    /**
     * @param array $error
     *
     * @return string
     */
    public static function formatPhpError(array $error)
    {
        $message = isset($error['message']) ? $error['message'] : 'Unknown error';
        $file = isset($error['file']) ? $error['file'] : '';
        $line = isset($error['line']) ? $error['line'] : 0;

        return 'Fatal error: ' . $message . ' in ' . $file . ' on line ' . $line;
    }

    /**
     * @param string      $message
     * @param string|null $file
     * @param int|null    $line
     */
    public function respondWithFatalError($message, $file = null, $line = null)
    {
        if (self::$responded) {
            return;
        }
        self::$responded = true;

        if (headers_sent()) {
            $this->modx->log(
                modX::LOG_LEVEL_ERROR,
                $message . ' (headers already sent; unable to set HTTP 500)',
                '',
                '',
                $file !== null ? $file : '',
                $line !== null ? $line : 0
            );
            exit(1);
        }

        $this->modx->log(
            modX::LOG_LEVEL_FATAL,
            $message,
            '',
            '',
            $file !== null ? $file : '',
            $line !== null ? $line : 0
        );
    }

    /**
     * Reset internal state.
     *
     * @internal For unit tests only.
     */
    public static function resetForTesting()
    {
        self::$responded = false;
        self::$instance = null;
        self::$previousExceptionHandler = null;
        self::$memoryReserve = null;
    }
}
