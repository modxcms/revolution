<?php
/**
 * Specific upgrades for Revolution 3.3.0-pl
 *
 * @var modX $modx
 * @package setup
 * @subpackage upgrades
 */

include dirname(__DIR__) . '/common/3.3.0-remove-nav-parent-settings.php';
include dirname(__DIR__) . '/common/3.3.0-remove-core-upgrade-settings.php';
include dirname(__DIR__) . '/common/3.3.0-add-upgrade-core-permission.php';
