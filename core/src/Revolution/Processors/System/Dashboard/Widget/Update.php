<?php
/*
 * This file is part of MODX Revolution.
 *
 * Copyright (c) MODX, LLC. All Rights Reserved.
 *
 * For complete copyright and license information, see the COPYRIGHT and LICENSE
 * files found in the top-level directory of this distribution.
 */

namespace MODX\Revolution\Processors\System\Dashboard\Widget;

use MODX\Revolution\modDashboardWidget;
use MODX\Revolution\Processors\Model\UpdateProcessor;

/**
 * Updates a Dashboard Widget
 * @param integer $id The ID of the dashboard widget
 * @package MODX\Revolution\Processors\System\Dashboard\Widget
 */
class Update extends UpdateProcessor
{
    public $classKey = modDashboardWidget::class;
    public $languageTopics = ['dashboards'];
    public $permission = 'dashboards';
    public $objectType = 'widget';

    /**
     * @return bool
     */
    public function beforeSet()
    {
        $properties = $this->getProperty('properties');
        if ($properties !== null) {
            if (is_string($properties)) {
                if ($properties === '') {
                    $properties = null;
                } else {
                    $decoded = json_decode($properties, true);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        /* Invalid JSON: leave the stored properties untouched. */
                        return parent::beforeSet();
                    }
                    $properties = $decoded;
                }
            }
            $this->setProperty('properties', $properties);
        }

        return parent::beforeSet();
    }

}
