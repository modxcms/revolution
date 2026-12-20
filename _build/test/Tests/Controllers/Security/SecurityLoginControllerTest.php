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

namespace MODX\Revolution\Tests\Controllers\Security;

use MODX\Revolution\modResponse;
use MODX\Revolution\modUser;
use MODX\Revolution\modUserProfile;
use MODX\Revolution\MODxControllerTestCase;
use MODX\Revolution\Registry\modDbRegister;
use MODX\Revolution\Registry\modRegistry;
use MODX\Revolution\Security\PasswordResetToken;
use ReflectionMethod;

/**
 * Tests for passwordless magic-link confirmation (issue #16743).
 *
 * @package modx-test
 * @subpackage modx
 * @group Controllers
 * @group Security
 * @group SecurityLoginController
 */
class SecurityLoginControllerTest extends MODxControllerTestCase
{
    public const USERNAME = 'slc-unit-test-user';

    /** @var \SecurityLoginManagerController $controller */
    public $controller;

    public $controllerName = 'SecurityLoginManagerController';
    public $controllerPath = 'security/login';

    /** @var string */
    private $testHash;

    /** @var modUser|null */
    private $testUser;

    /** @var array */
    private $savedGlobals = [];

    /** @var modResponse|mixed */
    private $savedResponse;

    /**
     * @before
     */
    public function setUpFixtures()
    {
        parent::setUpFixtures();

        $this->savedGlobals = [
            'get' => $_GET,
            'post' => $_POST,
            'method' => $_SERVER['REQUEST_METHOD'] ?? null,
        ];
        $this->savedResponse = $this->modx->response;

        $this->testHash = md5(uniqid('magiclink-test-', true));
        $this->testUser = $this->createFixtureUser();
        $this->seedMagicLink();

        unset($_GET['magiclink'], $_GET['magiclink_pending'], $_POST['magiclink']);
    }

    /**
     * @after
     */
    public function tearDownFixtures()
    {
        $_GET = $this->savedGlobals['get'];
        $_POST = $this->savedGlobals['post'];
        if ($this->savedGlobals['method'] === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $this->savedGlobals['method'];
        }
        $this->modx->response = $this->savedResponse;

        $this->readMagicLinkRegistry(true);
        $this->removeFixtureUser();

        parent::tearDownFixtures();
    }

    public function testPendingGetDoesNotConsumeToken()
    {
        $_GET['magiclink_pending'] = $this->testHash;
        $this->controller->showMagicLinkConfirmation();

        $this->assertSame($this->testHash, $this->controller->getPlaceholder('magiclink_pending_hash'));
        $this->assertNotEmpty($this->readMagicLinkRegistry(), 'Pending GET must leave the registry token intact.');
    }

    public function testLegacyMagicLinkGetDoesNotConsumeToken()
    {
        $_GET['magiclink'] = $this->testHash;
        $this->controller->showMagicLinkConfirmation();

        $this->assertSame($this->testHash, $this->controller->getPlaceholder('magiclink_pending_hash'));
        $this->assertNotEmpty(
            $this->readMagicLinkRegistry(),
            'Legacy magiclink GET must show confirmation without consuming the token.'
        );
    }

    /**
     * A GET request carrying the confirm fields must not consume the token.
     */
    public function testGetWithConfirmDoesNotConsumeToken()
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->controller->setProperties([
            'confirm_magiclink' => '1',
            'magiclink' => $this->testHash,
            'login_context' => 'mgr',
        ]);
        $this->controller->handlePost();

