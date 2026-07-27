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
use MODX\Revolution\modUserProfile;
use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Processors\Security\Login;

/**
 * Tests for Login::checkIsBlocked() block-expiry behavior.
 *
 * @package modx-test
 * @subpackage modx
 * @group Processors
 * @group Security
 * @group Login
 */
class LoginCheckIsBlockedTest extends MODxTestCase
{
    public const USERNAME = 'login-blocked-unit-test';

    /** @var modUser */
    protected $testUser;

    /** @var modUserProfile */
    protected $testProfile;

    /** @var mixed */
    protected $originalFailedLoginAttempts;

    /**
     * @before
     */
    public function setUpFixtures()
    {
        parent::setUpFixtures();
        $this->modx->lexicon->load('login');
        $this->removeFixtures();

        // Pin the threshold so the tests do not depend on the site configuration.
        $this->originalFailedLoginAttempts = $this->modx->getOption('failed_login_attempts');
        $this->modx->setOption('failed_login_attempts', 5);

        $user = $this->modx->newObject(modUser::class);
        $user->fromArray([
            'username' => self::USERNAME,
            'active' => true,
        ]);
        $user->set('password', 'unit-test-password');
        $this->assertTrue($user->save(), 'Could not save fixture user');
        $this->testUser = $user;

        $profile = $this->modx->newObject(modUserProfile::class);
        $profile->fromArray([
            'email' => self::USERNAME . '@example.com',
            'blocked' => 0,
            'blockeduntil' => 0,
            'blockedafter' => 0,
            'failedlogincount' => 0,
        ]);
        $profile->set('internalKey', $user->get('id'));
        $this->assertTrue($profile->save(), 'Could not save fixture profile');
        $this->testProfile = $profile;
    }

    /**
     * @after
     */
    public function tearDownFixtures()
    {
        $this->modx->setOption('failed_login_attempts', $this->originalFailedLoginAttempts);
        $this->removeFixtures();
        parent::tearDownFixtures();
    }

    /**
     * Remove the fixture user and profile, also after an interrupted earlier run.
     */
    protected function removeFixtures()
    {
        $user = $this->modx->getObject(modUser::class, ['username' => self::USERNAME]);
        if ($user) {
            $profile = $this->modx->getObject(modUserProfile::class, ['internalKey' => $user->get('id')]);
            if ($profile) {
                $profile->remove();
            }
            $user->remove();
        }
    }

    /**
     * @param array<string, int> $profileOverrides
     * @return bool|string|null
     */
    protected function runCheckIsBlocked(array $profileOverrides)
    {
        foreach ($profileOverrides as $key => $value) {
            $this->testProfile->set($key, $value);
        }
        $this->assertTrue($this->testProfile->save(), 'Could not save the fixture profile');

        $login = new Login($this->modx, []);
        $login->user = $this->testUser;

        return $login->checkIsBlocked();
    }

    /**
     * @return modUserProfile
     */
    protected function reloadProfile()
    {
        $profile = $this->modx->getObject(modUserProfile::class, ['internalKey' => $this->testUser->get('id')]);
        $this->assertInstanceOf(modUserProfile::class, $profile);

        return $profile;
    }

    public function testActiveTemporaryBlockReturnsBlockedError()
    {
        $result = $this->runCheckIsBlocked([
            'blocked' => 1,
            'blockeduntil' => time() + 3600,
            'failedlogincount' => 0,
        ]);

        $this->assertSame($this->modx->lexicon('login_blocked_error'), $result);
    }

    public function testExpiredTemporaryBlockUnblocksAndReturnsFalse()
    {
        $result = $this->runCheckIsBlocked([
            'blocked' => 1,
            'blockeduntil' => time() - 60,
            'failedlogincount' => 2,
        ]);

        $this->assertFalse($result);

        $reloaded = $this->reloadProfile();
        $this->assertSame(0, (int)$reloaded->get('blocked'));
        $this->assertSame(0, (int)$reloaded->get('failedlogincount'));
        $this->assertSame(0, (int)$reloaded->get('blockeduntil'));
    }

    public function testPermanentAdminBlockReturnsAdminMessage()
    {
        $result = $this->runCheckIsBlocked([
            'blocked' => 1,
            'blockeduntil' => 0,
            'failedlogincount' => 0,
        ]);

        $this->assertSame($this->modx->lexicon('login_blocked_admin'), $result);
    }

    public function testTooManyFailedAttemptsStartsTemporaryBlock()
    {
        $result = $this->runCheckIsBlocked([
            'blocked' => 0,
            'blockeduntil' => 0,
            'failedlogincount' => 5,
        ]);

        $this->assertSame($this->modx->lexicon('login_blocked_too_many_attempts'), $result);

        $reloaded = $this->reloadProfile();
        $this->assertSame(1, (int)$reloaded->get('blocked'));
        $this->assertGreaterThan(time(), (int)$reloaded->get('blockeduntil'));
        $this->assertSame(0, (int)$reloaded->get('failedlogincount'));
    }
}
