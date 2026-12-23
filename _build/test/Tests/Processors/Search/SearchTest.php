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

namespace MODX\Revolution\Tests\Processors\Search;

use MODX\Revolution\modDocument;
use MODX\Revolution\modResource;
use MODX\Revolution\modTemplate;
use MODX\Revolution\modTemplateVar;
use MODX\Revolution\modTemplateVarResource;
use MODX\Revolution\modTemplateVarTemplate;
use MODX\Revolution\modUser;
use MODX\Revolution\MODxTestCase;

/**
 * Tests for the manager Search processor.
 *
 * @package modx-test
 * @subpackage modx
 * @group Processors
 * @group Search
 */
class SearchTest extends MODxTestCase
{
    /** @var modTemplate|null */
    private $template = null;

    /** @var modTemplateVar|null */
    private $tv = null;

    /** @var modUser|object|null */
    private $previousUser = null;

    /**
     * @before
     */
    public function setUpFixtures()
    {
        parent::setUpFixtures();
        $this->modx->eventMap = [];
        $this->previousUser = $this->modx->user;
        $this->modx->user = $this->modx->getObject(modUser::class, 1);
        $this->removeFixtures();

        $this->template = $this->modx->newObject(modTemplate::class);
        $this->template->fromArray([
            'templatename' => 'Unit Test Search Template',
            'content' => '[[*unit_test_search_tv]]',
        ], '', true);
        $this->template->save();

        $this->tv = $this->modx->newObject(modTemplateVar::class);
        $this->tv->fromArray([
            'name' => 'unit_test_search_tv',
            'caption' => 'Unit Test Search TV',
            'type' => 'text',
            'default_text' => 'Unit Test Search Default Value',
        ], '', true);
        $this->tv->save();

        $templateVarTemplate = $this->modx->newObject(modTemplateVarTemplate::class);
        $templateVarTemplate->fromArray([
            'tmplvarid' => $this->tv->get('id'),
            'templateid' => $this->template->get('id'),
        ], '', true);
        $templateVarTemplate->save();
    }

    /**
     * @after
     */
    public function tearDownFixtures()
    {
        $this->removeFixtures();
        $this->modx->user = $this->previousUser;
        parent::tearDownFixtures();
    }

    private function removeFixtures()
    {
        foreach ($this->modx->getCollection(modResource::class, ['pagetitle:LIKE' => '%Unit Test Search%']) as $resource) {
            $resource->remove();
        }
        foreach ($this->modx->getCollection(modTemplateVar::class, ['name' => 'unit_test_search_tv']) as $tv) {
            $this->modx->removeCollection(modTemplateVarResource::class, ['tmplvarid' => $tv->get('id')]);
            $this->modx->removeCollection(modTemplateVarTemplate::class, ['tmplvarid' => $tv->get('id')]);
            $tv->remove();
        }
        $this->modx->removeCollection(modTemplate::class, [
            'templatename:IN' => ['Unit Test Search Template', 'Unit Test Search No TV Template'],
        ]);
    }

    private function createResource($title, $templateId = null, $contextKey = 'web', $tvValue = null)
    {
        $resource = $this->modx->newObject(modDocument::class);
        $resource->fromArray([
            'pagetitle' => $title,
            'template' => $templateId !== null ? $templateId : $this->template->get('id'),
            'content' => 'plain content',
            'published' => 1,
            'context_key' => $contextKey,
        ], '', true);
        $this->assertTrue($resource->save(), 'Could not create the test resource.');
        if ($tvValue !== null) {
            $value = $this->modx->newObject(modTemplateVarResource::class);
            $value->fromArray([
                'tmplvarid' => $this->tv->get('id'),
                'contentid' => $resource->get('id'),
                'value' => $tvValue,
            ], '', true);
            $value->save();
        }
        return $resource;
    }

    /**
     * Runs the search processor and returns only resource results.
     *
     * @param string $query
     * @return array
     */
    private function search($query)
    {
        $response = $this->modx->runProcessor('Search/Search', ['query' => $query]);
        $payload = $response->response;
        if (is_string($payload)) {
            $payload = json_decode($payload, true);
        }
        return array_values(array_filter($payload['results'] ?? [], static function ($result) {
            return ($result['type'] ?? '') === 'resources';
        }));
    }

    /**
     * A value stored in a TV is found.
     */
    public function testMatchesTvValue()
    {
        $this->createResource('Unit Test Search Stored', null, 'web', 'Unit Test Search unique tv value');
        $this->createResource('Unit Test Search Other', null, 'web', 'Unit Test Search other value');

        $results = $this->search('Unit Test Search unique tv value');

        $this->assertCount(1, $results);
        $this->assertStringContainsString('Unit Test Search Stored', $results[0]['name']);
    }

    /**
     * The TV default text is used when no value is stored.
     */
    public function testMatchesTvDefaultValue()
    {
        $this->createResource('Unit Test Search Default');

        $results = $this->search('Unit Test Search Default Value');

        $this->assertCount(1, $results);
        $this->assertStringContainsString('Unit Test Search Default', $results[0]['name']);
    }

    /**
     * A TV is only matched when it is assigned to the resource template.
     */
    public function testTvOfOtherTemplateIsNotMatched()
    {
        $noTvTemplate = $this->modx->newObject(modTemplate::class);
        $noTvTemplate->fromArray([
            'templatename' => 'Unit Test Search No TV Template',
            'content' => '',
        ], '', true);
        $noTvTemplate->save();
        $this->createResource('Unit Test Search No Tv', $noTvTemplate->get('id'), 'web', 'Unit Test Search unique tv value');

        $this->assertCount(0, $this->search('Unit Test Search unique tv value'));
    }

    /**
     * LIKE wildcards in the query are matched literally.
     */
    public function testWildcardsAreMatchedLiterally()
    {
        $this->createResource('Unit Test Search Percent', null, 'web', 'Unit Test Search a%b');
        $this->createResource('Unit Test Search No Percent', null, 'web', 'Unit Test Search aXb');

        $results = $this->search('Unit Test Search a%b');

        $this->assertCount(1, $results);
        $this->assertStringContainsString('Unit Test Search Percent', $results[0]['name']);
    }

    /**
     * Resources outside the searched contexts are not returned for a TV match.
     */
    public function testMgrContextIsExcluded()
    {
        $this->createResource('Unit Test Search Mgr', null, 'mgr', 'Unit Test Search mgr tv value');

        $this->assertCount(0, $this->search('Unit Test Search mgr tv value'));
    }

    /**
     * An exact pagetitle match ranks before a partial one.
     */
    public function testExactPagetitleRanksFirst()
    {
        $exact = 'Unit Test Search Ranking';
        $this->createResource('Prefix ' . $exact . ' Suffix');
        $this->createResource($exact);

        $results = $this->search($exact);

        $this->assertGreaterThanOrEqual(2, count($results));
        $this->assertStringStartsWith($exact, $results[0]['name']);
    }
}
