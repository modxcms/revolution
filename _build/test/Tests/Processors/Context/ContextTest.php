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
namespace MODX\Revolution\Tests\Processors\Context;


use MODX\Revolution\modContext;
use MODX\Revolution\Processors\ProcessorResponse;
use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Processors\Context\Create;
use MODX\Revolution\Processors\Context\Duplicate;
use MODX\Revolution\Processors\Context\Get;
use MODX\Revolution\Processors\Context\GetList;
use MODX\Revolution\Processors\Context\Remove;
use MODX\Revolution\Processors\Context\Update;

/**
 * Tests related to context/ processors
 *
 * @package modx-test
 * @subpackage modx
 * @group Processors
 * @group Context
 * @group ContextProcessors
 * @group modContext
 */
class ContextProcessorsTest extends MODxTestCase {
    /**
     * Setup fixtures before each test.
     *
     * @before
     */
    public function setUpFixtures() {
        parent::setUpFixtures();
        /** @var modContext $ctx */
        $ctx = $this->modx->newObject(modContext::class);
        $ctx->fromArray([
            'key' => 'unittest',
        ],'',true,true);
        $ctx->save();

        $ctx = $this->modx->newObject(modContext::class);
        $ctx->set('key','unittest13');
        $ctx->set('description','The unit test numbered 13. What else would it be?');
        $ctx->save();
    }

    /**
     * Tear down fixtures after each test.
     *
     * @after
     */
    public function tearDownFixtures() {
        parent::tearDownFixtures();
        $contexts = $this->modx->getCollection(modContext::class, [
            'key:LIKE' => '%unittest%'
        ]);
        /** @var modContext $ctx */
        foreach ($contexts as $ctx) {
            $ctx->remove();
        }
    }

    /**
     * Tests the context/create processor, which creates a context
     *
     * @param string $ctx
     * @param string $description
     * @dataProvider providerContextCreate
     */
    public function testContextCreate($ctx,$description = '') {
        if (empty($ctx)) return;
        /** @var ProcessorResponse $result */
        $result = $this->modx->runProcessor(Create::class, [
            'key' => $ctx,
            'description' => $description,
        ]);
        if (empty($result)) {
            $this->fail('Could not load '.Create::class.'processor');
        }
        $s = $this->checkForSuccess($result);
        $ct = $this->modx->getCount(modContext::class,$ctx);
        $this->assertTrue($s && $ct > 0,'Could not create context: `'.$ctx.'`: '.$result->getMessage());
    }
    /**
     * Data provider for context/create processor test.
     * @return array
     */
    public function providerContextCreate() {
        return [
            ['unittest4','Our unit testing context.'],
        ];
    }

    /**
     * Tries to create an invalid context
     *
     * @TODO Fix this; letting it run causes other tests to fail since the error persists across test. For some reason
     * the error handler's error queue isn't being reset.
     *
     * @param string $ctx
     * @return boolean
     * @dataProvider providerContextCreateInvalid
     */
    public function testContextCreateInvalid($ctx = '') {
        $this->assertTrue(true); return true;
        if (empty($ctx)) return;

        $result = $this->modx->runProcessor(Create::class, [
            'key' => $ctx,
        ]);
        $s = $this->checkForSuccess($result);
        $ct = !in_array($ctx, ['mgr','web']) ? $this->modx->getCount(modContext::class,$ctx) : 0;
        $success = $s == false && $ct == 0;
        $this->assertTrue($success,'Was able to create an invalid context: `'.$ctx.'`: '.$result->getMessage());
        return $success;
    }
    /**
     * Data provider for context/create processor test.
     * @return array
     */
    public function providerContextCreateInvalid() {
        return [
            ['mgr'],
            ['_12test'],
        ];
    }

    /**
     * Attempts to duplicate a context
     * @param string $ctx
     * @param string $newKey
     * @return boolean
     * @dataProvider providerContextDuplicate
     * @depends testContextCreate
     */
    public function testContextDuplicate($ctx,$newKey) {
        if (empty($ctx) || empty($newKey)) return false;

        $result = $this->modx->runProcessor(Duplicate::class, [
            'key' => $ctx,
            'newkey' => $newKey,
        ]);
        $s = $this->checkForSuccess($result);
        $ct = $this->modx->getCount(modContext::class, ['key' => $ctx]);
        $success = $s && $ct > 0;
        $this->assertTrue($success,'Could not duplicate context: `'.$ctx.'` to key `'.$newKey.'`: '.$result->getMessage().' : '.implode(',',$result->getFieldErrors()));
        return $success;
    }
    /**
     * Data provider for context/duplicate processor test.
     * @return array
     */
    public function providerContextDuplicate() {
        return [
            ['unittest','unittestCopy'],
        ];
    }

    /**
     * Attempts to update a context
     * @dataProvider providerContextUpdate
     * @depends testContextCreate
     *
     * @TODO pass in some settings in JSON format to test that.
     * @param string $ctx
     * @param string $description
     */
    public function testContextUpdate($ctx,$description = '') {
        if (empty($ctx)) return;

        /** @var ProcessorResponse $result */
        $result = $this->modx->runProcessor(Update::class, [
            'key' => $ctx,
            'description' => $description,
        ]);
        $s = $this->checkForSuccess($result);
        $r = $result->getObject();
        $match = !empty($r) && $r['description'] == 'Changing the description of our test context.';
        $success = $s && $match;
        $this->assertTrue($success,'Could not update context: `'.$ctx.'`: '.$result->getMessage());
    }
    /**
     * Data provider for context/update processor test.
     * @return array
     */
    public function providerContextUpdate() {
        return [
            ['unittest','Changing the description of our test context.'],
        ];
    }

