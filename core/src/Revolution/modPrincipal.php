<?php

namespace MODX\Revolution;

use xPDO\Om\xPDOSimpleObject;
use xPDO\xPDO;

/**
 * Represents a person or system that will access modX.
 *
 * {@internal Implement a derivative to define the behavior and attributes of
 * an actual user or system that is intended to access modX or a modX service.}
 *
 * @abstract
 * @package MODX\Revolution
 */
abstract class modPrincipal extends xPDOSimpleObject
{
    /**
     * Classes that can hold ACL rows for a principal when none is configured in principal_targets.
     */
    private const DEFAULT_PRINCIPAL_TARGETS = [
        modAccessContext::class,
        modAccessResourceGroup::class,
        modAccessCategory::class,
        \MODX\Revolution\Sources\modAccessMediaSource::class,
        modAccessNamespace::class,
    ];

    /** @var modX|xPDO $xpdo */
    public $xpdo;

    /**
     * Stores a collection of key-value pairs identifying policy authority.
     *
     * @var array
     * @access protected
     */
    protected $_attributes = [];

    /**
     * Overrides xPDOObject::remove to delete ACL records before removing the principal.
     *
     * modAccess is abstract and has no table, so xPDO cannot cascade-delete it; the ACL
     * rows are removed from every concrete modAccess table instead. The whole operation
     * runs in a transaction that is only owned by the outermost remove() call, since
     * removing a user group cascades into its child groups.
     *
     * {@inheritDoc}
     */
    public function remove(array $ancestors = [])
    {
        $principalId = (int) $this->get('id');
        if (!$principalId) {
            return parent::remove($ancestors);
        }

        $ownsTransaction = !($this->xpdo->pdo && $this->xpdo->pdo->inTransaction());
        if ($ownsTransaction && !$this->xpdo->beginTransaction()) {
            return false;
        }

        try {
            $principalClasses = $this->getPrincipalClasses();
            foreach ($this->getPrincipalRemovalTargets() as $target) {
                $fields = $this->xpdo->getFields($target);
                if (
                    !is_array($fields)
                    || !array_key_exists('principal_class', $fields)
                    || !array_key_exists('principal', $fields)
                ) {
                    continue;
                }
                if (empty($this->xpdo->getTableName($target))) {
                    continue;
                }
                $removed = $this->xpdo->removeCollection($target, [
                    'principal_class:IN' => $principalClasses,
                    'principal' => $principalId,
                ]);
                if ($removed === false) {
                    if ($ownsTransaction) {
                        $this->xpdo->rollBack();
                    }
                    return false;
                }
            }

            if (!parent::remove($ancestors)) {
                if ($ownsTransaction) {
                    $this->xpdo->rollBack();
                }
                return false;
            }

            if ($ownsTransaction && !$this->xpdo->commit()) {
                $this->xpdo->rollBack();
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            if ($ownsTransaction && $this->xpdo->pdo && $this->xpdo->pdo->inTransaction()) {
                $this->xpdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Class names a principal can be stored under in an ACL's principal_class column.
     *
     * Objects are instantiated as platform subclasses (e.g. MODX\Revolution\mysql\modUserGroup)
     * while ACL rows store the domain class, optionally a derivative recorded in class_key.
     * Ancestors are included so ACL rows written for a parent or derivative class still match.
     *
     * @return string[]
     */
    protected function getPrincipalClasses(): array
    {
        $classes = [];
        $classKey = (string) $this->get('class_key');
        if ($classKey !== '') {
            $classes[$classKey] = $classKey;
        }
        $platformNamespace = '\\' . $this->xpdo->getOption('dbtype') . '\\';
        $domainClass = str_replace($platformNamespace, '\\', get_class($this));
        $classes[$domainClass] = $domainClass;
        foreach ($this->xpdo->getAncestry($domainClass) as $ancestor) {
            if ($ancestor !== modPrincipal::class && is_subclass_of($ancestor, modPrincipal::class)) {
                $classes[$ancestor] = $ancestor;
            }
        }

        return array_values($classes);
    }

    /**
     * Every concrete ACL class, plus any extra class configured in principal_targets.
     *
     * @return string[]
     */
    protected function getPrincipalRemovalTargets(): array
    {
        $targets = $this->xpdo->getDescendants(modAccess::class);
        if (!is_array($targets)) {
            $targets = [];
        }

        return array_values(array_unique(array_merge(
            self::DEFAULT_PRINCIPAL_TARGETS,
            $targets,
            $this->getConfiguredPrincipalTargets()
        )));
    }

    /**
     * ACL classes configured in the principal_targets setting.
     *
     * @return string[]
     */
    protected function getConfiguredPrincipalTargets(): array
    {
        $targets = array_map(
            'trim',
            explode(',', (string) $this->xpdo->getOption('principal_targets', null, ''))
        );

        return array_values(array_filter($targets, static function ($target) {
            return $target !== '';
        }));
    }

    /**
     * Load attributes of the principal that define access to secured objects.
     *
     * {@internal Implement this function in derivatives to control how your
     * user class uses the MODX ABAC (Attribute-Based Access Control) security
     * model}
     *
     * @abstract
     *
     * @param array   $target  The target modAccess classes to load attributes from.
     * @param string  $context Context to check within, defaults to current  context.
     * @param boolean $reload  If true, the attributes will be reloaded and the session updated.
     */
    public function loadAttributes($target, $context = '', $reload = false)
    {
        $this->_attributes = [];
    }

    /**
     * Get the attributes for this principal.
     *
     * @param array   $targets An array of target modAccess classes to load.
     * @param string  $context The context to check within. Defaults to active context.
     * @param boolean $reload  If true, the attributes will be reloaded and the session updated.
     *
     * @return array An array of attributes on the principal
     */
    public function getAttributes($targets = [], $context = '', $reload = false)
    {
        $context = !empty($context) ? $context : $this->xpdo->context->get('key');
        if (!is_array($targets) || empty($targets)) {
            $targets = $this->getConfiguredPrincipalTargets();
            if (empty($targets)) {
                $targets = self::DEFAULT_PRINCIPAL_TARGETS;
            }
        }
        $this->loadAttributes($targets, $context, $reload);

        return $this->_attributes[$context];
    }
}
