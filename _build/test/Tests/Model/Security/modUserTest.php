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


use MODX\Revolution\Hashing\modMD5;
use MODX\Revolution\Hashing\modNative;
use MODX\Revolution\Hashing\modPBKDF2;
use MODX\Revolution\modUser;
use MODX\Revolution\MODxTestCase;

/**
 * Tests related to the modUser class.
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group User
 * @group modUser
 */
class modUserTest extends MODxTestCase {
    /** @var modUser $user */
    public $user;
    /**
     * Setup dummy data for each test.
     *
     * @before
     */
    public function setUpFixtures() {
        parent::setUpFixtures();
        $this->user = $this->modx->newObject(modUser::class);
        $this->user->fromArray([
            'id' => 123456,
            'username' => 'unit-test-user',
            'password' => md5('boogles'),
            'cachepwd' => '',
            'class_key' => modUser::class,
            'active' => true,
            'remote_key' => '',
            'remote_data' => [],
            'hash_class' => 'hashing.modMD5',
            'salt' => '',
            'primary_group' => 1,
        ],'',true,true);
    }

    /**
     * Test the overrides on xPDOObject::set for the user
     *
     * @param string $field
     * @param mixed $value
     * @param mixed $expected
     * @dataProvider providerSet
     */
    public function testSet($field,$value,$expected) {
        $this->user->set($field,$value);
        $actual = $this->user->get($field);
        $this->assertEquals($expected,$actual);
    }
    /**
     * @return array
     */
    public function providerSet() {
        return [
            ['cachepwd','boogie',md5('boogie')],
        ];
    }

    /**
     * Setting a new password on a user with a legacy hash class stores it with modNative,
     * and drops a pending cachepwd that was hashed with the legacy class.
     */
    public function testSetPasswordUpgradesLegacyHashClass()
    {
        $this->user->set('cachepwd', 'pending-password');
        $this->assertSame(md5('pending-password'), $this->user->get('cachepwd'));
        $this->assertSame('hashing.modMD5', $this->user->get('hash_class'));

        $this->user->set('password', 'boogie');
        $this->assertSame(modNative::class, $this->user->get('hash_class'));
        $this->assertTrue(password_verify('boogie', $this->user->get('password')));
        $this->assertSame('', $this->user->get('cachepwd'));
        $this->assertTrue($this->user->passwordMatches('boogie'));
    }

    /**
     * Setting a password keeps the native hash class and any pending cachepwd.
     */
    public function testSetPasswordKeepsNativeHashClass()
    {
        $this->user->set('hash_class', modNative::class);
        $this->user->set('cachepwd', 'pending-password');
        $this->user->set('password', 'boogie');

        $this->assertSame(modNative::class, $this->user->get('hash_class'));
        $this->assertTrue(password_verify('boogie', $this->user->get('password')));
        $this->assertTrue(password_verify('pending-password', $this->user->get('cachepwd')));
    }

    /**
     * Ensure generateToken returns a non-empty value
     * @return void
     */
    public function testGenerateToken() {
        $token = $this->user->generateToken('');
        $this->assertNotEmpty($token);
    }

    /**
     *
     * @param int $length
     * @param array $options
     * @dataProvider providerGeneratePassword
     */
    public function testGeneratePassword($length, array $options = []) {
        $password = $this->user->generatePassword($length, $options);
        $this->assertNotEmpty($password);
        $this->assertEquals($length, strlen($password));
    }
    /**
     * @return array
     */
    public function providerGeneratePassword() {
        return [
            [12],
            [18],
        ];
    }

    public function testGeneratePasswordWithPasswordLengthOption()
    {
        $password = $this->user->generatePassword();
        $this->assertNotEmpty($password);
        $this->assertNotEquals(12, strlen($password));

        $this->modx->setOption('password_generated_length', 12);
        $anotherPassword = $this->user->generatePassword();
        $this->assertNotEmpty($anotherPassword);
        $this->assertEquals(12, strlen($anotherPassword));

        $this->modx->setOption('password_generated_length', '');
        $yetAnotherPassword = $this->user->generatePassword();
        $this->assertNotEmpty($yetAnotherPassword);
        $this->assertEquals(16, strlen($yetAnotherPassword));
    }

    public function testGeneratePasswordMinLength()
    {
        $defaultPasswordMinLength = $this->modx->getOption('password_min_length', 12);
        $password = $this->user->generatePassword();
        $this->assertGreaterThanOrEqual($defaultPasswordMinLength, strlen($password));

        $passwordGeneratedLength = 16;
        $passwordMinLength = 12;
        $this->modx->setOption('password_generated_length', $passwordGeneratedLength);
        $this->modx->setOption('password_min_length', $passwordMinLength);
        $anotherPassword = $this->user->generatePassword();
        $this->assertGreaterThanOrEqual($passwordMinLength, strlen($anotherPassword));
    }

