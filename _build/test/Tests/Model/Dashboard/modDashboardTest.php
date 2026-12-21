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

use MODX\Revolution\modDashboard;
use MODX\Revolution\modDashboardWidget;
use MODX\Revolution\modDashboardWidgetPlacement;
use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Processors\System\Dashboard\Update;
use xPDO\xPDOException;

/**
 * Tests related to the modDashboard class.
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group Dashboard
 * @group modDashboard
 */
class modDashboardTest extends MODxTestCase
{
    /**
     * Load some utility classes this case uses
     *
     * @before
     * @return void
     * @throws xPDOException
     */
    public function setUpFixtures()
    {
        parent::setUpFixtures();
        require_once MODX_MANAGER_PATH . 'controllers/default/welcome.class.php';
    }

    /**
     * Ensure the static getDefaultDashboard method works, returning the default dashboard for the user
     */
    public function testGetDefaultDashboard()
    {
        /** @var modDashboard $dashboard */
        $dashboard = modDashboard::getDefaultDashboard($this->modx);
        $this->assertInstanceOf(modDashboard::class, $dashboard);
    }

    /**
     * Ensure the rendering of the dashboard works properly
     *
     * @medium
     */
    public function testRender()
    {
        $controller = $this->createWelcomeController();
        /** @var modDashboard $dashboard */
        $dashboard = modDashboard::getDefaultDashboard($this->modx);
        $output = $dashboard->render($controller);
        $this->assertNotEmpty($output);
    }

    /**
     * Regression test for #14753: widgets removed from a dashboard template (the user = 0
     * placements) must also be removed from the per-user placements that were copied when
     * the user loaded the customizable dashboard, and render() must stop showing them.
     *
     * This protects the removal sync shipped in #15390, so it passes on 3.x; the companion
     * test below covers the added-widget half and fails without the rank fix in
     * Update::setWidgets().
     *
     * The Default dashboard goes through the same Update::setWidgets() path as any other
     * dashboard, so an isolated dashboard is used instead of mutating the site's Default one.
     *
     * @medium
     */
    public function testRemovedWidgetsAreSyncedToTemplateAndUserPlacements()
    {
        $suffix = uniqid('dashboard_removal_', true);
        $dashboardId = null;
        $otherDashboardId = null;
        $widgetIds = [];

        try {
            [$dashboard, $widgetIds] = $this->createDashboardFixture($suffix, 2);
            $dashboardId = (int)$dashboard->get('id');
            $controller = $this->createWelcomeController();
            $userId = (int)$this->modx->user->get('id');
            $this->assertGreaterThan(0, $userId, 'A logged-in test user is required');
            $otherUserId = $userId + 1;

            $this->addPlacement($dashboardId, 0, $widgetIds[0], 0);
            $this->addPlacement($dashboardId, 0, $widgetIds[1], 1);

            $dashboard->render($controller);
            $this->assertCount(
                2,
                $this->getPlacements($dashboardId, $userId),
                'Rendering a customizable dashboard must copy the template placements to the user'
            );

            // A second user with their own copy of the same dashboard.
            $this->addPlacement($dashboardId, $otherUserId, $widgetIds[0], 0);
            $this->addPlacement($dashboardId, $otherUserId, $widgetIds[1], 1);

            // Another dashboard using the same widget must keep its placement.
            [$otherDashboard] = $this->createDashboardFixture($suffix . '_other', 0);
            $otherDashboardId = (int)$otherDashboard->get('id');
            $this->addPlacement($otherDashboardId, $userId, $widgetIds[1], 0);

            $result = $this->modx->runProcessor(Update::class, [
                'id' => $dashboardId,
                'name' => $dashboard->get('name'),
                'widgets' => json_encode([
                    ['widget' => $widgetIds[0], 'rank' => 0],
                ]),
            ]);
            $this->assertFalse($result->isError(), 'Dashboard update must succeed: ' . $result->getMessage());

            $templatePlacements = $this->getPlacements($dashboardId, 0);
            $this->assertCount(1, $templatePlacements, 'Template placements must match the submitted widgets');
            $this->assertSame($widgetIds[0], (int)$templatePlacements[0]->get('widget'));

            $userPlacements = $this->getPlacements($dashboardId, $userId);
            $this->assertCount(
                1,
                $userPlacements,
                'A widget removed from the template must be removed from the user placements too'
            );
            $this->assertSame($widgetIds[0], (int)$userPlacements[0]->get('widget'));

            $this->assertCount(
                1,
                $this->getPlacements($dashboardId, $otherUserId),
                'The removed widget must be removed for every user'
            );
            $this->assertCount(
                1,
                $this->getPlacements($otherDashboardId, $userId),
                'Placements of other dashboards must not be removed'
            );

            $reloaded = $this->modx->getObject(modDashboard::class, $dashboardId);
            $this->assertInstanceOf(modDashboard::class, $reloaded);
            $output = $reloaded->render($controller);
            $this->assertStringContainsString('Unit Test Widget 0', $output);
            $this->assertStringNotContainsString('Unit Test Widget 1', $output);
        } finally {
            $this->removeDashboardFixtures($otherDashboardId, []);
            $this->removeDashboardFixtures($dashboardId, $widgetIds);
        }
    }

