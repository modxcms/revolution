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
 * Path normalization helpers for the MODX CLI installer.
 *
 * @package setup
 */
class modInstallPathUtil
{
    /**
     * Normalize a filesystem path or URL entered during CLI installation.
     *
     * Drive-letter paths (D:/..., D:\...), UNC paths (\\server\share, //server/share),
     * absolute URLs (https://host/path) and Unix paths are kept valid; backslashes are
     * converted to forward slashes and duplicate slashes are collapsed. A trailing
     * slash is always added.
     *
     * @param string $value
     * @return string
     */
    public static function normalizePathOrUrl($value)
    {
        $raw = trim($value);
        if ($raw === '') {
            return '/';
        }

        $firstTwo = substr($raw, 0, 2);
        $third = substr($raw, 2, 1);
        $normalized = str_replace('\\', '/', $raw);

        /* Exactly two leading separators denote a UNC path; more are collapsed for Unix. */
        if (in_array($firstTwo, ['\\\\', '//'], true) && $third !== '/' && $third !== '\\') {
            $normalized = '//' . preg_replace('#/+#', '/', ltrim($normalized, '/'));
            return rtrim($normalized, '/') . '/';
        }

        /* Drive-letter paths (D:/..., D:\..., C:) must not get a leading slash. */
        if (preg_match('#^[A-Za-z]:(?:[\\\\/]|$)#', $raw)) {
            return preg_replace('#/+#', '/', rtrim($normalized, '/') . '/');
        }

        /* Absolute URLs: keep scheme and authority, normalize only the path. */
        if (preg_match('#^([A-Za-z][A-Za-z0-9+.\-]*://[^/]*)(.*)$#', $raw, $matches)) {
            $path = preg_replace('#/+#', '/', $matches[2]);
            return $matches[1] . rtrim($path, '/') . '/';
        }

        return preg_replace('#/+#', '/', '/' . trim($normalized, '/') . '/');
    }
}
