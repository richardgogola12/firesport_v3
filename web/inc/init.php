<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/results.php';
require __DIR__ . '/entities.php';
require __DIR__ . '/layout.php';
session_start_isolated();
// automatické DB migrácie po aktualizácii (lacná kontrola jednej hodnoty)
if (empty($CONFIG['_missing']) && schema_version() < schema_latest()) {
    try { schema_migrate(); } catch (Throwable $e) { error_log('[firesport_v3] migrate: ' . $e->getMessage()); }
}
