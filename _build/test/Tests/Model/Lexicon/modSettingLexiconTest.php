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

namespace MODX\Revolution\Tests\Model\Lexicon;

use PHPUnit\Framework\TestCase;

/**
 * Tests for system setting lexicon entries.
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group Lexicon
 */
class modSettingLexiconTest extends TestCase
{
    /**
     * Ensures the sign-up email description only documents placeholders the processor provides.
     */
    public function testSignupEmailMessageDocumentsOnlyProvidedPlaceholders()
    {
        $lang = $this->loadEnglishSettingLexicon();

        $this->assertArrayHasKey('setting_signupemail_message_desc', $lang);
        $this->assertArrayHasKey('setting_signupemail_message_default', $lang);

        $message = $lang['setting_signupemail_message_desc'] . ' ' . $lang['setting_signupemail_message_default'];
        preg_match_all('/\[\[\+([a-zA-Z0-9_]+)\]\]/', $message, $matches);

        // Placeholders explicitly set in Processors/Security/User/Create::sendNotificationEmail().
        $provided = ['uid', 'ufn', 'sname', 'surl'];
        $documented = array_values(array_unique($matches[1]));

        $undocumented = array_values(array_diff($documented, $provided));
        $missing = array_values(array_diff($provided, $documented));

        $this->assertSame([], $undocumented, 'Undocumented placeholders: ' . implode(', ', $undocumented));
        $this->assertSame([], $missing, 'Provided placeholders are not documented: ' . implode(', ', $missing));
    }

    /**
     * Ensures signupemail_message is installed as an optional override with an empty value.
     */
    public function testSignupEmailMessageIsShippedAsOptionalOverride()
    {
        $settings = $this->loadSystemSettings();

        $this->assertArrayHasKey('signupemail_message', $settings);
        $setting = $settings['signupemail_message'];

        $this->assertSame('signupemail_message', $setting['key']);
        $this->assertSame('', $setting['value'], 'An empty value keeps the login_signup_email default.');
        $this->assertSame('textarea', $setting['xtype']);
        $this->assertSame('authentication', $setting['area']);
    }

    /**
     * @return array
     */
    private function loadEnglishSettingLexicon()
    {
        $_lang = [];
        require $this->getRootPath() . '/core/lexicon/en/setting.inc.php';

        return $_lang;
    }

    /**
     * Loads the system settings transport with a minimal xPDO stub.
     *
     * @return array
     */
    private function loadSystemSettings()
    {
        $xpdo = new class {
            public function newObject($class)
            {
                return new class {
                    public $values = [];

                    public function fromArray(array $values)
                    {
                        $this->values = $values;

                        return true;
                    }
                };
            }
        };

        $settings = include $this->getRootPath() . '/_build/data/transport.core.system_settings.php';

        $result = [];
        foreach ($settings as $key => $object) {
            $result[$key] = $object->values;
        }

        return $result;
    }

    /**
     * @return string
     */
    private function getRootPath()
    {
        return dirname(__DIR__, 5);
    }
}
