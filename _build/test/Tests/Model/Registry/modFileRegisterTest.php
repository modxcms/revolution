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
namespace MODX\Revolution\Tests\Model\Registry;


use MODX\Revolution\modX;
use MODX\Revolution\MODxTestCase;
use MODX\Revolution\MODxTestHarness;

/**
 * Tests related to the modFileRegister class.
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group Registry
 * @group modRegister
 * @group modFileRegister
 */
class modFileRegisterTest extends MODxTestCase {
    /**
     * @beforeClass
     * @throws \xPDO\xPDOException
     */
    public static function setUpFixturesBeforeClass() {
        /** @var modX $modx */
        $modx =& MODxTestHarness::getFixture(modX::class, 'modx');
        $modx->getService('registry', 'registry.modRegistry');
        $modx->registry->addRegister('register', 'registry.modFileRegister', ['directory' => 'register']);
    }

    /**
     * @afterClass
     * @throws \xPDO\xPDOException
     */
    public static function tearDownFixturesAfterClass() {
        /** @var modX $modx */
        $modx =& MODxTestHarness::getFixture(modX::class, 'modx');
        $modx->getService('registry', 'registry.modRegistry');
        $modx->registry->removeRegister('register');
    }

    public function testGetKey() {
        $this->assertTrue($this->modx->registry->register->getKey() === 'register', 'Could not get valid key from register.');
    }

    public function testConnect() {
        $this->assertTrue($this->modx->registry->register->connect(), 'Could not connect to register');
    }

    /**
     * Test modFileRegister->subscribe() method.
     *
     * @dataProvider providerSubscribe
     * @param $topic
     */
    public function testSubscribe($topic) {
        $this->modx->registry->register->subscribe($topic);
        $this->assertTrue(in_array($topic, $this->modx->registry->register->subscriptions), "Could not subscribe to register topic {$topic}");
    }
    public function providerSubscribe() {
        return [
            ['/food'],
            ['/food/'],
            ['/beer/'],
            ['/beer'],
            ['/food/beer/'],
        ];
    }

    /**
     * Test modFileRegister->setCurrentTopic() method.
     *
     * @dataProvider providerSetCurrentTopic
     * @param string $expected The expected currentTopic result.
     * @param string $topic The topic string to pass.
     */
    public function testSetCurrentTopic($expected, $topic) {
        $this->modx->registry->register->setCurrentTopic($topic);
        $this->assertEquals($expected, $this->modx->registry->register->getCurrentTopic(), "Could not set current topic.");
    }
    public function providerSetCurrentTopic() {
        return [
            ['/', ''],
            ['/food/', 'food'],
            ['/beer/', '/beer'],
            ['/food/beer/', '/food/beer/'],
        ];
    }

    /**
     * Test modFileRegister->send() method.
     *
     * @dataProvider providerSend
     * @param $expected
     * @param $topic
     * @param $msg
     * @param $options
     */
    public function testSend($expected, $topic, $msg, $options) {
        $this->modx->registry->register->subscribe($topic);
        $actual = $this->modx->registry->register->send($topic, $msg, $options);
        $this->modx->registry->register->unsubscribe($topic);
        $this->assertEquals($expected, $actual, "Could not send msg(s) to the topic.");
    }
    public function providerSend() {
        return [
            [
                true,
                '/topic1/',
                '1',
                []
            ],
            [
                true,
                '/topic2/',
                ['1', '2', '3'],
                []
            ],
            [
                true,
                '/topic3/',
                ['a' => '1', 'b' => '2', 'c' => '3'],
                []
            ],
            [
                true,
                '/topic4/',
                ['a' => 1, 'b' => 2.0, 'c' => 3.25, 'd' => 4.1390, 'e' => 5],
                []
            ],
            [
                false,
                '/topic5/',
                ['../../invalidMessageKey' => 'invalid'],
                []
            ],
        ];
    }

    /**
     * Test modFileRegister->read() method.
     *
     * @depends testSend
     * @dataProvider providerRead
     * @param $expected
     * @param $topic
     * @param $options
     */
    public function testRead($expected, $topic, $options) {
        $this->modx->registry->register->subscribe($topic);
        $actual = $this->modx->registry->register->read($options);
        $this->modx->registry->register->unsubscribe($topic);
        $this->assertEquals($expected, $actual, "Could not read msg(s) from topic.");
    }
    public function providerRead() {
        return [
            [
                ['1'],
                '/topic1/',
                [
                    'poll_limit' => 1,
                ]
            ],
            [
                ['1', '2', '3'],
                '/topic2/',
                [
                    'poll_limit' => 1,
                ]
            ],
            [
                ['1', '2', '3'],
                '/topic3/',
                [
                    'poll_limit' => 1,
                    'remove_read' => false,
                ]
            ],
            [
                ['1'],
                '/topic3/a',
                [
                    'poll_limit' => 1,
                ]
            ],
            [
                ['2'],
                '/topic3/b',
                [
                    'poll_limit' => 1,
                ]
            ],
            [
                ['3'],
                '/topic3/c',
                [
                    'poll_limit' => 1,
                ]
            ],
            [
                ['a' => 1, 'b' => 2.0, 'c' => 3.25, 'd' => 4.1390, 'e' => 5],
                '/topic4/',
                [
                    'poll_limit' => 1,
                    'remove_read' => false,
                    'include_keys' => true
                ]
            ],
            [
                [1, 2.0, 3.25, 4.1390, 5],
                '/topic4/',
                [
                    'poll_limit' => 1,
                ]
            ],
            [
                [],
                '/topic5/',
                [
                    'poll_limit' => 1,
                ]
            ],
        ];
    }

