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
namespace MODX\Revolution\Tests\Model\Mail;


use MODX\Revolution\Mail\modMail;
use MODX\Revolution\MODxTestCase;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * Tests related to the modMail class.
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group Mail
 * @group modMail
 */
class modMailTest extends MODxTestCase {
    /**
     * @var modMail|MockObject $mail
     */
    public $mail;

    /**
     * Setup fixtures before each test.
     *
     * @before
     */
    public function setUpFixtures() {
        parent::setUpFixtures();
        $this->mail = $this->getMockForAbstractClass(modMail::class, [&$this->modx]);
        $this->mail->expects($this->any())
                   ->method('_getMailer')
                   ->will($this->returnValue(true));
    }

    /**
     * @param string $k
     * @param mixed $v
     * @dataProvider providerSet
     */
    public function testSet($k,$v) {
        $this->mail->set($k,$v);
        $this->assertEquals($v,$this->mail->attributes[$k]);
    }
    /**
     * @return array
     */
    public function providerSet() {
        return [
            ['mail_use_smtp',true],
            ['mail_use_smtp',false],
        ];
    }

    /**
     * @param string $k
     * @param mixed $v
     * @dataProvider providerGet
     * @depends testSet
     */
    public function testGet($k,$v) {
        $this->mail->set($k,$v);
        $result = $this->mail->get($k);
        $this->assertEquals($v,$result);
    }
    /**
     * @return array
     */
    public function providerGet() {
        return [
            ['mail_use_smtp',true],
            ['mail_use_smtp',false],
        ];
    }

    /**
     * @return void
     */
    public function testClearAttachments() {
        $this->mail->clearAttachments();
        $this->assertEmpty($this->mail->files);
    }

    /**
     * @param mixed $file
     * @dataProvider providerAttach
     * @depends testClearAttachments
     */
    public function testAttach($file) {
        $this->mail->clearAttachments();
        $this->mail->attach($file);
        $this->assertNotEmpty($this->mail->files);
        $this->mail->clearAttachments();
    }
    /**
     * @return array
     */
    public function providerAttach() {
        return [
            ['test/file.txt'],
            [['tmp_name' => 'test/file.txt','error' => 0,'name' => 'file.txt']],
        ];
    }

    /**
     * @param string $header
     * @param string $key
     * @param string $value
     * @dataProvider providerHeader
     */
    public function testHeader($header,$key,$value) {
        $this->mail->header($header);
        $found = false;
        foreach ($this->mail->headers as $header) {
            if (isset($header[0]) && isset($header[1])) {
                if ($header[0] == $key && $header[1] == $value) {
                    $found = true;
                    break;
                }
            }
        }
        $this->assertTrue($found);
    }
    /**
     * @return array
     */
    public function providerHeader() {
        return [
            ['Content-type:text/html','Content-type','text/html'],
        ];
    }

    /**
     * The SMTP port fallback has to match the value the installer writes for the
     * mail_smtp_port system setting (587), both when the setting is missing and
     * when it exists with an empty value.
     *
     * @param mixed $configured The value to store in the config, or null to unset it
     * @param mixed $expected   The expected mail_smtp_port attribute
     * @dataProvider providerSmtpPort
     */
    public function testGetDefaultAttributesSmtpPort($configured, $expected)
    {
        $hadPort = array_key_exists('mail_smtp_port', $this->modx->config);
        $port = $hadPort ? $this->modx->config['mail_smtp_port'] : null;
        $hadUseSmtp = array_key_exists('mail_use_smtp', $this->modx->config);
        $useSmtp = $hadUseSmtp ? $this->modx->config['mail_use_smtp'] : null;

        try {
            $this->modx->setOption('mail_use_smtp', true);
            if ($configured === null) {
                unset($this->modx->config['mail_smtp_port']);
            } else {
                $this->modx->setOption('mail_smtp_port', $configured);
            }

            $attributes = $this->mail->getDefaultAttributes();
            $this->assertSame($expected, $attributes[modMail::MAIL_SMTP_PORT]);
        } finally {
            if ($hadPort) {
                $this->modx->setOption('mail_smtp_port', $port);
            } else {
                unset($this->modx->config['mail_smtp_port']);
            }
            if ($hadUseSmtp) {
                $this->modx->setOption('mail_use_smtp', $useSmtp);
            } else {
                unset($this->modx->config['mail_use_smtp']);
            }
        }
    }

    /**
     * @return array
     */
    public function providerSmtpPort()
    {
        return [
            'setting missing' => [null, 587],
            'setting empty' => ['', 587],
            'setting set' => [2525, 2525],
            'setting set as string' => ['2525', '2525'],
            'setting zero' => [0, 0],
        ];
    }

}
