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


use MODX\Revolution\modTemplateVar;
use MODX\Revolution\MODxTestCase;

/**
 * Tests related to the modTemplateVar class.
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group Element
 * @group modElement
 * @group modTemplateVar
 */
class modTemplateVarTest extends MODxTestCase {
    /** @var modTemplateVar $tv */
    public $tv;

    /** @var mixed Saved manager controller */
    private $savedController;

    /** @var bool Whether a test replaced the manager controller */
    private $controllerOverridden = false;

    /**
     * Setup fixtures before each test.
     *
     * @before
     */
    public function setUpFixtures() {
        parent::setUpFixtures();
        $this->tv = $this->modx->newObject(modTemplateVar::class);
        $this->tv->fromArray([
            'id' => 12345,
            'name' => 'Unit Test Template Var',
            'caption' => 'UTTV',
            'description' => 'A template variable for unit testing.',
            'default_text' => '<p>Hello, [[+name]]!</p>',
            'category' => 0,
            'locked' => 0,
        ],'',true,true);
        $this->tv->setProperties(['name' => 'John']);
        $this->tv->setCacheable(false);
    }
    /**
     * Tear down fixtures after each test.
     *
     * @after
     */
    public function tearDownFixtures() {
        if ($this->controllerOverridden) {
            $this->modx->controller = $this->savedController;
            $this->controllerOverridden = false;
        }
        unset($this->modx->tvRenders['output']['unit-test-empty-output']);
        parent::tearDownFixtures();
        $this->tv = null;
    }

    /**
     * Replace the manager controller with a minimal stub and restore it afterwards.
     */
    private function useControllerStub()
    {
        $this->savedController = $this->modx->controller;
        $this->controllerOverridden = true;
        $this->modx->controller = new class {
            public function setPlaceholder($k, $v)
            {
            }

            public function fetchTemplate($tpl)
            {
                return 'template:' . $tpl;
            }
        };
    }

    /**
     * @return void
     */
    public function testGetContent() {
        $this->assertEquals($this->tv->get('default_text'),$this->tv->getContent());
    }

    /**
     * @param string $content
     * @dataProvider providerSetContent
     * @depends testGetContent
     */
    public function testSetContent($content) {
        $this->tv->setContent($content);
        $this->assertEquals($content,$this->tv->get('default_text'));
    }
    /**
     * @return array
     */
    public function providerSetContent() {
        return [
            ['Test content.'],
        ];
    }

    /**
     * @param string $expected
     * @param array $properties
     * @param null|string $content
     * @dataProvider providerProcess
     */
    public function testProcess($expected,array $properties = [],$content = null) {
        $result = $this->tv->process($properties,$content);
        $this->assertEquals($expected,$result);
    }
    /**
     * @return array
     */
    public function providerProcess() {
        return [
            ['<p>Hello, John!</p>'],
            ['<p>Hello, Mark!</p>', ['name' => 'Mark']],
            //array('<p>Having fun.</p>',array(),'<p>Having fun.</p>'),
            //array('<p>Test 1</p>',array('number' => 1),'<p>Test [[+number]]</p>'),
        ];
    }

    /**
     * Deprecated input types map to their fallbacks (#13077).
     */
    public function testDeprecatedInputTypesMap()
    {
        $types = modTemplateVar::getDeprecatedInputTypes();
        $this->assertSame('textarea', $types['textareamini']);
        $this->assertSame(['textareamini'], modTemplateVar::getDeprecatedInputTypeKeys());
    }

    /**
     * Deprecated and missing input types render as textarea without a fatal error.
     */
    public function testRenderInputFallsBackForDeprecatedAndMissingTypes()
    {
        $this->useControllerStub();

        $paths = $this->tv->getRenderDirectories('OnTVInputRenderList', 'input');

        $deprecated = $this->tv->getRender([], 'line one', $paths, 'input', 0, 'textareamini');
        $this->assertStringContainsString('template:element/tv/renders/input/textarea.tpl', $deprecated);

        $missing = $this->tv->getRender([], 'custom value', $paths, 'input', 0, 'removed-custom-tv-type');
        $this->assertStringContainsString('template:element/tv/renders/input/textarea.tpl', $missing);
    }

