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


use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Sources\modFileMediaSource;
use ReflectionMethod;

/**
 * Tests related to the modMediaSource class.
 *
 * @package modx-test
 * @subpackage modx
 * @group Model
 * @group Sources
 * @group modMediaSource
 */
class modMediaSourceTest extends MODxTestCase
{
    /** @var modFileMediaSource $source */
    public $source;

    /** @var array Saved options restored after each test */
    private $savedOptions = [];

    /**
     * Setup fixtures before each test.
     *
     * @before
     */
    public function setUpFixtures()
    {
        parent::setUpFixtures();

        $this->source = $this->modx->newObject(modFileMediaSource::class);

        // Pin the options the assertions rely on so a customized installation
        // cannot change the outcome.
        $this->overrideOption('friendly_alias_translit', 'none');
        $this->overrideOption('friendly_alias_trim_chars', '/.');
        $this->overrideOption('friendly_alias_word_delimiter', '-');
        $this->overrideOption('friendly_alias_word_delimiters', '-_');
        $this->overrideOption('friendly_alias_lowercase_only', true);
        $this->overrideOption('friendly_alias_max_length', 0);
        $this->overrideOption('friendly_alias_restrict_chars', 'pattern');
        $this->overrideOption(
            'friendly_alias_restrict_chars_pattern',
            '/[\0\x0B\t\n\r\f\a&=+%#<>"~`@\?\[\]\{\}\|\^\'\\\\]/'
        );
        $this->overrideOption('upload_translit_restrict_chars_pattern', '');
        $this->overrideOption('use_multibyte', false);

        $this->source->fromArray([
            'name' => 'UnitTestSource',
            'description' => '',
            'class_key' => modFileMediaSource::class,
            'properties' => [],
        ], '', true);
    }

    /**
     * Tear down fixtures after each test.
     *
     * @after
     */
    public function tearDownFixtures()
    {
        foreach ($this->savedOptions as $key => $value) {
            $this->modx->setOption($key, $value);
        }
        $this->savedOptions = [];
        $this->source = null;
        parent::tearDownFixtures();
    }

    /**
     * Remember and override a system option for the duration of the test.
     *
     * @param string $key
     * @param mixed $value
     */
    private function overrideOption($key, $value)
    {
        if (!array_key_exists($key, $this->savedOptions)) {
            $this->savedOptions[$key] = $this->modx->getOption($key);
        }
        $this->modx->setOption($key, $value);
    }

    /**
     * Invoke protected applyUploadTranslitToFile and return the resulting file name.
     *
     * @param string $name
     * @return string
     */
    private function applyUploadTranslit($name)
    {
        $file = ['name' => $name];
        $method = new ReflectionMethod($this->source, 'applyUploadTranslitToFile');
        $result = $method->invokeArgs($this->source, [&$file, '/']);
        $this->assertTrue($result, 'Upload translit rejected the name ' . $name);
        return $file['name'];
    }

    /**
     * #16787: the extension must survive the FURL max-length cap, which applies
     * to the basename only.
     */
    public function testUploadTranslitPreservesExtensionDespiteMaxLength()
    {
        $this->overrideOption('friendly_alias_max_length', 15);

        $result = $this->applyUploadTranslit('verylongfilename.jpg');
        $this->assertSame('verylongfil.jpg', $result);
        $this->assertSame(15, strlen($result));
    }

    /**
     * The extension follows friendly_alias_lowercase_only.
     */
    public function testUploadTranslitLowercasesExtensionWhenConfigured()
    {
        $this->overrideOption('friendly_alias_lowercase_only', true);

        $this->assertSame('photo.jpg', $this->applyUploadTranslit('PHOTO.JPG'));
    }

    /**
     * Without lowercase-only the extension case is kept.
     */
    public function testUploadTranslitKeepsExtensionCaseWhenLowercaseDisabled()
    {
        $this->overrideOption('friendly_alias_lowercase_only', false);

        $this->assertSame('PHOTO.JPG', $this->applyUploadTranslit('PHOTO.JPG'));
    }

