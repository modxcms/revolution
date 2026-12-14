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
namespace MODX\Revolution\Tests\Model\Security;

use MODX\Revolution\modUser;
use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Processors\ProcessorResponse;
use MODX\Revolution\Processors\System\Registry\Register\Read;
use MODX\Revolution\Registry\modDbRegister;
use MODX\Revolution\Registry\modRegistry;
use MODX\Revolution\Security\PasswordResetToken;

/**
 * Tests for the signed password-reset / magic-login token helper.
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group Security
 * @group PasswordResetToken
 */
class PasswordResetTokenTest extends MODxTestCase
{
    public const USERNAME = 'prt-unit-test-user';
    public const HASH = 'a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4';

    /** @var modUser $user */
    protected $user;

    /**
     * Persist a fixture user so verify()'s username lookup resolves.
     *
     * @before
     */
    public function setUpFixtures()
    {
        parent::setUpFixtures();
        $this->removeFixtures();

        $user = $this->modx->newObject(modUser::class);
        $user->fromArray([
            'username' => self::USERNAME,
            'active' => true,
        ]);
        // Exercise the real hashing path so get('password') is realistic key material.
        $user->set('password', 'unit-test-password');
        if (!$user->save()) {
            $this->fail('Could not save fixture user for PasswordResetTokenTest');
        }
        $this->user = $user;
    }

    /**
     * @after
     */
    public function tearDownFixtures()
    {
        $this->removeFixtures();
    }

    protected function removeFixtures()
    {
        $existing = $this->modx->getObject(modUser::class, ['username' => self::USERNAME]);
        if ($existing) {
            $existing->remove();
        }
        $register = $this->getUserRegister();
        $register->subscribe('/pwd/change/' . PasswordResetToken::storageKey(self::HASH));
        $register->read(['poll_limit' => 1, 'remove_read' => true]);
    }

    /**
     * The database register that holds reset and magic-login tokens.
     *
     * @return modDbRegister
     */
    protected function getUserRegister()
    {
        /** @var modDbRegister $register */
        $register = $this->modx->getService('registry', modRegistry::class)
            ->getRegister('user', modDbRegister::class);
        $register->connect();

        return $register;
    }

    /**
     * Store a token the way the login controller and user processors do.
     *
     * @param string $token
     */
    protected function storeToken($token)
    {
        $key = PasswordResetToken::storageKey($token);
        $register = $this->getUserRegister();
        $register->subscribe('/pwd/change/');
        $register->send(
            '/pwd/change/',
            [$key => PasswordResetToken::sign($this->user, '/pwd/change/', $key)],
            ['ttl' => 300]
        );
    }

    /**
     * Look a submitted token up the way the login controller does.
     *
     * @param string $token
     *
     * @return modUser|null
     */
    protected function lookupToken($token)
    {
        $key = PasswordResetToken::storageKey($token);
        $register = $this->getUserRegister();
        $register->subscribe('/pwd/change/' . $key);
        $record = $register->read(['poll_limit' => 1, 'remove_read' => false]);
        $value = !empty($record) ? reset($record) : null;

        return $value === null ? null : PasswordResetToken::verify($this->modx, '/pwd/change/', $key, $value);
    }

