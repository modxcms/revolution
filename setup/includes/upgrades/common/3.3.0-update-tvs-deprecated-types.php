<?php

/**
 * Common upgrade script: migrate deprecated TV input types to their fallbacks.
 * Fixes #13077 - avoids fatal errors when editing resources with TVs that use removed/deprecated types.
 *
 * @var modInstallVersion $this
 * @var modX $modx
 * @package setup
 */

use MODX\Revolution\modTemplateVar;

$messageTemplate = '<p class="%s">%s</p>';

foreach (modTemplateVar::getDeprecatedInputTypes() as $fromType => $toType) {
    $affected = $modx->updateCollection(modTemplateVar::class, ['type' => $toType], ['type' => $fromType]);
    if ($affected === false) {
        $msg = $this->install->lexicon('tv_deprecated_type_update_failure', [
            'from' => $fromType,
            'to' => $toType,
        ]);
        $this->runner->addResult(
            modInstallRunner::RESULT_WARNING,
            sprintf($messageTemplate, 'warning', $msg)
        );
    } elseif ($affected > 0) {
        $msg = $this->install->lexicon('tv_deprecated_type_update_success', [
            'count' => $affected,
            'from' => $fromType,
            'to' => $toType,
        ]);
        $this->runner->addResult(
            modInstallRunner::RESULT_SUCCESS,
            sprintf($messageTemplate, 'ok', $msg)
        );
    }
}
