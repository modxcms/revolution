<?php

/**
 * Adds the backup_email column to user_attributes for passwordless login
 * fallback (a second mailbox that can receive the magic link).
 *
 * @var modX $modx
 * @var modInstallVersion $this
 * @package setup
 * @subpackage upgrades
 */

use MODX\Revolution\modUserProfile;

$class = modUserProfile::class;
$table = $modx->getTableName($class);
$description = $this->install->lexicon('alter_column', ['column' => 'backup_email', 'table' => $table]);
$this->processResults($class, $description, [$modx->getManager(), 'addField'], [$class, 'backup_email']);
