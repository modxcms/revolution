<?php

/**
 * Ensure modUser.password and modUser.cachepwd support 255 chars (PHP recommendation for future hash algorithms).
 *
 * The schema has declared 255 since 2.7 and 2.7-native-password-hash.php already alters these
 * fields on 2.x upgrades, so this is an idempotent safety net for databases that are still
 * narrower than the schema.
 *
 * @var modInstallVersion $this
 * @var modX $modx
 * @package setup
 * @see https://github.com/modxcms/revolution/issues/16886
 */

use MODX\Revolution\modUser;

$class = modUser::class;
$table = $modx->getTableName($class);

$password = $this->install->lexicon('alter_column', ['column' => 'password', 'table' => $table]);
$this->processResults($class, $password, [$modx->manager, 'alterField'], [$class, 'password']);

$cachepwd = $this->install->lexicon('alter_column', ['column' => 'cachepwd', 'table' => $table]);
$this->processResults($class, $cachepwd, [$modx->manager, 'alterField'], [$class, 'cachepwd']);
