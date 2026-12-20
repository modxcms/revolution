<?php

/*
 * This file is part of the MODX Revolution package.
 *
 * Copyright (c) MODX, LLC
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace MODX\Revolution\Processors\Element;

use MODX\Revolution\modCategory;
use MODX\Revolution\modElement;
use MODX\Revolution\Processors\Model\UpdateProcessor;
use MODX\Revolution\modTemplate;

/**
 * Abstract class for Update Element processors. To be extended for each derivative element type.
 *
 * @abstract
 *
 * @package MODX\Revolution\Processors\Element
 */
abstract class Update extends UpdateProcessor
{
    public $previousCategory;
    /** @var modElement $object */
    public $object;
    /** @var bool Whether the static source identity changed (path, source or static flag); triggers a manager reload */
    protected bool $staticFileChanged = false;

    /** @var array Fields returned to the manager after an update */
    protected array $cleanupFields = ['id', 'description', 'locked', 'category', 'content'];

    public function beforeSet()
    {
        // Make sure the element isn't locked
        if ($this->object->get('locked') && !$this->modx->hasPermission('edit_locked')) {
            return $this->modx->lexicon($this->objectType . '_err_locked');
        }

        return parent::beforeSet();
    }

    public function beforeSave()
    {
        $locked = $this->getProperty('locked');
        if (!is_null($locked)) {
            $this->object->set('locked', (bool)$locked);
        }

        /* make sure a name was specified */
        $nameField = $this->classKey === modTemplate::class ? 'templatename' : 'name';
        $name = $this->getProperty($nameField, '');

        if (empty($name)) {
            $this->addFieldError($nameField, $this->modx->lexicon($this->objectType . '_err_ns_name'));
        } elseif ($this->alreadyExists($name)) {
            /* if changing name, but new one already exists */
            $this->modx->error->addField(
                $nameField,
                $this->modx->lexicon($this->objectType . '_err_ae', ['name' => $name])
            );
        }

        /* category */
        $category = $this->object->get('category');
        $this->previousCategory = $category;
        if (!empty($category)) {
            $category = $this->modx->getObject(modCategory::class, ['id' => $category]);
            if (empty($category)) {
                $this->addFieldError('category', $this->modx->lexicon('category_err_nf'));
            }
        }

        /* can't change content if static source is not writable */
        if ($this->object->staticContentChanged()) {
            if (!$this->object->isStaticSourceMutable()) {
                $this->addFieldError('static_file', $this->modx->lexicon('element_static_source_immutable'));
            } elseif (!$this->object->isStaticSourceValidPath()) {
                $this->addFieldError('static_file', $this->modx->lexicon('element_static_source_protected_invalid'));
            }
        }

        /* Reload manager form when static source identity changes (path, media source, or static flag). */
        $this->staticFileChanged = $this->object->staticSourceChanged() || $this->object->isDirty('static');

        return !$this->hasErrors();
    }

    public function alreadyExists($name)
    {
        $nameField = $this->classKey === modTemplate::class ? 'templatename' : 'name';

        return $this->modx->getCount($this->classKey, [
                'id:!=' => $this->object->get('id'),
                $nameField => $name,
            ]) > 0;
    }

    public function afterSave()
    {
        if ($this->getProperty('clearCache', true)) {
            $this->modx->cacheManager->refresh();
        }
    }

    /**
     * Build success payload shared by all element Update processors.
     * Subclasses must use this so static_file_changed is never dropped.
     *
     * @param array $fields Object fields to include
     * @return array
     */
    protected function getCleanupData(array $fields): array
    {
        return array_merge($this->object->get($fields), [
            'previous_category' => $this->previousCategory,
            'static_file_changed' => $this->staticFileChanged,
        ]);
    }

    public function cleanup()
    {
        $fields = $this->cleanupFields;
        $fields[] = ($this->classKey == modTemplate::class ? 'templatename' : 'name');

        return $this->success('', $this->getCleanupData($fields));
    }
}
