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

namespace MODX\Revolution\Tests\Processors\Security;

use MODX\Revolution\modUser;
use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Processors\System\Console;
use MODX\Revolution\Processors\System\Registry\Register\Read;
use MODX\Revolution\Processors\System\Registry\Register\Send;

/**
 * Ensures the registry and console processors are limited to users with an
 * authenticated manager session.
 *
 * @package modx-test
 * @subpackage modx
 * @group Processors
 * @group Security
 * @group Registry
 */
class RegistryAccessTest extends MODxTestCase
{
    private $originalUser;

    private $originalTokens;

    /**
     * @before
     */
    public function saveUser()
    {
        $this->originalUser = $this->modx->user;
        $this->originalTokens = $_SESSION['modx.user.contextTokens'] ?? null;
    }

    /**
     * @after
     */
    public function restoreUser()
    {
        $this->modx->user = $this->originalUser;
        if ($this->originalTokens === null) {
            unset($_SESSION['modx.user.contextTokens']);
        } else {
            $_SESSION['modx.user.contextTokens'] = $this->originalTokens;
        }
    }

    private function useUserWithContexts(array $contexts)
    {
        $tokens = [];
        foreach ($contexts as $context) {
            $tokens[$context] = 424242;
        }
        $_SESSION['modx.user.contextTokens'] = $tokens;

        /** @var modUser $user */
        $user = $this->modx->newObject(modUser::class);
        $user->set('id', 424242);
        $this->modx->user = $user;
    }

    public function providerProcessors()
    {
        return [
            [Read::class],
            [Send::class],
            [Console::class],
        ];
    }

    /**
     * @dataProvider providerProcessors
     */
    public function testDeniedWithoutSession($class)
    {
        $this->useUserWithContexts([]);
        $this->assertFalse((new $class($this->modx))->checkPermissions());
    }

    /**
     * @dataProvider providerProcessors
     */
    public function testDeniedWithWebSessionOnly($class)
    {
        $this->useUserWithContexts(['web']);
        $this->assertFalse((new $class($this->modx))->checkPermissions());
    }

    /**
     * @dataProvider providerProcessors
     */
    public function testAllowedWithManagerSession($class)
    {
        $this->useUserWithContexts(['mgr']);
        $this->assertTrue((new $class($this->modx))->checkPermissions());
    }

    /**
     * @dataProvider providerProcessors
     */
    public function testRunReturnsPermissionDenied($class)
    {
        $this->useUserWithContexts(['web']);
        $response = $this->modx->runProcessor($class, ['register' => 'state', 'topic' => '/test/', 'message' => 'x']);
        $this->assertTrue($response->isError());
    }
}
