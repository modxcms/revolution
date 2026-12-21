<?php

/**
 * Remove legacy MODX 2.x system settings replaced by upload_file_exists in MODX 3.
 * After a normal 2.x→3.x upgrade the MODX 3 setting already exists; these orphans
 * only linger without lexicon descriptions (#15877).
 *
 * @var modInstallVersion $this
 * @var modX $modx
 * @package setup
 * @see https://github.com/modxcms/revolution/issues/15877
 */

use MODX\Revolution\modSystemSetting;

$settings = [
    // Shipped in MODX 2.8.x.
    'upload_check_exists',
    // Defensive alias: reported alongside the plural key in #15877, never found in a release tag.
    'upload_check_exist',
];

$messageTemplate = '<p class="%s">%s</p>';

foreach ($settings as $key) {
    /** @var modSystemSetting|null $setting */
    $setting = $modx->getObject(modSystemSetting::class, ['key' => $key]);
    if (!($setting instanceof modSystemSetting)) {
        continue;
    }

    if ($setting->remove()) {
        $this->runner->addResult(
            modInstallRunner::RESULT_SUCCESS,
            sprintf(
                $messageTemplate,
                'ok',
                $this->install->lexicon('system_setting_cleanup_success', ['key' => $key])
            )
        );
    } else {
        $this->runner->addResult(
            modInstallRunner::RESULT_WARNING,
            sprintf(
                $messageTemplate,
                'warning',
                $this->install->lexicon('system_setting_cleanup_failed', ['key' => $key])
            )
        );
    }
}