    /**
     * Companion regression for #15390: a widget added to a dashboard template must be copied
     * to users that already have their own placements, using the rank from the template, and
     * must not disturb the rank of placements the user already customized.
     *
     * @medium
     */
    public function testAddedWidgetsAreSyncedToUserPlacementsWithTemplateRank()
    {
        $suffix = uniqid('dashboard_addition_', true);
        $dashboardId = null;
        $widgetIds = [];

        try {
            [$dashboard, $widgetIds] = $this->createDashboardFixture($suffix, 3);
            $dashboardId = (int)$dashboard->get('id');
            $controller = $this->createWelcomeController();
            $userId = (int)$this->modx->user->get('id');
            $this->assertGreaterThan(0, $userId, 'A logged-in test user is required');

            $this->addPlacement($dashboardId, 0, $widgetIds[0], 3);
            $dashboard->render($controller);
            $userPlacements = $this->getPlacements($dashboardId, $userId);
            $this->assertCount(1, $userPlacements);

            // Simulate a user customization: it must survive later template updates.
            $userPlacements[0]->set('rank', 5);
            $this->assertTrue($userPlacements[0]->save(), 'Failed to customize the user placement');

            $result = $this->modx->runProcessor(Update::class, [
                'id' => $dashboardId,
                'name' => $dashboard->get('name'),
                'widgets' => json_encode([
                    ['widget' => $widgetIds[0], 'rank' => 3],
                    ['widget' => $widgetIds[1], 'rank' => 7],
                ]),
            ]);
            $this->assertFalse($result->isError(), 'Dashboard update must succeed: ' . $result->getMessage());

            $userPlacements = $this->mapPlacementsByWidget($this->getPlacements($dashboardId, $userId));
            $this->assertCount(2, $userPlacements, 'The added widget must be copied to the user placements');
            $this->assertSame(
                5,
                (int)$userPlacements[$widgetIds[0]]->get('rank'),
                'Existing user placement must keep its rank'
            );
            $this->assertSame(
                7,
                (int)$userPlacements[$widgetIds[1]]->get('rank'),
                'Added widget must use the template rank'
            );

            // Adding a widget whose template rank collides with a customized user rank must
            // leave the user with unique ranks.
            $result = $this->modx->runProcessor(Update::class, [
                'id' => $dashboardId,
                'name' => $dashboard->get('name'),
                'widgets' => json_encode([
                    ['widget' => $widgetIds[0], 'rank' => 3],
                    ['widget' => $widgetIds[1], 'rank' => 7],
                    ['widget' => $widgetIds[2], 'rank' => 5],
                ]),
            ]);
            $this->assertFalse($result->isError(), 'Dashboard update must succeed: ' . $result->getMessage());

            $userPlacements = $this->mapPlacementsByWidget($this->getPlacements($dashboardId, $userId));
            $this->assertCount(3, $userPlacements);
            $this->assertSame(
                5,
                (int)$userPlacements[$widgetIds[2]]->get('rank'),
                'Added widget must use the template rank'
            );
            $this->assertSame(
                6,
                (int)$userPlacements[$widgetIds[0]]->get('rank'),
                'Colliding user placement must be shifted down'
            );
            $ranks = array_map(function ($placement) {
                return (int)$placement->get('rank');
            }, $userPlacements);
            $this->assertCount(3, array_unique($ranks), 'User placement ranks must stay unique after a collision');

            $reloaded = $this->modx->getObject(modDashboard::class, $dashboardId);
            $this->assertInstanceOf(modDashboard::class, $reloaded);
            $output = $reloaded->render($controller);
            $this->assertStringContainsString('Unit Test Widget 0', $output);
            $this->assertStringContainsString('Unit Test Widget 1', $output);
            $this->assertStringContainsString('Unit Test Widget 2', $output);
        } finally {
            $this->removeDashboardFixtures($dashboardId, $widgetIds);
        }
    }

