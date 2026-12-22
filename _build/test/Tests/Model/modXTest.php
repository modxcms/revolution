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
namespace MODX\Revolution\Tests\Model;

use MODX\Revolution\modCacheManager;
use MODX\Revolution\modLexiconEntry;
use MODX\Revolution\modParser;
use MODX\Revolution\modX;
use MODX\Revolution\MODxTestCase;
use stdClass;

/**
 * Tests related to the main modX class.
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group modX
 */
class modXTest extends MODxTestCase
{
    /**
     * @before
     * @throws \xPDO\xPDOException
     */
    public function setUpFixtures()
    {
        parent::setUpFixtures();

        /*
         * This map following the next pattern:
         *  1 Mainpage
         *  2 Services
         *  └──3 Group of services
         *     └──4 Service
         *        └──5 SubService
         *  6 Catalog
         *  └──7 Category
         *     └──8 SubCategory
         *        └──9 SubCategory
         *           └──10 SubCategory
         *              └──11 SubCategory
         *                 └──12 SubCategory
         *                    └──13 SubCategory
         *                       └──14 SubCategory
         *                          └──15 SubCategory
         *                             └──16 SubCategory
         *                                └──17 SubCategory
         *                                   └──18 SubCategory
         *                                      └──19 SubCategory
         */
        $this->modx->resourceMap = [
            0 => [1, 2, 6],
            2 => [3],
            3 => [4],
            4 => [5],
            6 => [7],
            7 => [8],
            8 => [9],
            9 => [10],
            10 => [11],
            11 => [12],
            12 => [13],
            13 => [14],
            14 => [15],
            15 => [16],
            16 => [17],
            17 => [18],
            18 => [19]
        ];

        $ctx = new stdClass();
        $ctx->resourceMap = [
            21 => [22],
            22 => [23],
            23 => [24],
            24 => [25]
        ];
        $this->modx->contexts['custom'] = $ctx;
    }


    /**
     * Check the call to a single instance
     *
     * @after
     */
    public function testSingleInstance()
    {
        $this->modx->setOption('test_option', 'test');
        $this->assertTrue($this->modx->getOption('test_option') === modX::getInstance()->getOption('test_option'));
    }

    /**
     * Tear down fixtures after each test.
     *
     * @after
     */
    public function tearDownFixtures() {
        parent::tearDownFixtures();
        $this->modx->placeholders = [];
        $this->modx->resourceMap = [[1]];
        unset($this->modx->contexts['custom']);
        foreach (['proxy_host', 'proxy_port', 'proxy_username', 'proxy_password', 'proxy_auth_type'] as $proxyOption) {
            $this->modx->setOption($proxyOption, '');
        }
        $this->modx->setOption('proxy_type', 'HTTP');
    }
    /**
     * Test getting the modCacheManager instance.
     */
    public function testGetCacheManager() {
        $this->modx->getCacheManager();
        $this->assertInstanceOf(modCacheManager::class,$this->modx->cacheManager, "Failed to load a modCacheManager instance");
    }

    /**
     * @param string $expected
     * @param string $string
     * @param array $chars
     * @param string $allowedTags
     * @dataProvider providerSanitizeString
     */
    public function testSanitizeString($expected,$string,$chars = ['/',"'",'"','(',')',';','>','<'],$allowedTags = '') {
        if ($chars == null) $chars = ['/',"'",'"','(',')',';','>','<'];
        if ($allowedTags == null) $allowedTags = '';

        $result = $this->modx->sanitizeString($string,$chars,$allowedTags);
        $this->assertEquals($expected,$result);
    }
    /**
     * @return array
     */
    public function providerSanitizeString() {
        return [
            ['test','test'],
            ['Get this','Get (this)'],
        ];
    }

