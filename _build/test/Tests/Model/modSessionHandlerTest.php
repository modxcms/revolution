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

use MODX\Revolution\modSession;
use MODX\Revolution\modSessionHandler;
use MODX\Revolution\modX;
use MODX\Revolution\MODxTestCase;
use MODX\Revolution\MODxTestHarness;

/**
 * Tests for the default database session handler.
 *
 * Each test runs in its own process with XPDO_CLI_MODE disabled, so that real PHP
 * sessions can be started.
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group Session
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class modSessionHandlerTest extends MODxTestCase
{
    public const SESSION_NAME = 'modxhandlertest';
    public const KNOWN_ID = 'modxhandlertestknown0123456789';
    public const UNKNOWN_ID = 'modxhandlertestunknown01234567';

    /**
     * @before
     */
    public function setUpFixtures()
    {
        if (!defined('XPDO_CLI_MODE')) {
            define('XPDO_CLI_MODE', false);
        }
    }

    /**
     * @after
     */
    public function tearDownFixtures()
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        if ($this->modx instanceof modX) {
            $this->modx->removeCollection(modSession::class, ['id:IN' => [self::KNOWN_ID, self::UNKNOWN_ID]]);
        }
    }

    /**
     * Get a modX instance initialized with the database session handler.
     *
     * @param array $options Options to override Settings when initializing modX.
     * @return modX
     */
    protected function getModx(array $options = [])
    {
        $options = array_merge([
            'session_name' => self::SESSION_NAME,
            'session_handler_class' => modSessionHandler::class,
        ], $options);
        $this->modx = MODxTestHarness::getFixture(modX::class, 'modx-session-handler', true, ['initialize' => $options]);

        return $this->modx;
    }

    /**
     * Write a session record for KNOWN_ID directly to the database.
     */
    protected function createKnownSession(modX $modx)
    {
        $session = $modx->newObject(modSession::class);
        $session->set('id', self::KNOWN_ID);
        $session->set('access', time());
        $session->set('data', '');
        $this->assertTrue($session->save());
    }

    public function testValidateIdRequiresAnExistingSession()
    {
        $modx = $this->getModx(['anonymous_sessions' => false]);
        $this->createKnownSession($modx);
        $handler = new modSessionHandler($modx);

        $this->assertTrue($handler->validateId(self::KNOWN_ID));
        $this->assertFalse($handler->validateId(self::UNKNOWN_ID));
    }

    public function testCreateSidReturnsAnUnusedId()
    {
        $modx = $this->getModx(['anonymous_sessions' => false]);
        $handler = new modSessionHandler($modx);

        $id = $handler->create_sid();

        $this->assertIsString($id);
        $this->assertNotEmpty($id);
        $this->assertFalse($handler->validateId($id));
    }

    /**
     * With strict mode on (the PHP 8.6 default), an ID the handler does not know is replaced.
     */
    public function testStrictModeReplacesAnUnknownSessionId()
    {
        ini_set('session.use_strict_mode', '1');
        $_COOKIE[self::SESSION_NAME] = self::UNKNOWN_ID;

        $this->getModx(['anonymous_sessions' => true]);

        $this->assertSame(PHP_SESSION_ACTIVE, session_status());
        $this->assertNotSame(self::UNKNOWN_ID, session_id());
    }

    public function testStrictModeKeepsAKnownSessionId()
    {
        ini_set('session.use_strict_mode', '1');
        $modx = $this->getModx(['anonymous_sessions' => false]);
        $this->createKnownSession($modx);
        $_COOKIE[self::SESSION_NAME] = self::KNOWN_ID;

        $this->assertTrue($modx->startSession());
        $this->assertSame(PHP_SESSION_ACTIVE, session_status());
        $this->assertSame(self::KNOWN_ID, session_id());
    }

    public function testStrictModeAllowsRegeneratingTheSessionId()
    {
        ini_set('session.use_strict_mode', '1');
        $this->getModx(['anonymous_sessions' => true]);
        $oldId = session_id();

        $this->assertTrue(session_regenerate_id(true));
        $this->assertNotSame($oldId, session_id());
    }
}
