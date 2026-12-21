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
use League\Flysystem\UnableToCheckFileExistence;
use League\Flysystem\UnableToRetrieveMetadata;
use MODX\Revolution\MODxTestCase;
use MODX\Revolution\Sources\modFileMediaSource;
use ReflectionProperty;

/**
 * Regression for #16497: content must survive metadata retrieval failures.
 *
 * @group Model
 * @group Sources
 * @group modMediaSource
 */
class MediaSourceGetObjectContentsTest extends MODxTestCase
{
    /**
     * @dataProvider providerFailingMetadata
     *
     * @param string $method Filesystem metadata method that fails
     * @param UnableToRetrieveMetadata $exception
     * @param array $expected Soft defaults expected in the result
     */
    public function testGetObjectContentsKeepsBodyWhenMetadataFails($method, $exception, array $expected)
    {
        $source = $this->createSource();

        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('fileExists')->willReturn(true);
        $filesystem->method('read')->willReturn('payload-from-s3');
        $filesystem->method('fileSize')->willReturn(15);
        $filesystem->method('lastModified')->willReturn(1700000000);
        $filesystem->method('mimeType')->willReturn('image/jpeg');
        $filesystem->method('directoryExists')->willReturn(false);
        $filesystem->method('visibility')->willReturn('public');
        $filesystem->method($method)->willThrowException($exception);
        $this->setFilesystem($source, $filesystem);

        try {
            $result = $source->getObjectContents('demo.jpg');
            $this->assertNotEmpty($result);
            $this->assertSame('payload-from-s3', $result['content']);
            $this->assertTrue($result['metadata_error']);
            foreach ($expected as $key => $value) {
                $this->assertSame($value, $result[$key], 'Unexpected ' . $key . ' default.');
            }
        } finally {
            $source->remove();
        }
    }

    /**
     * @return array
     */
    public function providerFailingMetadata()
    {
        return [
            'fileSize' => [
                'fileSize',
                UnableToRetrieveMetadata::fileSize('demo.jpg'),
                ['size' => strlen('payload-from-s3')],
            ],
            'lastModified' => [
                'lastModified',
                UnableToRetrieveMetadata::lastModified('demo.jpg'),
                ['last_modified' => false, 'last_accessed' => false],
            ],
            'mimeType' => [
                'mimeType',
                UnableToRetrieveMetadata::mimeType('demo.jpg'),
                ['mime' => 'application/octet-stream'],
            ],
        ];
    }

    /**
     * An adapter whose HEAD call fails must not stop a readable body.
     */
    public function testGetObjectContentsReadsWhenFileExistsCheckFails()
    {
        $source = $this->createSource();

        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('fileExists')->willThrowException(
            UnableToCheckFileExistence::forLocation('demo.jpg')
        );
        $filesystem->method('read')->willReturn('payload-from-s3');
        $filesystem->method('fileSize')->willReturn(15);
        $filesystem->method('lastModified')->willReturn(1700000000);
        $filesystem->method('mimeType')->willReturn('image/jpeg');
        $filesystem->method('directoryExists')->willReturn(false);
        $filesystem->method('visibility')->willReturn('public');
        $this->setFilesystem($source, $filesystem);

        try {
            $result = $source->getObjectContents('demo.jpg');
            $this->assertSame('payload-from-s3', $result['content']);
            $this->assertFalse($result['metadata_error']);
        } finally {
            $source->remove();
        }
    }

    /**
     * The real S3 shape: every metadata call fails but the body is readable.
     */
    public function testGetObjectContentsKeepsBodyWhenAllMetadataFails()
    {
        $source = $this->createSource();

        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('read')->willReturn('payload-from-s3');
        $filesystem->method('fileSize')->willThrowException(UnableToRetrieveMetadata::fileSize('demo.jpg'));
        $filesystem->method('lastModified')->willThrowException(UnableToRetrieveMetadata::lastModified('demo.jpg'));
        $filesystem->method('mimeType')->willThrowException(UnableToRetrieveMetadata::mimeType('demo.jpg'));
        $filesystem->method('directoryExists')->willReturn(false);
        $this->setFilesystem($source, $filesystem);

        try {
            $result = $source->getObjectContents('demo.jpg');
            $this->assertSame('payload-from-s3', $result['content']);
            $this->assertSame(strlen('payload-from-s3'), $result['size']);
            $this->assertFalse($result['last_modified']);
            $this->assertSame('application/octet-stream', $result['mime']);
            $this->assertTrue($result['metadata_error']);
        } finally {
            $source->remove();
        }
    }

    public function testGetObjectContentsReturnsMetadataWhenAvailable()
    {
        $source = $this->createSource();

        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('fileExists')->willReturn(true);
        $filesystem->method('read')->willReturn('payload-from-s3');
        $filesystem->method('fileSize')->willReturn(15);
        $filesystem->method('lastModified')->willReturn(1700000000);
        $filesystem->method('mimeType')->willReturn('image/jpeg');
        $filesystem->method('directoryExists')->willReturn(false);
        $filesystem->method('visibility')->willReturn('public');
        $this->setFilesystem($source, $filesystem);

        try {
            $result = $source->getObjectContents('demo.jpg');
            $this->assertSame('payload-from-s3', $result['content']);
            $this->assertSame(15, $result['size']);
            $this->assertSame(1700000000, $result['last_modified']);
            $this->assertSame('image/jpeg', $result['mime']);
            $this->assertFalse($result['metadata_error']);
        } finally {
            $source->remove();
        }
    }

    /**
     * @return modFileMediaSource
     */
    private function createSource()
    {
        /** @var modFileMediaSource $source */
        $source = $this->modx->newObject(modFileMediaSource::class);
        $source->fromArray([
            'name' => 'UnitTestGetObjectContents',
            'class_key' => modFileMediaSource::class,
            'properties' => [],
        ], '', true);
        $this->assertTrue((bool)$source->save());

        return $source;
    }

    /**
     * @param modFileMediaSource $source
     * @param Filesystem $filesystem
     */
    private function setFilesystem(modFileMediaSource $source, Filesystem $filesystem)
    {
        $prop = new ReflectionProperty(modFileMediaSource::class, 'filesystem');
        $prop->setValue($source, $filesystem);
    }
}
