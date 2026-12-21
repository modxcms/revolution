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

use MODX\Revolution\Mail\modPHPMailer;
use MODX\Revolution\modUser;
use MODX\Revolution\modUserProfile;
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
class modUserTest extends MODxTestCase
{
    /** @var modUser $user */
    public $user;
    /**
     * Setup dummy data for each test.
     *
     * @before
     */
    public function setUpFixtures()
    {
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
        ], '', true, true);
    }

    /**
     * Test the overrides on xPDOObject::set for the user
     *
     * @param string $field
     * @param mixed $value
     * @param mixed $expected
     * @dataProvider providerSet
     */
    public function testSet($field, $value, $expected)
    {
        $this->user->set($field, $value);
        $actual = $this->user->get($field);
        $this->assertEquals($expected, $actual);
    }
    /**
     * @return array
     */
    public function providerSet()
    {
        return [
            ['password','boogie',md5('boogie')],
            ['cachepwd','boogie',md5('boogie')],
        ];
    }

    /**
     * Ensure generateToken returns a non-empty value
     * @return void
     */
    public function testGenerateToken()
    {
        $token = $this->user->generateToken('');
        $this->assertNotEmpty($token);
    }

    /**
     *
     * @param int $length
     * @param array $options
     * @dataProvider providerGeneratePassword
     */
    public function testGeneratePassword($length, array $options = [])
    {
        $password = $this->user->generatePassword($length, $options);
        $this->assertNotEmpty($password);
        $this->assertEquals($length, strlen($password));
    }
    /**
     * @return array
     */
    public function providerGeneratePassword()
    {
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
    public function testPasswordMatches()
    {
        $this->assertTrue($this->user->passwordMatches('boogles'));
        $this->assertFalse($this->user->passwordMatches('bugles'));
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

    /**
     * Ensure sendEmail uses optional to and toName options to override recipient
     * @return void
     */
    public function testSendEmailWithToAndToNameOptions()
    {
        $profile = $this->modx->newObject(modUserProfile::class);
        $profile->set('email', 'primary@example.com');
        $profile->set('fullname', 'Primary User');
        $this->user->addOne($profile, 'Profile');

        $capture = new \stdClass();
        $capture->to = null;
        $capture->toName = null;

        $mockMail = new class ($this->modx, $capture) extends modPHPMailer {
            private $capture;

            public function __construct(\MODX\Revolution\modX &$modx, \stdClass $capture)
            {
                parent::__construct($modx, []);
                $this->capture = $capture;
            }

            public function address($type, $email, $name = '')
            {
                if ($type === 'to') {
                    $this->capture->to = $email;
                    $this->capture->toName = $name;
                }
                return parent::address($type, $email, $name);
            }

            public function send(array $attributes = [])
            {
                return true;
            }
        };

        $previousMail = $this->modx->services->has('mail') ? $this->modx->services->get('mail') : null;
        $this->modx->services->add('mail', $mockMail);
        try {
            $customEmail = 'backup@example.com';
            $customName = 'Backup Recipient';
            $result = $this->user->sendEmail('Test body', [
                'to' => $customEmail,
                'toName' => $customName,
            ]);

            $this->assertTrue($result);
            $this->assertSame($customEmail, $capture->to);
            $this->assertSame($customName, $capture->toName);
        } finally {
            if ($previousMail) {
                $this->modx->services->add('mail', $previousMail);
            } else {
                unset($this->modx->services['mail']);
            }
        }
    }
}
