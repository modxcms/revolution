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
namespace MODX\Revolution\Tests\Processors\Element;


use MODX\Revolution\modResource;
use MODX\Revolution\modTemplateVar;
use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Processors\Element\TemplateVar\Get;
use MODX\Revolution\Processors\Element\TemplateVar\Create;
use MODX\Revolution\Processors\Element\TemplateVar\GetList;
use MODX\Revolution\Processors\Element\TemplateVar\Remove;

/**
 * Tests related to element/tv/ processors
 *
 * @package modx-test
 * @subpackage modx
 * @group Processors
 * @group Element
 * @group TemplateVar
 * @group TemplateVarProcessors
 */
class TemplateVarProcessorsTest extends MODxTestCase {
    /**
     * Setup fixtures before each test.
     *
     * @before
     */
    public function setUpFixtures() {
        parent::setUpFixtures();
        /** @var modTemplateVar $tv */
        $tv = $this->modx->newObject(modTemplateVar::class);
        $tv->fromArray(['name' => 'UnitTestTv']);
        $tv->save();
    }

    /**
     * Cleanup data after this test.
     *
     * @after
     */
    public function tearDownFixtures() {
        $tvs = $this->modx->getCollection(modTemplateVar::class, ['name:LIKE' => '%UnitTest%']);
        /** @var modTemplateVar $tv */
        foreach ($tvs as $tv) {
            $tv->remove();
        }
        $this->modx->error->reset();
    }

    /**
     * Tests the element/tv/create processor, which creates a TV
     *
     * @param boolean $shouldPass
     * @param string $tvPk
     * @dataProvider providerTvCreate
     */
    public function testTvCreate($shouldPass,$tvPk) {
        if (empty($tvPk)) return;
        $result = $this->modx->runProcessor(Create::class, [
            'name' => $tvPk,
        ]);
        if (empty($result)) {
            $this->fail('Could not load '.Create::class.' processor');
        }
        $s = $this->checkForSuccess($result);
        $ct = $this->modx->getCount(modTemplateVar::class, ['name' => $tvPk]);
        $passed = $s && $ct > 0;
        $passed = $shouldPass ? $passed : !$passed;
        $this->assertTrue($passed,'Could not create Tv: `'.$tvPk.'`: '.$result->getMessage());
    }
    /**
     * Data provider for element/tv/create processor test.
     *
     * @return array
     */
    public function providerTvCreate() {
        return [
            [true,'UnitTestTv2'],
            [true,'UnitTestTv3'],
            [false,'UnitTestTv'],
        ];
    }

    /**
     * Tests the element/tv/get processor, which gets a Tv
     *
     * @param boolean $shouldPass
     * @param string $tvPk
     * @dataProvider providerTvGet
     */
    public function testTvGet($shouldPass,$tvPk) {
        if (empty($tvPk)) return;

        $tv = $this->modx->getObject(modTemplateVar::class, ['name' => $tvPk]);
        if (empty($tv) && $shouldPass) {
            $this->fail('No Tv found "'.$tvPk.'" as specified in test provider.');
            return;
        }

        $result = $this->modx->runProcessor(Get::class, [
            'id' => $tv ? $tv->get('id') : $tvPk,
        ]);
        if (empty($result)) {
            $this->fail('Could not load '.Get::class.' processor');
        }
        $passed = $this->checkForSuccess($result);
        $passed = $shouldPass ? $passed : !$passed;
        $this->assertTrue($passed,'Could not get Tv: `'.$tvPk.'`: '.$result->getMessage());
    }
    /**
     * Data provider for element/tv/create processor test.
     * @return array
     */
    public function providerTvGet() {
        return [
            [true,'UnitTestTv'],
            [false,234],
        ];
    }

    /**
     * Attempts to get a list of Template Variables
     *
     * @param string $sort
     * @param string $dir
     * @param int $limit
     * @param int $start
     * @dataProvider providerTvGetList
     */
    public function testTvGetList($sort = 'key',$dir = 'ASC',$limit = 10,$start = 0) {
        $result = $this->modx->runProcessor(GetList::class, [
            'sort' => $sort,
            'dir' => $dir,
            'limit' => $limit,
            'start' => $start,
        ]);
        $results = $this->getResults($result);
        $this->assertTrue(!empty($results),'Could not get list of TVs: '.$result->getMessage());
    }
    /**
     * Data provider for element/tv/getlist processor test.
     * @return array
     */
    public function providerTvGetList() {
        return [
            ['name','ASC',5,0],
        ];
    }

