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
 * @var modInstall $install
 * @var modInstallParser $parser
 * @var modInstallRequest $this
 *
 * @package setup
 */
require_once dirname(__DIR__) . '/includes/modinstallcontextkey.class.php';

if ($install->isLocked()) {
    return $parser->render('locked.tpl');
}

$install->settings->check();
$mode = $install->settings->get('installmode');
$isUpgrade = $mode == modInstall::MODE_UPGRADE_REVO || $mode == modInstall::MODE_UPGRADE_REVO_ADVANCED;
$webUrl = substr($_SERVER['SCRIPT_NAME'], 0, strpos($_SERVER['SCRIPT_NAME'], 'setup/'));

if (!empty($_POST['proceed'])) {
    unset($_POST['proceed']);

    $contextWebKey = is_string($_POST['context_web_key'] ?? null) ? trim($_POST['context_web_key']) : '';
    if ($isUpgrade) {
        /* Upgrades never rename the context: keep the key of the existing config. */
        $contextWebKey = \MODX\Setup\modInstallContextKey::getExisting(MODX_INSTALL_PATH) ?? 'web';
    }
    if ($contextWebKey === '') {
        $contextWebKey = 'web';
    }
    $_POST['context_web_key'] = $contextWebKey;

    $setFormWithError = function ($errorMsg) use ($parser, $contextWebKey, $webUrl) {
        $posted = function ($key, $default) {
            return is_string($_POST[$key] ?? null) ? $_POST[$key] : $default;
        };
        $parser->set('context_web_key_error', $errorMsg);
        $parser->set('context_web_key', $contextWebKey);
        $parser->set('context_web_path', $posted('context_web_path', MODX_INSTALL_PATH));
        $parser->set('context_web_url', $posted('context_web_url', $webUrl));
        $parser->set('context_connectors_path', $posted('context_connectors_path', MODX_INSTALL_PATH . 'connectors/'));
        $parser->set('context_connectors_url', $posted('context_connectors_url', $webUrl . 'connectors/'));
        $parser->set('context_mgr_path', $posted('context_mgr_path', MODX_INSTALL_PATH . 'manager/'));
        $parser->set('context_mgr_url', $posted('context_mgr_url', $webUrl . 'manager/'));
        return $parser->render('contexts.tpl');
    };
    if (!\MODX\Setup\modInstallContextKey::isValidFormat($contextWebKey)) {
        return $setFormWithError($install->lexicon('context_web_key_err_invalid'));
    }
    if (\MODX\Setup\modInstallContextKey::isReserved($contextWebKey)) {
        return $setFormWithError($install->lexicon('context_web_key_err_reserved'));
    }

    $normalizePath = function ($value, $default) {
        return is_string($value) && $value !== ''
            ? rtrim($value, '/') . '/'
            : $default;
    };
    $_POST['context_web_path'] = $normalizePath($_POST['context_web_path'] ?? null, MODX_INSTALL_PATH);
    $_POST['context_web_url'] = $normalizePath($_POST['context_web_url'] ?? null, $webUrl);
    $_POST['context_mgr_path'] = $normalizePath($_POST['context_mgr_path'] ?? null, MODX_INSTALL_PATH . 'manager/');
    $_POST['context_mgr_url'] = $normalizePath($_POST['context_mgr_url'] ?? null, $webUrl . 'manager/');
    $_POST['context_connectors_path'] = $normalizePath(
        $_POST['context_connectors_path'] ?? null,
        MODX_INSTALL_PATH . 'connectors/'
    );
    $_POST['context_connectors_url'] = $normalizePath(
        $_POST['context_connectors_url'] ?? null,
        $webUrl . 'connectors/'
    );
    $install->settings->store($_POST);

    $settings = [
        'core_path' => MODX_CORE_PATH,
        'web_path' => $_POST['context_web_path'],
        'web_url' => $_POST['context_web_url'],
        'mgr_path' => $_POST['context_mgr_path'],
        'mgr_url' => $_POST['context_mgr_url'],
        'connectors_path' => $_POST['context_connectors_path'],
        'connectors_url' => $_POST['context_connectors_url'],
    ];
    $settings['processors_path'] = MODX_CORE_PATH . 'src/Revolution/Processors/';
    $settings['assets_path'] = $settings['web_path'] . 'assets/';
    $settings['assets_url'] = $settings['web_url'] . 'assets/';
    $install->settings->store($settings);

    $this->proceed('summary');
}

if ($isUpgrade) {
    include MODX_CORE_PATH . 'config/' . MODX_CONFIG_KEY . '.inc.php';

    $parser->set('context_web_path', defined('MODX_BASE_PATH') ? MODX_BASE_PATH : MODX_INSTALL_PATH);
    $parser->set('context_web_url', defined('MODX_BASE_URL') ? MODX_BASE_URL : $webUrl);
    $parser->set('context_connectors_path', defined('MODX_CONNECTORS_PATH') ? MODX_CONNECTORS_PATH : MODX_INSTALL_PATH . 'connectors/');
    $parser->set('context_connectors_url', defined('MODX_CONNECTORS_URL') ? MODX_CONNECTORS_URL : $webUrl . 'connectors/');
    $parser->set('context_mgr_path', defined('MODX_MANAGER_PATH') ? MODX_MANAGER_PATH : MODX_INSTALL_PATH . 'manager/');
    $parser->set('context_mgr_url', defined('MODX_MANAGER_URL') ? MODX_MANAGER_URL : $webUrl . 'manager/');
    $basePath = defined('MODX_BASE_PATH') ? MODX_BASE_PATH : MODX_INSTALL_PATH;
    $contextWebKey = \MODX\Setup\modInstallContextKey::getExisting($basePath) ?? 'web';
    $install->settings->store(['context_web_key' => $contextWebKey]);
    $parser->set('context_web_key', $contextWebKey);
    $parser->set('context_web_key_readonly', true);
} else {
    $parser->set('context_web_path', MODX_INSTALL_PATH);
    $parser->set('context_web_key', $install->settings->get('context_web_key', 'web'));
    $parser->set('context_web_key_readonly', false);
    $parser->set('context_web_url', $webUrl);
    $parser->set('context_connectors_path', MODX_INSTALL_PATH . 'connectors/');
    $parser->set('context_connectors_url', $webUrl . 'connectors/');
    $parser->set('context_mgr_path', MODX_INSTALL_PATH . 'manager/');
    $parser->set('context_mgr_url', $webUrl . 'manager/');
}
$parser->set('context_web_key_error', '');

return $parser->render('contexts.tpl');
