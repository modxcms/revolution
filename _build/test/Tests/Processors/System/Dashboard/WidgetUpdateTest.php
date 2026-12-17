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
namespace MODX\Revolution\Tests\Processors\System\Dashboard;


use MODX\Revolution\modDashboardWidget;
use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Processors\System\Dashboard\Widget\Update;

/**
 * Tests related to system/dashboard/widget/ processors
 *
 * @package modx-test
 * @subpackage modx
 * @group Processors
 * @group System
 * @group Dashboard
 * @group DashboardWidgetProcessors
 */
class WidgetUpdateTest extends MODxTestCase
{
    /** @var modDashboardWidget $widget */
    public $widget;

    /**
     * Setup fixtures before each test.
     *
     * @before
     * @return void
     * @throws \xPDO\xPDOException
     */
    public function setUpFixtures()
    {
        parent::setUpFixtures();
        $this->widget = $this->modx->newObject(modDashboardWidget::class);
        $this->widget->fromArray([
            'name' => 'UnitTestWidget',
            'type' => 'snippet',
            'content' => 'UnitTestSnippet',
            'properties' => ['foo' => 'bar'],
            'namespace' => 'core',
            'lexicon' => 'core:dashboards',
        ]);
        $this->widget->save();
    }

    /**
     * Cleanup data after each test.
     *
     * @after
     * @return void
     */
    public function tearDownFixtures()
    {
        if ($this->widget instanceof modDashboardWidget) {
            $this->widget->remove();
        }
        $this->modx->error->reset();
        parent::tearDownFixtures();
    }

    /**
     * Widget properties submitted as JSON must be stored decoded
     */
    public function testUpdateWidgetProperties()
    {
        $result = $this->modx->runProcessor(Update::class, [
            'id' => $this->widget->get('id'),
            'properties' => '{"foo":"baz","new":"value"}',
        ]);
        $this->assertTrue($this->checkForSuccess($result), $result->getMessage());
        $widget = $this->modx->getObject(modDashboardWidget::class, $this->widget->get('id'));
        $this->assertEquals(['foo' => 'baz', 'new' => 'value'], $widget->get('properties'));
    }

    /**
     * Clearing the properties in the widget form must clear them in the database
     */
    public function testUpdateWidgetClearsProperties()
    {
        $result = $this->modx->runProcessor(Update::class, [
            'id' => $this->widget->get('id'),
            'properties' => [],
        ]);
        $this->assertTrue($this->checkForSuccess($result), $result->getMessage());
        $widget = $this->modx->getObject(modDashboardWidget::class, $this->widget->get('id'));
        $this->assertEmpty($widget->get('properties'));
    }

    /**
     * An empty properties value must clear the stored properties instead of keeping them
     */
    public function testUpdateWidgetClearsPropertiesWithEmptyString()
    {
        $result = $this->modx->runProcessor(Update::class, [
            'id' => $this->widget->get('id'),
            'properties' => '',
        ]);
        $this->assertTrue($this->checkForSuccess($result), $result->getMessage());
        $widget = $this->modx->getObject(modDashboardWidget::class, $this->widget->get('id'));
        $this->assertEmpty($widget->get('properties'));
    }

    /**
     * Invalid JSON must not wipe the stored properties
     */
    public function testUpdateWidgetKeepsPropertiesOnInvalidJson()
    {
        $result = $this->modx->runProcessor(Update::class, [
            'id' => $this->widget->get('id'),
            'properties' => 'not-valid-json',
        ]);
        $this->assertTrue($this->checkForSuccess($result), $result->getMessage());
        $widget = $this->modx->getObject(modDashboardWidget::class, $this->widget->get('id'));
        $this->assertEquals(['foo' => 'bar'], $widget->get('properties'));
    }
}
