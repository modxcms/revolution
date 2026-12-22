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

namespace MODX\Revolution\Tests\Processors\Workspace\Lexicon;

use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Processors\Workspace\Lexicon\GetList;

/**
 * Tests for the query normalization of the lexicon GetList processor.
 *
 * @package modx-test
 * @subpackage modx
 * @group Processors
 * @group Workspace
 * @group Lexicon
 */
class GetListTest extends MODxTestCase
{
    /**
     * Runs the processor with the given query and returns the decoded result.
     *
     * @param mixed $query
     * @return array
     */
    private function runGetList($query)
    {
        /** @var GetList $processor */
        $processor = GetList::getInstance($this->modx, GetList::class, [
            'namespace' => 'core',
            'topic' => 'chunk',
            'language' => 'en',
            'start' => 0,
            'limit' => 100,
            'query' => $query,
        ]);
        $processor->initialize();
        $output = $processor->process();
        $this->assertIsString($output, 'The processor should return a JSON string.');
        $result = json_decode($output, true);
        $this->assertIsArray($result, 'The processor output should decode to an array.');
        $this->assertTrue($result['success'] ?? false, 'The processor should succeed.');
        return $result;
    }

    /**
     * Array query input keeps the last value, matching duplicate scalar parameters.
     */
    public function testArrayQueryKeepsLastValue()
    {
        $single = $this->runGetList('chunk');
        $array = $this->runGetList(['zzz_no_such_entry', 'chunk']);

        $this->assertGreaterThan(0, $single['total'], 'Expected entries matching "chunk" in the chunk topic.');
        $this->assertSame($single['total'], $array['total'], 'An array query must behave like its last value.');
    }

    /**
     * Empty and nested array inputs disable the filter instead of breaking the processor.
     */
    public function testNonScalarQueryIsIgnored()
    {
        $all = $this->runGetList('');

        $this->assertSame($all['total'], $this->runGetList([])['total'], 'An empty array must not filter.');
        $this->assertSame($all['total'], $this->runGetList([['nested']])['total'], 'A nested array must not filter.');
    }

    /**
     * Scalar non-string input is cast to a string.
     */
    public function testScalarQueryIsCastToString()
    {
        $this->assertSame(
            $this->runGetList('123')['total'],
            $this->runGetList(123)['total'],
            'An integer query must be treated as its string value.'
        );
    }
}