        $this->assertNotEmpty(
            $this->readMagicLinkRegistry(),
            'Only a POST may consume the magic link token.'
        );
    }

    /**
     * An array parameter must be ignored instead of reaching strip_tags().
     */
    public function testArrayMagicLinkIsIgnored()
    {
        $_GET['magiclink_pending'] = ['x'];
        $this->controller->showMagicLinkConfirmation();

        $this->assertNull($this->controller->getPlaceholder('magiclink_pending_hash'));
    }

    public function testBuildMagicLinkPendingUrlUsesPendingParameter()
    {
        $method = new ReflectionMethod($this->controller, 'buildMagicLinkPendingUrl');
        $url = $method->invoke($this->controller, $this->testHash);

        $this->assertStringContainsString('magiclink_pending=' . $this->testHash, $url);
        $this->assertStringNotContainsString('?magiclink=' . $this->testHash, $url);
    }

    public function testInvalidConfirmShowsRequestFormAgain()
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->controller->setProperties([
            'confirm_magiclink' => '1',
            'magiclink' => 'invalid-hash-for-confirm-test',
            'login_context' => 'mgr',
        ]);
        $this->controller->handlePost();

        $this->assertSame('', $this->controller->getPlaceholder('magiclink_pending_hash'));
        $this->assertNotEmpty($this->controller->getPlaceholder('error_message'));
        $this->assertNotEmpty(
            $this->readMagicLinkRegistry(),
            'Failed confirm must not remove a different valid token.'
        );
    }

    /**
     * A valid POST confirm consumes the token and redirects into the manager.
     */
    public function testValidConfirmConsumesTokenAndRedirects()
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $response = new class ($this->modx) extends modResponse {
            /** @var string|null */
            public $redirectUrl;
            public function sendRedirect($url, $options = false, $type = '', $responseCode = '')
            {
                $this->redirectUrl = $url;
            }
        };
        $this->modx->response = $response;

        $this->controller->setProperties([
            'confirm_magiclink' => '1',
            'magiclink' => $this->testHash,
            'login_context' => 'mgr',
        ]);
        $this->controller->handlePost();

        $this->assertEmpty($this->controller->getPlaceholder('magiclink_pending_hash'));
        $this->assertEmpty($this->readMagicLinkRegistry(), 'A valid confirm must consume the token.');
        $this->assertNotNull($response->redirectUrl);
    }

    /**
     * Create the fixture user so token signing uses a real password hash.
     *
     * @return modUser
     */
    private function createFixtureUser()
    {
        $this->removeFixtureUser();
        $user = $this->modx->newObject(modUser::class);
        $user->fromArray(['username' => self::USERNAME, 'active' => true]);
        $user->set('password', 'unit-test-password');
        if (!$user->save()) {
            $this->fail('Could not save fixture user for SecurityLoginControllerTest');
        }
        $profile = $this->modx->newObject(modUserProfile::class);
        $profile->fromArray([
            'internalKey' => $user->get('id'),
            'email' => self::USERNAME . '@example.com',
            'fullname' => 'Magic Link Test User',
        ]);
        $profile->save();

        return $user;
    }

    private function removeFixtureUser()
    {
        $existing = $this->modx->getObject(modUser::class, ['username' => self::USERNAME]);
        if ($existing) {
            $profile = $existing->getOne('Profile');
            if ($profile) {
                $profile->remove();
            }
            $existing->remove();
        }
    }

    /**
     * Store a signed magic link token for the fixture user.
     */
    private function seedMagicLink()
    {
        $register = $this->getUserRegister();
        $register->subscribe('/pwd/magiclink/');
        $key = PasswordResetToken::storageKey($this->testHash);
        $register->send('/pwd/magiclink/', [
            $key => PasswordResetToken::sign($this->testUser, '/pwd/magiclink/', $key),
        ], [
            'ttl' => 300,
        ]);
        /* Drop the broad subscription so later reads only poll this token. */
        $register->unsubscribe('/pwd/magiclink/');
    }

    /**
     * @param bool $remove
     * @return array
     */
    private function readMagicLinkRegistry($remove = false)
    {
        $register = $this->getUserRegister();
        $register->subscribe('/pwd/magiclink/' . PasswordResetToken::storageKey($this->testHash));

        return $register->read([
            'poll_limit' => 1,
            'remove_read' => $remove,
        ]);
    }

    /**
     * @return modDbRegister
     */
    private function getUserRegister()
    {
        /** @var modRegistry $registry */
        $registry = $this->modx->getService('registry', modRegistry::class);
        /** @var modDbRegister $register */
        $register = $registry->getRegister('user', modDbRegister::class);
        $register->connect();

        return $register;
    }
}
