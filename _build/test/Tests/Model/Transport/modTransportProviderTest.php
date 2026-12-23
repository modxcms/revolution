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

namespace MODX\Revolution\Tests\Model\Transport;

use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Transport\modTransportProvider;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

/**
 * Tests related to the modTransportProvider class.
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group Transport
 * @group modTransportProvider
 */
class modTransportProviderTest extends MODxTestCase
{
    /**
     * Valid provider XML is returned as an element.
     *
     * @param string $body
     * @param string $expectedRoot
     * @dataProvider providerValidXml
     */
    public function testParseProviderXmlReturnsElementForValidXml($body, $expectedRoot)
    {
        $result = $this->parseProviderXml($body);
        $this->assertInstanceOf(\SimpleXMLElement::class, $result);
        $this->assertSame($expectedRoot, $result->getName());
    }

    /**
     * @return array
     */
    public function providerValidXml()
    {
        return [
            'provider' => ['<?xml version="1.0"?><provider><name>MODX</name></provider>', 'provider'],
            'error' => ['<error><message>nope</message></error>', 'error'],
            'self-closing' => ['<provider/>', 'provider'],
        ];
    }

    /**
     * Invalid provider XML returns a lexicon error string instead of crashing.
     *
     * @param string $body
     * @dataProvider providerInvalidXml
     */
    public function testParseProviderXmlReturnsLexiconStringForInvalidXml($body)
    {
        $this->assertIsString($this->parseProviderXml($body));
    }

    /**
     * @return array
     */
    public function providerInvalidXml()
    {
        return [
            'html' => ['<html><br></html>'],
            'plain text' => ['Not XML at all'],
            'empty' => [''],
            'whitespace' => ["  \n\t "],
            'truncated' => ['<provider><name>MODX'],
        ];
    }

    /**
     * Runs the protected parser with the given response body.
     *
     * @param string $body
     * @return \SimpleXMLElement|string
     */
    private function parseProviderXml($body)
    {
        $provider = new modTransportProvider($this->modx);
        $method = new \ReflectionMethod(modTransportProvider::class, 'parseProviderXml');

        $stream = $this->createMock(StreamInterface::class);
        $stream->method('getContents')->willReturn($body);
        $response = $this->createMock(ResponseInterface::class);
        $response->method('getBody')->willReturn($stream);

        return $method->invoke($provider, $response, 'unit-test');
    }
}
