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
namespace MODX\Revolution\Tests\Model\Dashboard;


use MODX\Revolution\modDashboardWidget;
use MODX\Revolution\modManagerController;
use MODX\Revolution\modSnippet;
use MODX\Revolution\MODxTestCase;

/**
 * Tests related to the modDashboardSnippetWidget and modDashboardPhpWidget classes.
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group Dashboard
 * @group modDashboardWidgetProperties
 */
class modDashboardWidgetPropertiesTest extends MODxTestCase
{
    /** @var modDashboardWidget $widget */
    public $widget;

    /** @var modSnippet $snippet */
    public $snippet;

    /**
     * Load some utility classes this case uses
     *
     * @before
     * @return void
     * @throws \xPDO\xPDOException
     */
    public function setUpFixtures()
    {
        parent::setUpFixtures();
        require_once MODX_MANAGER_PATH . 'controllers/default/welcome.class.php';

        $this->widget = $this->modx->newObject(modDashboardWidget::class);
        $this->widget->fromArray([
            'name' => 'w_test_properties',
            'description' => 'w_test_properties_desc',
            'type' => 'snippet',
            'size' => 'half',
            'content' => 'dashboard-widget-properties-test',
            'properties' => ['widget_foo' => 'widget-bar-value'],
            'namespace' => 'core',
            'lexicon' => 'core:dashboards',
        ]);
        $this->widget->save();

        $this->snippet = $this->modx->newObject(modSnippet::class);
        $this->snippet->fromArray([
            'name' => 'dashboard-widget-properties-test',
            'snippet' => 'return isset($scriptProperties["widget_foo"]) ? $scriptProperties["widget_foo"] : "missing";',
            'static' => false,
        ]);
        $this->snippet->save();
    }

    /**
     * Remove fixtures created for these tests
     *
     * @after
     * @return void
     */
    public function tearDownFixtures()
    {
        if ($this->snippet instanceof modSnippet) {
            $this->snippet->remove();
        }
        if ($this->widget instanceof modDashboardWidget) {
            $this->widget->remove();
        }
        parent::tearDownFixtures();
    }

    /**
     * Get a fake running welcome controller
     *
     * @return modManagerController
     */
    protected function getController()
    {
        return new \WelcomeManagerController($this->modx, [
            'namespace' => 'core',
            'namespace_name' => 'core',
            'namespace_path' => MODX_MANAGER_PATH,
            'lang_topics' => 'dashboards',
            'controller' => 'system/dashboards',
        ]);
    }

    /**
     * Widget properties must be passed to a snippet widget as script properties
     */
    public function testSnippetWidgetReceivesWidgetProperties()
    {
        $output = $this->widget->getContent($this->getController());
        $this->assertStringContainsString('widget-bar-value', $output);
    }

    /**
     * Widget properties must be passed to a PHP widget as script properties
     */
    public function testPhpWidgetReceivesWidgetProperties()
    {
        $this->widget->fromArray([
            'type' => 'php',
            'content' => 'return isset($scriptProperties["widget_foo"]) ? $scriptProperties["widget_foo"] : "missing";',
        ]);
        $output = $this->widget->getContent($this->getController());
        $this->assertStringContainsString('widget-bar-value', $output);
    }

    /**
     * Widget properties must be passed in the same ORM format the manager form saves
     */
    public function testWidgetReceivesOrmFormattedProperties()
    {
        $this->widget->fromArray([
            'properties' => [
                'widget_foo' => [
                    'name' => 'widget_foo',
                    'desc' => '',
                    'type' => 'textfield',
                    'options' => [],
                    'value' => 'orm-formatted-value',
                ],
            ],
        ]);
        $this->widget->save();
        $output = $this->widget->getContent($this->getController());
        $this->assertStringContainsString('orm-formatted-value', $output);
    }

    /**
     * Widget properties must override the snippet's own properties
     */
    public function testWidgetPropertiesOverrideSnippetProperties()
    {
        $this->snippet->set('properties', [
            'widget_foo' => [
                'name' => 'widget_foo',
                'desc' => '',
                'type' => 'textfield',
                'options' => [],
                'value' => 'snippet-value',
            ],
        ]);
        $this->snippet->save();
        $output = $this->widget->getContent($this->getController());
        $this->assertStringContainsString('widget-bar-value', $output);
        $this->assertStringNotContainsString('snippet-value', $output);
    }

    /**
     * The controller must still be available to snippet widgets
     */
    public function testSnippetWidgetReceivesController()
    {
        $controller = $this->getController();
        $snippetCode = 'return isset($scriptProperties["controller"])'
            . ' && $scriptProperties["controller"] instanceof \MODX\Revolution\modManagerController'
            . ' ? "controller-ok" : "controller-missing";';
        $this->snippet->set('snippet', $snippetCode);
        $this->snippet->save();
        $output = $this->widget->getContent($controller);
        $this->assertStringContainsString('controller-ok', $output);
    }

    /**
     * A widget property named "controller" must not replace the real controller
     */
    public function testWidgetPropertyCannotOverrideController()
    {
        $this->widget->set('properties', ['controller' => 'evil-controller']);
        $this->widget->save();
        $snippetCode = 'return isset($scriptProperties["controller"])'
            . ' && $scriptProperties["controller"] instanceof \MODX\Revolution\modManagerController'
            . ' ? "controller-ok" : "controller-missing";';
        $this->snippet->set('snippet', $snippetCode);
        $this->snippet->save();
        $output = $this->widget->getContent($this->getController());
        $this->assertStringContainsString('controller-ok', $output);
    }

    /**
     * Widget properties must not leak between widget instances
     */
    public function testWidgetPropertiesDoNotLeakBetweenWidgets()
    {
        $otherWidget = $this->modx->newObject(modDashboardWidget::class);
        $otherWidget->fromArray([
            'name' => 'w_test_properties_other',
            'type' => 'snippet',
            'content' => 'dashboard-widget-properties-test',
            'properties' => ['widget_foo' => 'other-value'],
            'namespace' => 'core',
            'lexicon' => 'core:dashboards',
        ]);
        $output = $otherWidget->getContent($this->getController());
        $this->assertStringContainsString('other-value', $output);
        $this->assertStringNotContainsString('widget-bar-value', $output);
    }
}