    /**
     * @param string $expected
     * @param mixed $cultureKey
     * @param string $default
     * @dataProvider providerSanitizeCultureKey
     */
    public function testSanitizeCultureKey($expected, $cultureKey, $default = 'en')
    {
        $this->assertEquals($expected, modX::sanitizeCultureKey($cultureKey, $default));
    }
    /**
     * @return array
     */
    public function providerSanitizeCultureKey()
    {
        return [
            /* legitimate language/locale keys are preserved */
            ['en', 'en'],
            ['de-DE', 'de-DE'],
            ['pt_BR', 'pt_BR'],
            ['en-US', 'en-US'],
            ['zh-CN', 'zh-CN'],
            /* tag injection, traversal, script and entity syntax fall back to the default */
            ['en', '[[!Register?&a=b]]'],
            ['en', 'en]]x'],
            ['en', '[[*pagetitle]]'],
            ['en', '../../etc/passwd'],
            ['en', '<script>'],
            ['en', 'a&#123;b'],
            ['en', '``'],
            ['en', ''],
            ['en', 'de DE'],
            ['en', null],
            ['en', ['en']],
            /* a caller-supplied default is honored on invalid input */
            ['fr', '[[bad]]', 'fr'],
        ];
    }

    /**
     * Run _initCulture() with the given request cultureKey and return the
     * resulting cultureKey, restoring the original state afterwards.
     *
     * @param mixed $requested The request cultureKey, or null for none.
     * @param array $options Options passed to _initCulture().
     * @return string
     */
    private function initCultureWith($requested, array $options = [])
    {
        $originalRequest = $_REQUEST['cultureKey'] ?? null;
        $originalSession = $_SESSION['cultureKey'] ?? null;
        $originalKey = $this->modx->cultureKey;
        $originalOption = $this->modx->getOption('cultureKey');
        unset($_SESSION['cultureKey']);
        if ($requested === null) {
            unset($_REQUEST['cultureKey']);
        } else {
            $_REQUEST['cultureKey'] = $requested;
        }
        try {
            $method = new \ReflectionMethod($this->modx, '_initCulture');
            $method->invoke($this->modx, array_merge(['setlocale' => false], $options));
            return $this->modx->cultureKey;
        } finally {
            $this->modx->cultureKey = $originalKey;
            $this->modx->setOption('cultureKey', $originalOption);
            if ($originalRequest === null) {
                unset($_REQUEST['cultureKey']);
            } else {
                $_REQUEST['cultureKey'] = $originalRequest;
            }
            if ($originalSession !== null) {
                $_SESSION['cultureKey'] = $originalSession;
            }
        }
    }

    /**
     * A requested cultureKey is used only if that language is installed.
     */
    public function testInitCultureAcceptsInstalledLanguage()
    {
        $this->assertSame('de', $this->initCultureWith('de', ['cultureKey' => 'en']));
    }

    /**
     * A well-formed but unknown cultureKey falls back to the default.
     */
    public function testInitCultureRejectsUnknownLanguage()
    {
        $this->assertSame('en', $this->initCultureWith('zzunknown', ['cultureKey' => 'en']));
        $this->assertSame('fr', $this->initCultureWith('zzunknown', ['cultureKey' => 'fr']));
        $this->assertSame('en', $this->initCultureWith('[[bad]]', ['cultureKey' => 'en']));
    }

    /**
     * The configured default is always used, even if no lexicon exists for it.
     */
    public function testInitCultureKeepsConfiguredDefault()
    {
        $this->assertSame('zzdefault', $this->initCultureWith(null, ['cultureKey' => 'zzdefault']));
        $this->assertSame('zzdefault', $this->initCultureWith('zzdefault', ['cultureKey' => 'zzdefault']));
    }

    /**
     * A language that exists only as lexicon entries in the database is accepted.
     */
    public function testInitCultureAcceptsDatabaseOnlyLanguage()
    {
        $entry = $this->modx->newObject(modLexiconEntry::class);
        $entry->fromArray([
            'name' => 'unit_test_culture_entry',
            'value' => 'Test',
            'topic' => 'default',
            'namespace' => 'core',
            'language' => 'zzdbonly',
        ]);
        $this->assertTrue($entry->save());
        try {
            $this->assertSame('zzdbonly', $this->initCultureWith('zzdbonly', ['cultureKey' => 'en']));
        } finally {
            $entry->remove();
        }
    }

