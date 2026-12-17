<?php

/*
 * This file is part of MODX Revolution.
 *
 * Copyright (c) MODX, LLC. All Rights Reserved.
 *
 * For complete copyright and license information, see the COPYRIGHT and LICENSE
 * files found in the top-level directory of this distribution.
 */

namespace MODX\Revolution\Processors\SoftwareUpdate;

use MODX\Revolution\Processors\SoftwareUpdate\Base;
use Psr\Http\Client\ClientExceptionInterface;
use MODX\Revolution\modX;

/**
 * Retrieves the downloadable file URL and other metadata for the specified MODX upgrade package
 *
 * @property string $downloadId An identifier used to retrieve the package's download URL
 * @package MODX\Revolution\Processors\SoftwareUpdate
 */
class GetFile extends Base
{
    public $permission = 'upgrade_core';

    public function checkPermissions()
    {
        return $this->modx->hasPermission($this->permission);
    }

    public function process()
    {
        $downloadId = $this->getProperty('downloadId', null);
        if (
            !is_string($downloadId)
            || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i', $downloadId)
        ) {
            return $this->failure($this->modx->lexicon('invalid_download_id'));
        }

        $responseData = [];
        $this->initApiClient();

        $uri = $this->buildRequestUri(['uuid' => $this->modx->uuid], $downloadId);
        $request = $this->apiFactory->createRequest('GET', $uri)
            ->withHeader('Accept', 'application/json')
            ->withHeader('Content-Type', 'application/json');
        try {
            $response = $this->apiClient->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            $this->modx->log(modX::LOG_LEVEL_ERROR, $e->getMessage());
            return $this->failure($e->getMessage());
        }

        $fileData = $response->getBody()->getContents();

        if ($fileData) {
            $fileData = json_decode($fileData, true);
            if (
                !empty($fileData['zip_url'])
                && is_string($fileData['zip_url'])
                && strpos($fileData['zip_url'], 'https://') === 0
            ) {
                $name = basename($fileData['zip_url']);
                $responseData['filename'] = $name;
                $responseData['zip'] = $fileData['zip_url'];
                $responseData['status'] = $response->getStatusCode();
                if (!empty($fileData['sha256']) && is_string($fileData['sha256'])) {
                    $responseData['sha256'] = $fileData['sha256'];
                }
            }
        }
        return $this->success('', $responseData);
    }
}
