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

namespace MODX\Revolution\Tests\Model;

use MODX\Revolution\modSystemEvent;
use MODX\Revolution\MODxTestCase;

/**
 * Tests for the event state handling in modX::invokeEvent().
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group modX
 * @group invokeEvent
 */
class modXInvokeEventTest extends MODxTestCase
{
    /** @var int Next plugin id; a random base keeps runs apart because the script cache is keyed by id. */
    private static $pluginId = 0;

    /** @var int[] Plugin ids registered by the current test, used to clean the script cache. */
    private $usedPluginIds = [];

    /** @var array|null */
    private $savedEventMap = null;

    /** @var array|null */
    private $savedPluginCache = null;

    /** @var modSystemEvent|null */
    private $savedEvent = null;

    /**
     * @before
     */
    public function setUpFixtures()
    {
        parent::setUpFixtures();
        if (self::$pluginId === 0) {
            self::$pluginId = 900000000 + random_int(0, 99999999);
        }
        $this->usedPluginIds = [];
        $this->savedEventMap = $this->modx->eventMap;
        $this->savedPluginCache = $this->modx->pluginCache;
        $this->savedEvent = $this->modx->event;
        $this->modx->eventMap = [];
        $this->modx->pluginCache = [];
        $this->modx->event = null;
    }

    /**
     * @after
     */
    public function tearDownFixtures()
    {
        $cachePath = $this->modx->getCachePath();
        foreach ($this->usedPluginIds as $id) {
            @unlink($cachePath . 'includes/elements/modx/revolution/modplugin/' . $id . '.include.cache.php');
            @unlink($cachePath . 'scripts/elements/modx/revolution/modplugin/' . $id . '.cache.php');
        }
        $this->modx->eventMap = $this->savedEventMap;
        $this->modx->pluginCache = $this->savedPluginCache;
        $this->modx->event = $this->savedEvent;
        parent::tearDownFixtures();
    }

    /**
     * Registers plugins for an event without touching the database.
     *
     * @param string $eventName
     * @param array $plugins Plugin code, executed in order.
     */
    private function registerPlugins($eventName, array $plugins)
    {
        $this->modx->eventMap[$eventName] = [];
        foreach ($plugins as $code) {
            $id = ++self::$pluginId;
            $this->usedPluginIds[] = $id;
            $this->modx->eventMap[$eventName][$id] = '';
            $this->modx->pluginCache[$id] = [
                'id' => $id,
                'name' => 'TestPlugin' . $id,
                'plugincode' => $code,
                'disabled' => 0,
                'properties' => null,
            ];
        }
    }

    /**
     * returnedValues set by one plugin are visible to the next one and after the event.
     */
    public function testReturnedValuesSurviveLoopAndEvent()
    {
        $this->registerPlugins('OnTestReturnedValues', [
            '$modx->event->returnedValues = ["a" => "A"];',
            '$modx->event->returnedValues["b"] = $modx->event->returnedValues["a"] . "B";',
        ]);

        $this->modx->invokeEvent('OnTestReturnedValues');

        $this->assertSame(['a' => 'A', 'b' => 'AB'], $this->modx->event->returnedValues);
    }

    /**
     * A plugin can still reset returnedValues for the following plugins.
     */
    public function testPluginCanResetReturnedValues()
    {
        $this->registerPlugins('OnTestReset', [
            '$modx->event->returnedValues = ["a" => "A"];',
            '$modx->event->returnedValues = null;',
            '$modx->event->returnedValues = $modx->event->returnedValues === null ? "was null" : "not null";',
        ]);

        $this->modx->invokeEvent('OnTestReset');

        $this->assertSame('was null', $this->modx->event->returnedValues);
    }

    /**
     * A plugin calling a nested event gets its own event back afterwards.
     */
    public function testNestedInvokeEventKeepsOuterEvent()
    {
        $this->registerPlugins('OnTestInner', [
            '$modx->event->returnedValues["inner"] = true;',
        ]);
        $this->registerPlugins('OnTestOuter', [
            '$modx->event->returnedValues["outerA"] = true;'
            . '$modx->invokeEvent("OnTestInner");'
            . '$modx->event->returnedValues["afterName"] = $modx->event->name;',
        ]);

        $this->modx->invokeEvent('OnTestOuter');

        $this->assertSame('OnTestOuter', $this->modx->event->returnedValues['afterName']);
        $this->assertArrayHasKey('outerA', $this->modx->event->returnedValues);
        $this->assertArrayNotHasKey('inner', $this->modx->event->returnedValues);
    }

    /**
     * _output is isolated per plugin while the event object is shared.
     */
    public function testOutputIsPerPlugin()
    {
        $this->registerPlugins('OnTestOutput', [
            '$modx->event->output("one");',
            '$modx->event->output("two");',
        ]);

        $results = $this->modx->invokeEvent('OnTestOutput');

        $this->assertSame(['one', 'two'], $results);
        $this->assertSame('two', $this->modx->event->_output);
    }

    /**
     * stopPropagation() still prevents the remaining plugins from running.
     */
    public function testStopPropagationStopsFollowingPlugins()
    {
        $this->registerPlugins('OnTestPropagate', [
            '$modx->event->stopPropagation();',
            '$modx->event->returnedValues = "second ran";',
        ]);

        $this->modx->invokeEvent('OnTestPropagate');

        $this->assertNull($this->modx->event->returnedValues);
    }

    /**
     * A disabled plugin does not clear values set by an earlier plugin.
     */
    public function testDisabledPluginDoesNotClearReturnedValues()
    {
        $this->registerPlugins('OnTestDisabled', [
            '$modx->event->returnedValues = "from first";',
        ]);
        $id = ++self::$pluginId;
        $this->usedPluginIds[] = $id;
        $this->modx->eventMap['OnTestDisabled'][$id] = '';
        $this->modx->pluginCache[$id] = [
            'id' => $id,
            'name' => 'DisabledPlugin' . $id,
            'plugincode' => '',
            'disabled' => 1,
            'properties' => null,
        ];

        $this->modx->invokeEvent('OnTestDisabled');

        $this->assertSame('from first', $this->modx->event->returnedValues);
    }

    /**
     * Values from one event do not leak into the next event.
     */
    public function testReturnedValuesDoNotLeakBetweenEvents()
    {
        $this->registerPlugins('OnTestFirst', [
            '$modx->event->returnedValues = "first";',
        ]);
        $this->registerPlugins('OnTestSecond', [
            '$modx->event->returnedValues = $modx->event->returnedValues === null ? "clean" : "leaked";',
        ]);

        $this->modx->invokeEvent('OnTestFirst');
        $this->modx->invokeEvent('OnTestSecond');

        $this->assertSame('clean', $this->modx->event->returnedValues);
    }

    /**
     * An event without plugins still exposes a fresh event object.
     */
    public function testEventIsExposedForEventsWithoutPlugins()
    {
        $this->modx->eventMap['OnTestEmpty'] = [];

        $this->modx->invokeEvent('OnTestEmpty');

        $this->assertInstanceOf(modSystemEvent::class, $this->modx->event);
        $this->assertSame('OnTestEmpty', $this->modx->event->name);
        $this->assertNull($this->modx->event->returnedValues);
    }
}
