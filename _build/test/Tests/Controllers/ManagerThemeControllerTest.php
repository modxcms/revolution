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
namespace MODX\Revolution\Tests\Controllers;

use MODX\Revolution\MODxControllerTestCase;

/**
 * Tests for manager dark-mode resolution and CSS placeholders in
 * modManagerController: per-user mode wins, an empty/invalid stored value
 * falls back to manager_dark_mode_default, and custom themes get a dark.css
 * placeholder (their own when present, the default theme's otherwise).
 *
 * @package modx-test
 * @subpackage modx
 * @group Controllers
 * @group ManagerTheme
 */
class ManagerThemeControllerTest extends MODxControllerTestCase
{
    /** @var \WelcomeManagerController $controller */
    public $controller;

    public $controllerName = 'WelcomeManagerController';
    public $controllerPath = 'welcome';

    /** @var array Original modx->config keys under test */
    private $originalConfig = [];
    /** @var string Fixture theme directory created by a test */
    private $fixtureTheme = 'modxtesttheme';

    /**
     * @before
     */
    public function setUpFixtures()
    {
        parent::setUpFixtures();

        foreach (['manager_dark_mode', 'manager_dark_mode_default'] as $key) {
            $this->originalConfig[$key] = $this->modx->config[$key] ?? null;
        }
    }

    /**
     * @after
     */
    public function tearDownFixtures()
    {
        foreach ($this->originalConfig as $key => $value) {
            if ($value === null) {
                unset($this->modx->config[$key]);
            } else {
                $this->modx->config[$key] = $value;
            }
        }
        $this->removeFixtureTheme();
        $this->setControllerTheme('default');

        parent::tearDownFixtures();
    }

    /**
     * @param string|null $userValue manager_dark_mode config value (null = unset)
     * @param string|null $defaultValue manager_dark_mode_default config value (null = unset)
     * @param string $expected
     * @dataProvider providerThemeModes
     */
    public function testResolveManagerThemeMode($userValue, $defaultValue, $expected)
    {
        unset(
            $this->modx->config['manager_dark_mode'],
            $this->modx->config['manager_dark_mode_default']
        );
        if ($userValue !== null) {
            $this->modx->config['manager_dark_mode'] = $userValue;
        }
        if ($defaultValue !== null) {
            $this->modx->config['manager_dark_mode_default'] = $defaultValue;
        }

        $method = new \ReflectionMethod($this->controller, 'resolveManagerThemeMode');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }
        $this->assertSame($expected, $method->invoke($this->controller));
    }

    /**
     * @return array
     */
    public function providerThemeModes()
    {
        return [
            'user dark wins' => ['dark', 'light', 'dark'],
            'user system preserved' => ['system', 'dark', 'system'],
            'empty user falls back to default' => ['', 'dark', 'dark'],
            'invalid user falls back to default' => ['bogus', 'system', 'system'],
            'no user value uses default' => [null, 'dark', 'dark'],
            'no values resolves to light' => [null, null, 'light'],
            'invalid default resolves to light' => [null, 'bogus', 'light'],
        ];
    }

    public function testSetCssURLPlaceholdersDefaultTheme()
    {
        $this->controller->setCssURLPlaceholders();

        $this->assertStringEndsWith(
            'templates/default/css/index.css',
            (string) $this->controller->getPlaceholder('indexCss')
        );
        $this->assertStringEndsWith(
            'templates/default/css/login.css',
            (string) $this->controller->getPlaceholder('loginCss')
        );
        $this->assertStringEndsWith(
            'templates/default/css/dark.css',
            (string) $this->controller->getPlaceholder('darkCss')
        );
        $this->assertNotEmpty($this->controller->getPlaceholder('versionToken'));
    }

    public function testSetCssURLPlaceholdersCustomThemeWithDarkCss()
    {
        $this->createFixtureTheme(['index.css', 'login.css', 'dark.css']);
        $this->setControllerTheme($this->fixtureTheme);

        $this->controller->setCssURLPlaceholders();

        $this->assertStringContainsString(
            'templates/' . $this->fixtureTheme . '/css/dark.css',
            (string) $this->controller->getPlaceholder('darkCss')
        );
        $this->assertStringContainsString(
            'templates/' . $this->fixtureTheme . '/css/index.css',
            (string) $this->controller->getPlaceholder('indexCss')
        );
    }

    public function testSetCssURLPlaceholdersCustomThemeWithoutDarkCssFallsBackToDefault()
    {
        $this->createFixtureTheme(['index.css']);
        $this->setControllerTheme($this->fixtureTheme);

        $this->controller->setCssURLPlaceholders();

        $this->assertStringContainsString(
            'templates/' . $this->fixtureTheme . '/css/index.css',
            (string) $this->controller->getPlaceholder('indexCss')
        );
        $this->assertStringEndsWith(
            'templates/default/css/dark.css',
            (string) $this->controller->getPlaceholder('darkCss')
        );
    }

    /**
     * @param string $theme
     */
    private function setControllerTheme($theme)
    {
        $prop = new \ReflectionProperty($this->controller, 'theme');
        if (PHP_VERSION_ID < 80100) {
            $prop->setAccessible(true);
        }
        $prop->setValue($this->controller, $theme);
    }

    /**
     * Creates manager/templates/<fixtureTheme>/css/<files> empty fixtures.
     *
     * @param array $files
     */
    private function createFixtureTheme(array $files)
    {
        $dir = $this->fixtureThemePath();
        mkdir($dir, 0777, true);
        foreach ($files as $file) {
            file_put_contents($dir . '/' . $file, '');
        }
    }

    private function removeFixtureTheme()
    {
        $cssDir = $this->fixtureThemePath();
        if (!is_dir($cssDir)) {
            return;
        }
        foreach (glob($cssDir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($cssDir);
        $themeDir = dirname($cssDir);
        if (is_dir($themeDir)) {
            rmdir($themeDir);
        }
    }

    /**
     * @return string
     */
    private function fixtureThemePath()
    {
        $managerPath = $this->modx->getOption('manager_path', null, MODX_MANAGER_PATH);

        return $managerPath . 'templates/' . $this->fixtureTheme . '/css';
    }
}