    /**
     * Ensure passwordMatches works
     * @return void
     */
    public function testPasswordMatches() {
        $this->assertTrue($this->user->passwordMatches('boogles'));
        $this->assertFalse($this->user->passwordMatches('bugles'));
    }

    /**
     * Create and save a user whose password is hashed with the given hash class.
     *
     * @param string $hashClass
     * @param string $password
     *
     * @return modUser
     */
    protected function createSavedUser($hashClass, $password)
    {
        /** @var modUser $user */
        $user = $this->modx->newObject(modUser::class);
        $user->fromArray([
            'username' => 'unit-test-rehash-' . bin2hex(random_bytes(6)),
            'active' => true,
            'class_key' => modUser::class,
            'primary_group' => 0,
        ]);
        $user->set('password', $password);
        $this->assertTrue($user->save());

        if ($hashClass !== modNative::class) {
            /* set() always stores new passwords natively, so write the legacy hash directly */
            $hash = $this->modx->hashing->getHash('', $hashClass)->hash($password, ['salt' => $user->get('salt')]);
            $this->modx->updateCollection(modUser::class, [
                'hash_class' => $hashClass,
                'password' => $hash,
            ], ['id' => $user->get('id')]);
            $user = $this->modx->getObject(modUser::class, $user->get('id'), false);
            $this->assertSame($hashClass, $user->get('hash_class'));
            $this->assertSame($hash, $user->get('password'));
        }

        return $user;
    }

    /**
     * Legacy hash classes are moved to modNative.
     *
     * @dataProvider providerLegacyHashClasses
     */
    public function testRehashPasswordUpgradesLegacyHashClass($hashClass)
    {
        $user = $this->createSavedUser($hashClass, 'legacy-password');
        try {
            $legacyHash = $user->get('password');
            $this->assertTrue($user->passwordMatches('legacy-password'));

            $this->assertTrue($user->rehashPassword('legacy-password'));
            $this->assertSame(modNative::class, $user->get('hash_class'));
            $this->assertNotSame($legacyHash, $user->get('password'));
            $this->assertTrue(password_verify('legacy-password', $user->get('password')));

            /** @var modUser $reloaded */
            $reloaded = $this->modx->getObject(modUser::class, $user->get('id'), false);
            $this->assertSame(modNative::class, $reloaded->get('hash_class'));
            $this->assertTrue($reloaded->passwordMatches('legacy-password'));
            $this->assertFalse($reloaded->passwordMatches('wrong-password'));

            $this->assertFalse($reloaded->rehashPassword('legacy-password'));
        } finally {
            $user->remove();
        }
    }

    public function providerLegacyHashClasses()
    {
        return [
            [modMD5::class],
            [modPBKDF2::class],
        ];
    }

    /**
     * A legacy hash is not migrated while a pending password is stored in cachepwd.
     */
    public function testRehashPasswordSkipsLegacyHashWithPendingCachePassword()
    {
        $user = $this->createSavedUser(modMD5::class, 'legacy-password');
        try {
            $user->set('cachepwd', 'pending-password');
            $user->save();
            $hash = $user->get('password');

            $this->assertFalse($user->rehashPassword('legacy-password'));
            $this->assertSame(modMD5::class, $user->get('hash_class'));
            $this->assertSame($hash, $user->get('password'));
        } finally {
            $user->remove();
        }
    }

    /**
     * A current native hash is left alone.
     */
    public function testRehashPasswordLeavesCurrentNativeHash()
    {
        $user = $this->createSavedUser(modNative::class, 'native-password');
        try {
            $hash = $user->get('password');

            $this->assertFalse($user->rehashPassword('native-password'));
            $this->assertSame($hash, $user->get('password'));
        } finally {
            $user->remove();
        }
    }

    /**
     * A native hash with outdated parameters is regenerated.
     */
    public function testRehashPasswordUpdatesOutdatedNativeHash()
    {
        $user = $this->createSavedUser(modNative::class, 'native-password');
        try {
            $outdated = password_hash('native-password', PASSWORD_BCRYPT, ['cost' => 4]);
            $this->assertTrue(password_needs_rehash($outdated, PASSWORD_DEFAULT));
            $this->modx->updateCollection(modUser::class, ['password' => $outdated], ['id' => $user->get('id')]);
            $user = $this->modx->getObject(modUser::class, $user->get('id'), false);
            $this->assertSame($outdated, $user->get('password'));

            $this->assertTrue($user->rehashPassword('native-password'));
            $this->assertNotSame($outdated, $user->get('password'));
            $this->assertFalse(password_needs_rehash($user->get('password'), PASSWORD_DEFAULT));
            $this->assertTrue($user->passwordMatches('native-password'));
        } finally {
            $user->remove();
        }
    }

