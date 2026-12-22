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
namespace MODX\Revolution\Tests\Model\Sources;


use League\Flysystem\Filesystem;
use MODX\Revolution\modContext;
use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Processors\System\PhpThumb;
use MODX\Revolution\Sources\modFileMediaSource;

/**
 * Tests related to the modFileMediaSource class.
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group Sources
 * @group modFileMediaSource
 */
class modFileMediaSourceTest extends MODxTestCase {
    /** @var modFileMediaSource $source */
    public $source;

    /**
     * Setup fixtures before each test.
     *
     * @before
     */
    public function setUpFixtures() {
        parent::setUpFixtures();

        $this->source = $this->modx->newObject(modFileMediaSource::class);
        $this->source->fromArray([
            'name' => 'UnitTestFileSource',
            'description' => '',
            'class_key' => modFileMediaSource::class,
            'properties' => [],
        ],'',true);
    }
    /**
     * Tear down fixtures after each test.
     *
     * @after
     */
    public function tearDownFixtures() {
        parent::tearDownFixtures();
        $this->source = null;
    }

    public function testInitialize() {
        $this->source->initialize();

        /** @var Filesystem $filesystem */
        $filesystem = $this->source->getFilesystem();

        /** @var modContext $context */
        $context = $this->source->getContext();

        $this->assertNotEmpty($filesystem);
        $this->assertInstanceOf('League\Flysystem\Filesystem', $filesystem);
        $this->assertNotEmpty($context);
        $this->assertInstanceOf(modContext::class, $context);
    }

    /**
     * Test getBases with no provided file and default settings
     */
    public function testGetBasesWithEmptyPath() {
        $this->source->initialize();
        $bases = $this->source->getBases('');

        $this->assertEquals('',$bases['path'],'Index "path" does not match expected.');
        $this->assertEquals(true,$bases['pathIsRelative'],'Index "pathIsRelative" does not match expected.');
        $this->assertEquals(MODX_BASE_PATH,$bases['pathAbsolute'],'Index "pathAbsolute" does not match expected.');
        $this->assertEquals(MODX_BASE_PATH,$bases['pathAbsoluteWithPath'],'Index "pathAbsoluteFull" does not match expected.');
        $this->assertEquals('',$bases['pathRelative'],'Index "pathRelative" does not match expected.');

        $this->assertEquals('',$bases['url'],'Index "url" does not match expected.');
        $this->assertEquals(true,$bases['urlIsRelative'],'Index "urlIsRelative" does not match expected.');
        $this->assertEquals('/',$bases['urlAbsolute'],'Index "urlAbsolute" does not match expected.');
        $this->assertEquals('/',$bases['urlAbsoluteWithPath'],'Index "urlAbsoluteWithPath" does not match expected.');
        $this->assertEquals('',$bases['urlRelative'],'Index "urlRelative" does not match expected.');
    }

    /**
     * Test getBases with a provided file and default settings
     */
    public function testGetBasesWithProvidedFile() {
        $this->source->initialize();
        $bases = $this->source->getBases('assets/images/logo.png');

        $this->assertEquals('',$bases['path'],'Index "path" does not match expected.');
        $this->assertEquals(true,$bases['pathIsRelative'],'Index "pathIsRelative" does not match expected.');
        $this->assertEquals(MODX_BASE_PATH,$bases['pathAbsolute'],'Index "pathAbsolute" does not match expected.');
        $this->assertEquals(MODX_BASE_PATH.'assets/images/logo.png',$bases['pathAbsoluteWithPath'],'Index "pathAbsoluteFull" does not match expected.');
        $this->assertEquals('assets/images/logo.png',$bases['pathRelative'],'Index "pathRelative" does not match expected.');

        $this->assertEquals('',$bases['url'],'Index "url" does not match expected.');
        $this->assertEquals(true,$bases['urlIsRelative'],'Index "urlIsRelative" does not match expected.');
        $this->assertEquals('/',$bases['urlAbsolute'],'Index "urlAbsolute" does not match expected.');
        $this->assertEquals('/assets/images/logo.png',$bases['urlAbsoluteWithPath'],'Index "urlAbsoluteWithPath" does not match expected.');
        $this->assertEquals('assets/images/logo.png',$bases['urlRelative'],'Index "urlRelative" does not match expected.');
    }

    /**
     * A request may not set the properties that locate the files a source serves
     */
    public function testRequestPropertiesCannotSetConfigurationOnlyProperties() {
        $this->source->initialize();
        $properties = $this->source->setRequestProperties([
            'url' => 'http://127.0.0.1:2082/',
            'basePath' => '/etc/',
            'basePathRelative' => false,
            'baseUrl' => 'http://example.com/',
            'baseUrlRelative' => false,
            'wctx' => 'web',
            'currentFile' => 'assets/test.txt',
        ]);

        $this->assertArrayNotHasKey('url', $properties);
        $this->assertEquals('', $properties['basePath']);
        $this->assertTrue($properties['basePathRelative']);
        $this->assertEquals('', $properties['baseUrl']);
        $this->assertTrue($properties['baseUrlRelative']);
        $this->assertEquals('web', $properties['wctx']);
        $this->assertEquals('assets/test.txt', $properties['currentFile']);
        $this->assertArrayNotHasKey('url', $this->source->getPropertyList());
    }

    /**
     * A url passed in the request must not be prefixed to the thumbnail source
     */
    public function testPrepareSrcForThumbIgnoresRequestUrl() {
        $this->source->initialize();
        $this->source->setRequestProperties(['url' => 'http://127.0.0.1:2082']);

        $this->assertEquals(MODX_BASE_PATH . 'index.php', $this->source->prepareSrcForThumb('index.php'));
    }

    /**
     * SVG output is read through the source filesystem and cannot leave it
     */
    public function testPhpThumbReadsSvgThroughSourceFilesystem() {
        $this->source->initialize();
        $processor = new PhpThumb($this->modx);
        $processor->source = $this->source;

        $svg = 'manager/templates/default/images/modx-icon-color.svg';
        $this->assertEquals(file_get_contents(MODX_BASE_PATH . $svg), $processor->readSvg($svg));
        $this->assertNull($processor->readSvg('assets/does-not-exist.svg'));
        $this->assertNull($processor->readSvg('../../../../../../etc/passwd.svg'));
        $this->assertNull($processor->readSvg('http://127.0.0.1:2082/x.svg'));
    }

    /**
     * getObjectUrl() prefixes the configured baseUrl and caches it for the request
     */
    public function testGetObjectUrl()
    {
        $this->source->set('properties', [
            'baseUrl' => ['name' => 'baseUrl', 'value' => 'assets/', 'xtype' => 'textfield'],
        ]);
        $this->source->initialize();

        $this->assertSame('/assets/file.png', $this->source->getObjectUrl('file.png'));

        $this->source->set('properties', []);
        $this->assertSame(
            '/assets/file.png',
            $this->source->getObjectUrl('file.png'),
            'The base URL is cached for the request.'
        );
    }

    /**
     * getObjectUrl() uses the site root when the source has no configured baseUrl
     */
    public function testGetObjectUrlWithoutBaseUrl()
    {
        $this->source->initialize();

        $this->assertSame('/file.png', $this->source->getObjectUrl('file.png'));
    }
}
