<?php

/**
 * Remove core_upgrade_temp_dir and core_upgrade_allowed_groups system settings.
 * The upgrade work directory is fixed under core/cache/upgrade and access is
 * controlled by the upgrade_core permission.
 *
 * @var modInstallVersion $this
 * @var modX $modx
 * @package setup
 */

use MODX\Revolution\modSystemSetting;

$settings = ['core_upgrade_temp_dir', 'core_upgrade_allowed_groups'];
$messageTemplate = '<p class="%s">%s</p>';

foreach ($settings as $key) {
    /** @var modSystemSetting $setting */
    $setting = $modx->getObject(modSystemSetting::class, ['key' => $key]);
    if ($setting instanceof modSystemSetting) {
        if ($setting->remove()) {
            $msg = $this->install->lexicon('system_setting_cleanup_success', ['key' => $key]);
            $this->runner->addResult(
                modInstallRunner::RESULT_SUCCESS,
                sprintf($messageTemplate, 'ok', $msg)
            );
        } else {
            $msg = $this->install->lexicon('system_setting_cleanup_failure', ['key' => $key]);
            $this->runner->addResult(
                modInstallRunner::RESULT_WARNING,
                sprintf($messageTemplate, 'warning', $msg)
            );
        }
    }
}
