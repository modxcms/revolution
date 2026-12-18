<?php

/**
 * Register the User Group form events under the names the core invokes.
 *
 * The event catalog shipped OnBeforeUserGroupFormSave and
 * OnBeforeUserGroupFormRemove, but the processors invoke
 * OnUserGroupBeforeFormSave, OnUserGroupBeforeFormRemove and
 * OnUserGroupFormRemove. Move existing plugin bindings to the invoked names
 * and drop the stale catalog rows.
 *
 * @var modInstallVersion $this
 * @var modX $modx
 * @package setup
 * @see https://github.com/modxcms/revolution/issues/17059
 */

use MODX\Revolution\modEvent;
use MODX\Revolution\modPluginEvent;

$renames = [
    'OnBeforeUserGroupFormSave' => 'OnUserGroupBeforeFormSave',
    'OnBeforeUserGroupFormRemove' => 'OnUserGroupBeforeFormRemove',
];
$messageTemplate = '<p class="%s">%s</p>';

foreach ($renames as $oldName => $newName) {
    /** @var modEvent $newEvent */
    $newEvent = $modx->getObject(modEvent::class, ['name' => $newName]);
    if (!$newEvent) {
        $newEvent = $modx->newObject(modEvent::class);
        $newEvent->fromArray([
            'name' => $newName,
            'service' => 1,
            'groupname' => 'User Groups',
        ]);
        $newEvent->save();
    }

    /** @var modPluginEvent $binding */
    foreach ($modx->getCollection(modPluginEvent::class, ['event' => $oldName]) as $binding) {
        $pluginId = $binding->get('pluginid');
        $exists = $modx->getObject(modPluginEvent::class, ['pluginid' => $pluginId, 'event' => $newName]);
        if (!$exists) {
            $newBinding = $modx->newObject(modPluginEvent::class);
            $newBinding->fromArray([
                'pluginid' => $pluginId,
                'event' => $newName,
                'priority' => $binding->get('priority'),
                'propertyset' => $binding->get('propertyset'),
            ]);
            $newBinding->save();
        }
        $binding->remove();
    }

    /** @var modEvent $oldEvent */
    $oldEvent = $modx->getObject(modEvent::class, ['name' => $oldName]);
    if ($oldEvent && $oldEvent->remove()) {
        $this->runner->addResult(
            modInstallRunner::RESULT_SUCCESS,
            sprintf($messageTemplate, 'ok', 'Event `' . $oldName . '` removed.')
        );
    }
}
