<?php

/**
 * Idempotent repair of columns added by the 3.0.0 migrations that a broken or
 * partially executed upgrade may have skipped (see #15504).
 *
 * Runs at the end of every upgrade instead of once from a versioned upgrade
 * script: it is idempotent, and a repair that failed once must be retried on
 * the next upgrade instead of being skipped forever because settings_version
 * already advanced.
 *
 * @var modInstallVersion $this
 * @var modX $modx
 * @package setup
 * @see https://github.com/modxcms/revolution/issues/15504
 */

use MODX\Revolution\modContentType;
use MODX\Revolution\modDashboard;
use MODX\Revolution\modDashboardWidget;
use MODX\Revolution\modDashboardWidgetPlacement;
use MODX\Revolution\modTemplate;

$fields = [
    [modContentType::class, 'icon'],
    [modDashboard::class, 'customizable'],
    [modDashboardWidget::class, 'permission'],
    [modDashboardWidget::class, 'properties'],
    [modDashboardWidgetPlacement::class, 'user'],
    [modDashboardWidgetPlacement::class, 'size'],
    [modTemplate::class, 'preview_file'],
];

foreach ($fields as [$class, $column]) {
    /* Skip fields the model no longer defines, so a later release that removes a
     * column intentionally is not undone by this repair. */
    if (!array_key_exists($column, $modx->getFieldMeta($class))) {
        continue;
    }
    $table = $modx->getTableName($class);
    $exists = modInstallVersion::columnExists($modx, $class, $column);
    if ($exists === true) {
        continue;
    }
    if ($exists === null) {
        $this->runner->addResult(modInstallRunner::RESULT_FAILURE, '<p class="notok">'
            . $this->install->lexicon('column_check_failed', ['column' => $column, 'table' => $table]) . '</p>');
        continue;
    }
    $description = $this->install->lexicon('add_column', ['column' => $column, 'table' => $table]);
    $this->processResults($class, $description, [$modx->manager, 'addField'], [$class, $column]);
    if (modInstallVersion::columnExists($modx, $class, $column) !== true) {
        $message = $this->install->lexicon('add_column_failed', ['column' => $column, 'table' => $table]);
        if ($message === '') {
            /* Not every setup language defines the new key; do not print an empty error. */
            $message = $this->install->lexicon('err_update_table', ['class' => $class])
                . ' (' . $table . '.' . $column . ')';
        }
        $this->runner->addResult(modInstallRunner::RESULT_FAILURE, '<p class="notok">' . $message . '</p>');
    }
}

/* The 3.0.0 dashboard migration also rebuilt the placement PRIMARY key around
 * the new `user` column; a skipped migration leaves the old key behind. */
$class = modDashboardWidgetPlacement::class;
$table = $modx->getTableName($class);
$primaryColumns = null;
if (modInstallVersion::columnExists($modx, $class, 'user') === true) {
    $stmt = $modx->query('SHOW KEYS FROM ' . $modx->escape($table) . " WHERE Key_name = 'PRIMARY'");
    if ($stmt !== false) {
        $primaryColumns = [];
        while ($row = $stmt->fetch()) {
            $primaryColumns[(int)$row['Seq_in_index']] = $row['Column_name'];
        }
        ksort($primaryColumns);
        $primaryColumns = array_values($primaryColumns);
    }
}
if ($primaryColumns !== null && $primaryColumns !== ['user', 'dashboard', 'widget']) {
    /* Only rebuild when the new key cannot fail: dropping a working key before a
     * failed ALTER would leave the table without any primary key. */
    $duplicates = null;
    $stmt = $modx->query(
        'SELECT COUNT(*) FROM (SELECT 1 FROM ' . $modx->escape($table)
        . ' GROUP BY `user`, `dashboard`, `widget` HAVING COUNT(*) > 1) AS duplicates'
    );
    if ($stmt !== false) {
        $duplicates = (int)$stmt->fetchColumn();
    }
    if ($duplicates !== 0) {
        $detail = $duplicates === null ? 'could not check duplicate rows' : $duplicates . ' duplicate row(s)';
        $this->runner->addResult(modInstallRunner::RESULT_FAILURE, '<p class="notok">'
            . $this->install->lexicon('err_update_table', ['class' => $class])
            . '<br /><small>' . $table . '.PRIMARY: ' . $detail . '</small></p>');
    } else {
        $removed = true;
        if (!empty($primaryColumns)) {
            $description = $this->install->lexicon('drop_index', ['index' => 'PRIMARY', 'table' => $table]);
            $removed = $this->processResults(
                $class,
                $description,
                [$modx->manager, 'removeIndex'],
                [$class, 'PRIMARY']
            );
        }
        $description = $this->install->lexicon('add_index', ['index' => 'PRIMARY', 'table' => $table]);
        $added = $this->processResults(
            $class,
            $description,
            [$modx->manager, 'addIndex'],
            [$class, 'PRIMARY']
        );
        if (!$removed || !$added) {
            $this->runner->addResult(modInstallRunner::RESULT_FAILURE, '<p class="notok">'
                . $this->install->lexicon('err_update_table', ['class' => $class]) . '</p>');
        }
    }
}

/* The 3.0.0 migration also maps MIME types to icon classes. Redo it whenever a
 * content type still has no icon: a partial 3.0.0 run may have added the column
 * and stopped before the mapping. */
if (modInstallVersion::columnExists($modx, modContentType::class, 'icon') === true) {
    $iconMap = [
        'text/html' => '',
        'text/xml' => 'icon-xml',
        'text/plain' => 'icon-txt',
        'text/css' => 'icon-css',
        'text/javascript' => 'icon-js',
        'application/rss+xml' => 'icon-rss',
        'application/json' => 'icon-json',
        'application/pdf' => 'icon-pdf',
    ];
    /** @var modContentType $contentType */
    foreach ($modx->getIterator(modContentType::class) as $contentType) {
        $icon = $iconMap[$contentType->get('mime_type')] ?? '';
        if ($icon === '' || !empty($contentType->get('icon'))) {
            continue;
        }
        $contentType->set('icon', $icon);
        if (!$contentType->save()) {
            $modx->log(
                \xPDO\xPDO::LOG_LEVEL_ERROR,
                'Could not restore the icon of content type ' . $contentType->get('id')
                . ' (' . $contentType->get('mime_type') . ')'
            );
        }
    }
}
