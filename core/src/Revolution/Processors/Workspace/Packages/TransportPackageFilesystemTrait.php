<?php

/*
 * This file is part of MODX Revolution.
 *
 * Copyright (c) MODX, LLC. All Rights Reserved.
 *
 * For complete copyright and license information, see the COPYRIGHT and LICENSE
 * files found in the top-level directory of this distribution.
 */

namespace MODX\Revolution\Processors\Workspace\Packages;

use MODX\Revolution\Transport\modTransportPackage;
use xPDO\xPDO;

/**
 * Resolves transport paths from the package workspace and removes the zip / unpacked directory on disk.
 *
 * Path rules mirror modTransportPackage::getTransport (workspace packages/ + source basename).
 * core_path/packages/ stays a candidate because manual uploads and legacy installs write there.
 * Relative or empty base paths are ignored so cleanup can never act on "/packages/".
 *
 * Expects $this->modx (modX) from Processor.
 */
trait TransportPackageFilesystemTrait
{
    /**
     * Absolute packages directories that may hold transport files for this package.
     *
     * @return string[]
     */
    protected function resolveTransportBases(modTransportPackage $package): array
    {
        $bases = [];
        $workspace = $package->getOne('Workspace');
        if ($workspace !== null && ($base = $this->normalizeTransportBase($workspace->get('path'))) !== '') {
            $bases[] = $base . '/packages/';
        }
        if (($base = $this->normalizeTransportBase($this->modx->getOption('core_path', null, ''))) !== '') {
            $bases[] = $base . '/packages/';
        }

        return array_values(array_unique($bases));
    }

    /**
     * Absolute paths to the .transport.zip and unpacked transport directory in every candidate base.
     *
     * The unpacked folder name follows xPDOTransport: basename of the archive without the
     * .transport.zip suffix. Sources whose basename is empty, "." or ".." are rejected.
     *
     * @return array<int, array{transportZip: string, transportDir: string}>
     */
    protected function resolveTransportPaths(modTransportPackage $package): array
    {
        $source = $package->get('source');
        if ($source === null || $source === '') {
            $source = $package->get('signature') . '.transport.zip';
        }
        $zipName = basename($source);
        $dirName = basename($zipName, '.transport.zip');
        if (in_array($zipName, ['', '.', '..'], true) || in_array($dirName, ['', '.', '..'], true)) {
            return [];
        }
        $paths = [];
        foreach ($this->resolveTransportBases($package) as $base) {
            $paths[] = [
                'transportZip' => $base . $zipName,
                'transportDir' => $base . $dirName . '/',
            ];
        }

        return $paths;
    }

    /**
     * Normalizes a configured base path: absolute and without a trailing slash.
     *
     * @param mixed $path
     * @return string The normalized path, or '' when it is empty or relative.
     */
    private function normalizeTransportBase($path): string
    {
        $path = rtrim(trim((string)$path), '/\\');
        if ($path === '') {
            return '';
        }
        $isAbsolute = $path[0] === '/' || $path[0] === '\\' || preg_match('#^[A-Za-z]:[\\\\/]#', $path);

        return $isAbsolute ? $path : '';
    }

    /**
     * Remove the transport package archive
     *
     * Public for backward compatibility with callers that invoked these helpers on Purge/Remove.
     */
    public function removeTransportZip($transportZip)
    {
        if ($transportZip === '') {
            return;
        }
        $this->modx->log(xPDO::LOG_LEVEL_INFO, $this->modx->lexicon('package_remove_info_tzip_start'));
        if (!file_exists($transportZip)) {
            $this->modx->log(xPDO::LOG_LEVEL_ERROR, $this->modx->lexicon('package_remove_err_tzip_nf'));
        } elseif (!@unlink($transportZip)) {
            $this->modx->log(xPDO::LOG_LEVEL_ERROR, $this->modx->lexicon('package_remove_err_tzip'));
        } else {
            $this->modx->log(xPDO::LOG_LEVEL_INFO, $this->modx->lexicon('package_remove_info_tzip'));
        }
    }

    /**
     * Remove the transport package directory
     *
     * Public for backward compatibility with callers that invoked these helpers on Purge/Remove.
     */
    public function removeTransportDirectory($transportDir)
    {
        if ($transportDir === '') {
            return;
        }
        $this->modx->log(xPDO::LOG_LEVEL_INFO, $this->modx->lexicon('package_remove_info_tdir_start'));
        if (!is_dir($transportDir)) {
            $this->modx->log(xPDO::LOG_LEVEL_ERROR, $this->modx->lexicon('package_remove_err_tdir_nf'));

            return;
        }
        /* Never follow a path out of the packages directory (symlinked or crafted transport dir). */
        $base = realpath(dirname(rtrim($transportDir, '/')));
        $target = realpath($transportDir);
        if ($base === false || $target === false || strpos($target, $base . DIRECTORY_SEPARATOR) !== 0) {
            $this->modx->log(xPDO::LOG_LEVEL_ERROR, $this->modx->lexicon('package_remove_err_tdir'));

            return;
        }
        if (!$this->removeTransportTree($transportDir)) {
            $this->modx->log(xPDO::LOG_LEVEL_ERROR, $this->modx->lexicon('package_remove_err_tdir'));
        } else {
            $this->modx->log(xPDO::LOG_LEVEL_INFO, $this->modx->lexicon('package_remove_info_tdir'));
        }
    }

    /**
     * Recursively deletes a directory without ever following symlinks.
     *
     * @param string $path
     * @return bool True when everything was removed.
     */
    private function removeTransportTree(string $path): bool
    {
        $path = rtrim($path, '/');
        if (is_link($path) || is_file($path)) {
            return unlink($path);
        }
        if (!is_dir($path)) {
            return true;
        }
        $success = true;
        foreach (scandir($path) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $success = $this->removeTransportTree($path . '/' . $item) && $success;
        }

        return rmdir($path) && $success;
    }
}
