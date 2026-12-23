<?php

/*
 * This file is part of MODX Revolution.
 *
 * Copyright (c) MODX, LLC. All Rights Reserved.
 *
 * For complete copyright and license information, see the COPYRIGHT and LICENSE
 * files found in the top-level directory of this distribution.
 */

namespace MODX\Setup;

/**
 * Helpers for the front-end context key used during setup.
 *
 * The key must satisfy the modContext validation rule and the length of the
 * context key column; "mgr" and "root" are reserved for setup.
 *
 * @package setup
 */
class modInstallContextKey
{
    /**
     * Maximum context key length (modContext key is varchar(100)).
     */
    public const MAX_LENGTH = 100;

    /**
     * Context keys that cannot be selected for the front-end context.
     */
    public const RESERVED = ['mgr', 'root'];

    /**
     * Check the format of a context key (same rule as modContext validation, plus length).
     *
     * @param mixed $key
     * @return bool
     */
    public static function isValidFormat($key): bool
    {
        if (!is_string($key) || $key === '' || strlen($key) > self::MAX_LENGTH) {
            return false;
        }

        return (bool) preg_match('/^[a-zA-Z\x7f-\xff][a-zA-Z0-9\x2d-\x2f\x7f-\xff]*$/', $key);
    }

    /**
     * Check whether a context key is reserved for setup.
     *
     * @param mixed $key
     * @return bool
     */
    public static function isReserved($key): bool
    {
        return is_string($key) && in_array(strtolower($key), self::RESERVED, true);
    }

    /**
     * Check whether a context key can be used for the front-end context.
     *
     * @param mixed $key
     * @return bool
     */
    public static function isValid($key): bool
    {
        return self::isValidFormat($key) && !self::isReserved($key);
    }

    /**
     * Read the front-end context key from an existing config.context.php.
     *
     * Returns the stored string unchanged (it may use characters the current
     * validator does not allow) so an existing installation is never rewritten
     * with a different key. Returns null when there is no readable config.
     *
     * @param string $webPath
     * @return string|null
     */
    public static function getExisting($webPath)
    {
        if (!is_string($webPath) || $webPath === '') {
            return null;
        }
        $contextConfigFile = rtrim($webPath, '/') . '/config.context.php';
        if (!is_readable($contextConfigFile)) {
            return null;
        }
        $loaded = include $contextConfigFile;

        return is_string($loaded) && $loaded !== '' ? $loaded : null;
    }
}