    /**
     * Test modFileRegister->sanitizePath() removes traversal segments.
     *
     * @dataProvider providerSanitizePath
     * @param string $expected
     * @param string $path
     */
    public function testSanitizePath($expected, $path) {
        $method = new \ReflectionMethod($this->modx->registry->register, 'sanitizePath');
        $this->assertSame($expected, $method->invoke($this->modx->registry->register, $path));
    }
    public function providerSanitizePath() {
        return [
            ['/', '/'],
            ['', ''],
            ['/food/', '/food/'],
            ['/food/beer', '/food/beer'],
            ['food/beer/', 'food//beer/'],
            ['/', '/..'],
            ['/', '/../'],
            ['/escape/', '/../../escape/'],
            ['/a/b/', '/a/./../b/'],
            ['/a/b', '\\a\\..\\b'],
            ['/a/b/', '/a/.../b/'],
            ['/v1.0/x/', '/v1.0/x/'],
        ];
    }

    /**
     * Test that a topic containing traversal segments cannot write outside
     * the register directory.
     *
     * @dataProvider providerTraversalTopic
     * @param string $topic
     * @param string $expectedDir Directory, relative to the register, where the message must land.
     */
    public function testSendTraversalTopicStaysInRegister($topic, $expectedDir) {
        $cachePath = $this->modx->getCachePath();
        $registerPath = $cachePath . 'registry/register/';
        $outsidePaths = [
            $cachePath . 'registry/traversalcheck.msg.php',
            $cachePath . 'traversalcheck.msg.php',
            $cachePath . 'escape/traversalcheck.msg.php',
        ];
        $cleanup = function () use ($registerPath, $expectedDir, $outsidePaths) {
            foreach (array_merge([$registerPath . $expectedDir . 'traversalcheck.msg.php'], $outsidePaths) as $file) {
                if (file_exists($file)) {
                    unlink($file);
                }
            }
        };
        $cleanup();
        try {
            $register = $this->modx->registry->register;
            $register->subscribe($topic);
            $sent = $register->send($topic, ['traversalcheck' => 'x']);
            $register->unsubscribe($topic);

            $this->assertTrue($sent);
            $this->assertFileExists($registerPath . $expectedDir . 'traversalcheck.msg.php');
            foreach ($outsidePaths as $file) {
                $this->assertFileDoesNotExist($file);
            }
        } finally {
            $cleanup();
        }
    }
    public function providerTraversalTopic() {
        return [
            ['/..', ''],
            ['/../', ''],
            ['/../../escape/', 'escape/'],
        ];
    }

    /**
     * Test that read() cannot consume messages outside the register directory.
     */
    public function testReadTraversalTopicStaysInRegister() {
        $outside = $this->modx->getCachePath() . 'registry/outside/';
        $this->modx->cacheManager->writeFile($outside . 'outside.msg.php', "<?php\nreturn 'outside';\n");
        try {
            $register = $this->modx->registry->register;
            $register->subscribe('/../outside/');
            $messages = $register->read(['poll_limit' => 1]);
            $register->unsubscribe('/../outside/');

            $this->assertNotContains('outside', $messages);
            $this->assertFileExists($outside . 'outside.msg.php');
        } finally {
            $this->modx->cacheManager->deleteTree($outside, ['deleteTop' => true, 'skipDirs' => false, 'extensions' => '']);
        }
    }

    /**
     * Test that message keys containing traversal segments are rejected.
     *
     * @dataProvider providerTraversalMessageKey
     * @param string $key
     */
    public function testSendRejectsTraversalMessageKey($key) {
        $register = $this->modx->registry->register;
        $register->subscribe('/topic6/');
        $sent = $register->send('/topic6/', [$key => 'invalid']);
        $register->unsubscribe('/topic6/');
        $this->assertFalse($sent);
    }
    public function providerTraversalMessageKey() {
        return [
            ['../escape'],
            ['..\\escape'],
            ['a/../../escape'],
            ['..'],
        ];
    }
}