    /**
     * Create a customizable dashboard with the given number of html widgets.
     *
     * Already created objects are removed if the fixture setup fails halfway.
     *
     * @param string $suffix Unique suffix for the fixture names
     * @param int $widgetCount
     * @return array{0: modDashboard, 1: int[]}
     */
    private function createDashboardFixture(string $suffix, int $widgetCount): array
    {
        $dashboardId = null;
        $widgetIds = [];

        try {
            /** @var modDashboard $dashboard */
            $dashboard = $this->modx->newObject(modDashboard::class);
            $dashboard->fromArray([
                'name' => 'Unit Test Dashboard ' . $suffix,
                'description' => '',
                'customizable' => true,
            ]);
            $this->assertTrue($dashboard->save(), 'Failed to save test dashboard');
            $dashboardId = (int)$dashboard->get('id');

            for ($i = 0; $i < $widgetCount; $i++) {
                /** @var modDashboardWidget $widget */
                $widget = $this->modx->newObject(modDashboardWidget::class);
                $widget->fromArray([
                    'name' => 'Unit Test Widget ' . $i . ' ' . $suffix,
                    'type' => 'html',
                    'content' => '<div data-widget="' . $suffix . '-' . $i . '">Unit Test Widget ' . $i . '</div>',
                    'namespace' => 'core',
                    'lexicon' => 'core:dashboards',
                    'size' => 'half',
                ]);
                $this->assertTrue($widget->save(), 'Failed to save test widget');
                $widgetIds[] = (int)$widget->get('id');
            }

            return [$dashboard, $widgetIds];
        } catch (\Throwable $e) {
            $this->removeDashboardFixtures($dashboardId, $widgetIds);
            throw $e;
        }
    }

    /**
     * @param int $dashboardId
     * @param int $userId
     * @param int $widgetId
     * @param int $rank
     * @param string $size
     * @return modDashboardWidgetPlacement
     */
    private function addPlacement(
        int $dashboardId,
        int $userId,
        int $widgetId,
        int $rank,
        string $size = 'half'
    ): modDashboardWidgetPlacement {
        /** @var modDashboardWidgetPlacement $placement */
        $placement = $this->modx->newObject(modDashboardWidgetPlacement::class);
        $placement->fromArray([
            'dashboard' => $dashboardId,
            'user' => $userId,
            'widget' => $widgetId,
            'rank' => $rank,
            'size' => $size,
        ], '', true);
        $this->assertTrue($placement->save(), 'Failed to save dashboard widget placement');

        return $placement;
    }

    /**
     * @param int $dashboardId
     * @param int $userId
     * @return modDashboardWidgetPlacement[]
     */
    private function getPlacements(int $dashboardId, int $userId): array
    {
        return array_values($this->modx->getCollection(modDashboardWidgetPlacement::class, [
            'dashboard' => $dashboardId,
            'user' => $userId,
        ]));
    }

    /**
     * @param modDashboardWidgetPlacement[] $placements
     * @return modDashboardWidgetPlacement[] Keyed by widget id
     */
    private function mapPlacementsByWidget(array $placements): array
    {
        $mapped = [];
        foreach ($placements as $placement) {
            $mapped[(int)$placement->get('widget')] = $placement;
        }

        return $mapped;
    }

    /**
     * @return \WelcomeManagerController
     */
    private function createWelcomeController(): \WelcomeManagerController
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
     * Remove a dashboard fixture with all of its placements and widgets.
     *
     * @param int|null $dashboardId
     * @param int[] $widgetIds
     * @return void
     */
    private function removeDashboardFixtures(?int $dashboardId, array $widgetIds): void
    {
        if ($dashboardId !== null) {
            $this->modx->removeCollection(modDashboardWidgetPlacement::class, ['dashboard' => $dashboardId]);
            $dashboard = $this->modx->getObject(modDashboard::class, $dashboardId);
            if ($dashboard !== null) {
                $dashboard->remove();
            }
        }
        foreach ($widgetIds as $widgetId) {
            $widget = $this->modx->getObject(modDashboardWidget::class, $widgetId);
            if ($widget !== null) {
                $widget->remove();
            }
        }
    }
}
