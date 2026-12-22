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
use MODX\Revolution\Mail\modPHPMailer;
use MODX\Revolution\MODxTestCase;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Tests related to the modPHPMailer class.
 *
 * Messages are built with PHPMailer::preSend(), which composes the full MIME message without sending it.
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group Mail
 * @group modPHPMailer
 */
class modPHPMailerTest extends MODxTestCase {
    /**
     * @param array $attributes
     * @return modPHPMailer
     */
    private function getMail(array $attributes = []) {
        $mail = new modPHPMailer($this->modx, array_merge([
            modMail::MAIL_ENGINE => 'mail',
            modMail::MAIL_FROM => 'sender@example.com',
            modMail::MAIL_FROM_NAME => 'Sender',
            modMail::MAIL_SUBJECT => 'Test subject',
            modMail::MAIL_BODY => 'Test body',
        ], $attributes));
        $mail->address('to', 'recipient@example.com', 'Recipient');

        return $mail;
    }

    private function getHeaders(modPHPMailer $mail) {
        $this->assertTrue($mail->mailer->preSend(), 'preSend failed: ' . $mail->mailer->ErrorInfo);

        return $mail->mailer->getSentMIMEMessage();
    }

    public function testWrapsPHPMailerInstance() {
        $mail = $this->getMail();
        $this->assertInstanceOf(PHPMailer::class, $mail->mailer);
    }

    public function testBuildsMessageWithDefaultAttributes() {
        /* PHPMailer only declares 8bit when the body actually contains 8-bit characters */
        $message = $this->getHeaders($this->getMail([modMail::MAIL_BODY => 'Grüße']));
        $this->assertStringContainsString('Subject: Test subject', $message);
        $this->assertStringContainsString('To: Recipient <recipient@example.com>', $message);
        $this->assertStringContainsString('Content-Transfer-Encoding: 8bit', $message);
    }

    /**
     * PHPMailer 7 made setLanguage() static; MODX and Extras call it on the instance.
     */
    public function testSetLanguageOnInstance() {
        $mail = $this->getMail([modMail::MAIL_LANGUAGE => 'de']);
        $this->assertTrue($mail->mailer->setLanguage('de'));
        $mail->set(modMail::MAIL_LANGUAGE, 'en');
        $this->assertTrue($mail->mailer->setLanguage('en'));
        $this->assertNotEmpty($mail->mailer->getTranslations());
    }

    /**
     * An unset cultureKey must not pass null to PHPMailer::setLanguage().
     */
    public function testEmptyLanguageIsIgnored() {
        $notices = [];
        set_error_handler(function ($errno, $errstr) use (&$notices) {
            $notices[] = $errstr;
            return true;
        }, E_DEPRECATED | E_USER_DEPRECATED);
        try {
            $mail = $this->getMail([modMail::MAIL_LANGUAGE => null]);
            $mail->set(modMail::MAIL_LANGUAGE, '');
        } finally {
            restore_error_handler();
        }
        $this->assertSame([], $notices);
        $this->assertNotEmpty($mail->mailer->getTranslations());
    }

    /**
     * @dataProvider providerPriority
     */
    public function testPriority($priority, $expected) {
        $message = $this->getHeaders($this->getMail([modMail::MAIL_PRIORITY => $priority]));
        if ($expected === null) {
            $this->assertStringNotContainsString('X-Priority:', $message);
        } else {
            $this->assertStringContainsString('X-Priority: ' . $expected, $message);
        }
    }

    public function providerPriority() {
        return [
            'int' => [1, 1],
            'numeric string, as from a system setting or snippet property' => ['3', 3],
            'out of range' => [9, null],
            'header injection attempt' => ["1\r\nBcc: victim@example.com", null],
        ];
    }

    /**
     * @dataProvider providerEncoding
     */
    public function testEncoding($encoding, $valid) {
        $mail = $this->getMail([modMail::MAIL_ENCODING => $encoding]);
        $this->assertSame($valid, $mail->mailer->preSend(), $mail->mailer->ErrorInfo);
    }

    public function providerEncoding() {
        return [
            ['8bit', true],
            ['7bit', true],
            ['base64', true],
            ['quoted-printable', true],
            ['8BIT', true],
            ['not-an-encoding', false],
        ];
    }

    public function testDKIMAttributesArePassedThrough() {
        $mail = $this->getMail([
            modMail::MAIL_DKIM_SELECTOR => 'mail',
            modMail::MAIL_DKIM_DOMAIN => 'example.com',
            modMail::MAIL_DKIM_IDENTITY => 'sender@example.com',
            modMail::MAIL_DKIM_PASSPHRASE => 'secret',
        ]);
        $this->assertSame('mail', $mail->mailer->DKIM_selector);
        $this->assertSame('example.com', $mail->mailer->DKIM_domain);
        $this->assertSame('sender@example.com', $mail->mailer->DKIM_identity);
        $this->assertSame('secret', $mail->mailer->DKIM_passphrase);
    }

    public function testAttachmentAndReset() {
        $mail = $this->getMail();
        $mail->attach(__FILE__, 'test.php', 'base64', 'text/plain');
        $this->assertCount(1, $mail->mailer->getAttachments());
        $message = $this->getHeaders($mail);
        $this->assertStringContainsString('filename=test.php', $message);

        $mail->reset();
        $this->assertCount(0, $mail->mailer->getAttachments());
        $this->assertCount(0, $mail->mailer->getToAddresses());
    }
}
