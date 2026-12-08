<?php

/**
 * Switch numeric system settings to the numberfield xtype.
 *
 * The transport only defines values for new installations (system setting
 * vehicles are packaged with UPDATE_OBJECT => false), so existing installations
 * need the xtype updated here.
 *
 * @var modInstallVersion $this
 * @var modX $modx
 * @package setup
 * @see https://github.com/modxcms/revolution/issues/17077
 */

use MODX\Revolution\modSystemSetting;

$xtypeSettingsMap = [
    [
        'key' => 'passwordless_expiration',
        'old_xtype' => 'textfield',
        'new_xtype' => 'numberfield',
    ],
    [
        'key' => 'session_gc_maxlifetime',
        'old_xtype' => 'textfield',
        'new_xtype' => 'numberfield',
    ],
    [
        'key' => 'default_per_page',
        'old_xtype' => 'textfield',
        'new_xtype' => 'numberfield',
    ],
];

$messageTemplate = '<p class="%s">%s</p>';

foreach ($xtypeSettingsMap as $setting) {
    /** @var modSystemSetting $systemSetting */
    $systemSetting = $modx->getObject(modSystemSetting::class, [
        'key' => $setting['key'],
        'xtype' => $setting['old_xtype'],
    ]);
    if ($systemSetting instanceof modSystemSetting) {
        $systemSetting->set('xtype', $setting['new_xtype']);
        if ($systemSetting->save()) {
            $message = $this->install->lexicon('system_setting_update_xtype_success', $setting);
            $this->runner->addResult(
                modInstallRunner::RESULT_SUCCESS,
                sprintf($messageTemplate, 'ok', $message)
            );
        } else {
            $message = $this->install->lexicon('system_setting_update_xtype_failure', $setting);
            $this->runner->addResult(
                modInstallRunner::RESULT_ERROR,
                sprintf($messageTemplate, 'error', $message)
            );
        }
    }
}
