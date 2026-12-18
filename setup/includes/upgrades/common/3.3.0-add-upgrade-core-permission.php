<?php

/**
 * Register the upgrade_core permission on the Administrator policy template and
 * grant it to the Administrator policy, so existing installations can manage it
 * from the policy editor after an upgrade.
 *
 * @var modInstallVersion $this
 * @var modX $modx
 * @package setup
 */

use MODX\Revolution\modAccessPermission;
use MODX\Revolution\modAccessPolicy;
use MODX\Revolution\modAccessPolicyTemplate;

$messageTemplate = '<p class="%s">%s</p>';

$template = $modx->getObject(modAccessPolicyTemplate::class, ['name' => 'AdministratorTemplate']);
if (!$template instanceof modAccessPolicyTemplate) {
    $this->runner->addResult(
        modInstallRunner::RESULT_WARNING,
        sprintf($messageTemplate, 'warning', 'AdministratorTemplate policy template not found; upgrade_core permission not registered.')
    );
    return;
}

$templateId = (int) $template->get('id');
$permission = $modx->getObject(modAccessPermission::class, ['template' => $templateId, 'name' => 'upgrade_core']);
if (!$permission instanceof modAccessPermission) {
    $permission = $modx->newObject(modAccessPermission::class);
    $permission->fromArray([
        'template' => $templateId,
        'name' => 'upgrade_core',
        'description' => 'perm.upgrade_core_desc',
        'value' => true,
    ]);
    if ($permission->save()) {
        $this->runner->addResult(
            modInstallRunner::RESULT_SUCCESS,
            sprintf($messageTemplate, 'ok', 'Added upgrade_core to the Administrator policy template.')
        );
    } else {
        $this->runner->addResult(
            modInstallRunner::RESULT_WARNING,
            sprintf($messageTemplate, 'warning', 'Could not add upgrade_core to the Administrator policy template.')
        );
    }
}

$policy = $modx->getObject(modAccessPolicy::class, ['name' => 'Administrator', 'template' => $templateId]);
if ($policy instanceof modAccessPolicy) {
    $data = $policy->get('data');
    if (!is_array($data)) {
        $data = [];
    }
    if (empty($data['upgrade_core'])) {
        $data['upgrade_core'] = true;
        $policy->set('data', $data);
        if ($policy->save()) {
            $this->runner->addResult(
                modInstallRunner::RESULT_SUCCESS,
                sprintf($messageTemplate, 'ok', 'Granted upgrade_core to the Administrator policy.')
            );
        } else {
            $this->runner->addResult(
                modInstallRunner::RESULT_WARNING,
                sprintf($messageTemplate, 'warning', 'Could not grant upgrade_core to the Administrator policy.')
            );
        }
    }
}