    /**
     * The storage key is a fixed-length hash that differs from the token.
     */
    public function testStorageKeyIsHashOfToken()
    {
        $key = PasswordResetToken::storageKey(self::HASH);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $key);
        $this->assertNotSame(self::HASH, $key);
        $this->assertSame($key, PasswordResetToken::storageKey(self::HASH));
        $this->assertNotSame($key, PasswordResetToken::storageKey('a-different-hash'));
    }

    /**
     * A stored token can be looked up with the token sent to the user.
     */
    public function testStoredTokenIsFoundByToken()
    {
        $this->storeToken(self::HASH);

        $user = $this->lookupToken(self::HASH);
        $this->assertInstanceOf(modUser::class, $user);
        $this->assertSame(self::USERNAME, $user->get('username'));
    }

    /**
     * Reading the register back through the registry Read processor exposes
     * neither the token nor a key that works in its place.
     */
    public function testTokenReadBackFromRegisterIsUnusable()
    {
        $this->storeToken(self::HASH);

        /* Read as a logged-in manager user, which is what the attack requires. */
        $originalUser = $this->modx->user;
        $originalTokens = $_SESSION['modx.user.contextTokens'] ?? null;
        $_SESSION['modx.user.contextTokens'] = ['mgr' => $this->user->get('id')];
        $this->modx->user = $this->user;
        try {
            /** @var ProcessorResponse $response */
            $response = $this->modx->runProcessor(Read::class, [
                'register' => 'user',
                'register_class' => modDbRegister::class,
                'topic' => '/pwd/change/',
                'include_keys' => true,
                'remove_read' => false,
                'poll_limit' => 1,
                'time_limit' => 1,
            ]);
        } finally {
            $this->modx->user = $originalUser;
            if ($originalTokens === null) {
                unset($_SESSION['modx.user.contextTokens']);
            } else {
                $_SESSION['modx.user.contextTokens'] = $originalTokens;
            }
        }
        $messages = json_decode((string)$response->getMessage(), true);
        $this->assertIsArray($messages);
        $this->assertArrayNotHasKey(self::HASH, $messages);
        $this->assertArrayHasKey(PasswordResetToken::storageKey(self::HASH), $messages);

        foreach (array_keys($messages) as $readBack) {
            $this->assertNull($this->lookupToken((string)$readBack));
        }
        $this->assertInstanceOf(modUser::class, $this->lookupToken(self::HASH));
    }

    /**
     * A signed value verifies back to the same user for the matching topic + hash.
     */
    public function testSignVerifyRoundTrip()
    {
        $value = PasswordResetToken::sign($this->user, '/pwd/change/', self::HASH);
        $this->assertIsArray($value);
        $this->assertSame(self::USERNAME, $value['u']);
        $this->assertArrayHasKey('m', $value);

        $user = PasswordResetToken::verify($this->modx, '/pwd/change/', self::HASH, $value);
        $this->assertInstanceOf(modUser::class, $user);
        $this->assertSame(self::USERNAME, $user->get('username'));
    }

    /**
     * Legacy / forged bare-string values (the old token format) are rejected.
     */
    public function testRejectsLegacyStringValue()
    {
        $this->assertNull(
            PasswordResetToken::verify($this->modx, '/pwd/change/', self::HASH, self::USERNAME)
        );
    }

    /**
     * A value with a wrong signature is rejected.
     */
    public function testRejectsTamperedMac()
    {
        $value = PasswordResetToken::sign($this->user, '/pwd/change/', self::HASH);
        $value['m'] = 'deadbeef';
        $this->assertNull(
            PasswordResetToken::verify($this->modx, '/pwd/change/', self::HASH, $value)
        );
    }

    /**
     * A value missing the signature entirely is rejected.
     */
    public function testRejectsMissingMac()
    {
        $this->assertNull(
            PasswordResetToken::verify($this->modx, '/pwd/change/', self::HASH, ['u' => self::USERNAME])
        );
    }

    /**
     * A token issued for one topic cannot be replayed against another.
     */
    public function testRejectsCrossTopicReplay()
    {
        $value = PasswordResetToken::sign($this->user, '/pwd/change/', self::HASH);
        $this->assertNull(
            PasswordResetToken::verify($this->modx, '/pwd/magiclink/', self::HASH, $value)
        );
    }

    /**
     * Swapping the username in a value (forgery attempt) invalidates the signature.
     */
    public function testRejectsSwappedUsername()
    {
        $value = PasswordResetToken::sign($this->user, '/pwd/change/', self::HASH);
        $value['u'] = 'some-other-user';
        $this->assertNull(
            PasswordResetToken::verify($this->modx, '/pwd/change/', self::HASH, $value)
        );
    }

    /**
     * A value only verifies for the exact hash it was signed with.
     */
    public function testRejectsHashMismatch()
    {
        $value = PasswordResetToken::sign($this->user, '/pwd/change/', self::HASH);
        $this->assertNull(
            PasswordResetToken::verify($this->modx, '/pwd/change/', 'a-different-hash', $value)
        );
    }

    /**
     * An unknown username is rejected (no user to key the signature on).
     */
    public function testRejectsUnknownUser()
    {
        $value = [
            'u' => 'no-such-user-exists',
            'm' => 'anything',
        ];
        $this->assertNull(
            PasswordResetToken::verify($this->modx, '/pwd/change/', self::HASH, $value)
        );
    }
}