    /**
     * Dots in the basename are rewritten by the alphanumeric restrict, the
     * final extension is not.
     */
    public function testUploadTranslitPreservesExtensionWithAlphanumericRestrict()
    {
        $this->overrideOption('friendly_alias_restrict_chars', 'alphanumeric');

        $this->assertSame('photo.jpg', $this->applyUploadTranslit('photo.jpg'));
    }

    /**
     * The max-length cap includes the extension in its budget.
     */
    public function testUploadTranslitAppliesMaxLengthToBasename()
    {
        $this->overrideOption('friendly_alias_restrict_chars', 'alphanumeric');
        $this->overrideOption('friendly_alias_max_length', 10);

        $this->assertSame('archive.gz', $this->applyUploadTranslit('archive.backup.tar.gz'));
    }

    /**
     * Without an extension the cap applies to the whole name.
     */
    public function testUploadTranslitWithoutExtension()
    {
        $this->overrideOption('friendly_alias_max_length', 5);

        $this->assertSame('veryl', $this->applyUploadTranslit('VeryLongName'));
    }

    /**
     * Dotfiles are filtered like any other name instead of being kept verbatim.
     */
    public function testUploadTranslitFiltersDotfiles()
    {
        $this->assertSame('htaccess', $this->applyUploadTranslit('.htaccess'));
    }

    /**
     * A name whose basename filters to empty falls back to filtering the whole name.
     */
    public function testUploadTranslitFallsBackToFullName()
    {
        $this->assertSame('jpg', $this->applyUploadTranslit('..jpg'));
    }

    /**
     * An extension with unsafe characters is not reattached; the whole name is filtered.
     */
    public function testUploadTranslitSanitizesUnsafeExtension()
    {
        $this->assertSame('foo', $this->applyUploadTranslit('foo.<img src=x>'));
    }

    /**
     * The upload-specific restrict pattern applies to the basename.
     */
    public function testUploadTranslitUsesUploadPattern()
    {
        $this->overrideOption('upload_translit_restrict_chars_pattern', '/[%#]/');

        $this->assertSame('abc.jpg', $this->applyUploadTranslit('a%b#c.jpg'));
    }

    /**
     * A name that is already valid is returned unchanged.
     */
    public function testUploadTranslitKeepsValidName()
    {
        $this->assertSame('photo.jpg', $this->applyUploadTranslit('photo.jpg'));
    }

    /**
     * Integration: a real upload writes the extension-preserving name.
     */
    public function testUploadObjectsToContainerPreservesExtension()
    {
        $this->overrideOption('upload_translit', true);
        $this->overrideOption('friendly_alias_max_length', 15);

        $base = sys_get_temp_dir() . '/modx-upload-' . uniqid();
        mkdir($base, 0777, true);
        $this->source->ctx = $this->modx->context;
        $this->source->fromArray([
            'properties' => [
                'basePath' => ['name' => 'basePath', 'value' => $base, 'xtype' => 'textfield'],
                'baseUrl' => ['name' => 'baseUrl', 'value' => '/', 'xtype' => 'textfield'],
                'basePathRelative' => ['name' => 'basePathRelative', 'value' => false, 'xtype' => 'combo-boolean'],
                'baseUrlRelative' => ['name' => 'baseUrlRelative', 'value' => false, 'xtype' => 'combo-boolean'],
            ],
        ], '', true);
        $this->assertTrue($this->source->initialize(), 'The test media source could not be initialized.');

        $tmp = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($tmp, 'not-really-an-image');
        $file = ['name' => 'verylongfilename.jpg', 'tmp_name' => $tmp, 'error' => 0];

        try {
            $this->assertTrue($this->source->uploadObjectsToContainer('/', [0 => $file]));
            $this->assertFileExists($base . '/verylongfil.jpg');
        } finally {
            @unlink($tmp);
            @unlink($base . '/verylongfil.jpg');
            @rmdir($base);
        }
    }
}
