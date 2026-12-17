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
namespace MODX\Revolution\Tests\Processors\System;

use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Processors\ProcessorResponse;
use MODX\Revolution\Processors\System\ConfigJs;

/**
 * Tests for the System/ConfigJs processor's manager_dark_mode resolution:
 * per-user override (via _userConfig) wins, an empty/invalid stored value
 * falls back to manager_dark_mode_default instead of straight to 'light'.
 *
 * @package modx-test
 * @subpackage modx
 * @group Processors
 * @group System
 * @group ConfigJs
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class ConfigJsTest extends MODxTestCase
{
    /** @var array Original modx->config keys under test */
    private $originalConfig = [];
    /** @var array Original _userConfig */
    private $originalUserConfig = [];
    /** @var array Original context config keys under test */
    private $originalContextConfig = [];
    /** @var mixed Original $_SESSION['modx.user.contextTokens'] value */
    private $originalContextTokens;

    /**
     * @before
     */
    public function setUpFixtures()
    {
        parent::setUpFixtures();

        foreach (['manager_dark_mode', 'manager_dark_mode_default'] as $key) {
            $this->originalConfig[$key] = $this->modx->config[$key] ?? null;
        }
        $this->originalUserConfig = $this->modx->_userConfig;
        if ($this->modx->context) {
            foreach (['manager_dark_mode', 'manager_dark_mode_default'] as $key) {
                $this->originalContextConfig[$key] = $this->modx->context->config[$key] ?? null;
            }
        }
        /* Simulate a mgr-authenticated session the way a real login leaves it
           (contextTokens), so ConfigJs passes its isAuthenticated('mgr') gate. */
        $this->originalContextTokens = $_SESSION['modx.user.contextTokens'] ?? null;
        $_SESSION['modx.user.contextTokens'] = array_merge(
            is_array($this->originalContextTokens) ? $this->originalContextTokens : [],
            ['mgr' => (int) $this->modx->user->get('id')]
        );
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
        $this->modx->_userConfig = $this->originalUserConfig;
        if ($this->modx->context) {
            foreach ($this->originalContextConfig as $key => $value) {
                if ($value === null) {
                    unset($this->modx->context->config[$key]);
                } else {
                    $this->modx->context->config[$key] = $value;
                }
            }
        }
        if ($this->originalContextTokens === null) {
            unset($_SESSION['modx.user.contextTokens']);
        } else {
            $_SESSION['modx.user.contextTokens'] = $this->originalContextTokens;
        }

        parent::tearDownFixtures();
    }

    /**
     * @param string|null $userValue manager_dark_mode in _userConfig (null = not set)
     * @param string|null $defaultValue manager_dark_mode_default (null = not set in config arrays)
     * @param string $expected
     * @dataProvider providerThemeModes
     */
    public function testManagerDarkModeResolution($userValue, $defaultValue, $expected)
    {
        unset(
            $this->modx->config['manager_dark_mode'],
            $this->modx->config['manager_dark_mode_default'],
            $this->modx->_userConfig['manager_dark_mode'],
            $this->modx->_userConfig['manager_dark_mode_default']
        );
        if ($this->modx->context) {
            unset(
                $this->modx->context->config['manager_dark_mode'],
                $this->modx->context->config['manager_dark_mode_default']
            );
            if ($defaultValue !== null) {
                $this->modx->context->config['manager_dark_mode_default'] = $defaultValue;
            }
        }
        if ($defaultValue !== null) {
            $this->modx->config['manager_dark_mode_default'] = $defaultValue;
        }
        if ($userValue !== null) {
            $this->modx->_userConfig['manager_dark_mode'] = $userValue;
        }

        /** @var ProcessorResponse $result */
        $result = $this->modx->runProcessor(ConfigJs::class, []);
        $this->assertNotEmpty($result, 'Could not load ' . ConfigJs::class . ' processor');
        $this->assertTrue(
            $this->checkForSuccess($result),
            'ConfigJs failed: ' . $result->getMessage()
        );

        $config = $this->extractModxConfig($result->response);
        $this->assertArrayHasKey('manager_dark_mode', $config);
        $this->assertSame($expected, $config['manager_dark_mode']);
    }

    /**
     * @return array
     */
    public function providerThemeModes()
    {
        return [
            'user dark wins over default light' => ['dark', 'light', 'dark'],
            'user system wins over default dark' => ['system', 'dark', 'system'],
            'empty user falls back to default dark' => ['', 'dark', 'dark'],
            'invalid user falls back to default system' => ['bogus', 'system', 'system'],
            'no user value uses default dark' => [null, 'dark', 'dark'],
            'no values resolves to light' => [null, null, 'light'],
            'invalid user and invalid default resolve to light' => ['bogus', 'bogus', 'light'],
        ];
    }

    /**
     * Extracts the JSON object assigned to MODx.config in the processor output.
     *
     * @param string $output
     * @return array
     */
    private function extractModxConfig($output)
    {
        $start = strpos($output, 'MODx.config = ');
        $this->assertNotSame(false, $start, 'MODx.config assignment not found in output.');
        $start += strlen('MODx.config = ');
        $end = strpos($output, '; MODx.perm', $start);
        $this->assertNotSame(false, $end, 'MODx.perm marker not found in output.');

        $config = json_decode(trim(substr($output, $start, $end - $start)), true);
        $this->assertIsArray($config, 'MODx.config output is not valid JSON.');

        return $config;
    }
}