    /**
     * A wrong password never changes the stored password.
     *
     * @dataProvider providerAllHashClasses
     */
    public function testRehashPasswordRejectsWrongPassword($hashClass)
    {
        $user = $this->createSavedUser($hashClass, 'right-password');
        try {
            $hash = $user->get('password');

            $this->assertFalse($user->rehashPassword('wrong-password'));
            $this->assertSame($hashClass, $user->get('hash_class'));
            $this->assertSame($hash, $user->get('password'));
            $this->assertTrue($user->passwordMatches('right-password'));
            $this->assertFalse($user->passwordMatches('wrong-password'));
        } finally {
            $user->remove();
        }
    }

    public function providerAllHashClasses()
    {
        return [
            [modMD5::class],
            [modPBKDF2::class],
            [modNative::class],
        ];
    }

    /**
     * A native hash with outdated parameters is not replaced by a wrong password.
     */
    public function testRehashPasswordRejectsWrongPasswordForOutdatedNativeHash()
    {
        $user = $this->createSavedUser(modNative::class, 'native-password');
        try {
            $outdated = password_hash('native-password', PASSWORD_BCRYPT, ['cost' => 4]);
            $this->modx->updateCollection(modUser::class, ['password' => $outdated], ['id' => $user->get('id')]);
            $user = $this->modx->getObject(modUser::class, $user->get('id'), false);

            $this->assertFalse($user->rehashPassword('wrong-password'));
            $this->assertSame($outdated, $user->get('password'));
        } finally {
            $user->remove();
        }
    }

    /**
     * An unsaved user, or an empty password, is never rehashed.
     */
    public function testRehashPasswordIgnoresNewUserAndEmptyPassword()
    {
        $this->assertFalse($this->user->rehashPassword('boogles'));

        $user = $this->createSavedUser(modMD5::class, 'legacy-password');
        try {
            $this->assertFalse($user->rehashPassword(''));
            $this->assertSame(modMD5::class, $user->get('hash_class'));
        } finally {
            $user->remove();
        }
    }

    /**
     * The session token changes with the password and nothing else.
     */
    public function testSessionTokenChangesWithPassword()
    {
        $this->user->set('password', 'one-password');
        $first = $this->user->getSessionToken();
        $this->assertSame(1, preg_match('/^[a-f0-9]{64}$/', $first));
        $this->assertSame($first, $this->user->getSessionToken());

        $this->user->set('cachepwd', 'cache-value');
        $this->assertSame($first, $this->user->getSessionToken());

        $this->user->set('password', 'two-password');
        $this->assertNotSame($first, $this->user->getSessionToken());
    }

    /**
     * A context is authenticated only when its own copy of the token matches.
     */
    public function testIsSessionTokenValidPerContext()
    {
        $previous = isset($_SESSION) ? $_SESSION : null;
        $_SESSION = [];

        $this->assertFalse($this->user->isSessionTokenValid('web'));

        $this->user->set('password', 'one-password');
        $token = $this->user->getSessionToken();
        $this->assertFalse($this->user->isSessionTokenValid('web'));

        $_SESSION[modUser::SESSION_TOKENS_KEY] = [
            'web' => $token,
            'mgr' => 'different-token',
        ];
        $this->assertTrue($this->user->isSessionTokenValid('web'));
        $this->assertFalse($this->user->isSessionTokenValid('mgr'));
        $this->assertFalse($this->user->isSessionTokenValid(''));

        if ($previous === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $previous;
        }
    }

    /**
     * After a password change, the current session keeps only its own contexts valid.
     */
    public function testRefreshSessionTokensUpdatesOnlyThisUsersContexts()
    {
        $previous = isset($_SESSION) ? $_SESSION : null;

        $this->user->set('password', 'one-password');
        $oldToken = $this->user->getSessionToken();
        $_SESSION = [
            'modx.user.contextTokens' => ['mgr' => 123456, 'web' => 654321],
            modUser::SESSION_TOKENS_KEY => ['mgr' => $oldToken, 'web' => 'another-users-token'],
        ];
        $stolenSession = $_SESSION;

        $this->user->set('password', 'two-password');
        $this->user->refreshSessionTokens();

        $this->assertTrue($this->user->isSessionTokenValid('mgr'));
        $this->assertSame('another-users-token', $_SESSION[modUser::SESSION_TOKENS_KEY]['web']);

        $_SESSION = $stolenSession;
        $this->assertFalse($this->user->isSessionTokenValid('mgr'));

        if ($previous === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $previous;
        }
    }
}
