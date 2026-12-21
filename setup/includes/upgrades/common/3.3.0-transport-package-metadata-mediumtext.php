<?php

/**
 * Widen modTransportPackage.metadata to MEDIUMTEXT so provider metadata
 * (readme, changelog, license) larger than 64 KB can be stored. See #17174.
 *
 * @var modX $modx
 * @var modInstallVersion $this
 *
 * @package setup
 */

$class = \MODX\Revolution\Transport\modTransportPackage::class;
$table = $modx->getTableName($class);
$description = $this->install->lexicon('alter_column', ['column' => 'metadata', 'table' => $table]);

if (!$this->processResults($class, $description, [$modx->getManager(), 'alterField'], [$class, 'metadata'])) {
    $this->runner->addResult(
        modInstallRunner::RESULT_FAILURE,
        $this->install->lexicon('transport_package_metadata_update_failure')
    );
}
