<?php

/*
 * This file is part of MODX Revolution.
 *
 * Copyright (c) MODX, LLC. All Rights Reserved.
 *
 * For complete copyright and license information, see the COPYRIGHT and LICENSE
 * files found in the top-level directory of this distribution.
 */

namespace MODX\Revolution\Processors\Security\Access;

use MODX\Revolution\modAccessContext;
use MODX\Revolution\Processors\Model\GetListProcessor;
use MODX\Revolution\modUserGroup;
use xPDO\Om\xPDOObject;
use xPDO\Om\xPDOQuery;

/**
 * Gets a list of ACLs.
 *
 * @param string $type The type of ACL object
 * @param string $target (optional) The target of the ACL. Defaults to 0.
 * @param string $principal_class The class_key for the principal. Defaults to modUserGroup.
 * @param string $principal (optional) The principal ID. Defaults to 0.
 * @param integer $start (optional) The record to start at. Defaults to 0.
 * @param integer $limit (optional) The number of records to limit to. Defaults to 10.
 * @param string $sort (optional) The column to sort by.
 * @param string $dir (optional) The direction of the sort. Defaults to ASC.
 * @package MODX\Revolution\Processors\Security\Access
 */
class GetList extends GetListProcessor
{
    public $permission = 'access_permissions';
    public $languageTopics = ['access'];
    public $defaultSortField = 'target';

    public $canCreate = false;
    public $canEdit = false;
    public $canRemove = false;
    protected $canEditGroups = false;
    protected $canEditPolicies = false;

    /**
     * @return bool|string|null
     */
    public function initialize()
    {
        $this->setDefaultProperties([
            'limit' => 10,
            'target' => 0,
            'principal_class' => modUserGroup::class,
            'principal' => 0,
        ]);

        $this->classKey = $this->getProperty('type');
        if (!$this->classKey) {
            return $this->modx->lexicon('access_type_err_ns');
        }

        $canManage = $this->modx->hasPermission('access_permissions');
        $this->canCreate = $canManage;
        $this->canEdit = $canManage;
        $this->canRemove = $canManage;
        $this->canEditGroups = $this->modx->hasPermission('usergroup_edit') && $this->modx->hasPermission('usergroup_save');
        $this->canEditPolicies = $this->modx->hasPermission('policy_edit') && $this->modx->hasPermission('policy_save');

        return parent::initialize();
    }

    /**
     * @param xPDOQuery $c
     * @return xPDOQuery
     */
    public function prepareQueryBeforeCount(xPDOQuery $c)
    {
        $c->select($this->modx->getSelectColumns($this->classKey, $c->getAlias()));

        if ($this->getProperty('target')) {
            $c->where(['target' => $this->getProperty('target')]);
        }

        $c->where(['principal_class' => $this->getProperty('principal_class')]);

        if ($this->getProperty('principal')) {
            $c->where(['principal' => $this->getProperty('principal')]);
        }

        return $c;
    }

    /**
     * @return array
     */
    public function getData()
    {
        $data = [];
        $limit = (int)$this->getProperty('limit');
        $start = (int)$this->getProperty('start');

        $c = $this->modx->newQuery($this->classKey);
        $c = $this->prepareQueryBeforeCount($c);
        $data['total'] = $this->modx->getCount($this->classKey, $c);

        $sort = $this->getProperty('sort');
        if ($sort) {
            $c->sortby($sort, $this->getProperty('dir'));
        }

        $sortArray = [
            'target' => 'ASC',
            'principal_class' => 'DESC',
            'principal' => 'ASC',
            'authority' => 'ASC',
            'policy' => 'ASC',
        ];
        foreach ($sortArray as $sortKey => $sortDir) {
            if ($sort !== $sortKey) {
                $c->sortby($sortKey, $sortDir);
            }
        }

        if ($limit > 0) {
            $c->limit($limit, $start);
        }

        $data['results'] = $this->modx->getCollectionGraph($this->classKey, '{"Target":{},"Policy":{}}', $c);

        return $data;
    }

    /**
     * @param xPDOObject $object
     * @return array
     */
    public function prepareRow(xPDOObject $object)
    {
        $principal = $this->modx->getObject($object->get('principal_class'), $object->get('principal'));
        if (!$principal) {
            $principal = $this->modx->newObject($object->get('principal_class'), ['name' => $this->getAnonymName()]);
        }

        $policyName = !empty($object->Policy) ? $object->Policy->get('name') : $this->modx->lexicon('no_policy_option');

        if ($object->Target) {
            $targetName = ($this->classKey === modAccessContext::class) ? $object->Target->get('key') : $object->Target->get('name');
        } else {
            $targetName = $this->getAnonymName();
        }

        $accessData = [
            'id' => $object->get('id'),
            'target' => $object->get('target'),
            'target_name' => $targetName,
            'principal_class' => $object->get('principal_class'),
            'principal' => $object->get('principal'),
            'principal_name' => $principal->get('name'),
            'authority' => $object->get('authority'),
            'policy' => $object->get('policy'),
            'policy_name' => $policyName,
        ];

        if (isset($object->_fieldMeta['context_key'])) {
            $accessData['context_key'] = $object->get('context_key');
        }

        // Prevent default Admin ACL from edit and remove
        if (($object->get('target') === 'mgr') && ($principal->get('name') === 'Administrator') && ($policyName === 'Administrator') && ($object->get('authority') === 0)) {
            $accessData['permissions'] = [];
            $accessData['isProtected'] = true;
        } else {
            $accessData['permissions'] = [
                'create' => $this->canCreate,
                'update' => $this->canEdit,
                'delete' => $this->canRemove
            ];
        }
        $accessData['canEditGroups'] = $this->canEditGroups;
        $accessData['canEditPolicies'] = $this->canEditPolicies;

        return $accessData;
    }

    /**
     * Return formatted and translated string for anonymous value.
     * @return string
     */
    protected function getAnonymName()
    {
        return '(' . $this->modx->lexicon('anonymous') . ')';
    }
}
