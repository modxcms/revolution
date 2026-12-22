<?php
/*
 * This file is part of MODX Revolution.
 *
 * Copyright (c) MODX, LLC. All Rights Reserved.
 *
 * For complete copyright and license information, see the COPYRIGHT and LICENSE
 * files found in the top-level directory of this distribution.
 */

/**
 * @var \MODX\Revolution\modX $modx
 * @package modx
 */
session_cache_limiter('public');
define('MODX_CONNECTOR_INCLUDED', 1);
require_once dirname(__DIR__).'/index.php';
$token = $modx->user->getUserToken($modx->context->get('key'));
if (empty($token) || !$modx->user->isAuthenticated($modx->context->get('key'))) {
    header('Content-Type: application/json; charset=UTF-8');
    header($_SERVER['SERVER_PROTOCOL'] . ' 401 Not Authorized');
    echo json_encode([
        'success' => false,
        'code' => 401,
    ]);
    @session_write_close();
    die();
}
$_SERVER['HTTP_MODAUTH'] = $token;
$modx->request->handleRequest(['location' => 'system','action' => 'System\PhpThumb']);
