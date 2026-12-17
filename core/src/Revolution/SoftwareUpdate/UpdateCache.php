<?php

/*
 * This file is part of MODX Revolution.
 *
 * Copyright (c) MODX, LLC. All Rights Reserved.
 *
 * For complete copyright and license information, see the COPYRIGHT and LICENSE
 * files found in the top-level directory of this distribution.
 */

namespace MODX\Revolution\SoftwareUpdate;

use MODX\Revolution\modX;
use xPDO\xPDO;

/**
 * Reads and writes the cached MODX/Extras update status shared by the manager
 * header badge and the dashboard updates widget.
 */
final class UpdateCache
{
    public const CACHE_KEY = 'mgr/providers/updates/modx-core';

    /**
     * @return array{modx?: array, extras?: array}
     */
    public static function getData(modX $modx): array
    {
        $data = $modx->cacheManager->get(self::CACHE_KEY, self::getOptions($modx));
        return is_array($data) ? $data : [];
    }

    public static function setData(modX $modx, array $data, int $expires = 0): void
    {
        $modx->cacheManager->set(self::CACHE_KEY, $data, $expires, self::getOptions($modx));
    }

    /**
     * @return array{modx: int, extras: int, total: int}
     */
    public static function getCounts(array $data, bool $canUpgradeCore, bool $canManagePackages): array
    {
        $modx = $canUpgradeCore ? (int) (!empty($data['modx']['updateable'])) : 0;
        $extras = $canManagePackages
            ? (int) (!empty($data['extras']['updateable']) ? $data['extras']['updateable'] : 0)
            : 0;
        return [
            'modx' => $modx,
            'extras' => $extras,
            'total' => $modx + $extras,
        ];
    }

    private static function getOptions(modX $modx): array
    {
        return [
            xPDO::OPT_CACHE_KEY => $modx->cacheManager->getOption('cache_packages_key', null, 'packages'),
            xPDO::OPT_CACHE_HANDLER => $modx->cacheManager->getOption(
                'cache_packages_handler',
                null,
                $modx->cacheManager->getOption(xPDO::OPT_CACHE_HANDLER)
            ),
        ];
    }
}
