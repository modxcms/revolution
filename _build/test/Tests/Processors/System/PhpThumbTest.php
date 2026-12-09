<?php
/*
 * This file is part of MODX Revolution.
 *
 * Copyright (c) MODX, LLC. All Rights Reserved.
 *
 * For complete copyright and license information, see the COPYRIGHT and LICENSE
 * files found in the top-level directory of this distribution.
 */

/**
 * Tests access control for the system/phpthumb processor.
 *
 * @package modx-test
 * @subpackage processors.system
 * @group Processors
 * @group SystemProcessors
 */
class PhpThumbProcessorTest extends MODxTestCase {
    /** @var modUser|null */
    private $originalUser;

    /** @var array */
    private $originalSession = array();

    public function setUp() {
        parent::setUp();
        $this->originalUser = $this->modx->user;
        $this->originalSession = isset($_SESSION) ? $_SESSION : array();
        $_SESSION = array();
    }

    public function tearDown() {
        $this->modx->user = $this->originalUser;
        $_SESSION = $this->originalSession;
        parent::tearDown();
    }

    /**
     * Build a throwaway user and session state.
     *
     * @param int $id
     * @param array $contexts Context keys the user holds a valid session token for.
     */
    private function useUser($id, array $contexts = array()) {
        $user = $this->modx->newObject('modUser');
        $user->set('id', $id);
        $user->set('username', 'phpthumb-test-' . $id);
        $tokens = array();
        foreach ($contexts as $ctx) {
            $tokens[$ctx] = $id;
            $_SESSION['modx.' . $ctx . '.user.token'] = 'test-token-' . $ctx;
        }
        $_SESSION['modx.user.contextTokens'] = $tokens;
        $this->modx->user = $user;
    }

    /**
     * @return modSystemPhpThumbProcessor
     */
    private function processor(array $properties = array()) {
        if (!class_exists('modProcessor', false)) {
            require_once MODX_CORE_PATH . 'model/modx/modprocessor.class.php';
        }
        if (!class_exists('modSystemPhpThumbProcessor', false)) {
            require_once MODX_CORE_PATH . 'model/modx/processors/system/phpthumb.class.php';
        }
        return modProcessor::getInstance($this->modx, 'modSystemPhpThumbProcessor', $properties);
    }

    public function testAnonymousUserIsDenied() {
        $this->useUser(0);

        $processor = $this->processor(array('src' => 'test.jpg', 'source' => 1));
        $this->assertFalse($processor->checkPermissions(), 'Anonymous users must not pass the phpthumb permission check');
    }

    public function testUserWithoutTokenForCurrentContextIsDenied() {
        $other = $this->modx->context->get('key') === 'web' ? 'mgr' : 'web';
        $this->useUser(1, array($other));

        $processor = $this->processor();
        $this->assertFalse($processor->checkPermissions(), 'A session for another context must not grant phpthumb access');
    }

    public function testTokenWithoutAuthenticatedSessionIsDenied() {
        $ctx = $this->modx->context->get('key');
        $this->useUser(1);
        $_SESSION['modx.' . $ctx . '.user.token'] = 'stale-token';

        $processor = $this->processor();
        $this->assertFalse($processor->checkPermissions(), 'A stale token without an authenticated session must be denied');
    }

    public function testAuthenticatedUserIsAllowed() {
        $this->useUser(1, array($this->modx->context->get('key')));

        $processor = $this->processor();
        $this->assertTrue($processor->checkPermissions(), 'An authenticated user in the current context must be allowed');
    }
}