    /**
     * Tests the element/tv/remove processor, which removes a Tv
     *
     * @param boolean $shouldPass
     * @param string $tvPk
     * @dataProvider providerTvRemove
     */
    public function testTvRemove($shouldPass,$tvPk) {
        if (empty($tvPk)) return;

        $tv = $this->modx->getObject(modTemplateVar::class, ['name' => $tvPk]);
        if (empty($tv) && $shouldPass) {
            $this->fail('No Tv found "'.$tvPk.'" as specified in test provider.');
            return;
        }

        $result = $this->modx->runProcessor(Remove::class, [
            'id' => $tv ? $tv->get('id') : $tvPk,
        ]);
        if (empty($result)) {
            $this->fail('Could not load '.Remove::class.' processor');
        }
        $passed = $this->checkForSuccess($result);
        $passed = $shouldPass ? $passed : !$passed;
        $this->assertTrue($passed,'Could not remove Tv: `'.$tvPk.'`: '.$result->getMessage());
    }
    /**
     * Data provider for element/tv/remove processor test.
     * @return array
     */
    public function providerTvRemove() {
        return [
            [true,'UnitTestTv'],
            [false,234],
        ];
    }

    /**
     * The Resource List TV input renderer must honour showNone.
     *
     * @param mixed $showNone
     * @param boolean $expectBlank
     * @dataProvider providerResourceListShowNone
     */
    public function testResourceListShowNoneRenderer($showNone, $expectBlank)
    {
        require_once MODX_CORE_PATH
            . 'src/Revolution/Processors/Element/TemplateVar/Renders/mgr/input/resourcelist.class.php';

        $controller = new class {
            public $placeholders = [];

            public function setPlaceholder($k, $v)
            {
                $this->placeholders[$k] = $v;
            }

            public function fetchTemplate($tpl)
            {
                return '';
            }
        };
        $this->modx->controller = $controller;
        $this->modx->resource = $this->modx->newObject(modResource::class);
        $this->modx->resource->set('id', 1);

        /** @var modTemplateVar $tv */
        $tv = $this->modx->getObject(modTemplateVar::class, ['name' => 'UnitTestTv']);
        $tv->set('type', 'resourcelist');
        $tv->set('elements', '0');
        $tv->set('value', '');

        $params = ['parents' => '0', 'depth' => 10];
        if ($showNone !== null) {
            $params['showNone'] = $showNone;
        }
        $renderer = new \modTemplateVarInputRenderResourceList($tv);
        $renderer->render('', $params);

        $opts = $controller->placeholders['opts'];
        $blank = array_filter($opts, function ($o) {
            return $o['value'] === '';
        });
        $this->assertSame(
            $expectBlank,
            count($blank) === 1,
            'Unexpected blank option for showNone=' . var_export($showNone, true)
        );
    }

    /**
     * The Resource List input options form must expose and prefill showNone.
     *
     * @param mixed $showNone
     * @param boolean $expectEnabled
     * @dataProvider providerResourceListShowNone
     */
    public function testResourceListShowNoneConfig($showNone, $expectEnabled)
    {
        $processor = new class {
            public $modx;
            public $helpContent = [];

            public function setHelpContent(array $keys, bool $expand)
            {
                foreach ($keys as $k) {
                    $this->helpContent[$k] = "'help'";
                    $this->helpContent['eh_' . $k] = "'help'";
                }
            }

            public function run(array $params)
            {
                $tvId = 1;
                $helpXtype = 'label';
                $expandHelp = false;
                $allowBlank = 'true';
                return include MODX_CORE_PATH
                    . 'src/Revolution/Processors/Element/TemplateVar/Configs/mgr/inputproperties/resourcelist.php';
            }
        };
        $processor->modx = $this->modx;
        $output = $processor->run($showNone === null ? [] : ['showNone' => $showNone]);

        $this->assertStringContainsString('inopt_showNone', $output);
        $this->assertSame(
            1,
            preg_match("/id:\\s*'inopt_showNone1'[^}]*?value:\\s*(true|false)/s", $output, $matches),
            'Could not find the showNone field value in the input options form.'
        );
        $this->assertSame($expectEnabled ? 'true' : 'false', $matches[1]);
    }

    /**
     * @return array
     */
    public function providerResourceListShowNone()
    {
        return [
            'not configured keeps legacy behavior' => [null, true],
            'true string' => ['true', true],
            'false string' => ['false', false],
            'zero string' => ['0', false],
            'zero int' => [0, false],
            'false bool' => [false, false],
            'one int' => [1, true],
            'empty string means unset' => ['', true],
        ];
    }
}