    /**
     * A registered render class that no longer exists falls back to textarea.
     */
    public function testRenderInputFallsBackWhenRegisteredClassIsMissing()
    {
        $this->useControllerStub();
        $this->tv->registerRenderMethod('unit-test-missing-class', 'input', 'ThisClassDoesNotExist');

        $paths = $this->tv->getRenderDirectories('OnTVInputRenderList', 'input');
        $output = $this->tv->getRender([], 'value', $paths, 'input', 0, 'unit-test-missing-class');
        $this->assertStringContainsString('template:element/tv/renders/input/textarea.tpl', $output);
    }

    /**
     * An empty input type still defaults to the plain text input.
     */
    public function testRenderInputEmptyTypeDefaultsToText()
    {
        $this->useControllerStub();

        $paths = $this->tv->getRenderDirectories('OnTVInputRenderList', 'input');
        $output = $this->tv->getRender([], 'value', $paths, 'input', 0, '');
        $this->assertStringContainsString('template:element/tv/renders/input/textbox.tpl', $output);
    }

    /**
     * A missing output type falls back to the text output render.
     */
    public function testRenderOutputFallsBackForMissingType()
    {
        $paths = $this->tv->getRenderDirectories('OnTVOutputRenderList', 'output');
        $output = $this->tv->getRender([], 'custom value', $paths, 'output', 0, 'removed-custom-tv-type');
        $this->assertSame('custom value', $output);
    }

    /**
     * Every deprecated type must no longer have a core input render file.
     */
    public function testDeprecatedInputTypesHaveNoRenderFile()
    {
        $path = MODX_CORE_PATH . 'src/Revolution/Processors/Element/TemplateVar/Renders/mgr/input/';
        foreach (modTemplateVar::getDeprecatedInputTypeKeys() as $key) {
            $this->assertFileDoesNotExist($path . $key . '.class.php');
        }
    }

    /**
     * A render file that does not declare a TV render class falls back without a fatal error.
     */
    public function testFileRenderWithInvalidClassFallsBack()
    {
        $this->useControllerStub();
        $dir = sys_get_temp_dir() . '/tv-render-' . uniqid() . '/';
        mkdir($dir, 0777, true);
        file_put_contents(
            $dir . 'unit-test-invalid-file.class.php',
            '<?php return \stdClass::class;'
        );
        try {
            $output = $this->tv->getRender([], 'value', [$dir], 'input', 0, 'unit-test-invalid-file');
            $this->assertStringContainsString('template:element/tv/renders/input/textarea.tpl', $output);
        } finally {
            unlink($dir . 'unit-test-invalid-file.class.php');
            rmdir($dir);
        }
    }

    /**
     * A file-based render that returns an empty string must be preserved.
     */
    public function testFileRenderEmptyOutputIsPreserved()
    {
        $dir = sys_get_temp_dir() . '/tv-render-' . uniqid() . '/';
        mkdir($dir, 0777, true);
        $class = 'modTemplateVarEmptyOutputRenderFileStub' . str_replace('.', '', uniqid('', true));
        file_put_contents(
            $dir . 'unit-test-empty-file.class.php',
            '<?php class ' . $class . ' extends \\MODX\\Revolution\\modTemplateVarOutputRender {'
            . ' public function process($value, array $params = []) { return \'\'; } }'
            . ' return ' . var_export($class, true) . ';'
        );
        try {
            $output = $this->tv->getRender([], 'ignored', [$dir], 'output', 0, 'unit-test-empty-file');
            $this->assertSame('', $output);
        } finally {
            unlink($dir . 'unit-test-empty-file.class.php');
            rmdir($dir);
        }
    }

    /**
     * A registered render that returns an empty string must not be replaced by the fallback.
     */
    public function testRegisteredRenderEmptyOutputIsPreserved()
    {
        $this->tv->registerRenderMethod(
            'unit-test-empty-output',
            'output',
            modTemplateVarEmptyOutputRenderStub::class
        );

        $paths = $this->tv->getRenderDirectories('OnTVOutputRenderList', 'output');
        $output = $this->tv->getRender([], 'ignored', $paths, 'output', 0, 'unit-test-empty-output');
        $this->assertSame('', $output);
    }
}