    /**
     * @param array $parameters
     * @param string $expected
     * @dataProvider providerToQueryString
     */
    public function testToQueryString(array $parameters,$expected) {
        $result = modX::toQueryString($parameters);
        $this->assertEquals($expected,$result);
    }
    /**
     * @return array
     */
    public function providerToQueryString() {
        return [
            [['r' => 1],'r=1'],
            [['r' => 1,'s' => 2],'r=1&s=2'],
            [['r' => 1,'s' => 2,'t'],'r=1&s=2&0=t'],
            [['z' => 'Test space'],'z=Test+space'],
            [['a' => 'test/slash'],'a=test%2Fslash'],
        ];
    }

    /**
     * @param boolean $stopOnNotice
     * @dataProvider providerSetDebug
     */
    public function testSetDebug($stopOnNotice) {
        //$oldValue = $this->modx->setDebug(true,$stopOnNotice);
        $oldValue = $this->modx->getDebug();
        $this->modx->setDebug($stopOnNotice);
        $this->assertEquals($stopOnNotice, $this->modx->getDebug());
        //$this->assertEquals($stopOnNotice,$this->modx->stopOnNotice);
        $this->modx->setDebug($oldValue);
    }
    /**
     * @return array
     */
    public function providerSetDebug() {
        return [
            [true],
            [false],
        ];
    }

    /**
     * Test the getParser method
     */
    public function testGetParser() {
        $this->modx->getParser();
        $this->assertInstanceOf(modParser::class, $this->modx->parser, "Failed to load a modParser instance");
        $this->modx->parser = null;
    }

    /**
     * @param string $k
     * @param mixed $v
     * @dataProvider providerSetPlaceholder
     */
    public function testSetPlaceholder($k,$v) {
        $this->modx->setPlaceholder($k,$v);
        $this->assertEquals($v,$this->modx->placeholders[$k]);
    }
    /**
     * @return array
     */
    public function providerSetPlaceholder() {
        return [
            ['name', 'Joe'],
            ['testArray', ['one' => 1,'two' => 2]],
        ];
    }

    /**
     * @param array $placeholders
     * @param string $key
     * @param mixed $value
     * @param string $namespace
     * @dataProvider providerSetPlaceholders
     */
    public function testSetPlaceholders(array $placeholders,$key,$value,$namespace = '') {
        $this->modx->setPlaceholders($placeholders,$namespace);
        $this->assertEquals($value,$this->modx->placeholders[$key]);
    }
    /**
     * @return array
     */
    public function providerSetPlaceholders() {
        return [
            [['one' => 1,'two' => 2],'two',2],
            [['one' => 1,'two' => 2],'test.two',2,'test.'],
        ];
    }

    /**
     * @param $placeholders
     * @param $key
     * @param $value
     * @param string $prefix
     * @param string $separator
     * @param bool $restore
     * @dataProvider providerToPlaceholders
     */
    public function testToPlaceholders($placeholders,$key,$value,$prefix = '',$separator = '.',$restore = false) {
        $this->modx->toPlaceholders($placeholders,$prefix,$separator,$restore);
        $this->assertEquals($value,$this->modx->placeholders[$key]);
    }
    /**
     * @return array
     */
    public function providerToPlaceholders() {
        return [
            [['one' => 1,'two' => 2],'two',2],
            [['one' => 1,'two' => 2],'test.two',2,'test'],
            [['one' => 1,'two' => 2],'test-two',2,'test','-'],
        ];
    }

    /**
     * @param string $key
     * @param mixed $value
     * @param string $expectedKey
     * @param string $prefix
     * @param string $separator
     * @param bool $restore
     * @dataProvider providerToPlaceholder
     */
    public function testToPlaceholder($key,$value,$expectedKey,$prefix = '',$separator = '.',$restore = false) {
        $this->modx->toPlaceholder($key,$value,$prefix,$separator,$restore);
        $this->assertEquals($value,$this->modx->placeholders[$expectedKey]);
    }
    /**
     * @return array
     */
    public function providerToPlaceholder() {
        return [
            ['two',2,'two'],
            ['two',2,'test.two','test'],
            ['two',2,'test-two','test','-'],
        ];
    }

