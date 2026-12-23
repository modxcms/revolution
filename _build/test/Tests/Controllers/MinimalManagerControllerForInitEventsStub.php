<?php

/*
 * This file is part of the MODX Revolution package.
 *
 * Copyright (c) MODX, LLC
 *
 * For the complete copyright and license information, see the COPYRIGHT and LICENSE
 * files found in the top-level directory of this distribution.
 */

namespace MODX\Revolution\Tests\Controllers;

use MODX\Revolution\modManagerController;

/**
 * Minimal concrete controller so modManagerController::render() can be exercised.
 *
 * @internal
 */
final class MinimalManagerControllerForInitEventsStub extends modManagerController
{
    public function checkPermissions()
    {
        return true;
    }

    public function process(array $scriptProperties = [])
    {
        return [];
    }

    public function getPageTitle()
    {
        return '';
    }

    public function loadCustomCssJs()
    {
    }

    public function getTemplateFile()
    {
        return '';
    }
}
