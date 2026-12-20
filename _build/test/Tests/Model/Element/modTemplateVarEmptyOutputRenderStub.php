<?php

/*
 * This file is part of the MODX Revolution package.
 *
 * Copyright (c) MODX, LLC
 *
 * For complete copyright and license information, see the COPYRIGHT and LICENSE
 * files found in the top-level directory of this distribution.
 *
 * @package modx-test
 */

namespace MODX\Revolution\Tests\Model\Element;

use MODX\Revolution\modTemplateVarOutputRender;

/**
 * Output render stub that returns an empty string.
 *
 * @package modx-test
 */
class modTemplateVarEmptyOutputRenderStub extends modTemplateVarOutputRender
{
    public function process($value, array $params = [])
    {
        return '';
    }
}
