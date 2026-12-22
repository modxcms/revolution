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

use MODX\Revolution\modResource;
use MODX\Revolution\modTemplate;
use MODX\Revolution\MODxTestCase;

/**
 * Tests for modTemplate::getChildTemplateId().
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group Element
 * @group modElement
 * @group modTemplate
 */
class modTemplateChildTemplateTest extends MODxTestCase
{
    /** @var modTemplate|null */
    private $parentTemplate = null;

    /** @var modTemplate|null */
    private $childTemplate = null;

    /**
     * @before
     */
    public function setUpFixtures()
    {
        parent::setUpFixtures();
        $this->removeFixtures();
        $this->childTemplate = $this->createTemplate('Unit Test ChildTemplate Child');
        $this->parentTemplate = $this->createTemplate('Unit Test ChildTemplate Parent', [
            'childTemplate' => [
                'name' => 'childTemplate',
                'desc' => 'Default template for child resources',
                'xtype' => 'textfield',
                'value' => $this->childTemplate->get('id'),
            ],
        ]);
    }

    /**
     * @after
     */
    public function tearDownFixtures()
    {
        $this->removeFixtures();
        parent::tearDownFixtures();
    }

    private function removeFixtures()
    {
        $this->modx->removeCollection(modTemplate::class, ['templatename:LIKE' => 'Unit Test ChildTemplate%']);
    }

    private function createTemplate($name, array $properties = [])
    {
        $template = $this->modx->newObject(modTemplate::class);
        $template->fromArray(['templatename' => $name, 'content' => '<p>' . $name . '</p>'], '', true);
        if (!empty($properties)) {
            $template->set('properties', $properties);
        }
        $this->assertTrue($template->save(), 'Could not create the test template.');
        return $template;
    }

    private function createParentResource($templateId, $id = 1)
    {
        $parent = $this->modx->newObject(modResource::class);
        $parent->fromArray([
            'id' => $id,
            'pagetitle' => 'Unit Test ChildTemplate Parent Resource',
            'template' => $templateId,
        ], '', true);
        return $parent;
    }

    /**
     * The childTemplate property of the parent template is returned.
     */
    public function testChildTemplatePropertyIsResolved()
    {
        $parent = $this->createParentResource($this->parentTemplate->get('id'));

        $this->assertSame(
            (int) $this->childTemplate->get('id'),
            modTemplate::getChildTemplateId($parent)
        );
    }

    /**
     * A scalar property value is accepted as well.
     */
    public function testScalarPropertyValueIsResolved()
    {
        $scalarTemplate = $this->createTemplate('Unit Test ChildTemplate Scalar', [
            'childTemplate' => [
                'name' => 'childTemplate',
                'desc' => '',
                'xtype' => 'textfield',
                'value' => $this->childTemplate->get('id'),
            ],
        ]);
        $parent = $this->createParentResource($scalarTemplate->get('id'));

        $this->assertSame(
            (int) $this->childTemplate->get('id'),
            modTemplate::getChildTemplateId($parent)
        );
    }

    /**
     * A parent without an id (root/context creation) does not resolve a child template.
     */
    public function testRootParentIsIgnored()
    {
        $parent = $this->createParentResource($this->parentTemplate->get('id'), 0);

        $this->assertSame(0, modTemplate::getChildTemplateId($parent));
    }

    /**
     * A parent resource without a template does not resolve a child template.
     */
    public function testParentWithoutTemplateIsIgnored()
    {
        $parent = $this->createParentResource(0);

        $this->assertSame(0, modTemplate::getChildTemplateId($parent));
    }

    /**
     * Invalid childTemplate values fall back to 0.
     *
     * @param mixed $value
     * @dataProvider providerInvalidValues
     */
    public function testInvalidValuesAreIgnored($value)
    {
        $template = $this->createTemplate('Unit Test ChildTemplate Invalid', [
            'childTemplate' => [
                'name' => 'childTemplate',
                'desc' => '',
                'xtype' => 'textfield',
                'value' => $value,
            ],
        ]);
        $parent = $this->createParentResource($template->get('id'));

        $this->assertSame(0, modTemplate::getChildTemplateId($parent));
    }

    /**
     * @return array
     */
    public static function providerInvalidValues()
    {
        return [
            'empty string' => [''],
            'zero' => ['0'],
            'non numeric' => ['not-a-template'],
            'array value' => [['3', '4']],
            'missing template' => [999999],
        ];
    }
}
