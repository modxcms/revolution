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
namespace MODX\Revolution\Tests\Processors\Security\Profile;

use MODX\Revolution\modUser;
use MODX\Revolution\modUserSetting;
use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Processors\ProcessorResponse;
use MODX\Revolution\Processors\Security\Profile\UpdateTheme;

/**
 * Tests related to the security/profile/updatetheme processor, which stores
 * the current user's manager theme preference (light/dark/system).
 *
 * @package modx-test
 * @subpackage modx
 * @group Processors
 * @group Security
 * @group Profile
 * @group UpdateTheme
 */
class UpdateThemeTest extends MODxTestCase
{
    /**
     * Setup fixtures before each test.
     *
     * @before
     */
    public function setUpFixtures()
    {
        parent::setUpFixtures();
        $this->removeThemeSetting();
    }

    /**
     * Cleanup data after this test.
     *
     * @after
     */
    public function tearDownFixtures()
    {
        parent::tearDownFixtures();
        $this->removeThemeSetting();
    }

    private function removeThemeSetting()
    {
        $setting = $this->modx->getObject(modUserSetting::class, [
            'key' => 'manager_dark_mode',
            'user' => $this->modx->user->get('id'),
        ]);
        if ($setting) {
            $setting->remove();
        }
    }

    /**
     * Tests the security/profile/updatetheme processor with each allowed value.
     *
     * @param string $value
     * @dataProvider providerAllowedValues
     */
    public function testAllowedValuesAreSaved($value)
    {
        /** @var ProcessorResponse $result */
        $result = $this->modx->runProcessor(UpdateTheme::class, ['value' => $value]);
        $this->assertNotEmpty($result, 'Could not load ' . UpdateTheme::class . ' processor');

        $s = $this->checkForSuccess($result);
        $this->assertTrue($s, 'Processor failed for allowed value `' . $value . '`: ' . $result->getMessage());

        /** @var modUserSetting $setting */
        $setting = $this->modx->getObject(modUserSetting::class, [
            'key' => 'manager_dark_mode',
            'user' => $this->modx->user->get('id'),
        ]);
        $this->assertNotEmpty($setting, 'Expected a modUserSetting row for manager_dark_mode');
        $this->assertEquals($value, $setting->get('value'));
    }

    /**
     * Data provider of allowed theme values.
     * @return array
     */
    public function providerAllowedValues()
    {
        return [
            ['light'],
            ['dark'],
            ['system'],
        ];
    }

    /**
     * Tests that an existing preference is updated in place rather than
     * duplicated when the user switches theme again.
     */
    public function testChangingValueUpdatesExistingSetting()
    {
        $first = $this->modx->runProcessor(UpdateTheme::class, ['value' => 'dark']);
        $this->assertTrue($this->checkForSuccess($first), 'Could not save initial value: ' . $first->getMessage());

        $second = $this->modx->runProcessor(UpdateTheme::class, ['value' => 'light']);
        $this->assertTrue($this->checkForSuccess($second), 'Could not save updated value: ' . $second->getMessage());

        $count = $this->modx->getCount(modUserSetting::class, [
            'key' => 'manager_dark_mode',
            'user' => $this->modx->user->get('id'),
        ]);
        $this->assertEquals(1, $count, 'Expected exactly one manager_dark_mode row for the user, found ' . $count);

        /** @var modUserSetting $setting */
        $setting = $this->modx->getObject(modUserSetting::class, [
            'key' => 'manager_dark_mode',
            'user' => $this->modx->user->get('id'),
        ]);
        $this->assertEquals('light', $setting->get('value'));
    }

    /**
     * Tests that values outside the allowlist are rejected and nothing is
     * persisted.
     *
     * @param mixed $value
     * @dataProvider providerDisallowedValues
     */
    public function testDisallowedValuesAreRejected($value)
    {
        $result = $this->modx->runProcessor(UpdateTheme::class, ['value' => $value]);
        $this->assertNotEmpty($result, 'Could not load ' . UpdateTheme::class . ' processor');

        $s = $this->checkForSuccess($result);
        $this->assertFalse($s, 'Processor succeeded for a disallowed value: ' . var_export($value, true));

        $count = $this->modx->getCount(modUserSetting::class, [
            'key' => 'manager_dark_mode',
            'user' => $this->modx->user->get('id'),
        ]);
        $this->assertEquals(0, $count, 'A disallowed value should not be persisted.');
    }

    /**
     * Data provider of disallowed/invalid theme values.
     * @return array
     */
    public function providerDisallowedValues()
    {
        return [
            ['auto'],
            [''],
            ['Dark'],
            ['light; drop table modx_user_settings'],
        ];
    }