    /**
     * @param string $key
     * @param mixed $value
     * @dataProvider providerGetPlaceholder
     */
    public function testGetPlaceholder($key,$value) {
        $this->modx->setPlaceholder($key,$value);
        $result = $this->modx->getPlaceholder($key);
        $this->assertEquals($value,$result);
    }
    /**
     * @return array
     */
    public function providerGetPlaceholder() {
        return [
            ['test','one'],
            ['one', ['two' => 2]],
            ['123',456],
        ];
    }

    /**
     * @param string $key
     * @param mixed $value
     * @dataProvider providerUnsetPlaceholder
     */
    public function testUnsetPlaceholder($key,$value) {
        $this->modx->setPlaceholder($key,$value);
        $this->modx->unsetPlaceholder($key);
        $this->assertArrayNotHasKey($key,$this->modx->placeholders);
    }
    /**
     * @return array
     */
    public function providerUnsetPlaceholder() {
        return [
            ['test','one'],
            ['one', ['two' => 2]],
            [3,534],
        ];
    }

    /**
     * @param array $placeholders
     * @param array $placeholdersToUnset
     * @param string $keyToCheck
     * @dataProvider providerUnsetPlaceholders
     */
    public function testUnsetPlaceholders(array $placeholders,array $placeholdersToUnset,$keyToCheck) {
        $this->modx->setPlaceholders($placeholders);
        $this->modx->unsetPlaceholders($placeholdersToUnset);
        $this->assertArrayNotHasKey($keyToCheck,$this->modx->placeholders);
    }
    /**
     * @return array
     */
    public function providerUnsetPlaceholders() {
        return [
            [['test' => 'testing'], ['test'],'test'],
            [['test' => 'testing','one' => 1], ['one'],'one'],
        ];
    }

    /**
     * @param null $start
     * @param int $depth
     * @param array $options
     * @param array $result
     * @dataProvider providerGetTree
     */
    public function testGetTree($start, $depth, array $options, array $result)
    {
        $tree = $this->modx->getTree($start, is_null($depth) ? 10 : $depth, $options ?: []);
        $this->assertEquals($result, $tree);
    }

    public function providerGetTree()
    {
        return [
            [0, 0, [], [1 => 1, 2 => 2, 6 => 6]],
            [0, 1, [], [1 => 1, 2 => [3 => 3], 6 => [7 => 7]]],
            [7, 5, [], [8 => [9 => [10 => [11 => [12 => [13 => 13]]]]]]],
            [6, null, [], [7 => [8 => [9 => [10 => [11 => [12 => [13 => [14 => [15 => [16 => [17 => 17]]]]]]]]]]]],
            [21, 3, ['context' => 'custom'], [22 => [23 => [24 => [25 => 25]]]]]
        ];
    }

    /**
     * @param $start
     * @param $depth
     * @param array $options
     * @param array $result
     * @dataProvider providerGetChildIds
     */
    public function testGetChildIds($start, $depth, array $options, array $result)
    {
        $ids = $this->modx->getChildIds($start, is_null($depth) ? 10 : $depth, $options ?: $options);
        $this->assertEquals($ids, $result);
    }

    public function providerGetChildIds()
    {
        return [
            [0, 0, [], []],
            [0, 1, [], [1, 2, 6]],
            [6, 5, [], [7, 8, 9, 10, 11]],
            [6, null, [], [7, 8, 9, 10, 11, 12, 13, 14, 15, 16]],
            [22, 2, ['context' => 'custom'], [23, 24]]
        ];
    }

    /**
     * @param string $proxyType   Option value for proxy_type
     * @param string $expected   Expected normalized result
     * @dataProvider providerGetProxyType
     */
    public function testGetProxyType($proxyType, $expected)
    {
        $this->modx->setOption('proxy_type', $proxyType);
        $this->assertEquals($expected, $this->modx->getProxyType());
    }

