<?php

/**
 * Common upgrade script to remove legacy GetToolbar.php file.
 *
 * @var modX $modx
 *
 * @package setup
 */

$corePath = $modx->getOption('core_path', null, MODX_CORE_PATH);
$file = 'src/Revolution/Processors/Resource/GetToolbar.php';
$fileDisplay = 'core/' . $file;
$fileToRemove = $corePath . $file;

if (file_exists($fileToRemove) === true) {
    if (unlink($fileToRemove) === true) {
        $this->runner->addResult(
            modInstallRunner::RESULT_SUCCESS,
            '<p class="ok">' . $this->install->lexicon('get_toolbar_class_file_removed', ['file' => $fileDisplay]) . '</p>'
        );
    } else {
        $this->runner->addResult(
            modInstallRunner::RESULT_FAILURE,
            '<p class="notok">' . $this->install->lexicon('get_toolbar_class_file_not_removed', ['file' => $fileDisplay]) . '</p>'
        );
    }
} else {
        $this->runner->addResult(
            modInstallRunner::RESULT_SUCCESS,
            '<p class="ok">' . $this->install->lexicon('get_toolbar_class_file_missing', ['file' => $fileDisplay]) . '</p>'
        );
}
