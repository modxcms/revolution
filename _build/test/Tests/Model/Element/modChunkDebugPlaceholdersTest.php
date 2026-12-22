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

namespace MODX\Revolution\Tests\Model\Element;

use MODX\Revolution\modChunk;
use MODX\Revolution\MODxTestCase;

/**
 * Tests for the chunk_debug_placeholders feature of modX::getChunk()/parseChunk().
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group Element
 * @group Chunk
 * @group modChunk
 */
class modChunkDebugPlaceholdersTest extends MODxTestCase
{
    /** @var modChunk|null */
    private $chunk = null;

    /** @var mixed */
    private $previousDebugOption = null;

    /**
     * @before
     */
    public function setUpFixtures()
    {
        parent::setUpFixtures();
        $this->previousDebugOption = $this->modx->getOption('chunk_debug_placeholders', null, null);
        $this->modx->setOption('chunk_debug_placeholders', false);
        $this->modx->elementCache = [];
        unset($this->modx->sourceCache[modChunk::class]);
        $this->modx->removeCollection(modChunk::class, ['name' => 'UnitTestDebugChunk']);
        $this->chunk = $this->modx->newObject(modChunk::class);
        $this->chunk->fromArray([
            'name' => 'UnitTestDebugChunk',
            'snippet' => 'name=[[+this.name]] id=[[+this.id]] dump=[[+this.placeholders]]',
        ], '', true, true);
        $this->chunk->save();
    }

    /**
     * @after
     */
    public function tearDownFixtures()
    {
        if ($this->chunk instanceof modChunk) {
            $this->chunk->remove();
        }
        $this->chunk = null;
        $this->modx->elementCache = [];
        unset($this->modx->sourceCache[modChunk::class]);
        if ($this->previousDebugOption === null) {
            unset($this->modx->config['chunk_debug_placeholders']);
        } else {
            $this->modx->setOption('chunk_debug_placeholders', $this->previousDebugOption);
        }
        parent::tearDownFixtures();
    }

    /**
     * With the setting disabled the debug placeholders are not populated.
     */
    public function testDebugPlaceholdersDisabledByDefault()
    {
        $output = $this->modx->getChunk($this->chunk->get('name'), ['foo' => 'bar']);

        $this->assertStringContainsString('name=[[+this.name]]', $output);
        $this->assertStringContainsString('dump=[[+this.placeholders]]', $output);
    }

    /**
     * With the setting enabled getChunk() resolves the debug placeholders.
     */
    public function testGetChunkDebugPlaceholders()
    {
        $this->modx->setOption('chunk_debug_placeholders', true);

        $output = $this->modx->getChunk($this->chunk->get('name'), ['foo' => 'bar', 'html' => '<b>"x"</b>']);

        $this->assertStringContainsString('name=UnitTestDebugChunk', $output);
        $this->assertStringContainsString('id=' . $this->chunk->get('id'), $output);
        $this->assertStringContainsString('foo', $output);
        $this->assertStringContainsString('&lt;b&gt;', $output);
        $this->assertStringNotContainsString('<b>', $output);
        $this->assertStringNotContainsString('this.name', $output, 'The dump must not include its own debug keys.');
    }

    /**
     * Tag syntax inside a dumped property is neutralized instead of being parsed.
     */
    public function testTagSyntaxIsNeutralized()
    {
        $this->modx->setOption('chunk_debug_placeholders', true);

        $output = $this->modx->getChunk($this->chunk->get('name'), ['raw' => '[[!UnitTestSnippet]]']);

        $this->assertStringContainsString('&#91;&#91;!UnitTestSnippet&#93;&#93;', $output);
        $this->assertStringNotContainsString('[[!UnitTestSnippet]]', $output);
    }

    /**
     * Non-UTF-8 property values still produce a dump.
     */
    public function testInvalidUtf8StillDumps()
    {
        $this->modx->setOption('chunk_debug_placeholders', true);

        $output = $this->modx->getChunk($this->chunk->get('name'), ['binary' => "\xFF"]);

        $this->assertStringContainsString('binary', $output);
    }

    /**
     * parseChunk() dumps the replacement array.
     */
    public function testParseChunkDebugPlaceholders()
    {
        $this->modx->setOption('chunk_debug_placeholders', true);

        $output = $this->modx->parseChunk($this->chunk->get('name'), ['foo' => 'bar']);

        $this->assertStringContainsString('name=UnitTestDebugChunk', $output);
        $this->assertStringContainsString('foo', $output);
        $this->assertStringNotContainsString('[[+this.', $output);
    }

    /**
     * A parseChunk() call does not disable the debug placeholders of later getChunk() calls.
     */
    public function testParseChunkDoesNotSuppressLaterGetChunk()
    {
        $this->modx->setOption('chunk_debug_placeholders', true);

        $this->modx->parseChunk($this->chunk->get('name'), ['foo' => 'bar']);
        $output = $this->modx->getChunk($this->chunk->get('name'), ['foo' => 'bar']);

        $this->assertStringContainsString('name=UnitTestDebugChunk', $output);
        $this->assertStringContainsString('dump=', $output);
    }
}