    public function providerGetProxyType()
    {
        return [
            ['HTTP', 'HTTP'],
            ['http', 'HTTP'],
            ['SOCKS5', 'SOCKS5'],
            ['socks5', 'SOCKS5'],
            ['SOCKS4', 'SOCKS4'],
            ['SOCKS5_HOSTNAME', 'SOCKS5_HOSTNAME'],
            ['socks5h', 'SOCKS5_HOSTNAME'],
            ['invalid', 'HTTP'],
            ['', 'HTTP'],
        ];
    }

    /**
     * @param string $proxyHost
     * @param string $proxyPort
     * @param string $proxyType
     * @param string $proxyUsername
     * @param string $proxyPassword
     * @param string $expected
     * @dataProvider providerGetProxyUrl
     */
    public function testGetProxyUrl($proxyHost, $proxyPort, $proxyType, $proxyUsername, $proxyPassword, $expected)
    {
        $this->modx->setOption('proxy_host', $proxyHost);
        $this->modx->setOption('proxy_port', $proxyPort);
        $this->modx->setOption('proxy_type', $proxyType);
        $this->modx->setOption('proxy_username', $proxyUsername);
        $this->modx->setOption('proxy_password', $proxyPassword);
        $this->assertEquals($expected, $this->modx->getProxyUrl());
    }

    public function providerGetProxyUrl()
    {
        return [
            ['', '', 'HTTP', '', '', ''],
            ['proxy.example.com', '', 'HTTP', '', '', 'http://proxy.example.com'],
            ['proxy.example.com', '8080', 'HTTP', '', '', 'http://proxy.example.com:8080'],
            ['proxy.example.com', '1080', 'SOCKS5', '', '', 'socks5://proxy.example.com:1080'],
            ['proxy.example.com', '1080', 'SOCKS5_HOSTNAME', '', '', 'socks5h://proxy.example.com:1080'],
            ['proxy.example.com', '8080', 'HTTP', 'user', 'pass', 'http://user:pass@proxy.example.com:8080'],
            ['proxy.example.com', '', 'SOCKS5', 'u', 'p', 'socks5://u:p@proxy.example.com'],
            ['host', '3128', 'HTTP', 'u:', 'p@ss w%rd', 'http://u%3A:p%40ss%20w%25rd@host:3128'],
            ['::1', '8080', 'HTTP', '', '', 'http://[::1]:8080'],
            ['[::1]', '', 'SOCKS5', '', '', 'socks5://[::1]'],
            [' http://proxy.example.com/ ', '', 'HTTP', '', '', 'http://proxy.example.com'],
            ['proxy.example.com:8080', '', 'HTTP', '', '', 'http://proxy.example.com:8080'],
            ['proxy.example.com', '1080', ' SOCKS5 ', '', '', 'socks5://proxy.example.com:1080'],
            ['proxy.example.com', 'not-a-port', 'HTTP', '', '', ''],
            ['proxy.example.com', '70000', 'HTTP', '', '', ''],
        ];
    }

    /**
     * @param string $proxyType
     * @param string $authType
     * @param string $username
     * @param array $expected
     * @dataProvider providerGetProxyCurlOptions
     */
    public function testGetProxyCurlOptions($proxyType, $authType, $username, $expected)
    {
        $this->modx->setOption('proxy_host', 'proxy.example.com');
        $this->modx->setOption('proxy_port', '8080');
        $this->modx->setOption('proxy_type', $proxyType);
        $this->modx->setOption('proxy_auth_type', $authType);
        $this->modx->setOption('proxy_username', $username);

        $this->assertEquals($expected, $this->modx->getProxyCurlOptions());
    }

    public function providerGetProxyCurlOptions()
    {
        return [
            ['HTTP', 'NTLM', 'user', [CURLOPT_PROXYAUTH => CURLAUTH_NTLM]],
            ['HTTP', 'BASIC', 'user', []],
            ['HTTP', 'NTLM', '', []],
            ['SOCKS5', 'NTLM', 'user', []],
        ];
    }

    /**
     * No proxy configured means no proxy curl options.
     */
    public function testGetProxyCurlOptionsWithoutProxy()
    {
        $this->modx->setOption('proxy_host', '');

        $this->assertEquals([], $this->modx->getProxyCurlOptions());
    }
}