    /**
     * UpdateTheme must declare the change_profile permission for Processor::run()
     * (so a user without it cannot save a theme — PR #16863 test step 4), and
     * checkPermissions() must actually deny a user who lacks it.
     *
     * The suite runs as a sudo admin, so the functional half swaps in a
     * freshly created user with no ACL group memberships. Where the harness
     * has no context policies loaded checkPolicy() falls back to allow
     * (see modAccessibleObject::checkPolicy()), in which case the functional
     * half is skipped explicitly instead of silently passing on the
     * property assertion alone — the structural assertion always runs.
     */
    public function testUserWithoutChangeProfilePermissionIsDenied()
    {
        $defaults = (new \ReflectionClass(UpdateTheme::class))->getDefaultProperties();
        $this->assertSame('change_profile', $defaults['permission'] ?? null);

        $other = $this->modx->newObject(modUser::class);
        $other->fromArray([
            'username' => 'theme_noperm_' . uniqid(),
            'password' => md5('x'),
            'active' => true,
            'sudo' => false,
        ]);
        $other->save();

        $originalUser = $this->modx->user;
        try {
            $this->modx->user = $other;
            $processor = new UpdateTheme($this->modx, ['value' => 'dark']);
            if ($processor->checkPermissions()) {
                $this->markTestSkipped(
                    'checkPolicy() allows by default in this harness (no context policies loaded); '
                    . 'functional ACL denial cannot be observed here.'
                );
            }
            $this->assertFalse($processor->checkPermissions());

            $result = $this->modx->runProcessor(UpdateTheme::class, ['value' => 'dark']);
            $this->assertFalse(
                $this->checkForSuccess($result),
                'Processor must refuse to save a theme without change_profile.'
            );
            $count = $this->modx->getCount(modUserSetting::class, [
                'key' => 'manager_dark_mode',
                'user' => $other->get('id'),
            ]);
            $this->assertEquals(0, $count);
        } finally {
            $this->modx->user = $originalUser;
            $other->remove();
        }
    }

    /**
     * A non-scalar value (e.g. a crafted `value[]=` POST field) must be
     * rejected cleanly instead of raising an "Array to string" warning.
     */
    public function testArrayValueIsRejected()
    {
        $result = $this->modx->runProcessor(UpdateTheme::class, ['value' => ['dark']]);
        $this->assertNotEmpty($result);
        $this->assertFalse(
            $this->checkForSuccess($result),
            'Processor succeeded for an array value.'
        );

        $count = $this->modx->getCount(modUserSetting::class, [
            'key' => 'manager_dark_mode',
            'user' => $this->modx->user->get('id'),
        ]);
        $this->assertEquals(0, $count, 'An array value should not be persisted.');
    }

    /**
     * Saving must invalidate the cached user config (biz87 review on
     * PR #16863): a stale session copy must not survive the save, and the
     * in-request config must reflect the new value immediately.
     */
    public function testProcessorInvalidatesCachedUserConfig()
    {
        $sessionKey = 'modx.mgr.user.config';
        $originalSession = $_SESSION[$sessionKey] ?? null;
        $originalUserConfig = $this->modx->_userConfig;

        $_SESSION[$sessionKey] = ['manager_dark_mode' => 'light'];
        $this->modx->_userConfig['manager_dark_mode'] = 'light';
        $this->modx->config['manager_dark_mode'] = 'light';

        try {
            $result = $this->modx->runProcessor(UpdateTheme::class, ['value' => 'dark']);
            $this->assertTrue($this->checkForSuccess($result), $result->getMessage());

            $cached = $_SESSION[$sessionKey]['manager_dark_mode'] ?? null;
            $this->assertNotSame(
                'light',
                $cached,
                'Stale cached user config survived the save (session was not invalidated).'
            );
            $this->assertSame(
                'dark',
                $this->modx->getOption('manager_dark_mode', null, null),
                'In-request config still holds the previous theme after save.'
            );
        } finally {
            if ($originalSession === null) {
                unset($_SESSION[$sessionKey]);
            } else {
                $_SESSION[$sessionKey] = $originalSession;
            }
            $this->modx->_userConfig = $originalUserConfig;
            unset($this->modx->config['manager_dark_mode']);
        }
    }

    /**
     * A forged user property must not rewrite another profile's preference.
     */
    public function testCannotOverwriteOtherUserSettingViaProperty()
    {
        $other = $this->modx->newObject(modUser::class);
        $other->fromArray([
            'username' => 'theme_other_' . uniqid(),
            'password' => md5('x'),
            'active' => true,
        ]);
        $other->save();
        $otherId = (int) $other->get('id');

        $foreign = $this->modx->newObject(modUserSetting::class);
        $foreign->fromArray([
            'user' => $otherId,
            'key' => 'manager_dark_mode',
            'value' => 'light',
            'namespace' => 'core',
            'area' => 'manager',
        ], '', true, true);
        $foreign->save();

        $result = $this->modx->runProcessor(UpdateTheme::class, [
            'value' => 'dark',
            'user' => $otherId,
            'id' => $otherId,
        ]);
        $this->assertTrue($this->checkForSuccess($result), $result->getMessage());

        $foreignFresh = $this->modx->getObject(modUserSetting::class, [
            'key' => 'manager_dark_mode',
            'user' => $otherId,
        ]);
        $this->assertEquals('light', $foreignFresh->get('value'));

        $mine = $this->modx->getObject(modUserSetting::class, [
            'key' => 'manager_dark_mode',
            'user' => $this->modx->user->get('id'),
        ]);
        $this->assertNotEmpty($mine);
        $this->assertEquals('dark', $mine->get('value'));

        $foreignFresh->remove();
        $other->remove();
    }
}
