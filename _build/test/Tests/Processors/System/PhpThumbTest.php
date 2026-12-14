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

use MODX\Revolution\modUser;
use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Processors\System\PhpThumb;

/**
 * Tests access control for the System\PhpThumb processor
 *
 * @package modx-test
 * @subpackage modx
 * @group Processors
 * @group SystemProcessors
 */
class PhpThumbTest extends MODxTestCase
{
    /** @var modUser|null */
    private $originalUser;

    /** @var array */
    private $originalSession = [];

    /**
     * @before
     */
    public function setUpUser()
    {
        $this->originalUser = $this->modx->user;
        $this->originalSession = $_SESSION ?? [];
        $_SESSION = [];
    }

    /**
     * @after
     */
    public function restoreUser()
    {
        $this->modx->user = $this->originalUser;
        $_SESSION = $this->originalSession;
    }

    private function useUser(int $id, array $contexts = []): void
    {
        $user = $this->modx->newObject(modUser::class);
        $user->set('id', $id);
        $user->set('username', 'phpthumb-test-' . $id);
        $tokens = [];
        foreach ($contexts as $ctx) {
            $tokens[$ctx] = $id;
            $_SESSION['modx.' . $ctx . '.user.token'] = 'test-token-' . $ctx;
        }
        $_SESSION['modx.user.contextTokens'] = $tokens;
        $this->modx->user = $user;
    }

    public function testAnonymousUserIsDenied()
    {
        $this->useUser(0);

        $processor = new PhpThumb($this->modx, ['src' => 'test.jpg', 'source' => 1]);
        $this->assertFalse($processor->checkPermissions());

        $response = $this->modx->runProcessor(PhpThumb::class, ['src' => 'test.jpg', 'source' => 1]);
        $this->assertTrue($response->isError(), 'Anonymous users must not be able to run System\PhpThumb');
    }

    public function testUserWithoutTokenForCurrentContextIsDenied()
    {
        $other = $this->modx->context->get('key') === 'web' ? 'mgr' : 'web';
        $this->useUser(1, [$other]);

        $processor = new PhpThumb($this->modx, []);
        $this->assertFalse($processor->checkPermissions());
    }

    public function testTokenWithoutAuthenticatedSessionIsDenied()
    {
        $ctx = $this->modx->context->get('key');
        $this->useUser(1);
        $_SESSION['modx.' . $ctx . '.user.token'] = 'stale-token';

        $processor = new PhpThumb($this->modx, []);
        $this->assertFalse($processor->checkPermissions());
    }

    public function testAuthenticatedUserIsAllowed()
    {
        $this->useUser(1, [$this->modx->context->get('key')]);

        $processor = new PhpThumb($this->modx, []);
        $this->assertTrue($processor->checkPermissions());
    }
}
