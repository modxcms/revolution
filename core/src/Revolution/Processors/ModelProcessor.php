<?php
/*
 * This file is part of the MODX Revolution package.
 *
 * Copyright (c) MODX, LLC
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace MODX\Revolution\Processors;


use MODX\Revolution\modAccessibleObject;
use xPDO\Om\xPDOObject;

/**
 * Base class for model-specific processors, simplifying any interactions with your xPDO model objects.
 *
 * @abstract
 *
 * @package MODX\Revolution
 */
abstract class ModelProcessor extends Processor
{
    /** @var xPDOObject|modAccessibleObject $object The object being grabbed */
    public $object;
    /** @var string $objectType The object "type", this will be used in various lexicon error strings */
    public $objectType = 'object';
    /** @var string $classKey The class key of the Object to iterate */
    public $classKey;
    /** @var string $primaryKeyField The primary key field to grab the object by */
    public $primaryKeyField = 'id';
    /** @var array $languageTopics An array of language topics to load */
    public $languageTopics = [];

    public function checkPermissions()
    {
        return !empty($this->permission) ? $this->modx->hasPermission($this->permission) : true;
    }

    public function getLanguageTopics()
    {
        return $this->languageTopics;
    }

    /**
     * Invoke a save event for an object and collect the output of its plugins.
     *
     * A non-empty return value is the concatenated plugin output and means the
     * save should be prevented.
     *
     * @param string $eventName The event to invoke.
     * @param xPDOObject $object The object being saved.
     * @param string $mode The event mode, one of the modSystemEvent::MODE_* constants.
     * @param mixed $primaryKeyValue The primary key value, 0 before the object is saved.
     * @param array|null $data Optional data snapshot to pass to the event.
     * @return boolean|string False when nothing prevented the save.
     */
    protected function invokeSaveEvent($eventName, &$object, $mode, $primaryKeyValue, $data = null)
    {
        $preventSave = false;
        if (!empty($eventName)) {
            $params = [
                'mode' => $mode,
                $this->primaryKeyField => $primaryKeyValue,
                $this->objectType => &$object,
                'object' => &$object,
            ];
            if ($data !== null) {
                $params['data'] = $data;
            }
            $results = $this->modx->invokeEvent($eventName, $params);
            if (is_array($results)) {
                foreach ($results as $msg) {
                    if (!empty($msg)) {
                        $preventSave .= $msg . "\n";
                    }
                }
            } else {
                $preventSave = $results;
            }
        }

        return $preventSave;
    }
}
