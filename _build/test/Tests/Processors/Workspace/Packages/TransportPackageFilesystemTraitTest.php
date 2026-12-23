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

namespace MODX\Revolution\Tests\Processors\Workspace\Packages;

use MODX\Revolution\modWorkspace;
use MODX\Revolution\modX;
use MODX\Revolution\Tests\Processors\Workspace\Packages\Support\TransportPackageFilesystemPathTestProxy;
use MODX\Revolution\Transport\modTransportPackage;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Unit tests for TransportPackageFilesystemTrait.
 *
 * Uses mocked modX (no DB / harness) so they run in any environment with Composer dev deps.
 *
 * @package modx-test
 * @group Processors
 * @group Workspace
 * @group TransportPackageFilesystemTrait
 */
class TransportPackageFilesystemTraitTest extends TestCase
{
    /** @var list<string> */
    private array $tempRoots = [];

    protected function tearDown(): void
    {
        foreach ($this->tempRoots as $root) {
            $this->deleteDirectory($root);
        }
        $this->tempRoots = [];
        parent::tearDown();
    }

    private function deleteDirectory(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }
        if (!is_dir($path)) {
            return;
        }
        foreach (scandir($path) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $this->deleteDirectory($path . '/' . $item);
        }
        @rmdir($path);
    }

    private function mockModx(?string $corePathForFallback = null): modX
    {
        $modx = $this->createMock(modX::class);
        $modx->method('lexicon')->willReturnCallback(static fn ($key) => $key);
        if ($corePathForFallback !== null) {
            $modx->method('getOption')->with('core_path', null, '')->willReturn($corePathForFallback);
        }

        return $modx;
    }

    /**
     * @param string|null $source value from package get('source'); null means omit from callback (simulate empty)
     * @param string      $signature package signature when source is empty
     */
    private function mockPackage(
        ?modWorkspace $workspace,
        ?string $source,
        string $signature = 'foo-1.0.0-pl'
    ): modTransportPackage {
        $package = $this->createMock(modTransportPackage::class);
        $package->method('getOne')->with('Workspace')->willReturn($workspace);
        $package->method('get')->willReturnCallback(function ($key) use ($source, $signature) {
            if ($key === 'source') {
                return $source;
            }
            if ($key === 'signature') {
                return $signature;
            }

            return null;
        });

        return $package;
    }

    private function mockWorkspace(string $path): modWorkspace
    {
        $workspace = $this->createMock(modWorkspace::class);
        $workspace->method('get')->with('path')->willReturn($path);

        return $workspace;
    }

    public function testResolvePathsUsesWorkspaceBaseAndNormalizesTrailingSlash(): void
    {
        $proxy = new TransportPackageFilesystemPathTestProxy($this->mockModx());
        $ws = $this->mockWorkspace('/var/modx/ws/');
        $pkg = $this->mockPackage($ws, 'bar-2.0.0-pl.transport.zip');

        $paths = $proxy->resolvePaths($pkg);

        $this->assertCount(1, $paths);
        $this->assertSame('/var/modx/ws/packages/bar-2.0.0-pl.transport.zip', $paths[0]['transportZip']);
        $this->assertSame('/var/modx/ws/packages/bar-2.0.0-pl/', $paths[0]['transportDir']);
    }

    public function testResolvePathsAddsPackagesSegmentWhenWorkspacePathHasNoTrailingSlash(): void
    {
        $proxy = new TransportPackageFilesystemPathTestProxy($this->mockModx());
        $ws = $this->mockWorkspace('/var/modx/ws');
        $pkg = $this->mockPackage($ws, 'baz-1.0.0-pl.transport.zip');

        $paths = $proxy->resolvePaths($pkg);

        $this->assertSame('/var/modx/ws/packages/baz-1.0.0-pl.transport.zip', $paths[0]['transportZip']);
        $this->assertSame('/var/modx/ws/packages/baz-1.0.0-pl/', $paths[0]['transportDir']);
    }

    public function testResolvePathsUsesBasenameWhenSourceContainsSubdirectory(): void
    {
        $proxy = new TransportPackageFilesystemPathTestProxy($this->mockModx());
        $ws = $this->mockWorkspace('/ws/');
        $pkg = $this->mockPackage($ws, 'nested/dir/pkg-1.0.0-pl.transport.zip');

        $paths = $proxy->resolvePaths($pkg);

        $this->assertSame('/ws/packages/pkg-1.0.0-pl.transport.zip', $paths[0]['transportZip']);
        $this->assertSame('/ws/packages/pkg-1.0.0-pl/', $paths[0]['transportDir']);
    }

    public function testResolvePathsDerivesZipNameFromSignatureWhenSourceEmpty(): void
    {
        $proxy = new TransportPackageFilesystemPathTestProxy($this->mockModx());
        $ws = $this->mockWorkspace('/ws/');
        $pkg = $this->mockPackage($ws, '', 'myext-3.1.0-pl');

        $paths = $proxy->resolvePaths($pkg);

        $this->assertSame('/ws/packages/myext-3.1.0-pl.transport.zip', $paths[0]['transportZip']);
        $this->assertSame('/ws/packages/myext-3.1.0-pl/', $paths[0]['transportDir']);
    }

    public function testResolvePathsFallsBackToCorePathWhenNoWorkspace(): void
    {
        $proxy = new TransportPackageFilesystemPathTestProxy($this->mockModx('/test/core'));
        $pkg = $this->mockPackage(null, 'orphan-1.0.0-pl.transport.zip');

        $paths = $proxy->resolvePaths($pkg);

        $this->assertSame('/test/core/packages/orphan-1.0.0-pl.transport.zip', $paths[0]['transportZip']);
        $this->assertSame('/test/core/packages/orphan-1.0.0-pl/', $paths[0]['transportDir']);
    }

    public function testResolvePathsCorePathFallbackNormalizesTrailingSlash(): void
    {
        $proxy = new TransportPackageFilesystemPathTestProxy($this->mockModx('/test/core/'));
        $pkg = $this->mockPackage(null, 'x-1.0.0-pl.transport.zip');

        $paths = $proxy->resolvePaths($pkg);

        $this->assertSame('/test/core/packages/x-1.0.0-pl.transport.zip', $paths[0]['transportZip']);
    }

    public function testResolvePathsNullSourceUsesSignature(): void
    {
        $proxy = new TransportPackageFilesystemPathTestProxy($this->mockModx());
        $ws = $this->mockWorkspace('/ws/');
        $pkg = $this->mockPackage($ws, null, 'sig-1.0.0-pl');

        $paths = $proxy->resolvePaths($pkg);

        $this->assertSame('/ws/packages/sig-1.0.0-pl.transport.zip', $paths[0]['transportZip']);
        $this->assertSame('/ws/packages/sig-1.0.0-pl/', $paths[0]['transportDir']);
    }

    public function testResolvePathsReturnsEveryCandidateBase(): void
    {
        $proxy = new TransportPackageFilesystemPathTestProxy($this->mockModx('/test/core'));
        $ws = $this->mockWorkspace('/ws/');
        $pkg = $this->mockPackage($ws, 'pkg-1.0.0-pl.transport.zip');

        $this->assertSame([
            [
                'transportZip' => '/ws/packages/pkg-1.0.0-pl.transport.zip',
                'transportDir' => '/ws/packages/pkg-1.0.0-pl/',
            ],
            [
                'transportZip' => '/test/core/packages/pkg-1.0.0-pl.transport.zip',
                'transportDir' => '/test/core/packages/pkg-1.0.0-pl/',
            ],
        ], $proxy->resolvePaths($pkg));
    }

    public function testResolvePathsDeduplicatesMatchingBases(): void
    {
        $proxy = new TransportPackageFilesystemPathTestProxy($this->mockModx('/ws'));
        $ws = $this->mockWorkspace('/ws/');
        $pkg = $this->mockPackage($ws, 'pkg-1.0.0-pl.transport.zip');

        $this->assertCount(1, $proxy->resolvePaths($pkg));
    }

    public function testResolvePathsIgnoresEmptyWorkspacePath(): void
    {
        $proxy = new TransportPackageFilesystemPathTestProxy($this->mockModx('/test/core'));
        $ws = $this->mockWorkspace('');
        $pkg = $this->mockPackage($ws, 'pkg-1.0.0-pl.transport.zip');

        $paths = $proxy->resolvePaths($pkg);

        $this->assertCount(1, $paths);
        $this->assertSame('/test/core/packages/pkg-1.0.0-pl.transport.zip', $paths[0]['transportZip']);
    }

    public function testResolvePathsIgnoresRelativeBasePath(): void
    {
        $proxy = new TransportPackageFilesystemPathTestProxy($this->mockModx('relative/core'));
        $ws = $this->mockWorkspace('relative/ws');
        $pkg = $this->mockPackage($ws, 'pkg-1.0.0-pl.transport.zip');

        $this->assertSame([], $proxy->resolvePaths($pkg));
    }

    /**
     * @dataProvider providerDotSource
     */
    public function testResolvePathsRejectsDotSource(string $source): void
    {
        $proxy = new TransportPackageFilesystemPathTestProxy($this->mockModx('/test/core'));
        $pkg = $this->mockPackage(null, $source);

        $this->assertSame([], $proxy->resolvePaths($pkg));
    }

    public function providerDotSource(): array
    {
        return [
            'dot' => ['..transport.zip'],
            'dot dot' => ['...transport.zip'],
        ];
    }

    public function testRemoveTransportDirectoryDeletesTreeWithoutFollowingSymlinks(): void
    {
        $root = sys_get_temp_dir() . '/modx_trait_' . uniqid('', true);
        $packages = $root . '/packages';
        $target = $root . '/target';
        mkdir($packages . '/pkg', 0777, true);
        mkdir($target, 0777, true);
        file_put_contents($target . '/keep.txt', 'keep');
        symlink($target, $packages . '/pkg/link');
        file_put_contents($packages . '/pkg/own.txt', 'own');
        $this->tempRoots[] = $root;

        $proxy = new TransportPackageFilesystemPathTestProxy($this->mockModx());
        $proxy->removeTransportDirectory($packages . '/pkg/');

        $this->assertDirectoryDoesNotExist($packages . '/pkg');
        $this->assertFileExists($target . '/keep.txt');
    }

    public function testRemoveTransportDirectoryDoesNotFollowSymlinkedTransportDir(): void
    {
        $root = sys_get_temp_dir() . '/modx_trait_' . uniqid('', true);
        mkdir($root . '/packages', 0777, true);
        mkdir($root . '/target', 0777, true);
        file_put_contents($root . '/target/keep.txt', 'keep');
        symlink($root . '/target', $root . '/packages/pkg');
        $this->tempRoots[] = $root;

        $proxy = new TransportPackageFilesystemPathTestProxy($this->mockModx());
        $proxy->removeTransportDirectory($root . '/packages/pkg/');

        $this->assertFileExists($root . '/target/keep.txt');
    }

    public function testRemoveTransportZipIgnoresEmptyPath(): void
    {
        $proxy = new TransportPackageFilesystemPathTestProxy($this->mockModx());
        $proxy->removeTransportZip('');
        $proxy->removeTransportDirectory('');

        $this->assertTrue(true);
    }
}
