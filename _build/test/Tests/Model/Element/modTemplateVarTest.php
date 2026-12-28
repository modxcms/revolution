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


use MODX\Revolution\modAccessCategory;
use MODX\Revolution\modAccessPolicy;
use MODX\Revolution\modCategory;
use MODX\Revolution\modUserGroup;
use MODX\Revolution\modTemplateVar;
use MODX\Revolution\MODxTestCase;

/**
 * Tests related to the modTemplateVar class.
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group Element
 * @group modElement
 * @group modTemplateVar
 */
class modTemplateVarTest extends MODxTestCase {
    /** @var modTemplateVar $tv */
    public $tv;

    /**
     * Setup fixtures before each test.
     *
     * @before
     */
    public function setUpFixtures() {
        parent::setUpFixtures();
        $this->tv = $this->modx->newObject(modTemplateVar::class);
        $this->tv->fromArray([
            'id' => 12345,
            'name' => 'Unit Test Template Var',
            'caption' => 'UTTV',
            'description' => 'A template variable for unit testing.',
            'default_text' => '<p>Hello, [[+name]]!</p>',
            'category' => 0,
            'locked' => 0,
        ],'',true,true);
        $this->tv->setProperties(['name' => 'John']);
        $this->tv->setCacheable(false);
    }
    /**
     * Tear down fixtures after each test.
     *
     * @after
     */
    public function tearDownFixtures() {
        parent::tearDownFixtures();
        $this->tv = null;
    }

    /**
     * @return void
     */
    public function testGetContent() {
        $this->assertEquals($this->tv->get('default_text'),$this->tv->getContent());
    }

    /**
     * @param string $content
     * @dataProvider providerSetContent
     * @depends testGetContent
     */
    public function testSetContent($content) {
        $this->tv->setContent($content);
        $this->assertEquals($content,$this->tv->get('default_text'));
    }
    /**
     * @return array
     */
    public function providerSetContent() {
        return [
            ['Test content.'],
        ];
    }

    /**
     * @param string $expected
     * @param array $properties
     * @param null|string $content
     * @dataProvider providerProcess
     */
    public function testProcess($expected,array $properties = [],$content = null) {
        $result = $this->tv->process($properties,$content);
        $this->assertEquals($expected,$result);
    }
    /**
     * @return array
     */
    public function providerProcess() {
        return [
            ['<p>Hello, John!</p>'],
            ['<p>Hello, Mark!</p>', ['name' => 'Mark']],
            //array('<p>Having fun.</p>',array(),'<p>Having fun.</p>'),
            //array('<p>Test 1</p>',array('number' => 1),'<p>Test [[+number]]</p>'),
        ];
    }

    /**
     * Category policies must use the same class key as principal attributes.
     */
    public function testCategoryPolicyUsesNamespacedClassKey() {
        $objects = [];
        $previous = $this->modx->getOption('access_category_enabled', null, true);
        $this->modx->setOption('access_category_enabled', true);
        $create = function ($class, array $fields) use (&$objects) {
            $object = $this->modx->newObject($class);
            $object->fromArray($fields);
            $this->assertTrue($object->save());
            $objects[] = $object;
            return $object;
        };
        try {
            $name = 'TV category ACL test ' . uniqid();
            $category = $create(modCategory::class, ['category' => $name]);
            $policy = $create(modAccessPolicy::class, [
                'name' => $name,
                'data' => ['load' => true, 'view' => true],
            ]);
            $create(modAccessCategory::class, [
                'target' => $category->get('id'),
                'principal_class' => modUserGroup::class,
                'principal' => 0,
                'authority' => 9999,
                'policy' => $policy->get('id'),
                'context_key' => $this->modx->context->get('key'),
            ]);
            $this->tv->set('category', $category->get('id'));
            $policies = $this->tv->findPolicy();
            $this->assertArrayHasKey(modAccessCategory::class, $policies);
            $this->assertArrayHasKey($category->get('id'), $policies[modAccessCategory::class]);
        } finally {
            foreach (array_reverse($objects) as $object) {
                $object->remove();
            }
            $this->modx->setOption('access_category_enabled', $previous);
        }
    }
}