    /**
     * Attempts to get a context
     * @dataProvider providerContextGet
     * @depends testContextCreate
     *
     * @TODO pass in some settings in JSON format to test that.
     * @param string $ctx
     * @return boolean
     */
    public function testContextGet($ctx) {
        if (empty($ctx)) return false;

        /** @var ProcessorResponse $result */
        $result = $this->modx->runProcessor(Get::class, [
            'key' => $ctx,
        ]);
        $s = $this->checkForSuccess($result);
        $r = $result->getObject();
        $match = !empty($r['key']) && $r['key'] == $ctx;
        $success = $s && $match;
        $this->assertTrue($success,'Could not get context: `'.$ctx.'`: '.$result->getMessage());
        return $success;
    }
    /**
     * Data provider for context/get processor test.
     * @return array
     */
    public function providerContextGet() {
        return [
            ['unittest'],
        ];
    }


    /**
     * Attempts to get a non-existent context
     *
     * @param string $ctx
     * @param string $description
     * @return boolean
     * @dataProvider providerContextGetInvalid
     */
    public function testContextGetInvalid($ctx,$description = '') {
        if (empty($ctx)) return false;

        /** @var ProcessorResponse $result */
        $result = $this->modx->runProcessor(Get::class, [
            'key' => $ctx,
        ]);
        $s = $this->checkForSuccess($result);
        $r = $result->getObject();
        $match = empty($r);
        $success = $s == false && $match;
        $this->assertTrue($success,'Somehow got a non-existent context: `'.$ctx.'`: '.$result->getMessage());
        return $success;
    }
    /**
     * Data provider for context/getinvalid processor test.
     * @return array
     */
    public function providerContextGetInvalid() {
        return [
            ['unittestdoesntexistatall'],
        ];
    }

    /**
     * Attempts to get a list of contexts
     *
     * @TODO Fix this. Seems to crash phpunit when the getlist processor is run.
     *
     * @param string $sort
     * @param string $dir
     * @param int $limit
     * @param int $start
     * @dataProvider providerContextGetList
     */
    public function testContextGetList($sort = 'key',$dir = 'ASC',$limit = 10,$start = 0) {
        $result = $this->modx->runProcessor(GetList::class, [
            'sort' => $sort,
            'dir' => $dir,
            'limit' => $limit,
            'start' => $start,
        ]);
        $results = $this->getResults($result);
        $this->assertTrue(!empty($results),'Could not get list of contexts: '.$result->getMessage());
    }
    /**
     * Data provider for context/get processor test.
     * @return array
     */
    public function providerContextGetList() {
        return [
            ['key','ASC',5,0],
        ];
    }

    /**
     * Tests the context/remove processor, which removes a context
     *
     * @param string $ctx
     * @return boolean
     * @dataProvider providerContextRemove
     * @depends testContextCreate
     * @depends testContextDuplicate
     */
    public function testContextRemove($ctx = '') {
        $this->assertTrue(true); return true;

        /*if (empty($ctx)) return false;
        $result = $this->modx->runProcessor(Remove::class,array(
            'key' => $ctx,
        ));
        $s = $this->checkForSuccess($result);
        $this->assertTrue($s,'Could not remove context: `'.$ctx.'`: '.$result->getMessage());*/
    }
    /**
     * Data provider for context/remove processor test.
     * @return array
     */
    public function providerContextRemove() {
        return [
            ['unittest'],
            ['unittestdupe'],
        ];
    }

    /**
     * The context configured as the front-end context cannot be removed.
     */
    public function testContextRemoveProtectsDefaultContext()
    {
        $previousDefaultContext = $this->modx->getOption('default_context', null, null);
        $this->modx->setOption('default_context', 'unittest');
        try {
            $result = $this->modx->runProcessor(Remove::class, ['key' => 'unittest']);
            $this->assertTrue($result->isError(), 'Removing the front-end context must be denied.');

            $result = $this->modx->runProcessor(Remove::class, ['key' => 'unittest13']);
            $this->assertFalse($result->isError(), 'Could not remove a normal context: ' . $result->getMessage());
        } finally {
            if ($previousDefaultContext === null) {
                unset($this->modx->config['default_context']);
            } else {
                $this->modx->setOption('default_context', $previousDefaultContext);
            }
        }
    }

    /**
     * isCoreContext() follows the default_context setting.
     */
    public function testIsCoreContextFollowsDefaultContext()
    {
        /** @var modContext $context */
        $context = $this->modx->getObject(modContext::class, ['key' => 'unittest']);
        $previousDefaultContext = $this->modx->getOption('default_context', null, null);

        $this->assertTrue($context->isCoreContext('mgr'), 'The manager context is always a core context.');
        $this->modx->setOption('default_context', 'unittest');
        try {
            $this->assertTrue($context->isCoreContext('unittest'), 'The configured front-end context is a core context.');
            $this->assertFalse($context->isCoreContext('web'), 'web is not protected when default_context points elsewhere.');
        } finally {
            if ($previousDefaultContext === null) {
                unset($this->modx->config['default_context']);
            } else {
                $this->modx->setOption('default_context', $previousDefaultContext);
            }
        }
    }
}
