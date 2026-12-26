<?php
/** Záloha databázy – iba tabuľky tejto aplikácie (prefix), čisté PHP bez mysqldump. */

function db_backup_dir(): string
{
    $d = APP_ROOT . '/var/backup';
    if (!is_dir($d)) mkdir($d, 0700, true);
    if (!is_file($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "Require all denied\nDeny from all\n");
    return $d;
}

function db_backup_create(int $keep = 20): string
{
    @set_time_limit(300);
    $pdo = db();
    $prefix = (string)cfg('prefix', 'firesport_v3_');
    $tables = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote(str_replace(['\\', '_', '%'], ['\\\\', '\\_', '\\%'], $prefix) . '%'))->fetchAll(PDO::FETCH_COLUMN);
    $file = db_backup_dir() . '/db-' . date('Ymd-His') . '.sql.gz';
    $gz = gzopen($file, 'wb6');
    if (!$gz) throw new RuntimeException('Zálohu sa nepodarilo vytvoriť (priečinok var/backup nie je zapisovateľný).');
    gzwrite($gz, "-- Firesport v3 – záloha databázy\n-- " . date('c') . " · verzia " . APP_VERSION . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
    foreach ($tables as $tbl) {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $tbl)) continue;
        $create = $pdo->query("SHOW CREATE TABLE `$tbl`")->fetch(PDO::FETCH_NUM)[1];
        gzwrite($gz, "DROP TABLE IF EXISTS `$tbl`;\n$create;\n\n");
        // nebufferovaný dotaz – riadky sa čítajú postupne, aj veľká tabuľka nezaberie veľa pamäte
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        $st = $pdo->query("SELECT * FROM `$tbl`", PDO::FETCH_ASSOC);
        $batch = []; $size = 0;
        $cols = null;
        while ($row = $st->fetch()) {
            if ($cols === null) $cols = '(`' . implode('`,`', array_keys($row)) . '`)';
            $batch[] = $ins = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $row)) . ')';
            $size += strlen($ins);
            // najviac 200 riadkov alebo ~1 MB na príkaz (fotky členov), aby import neprekročil max_allowed_packet
            if (count($batch) >= 200 || $size > 1000000) { gzwrite($gz, "INSERT INTO `$tbl` $cols VALUES\n" . implode(",\n", $batch) . ";\n"); $batch = []; $size = 0; }
        }
        if ($batch) gzwrite($gz, "INSERT INTO `$tbl` $cols VALUES\n" . implode(",\n", $batch) . ";\n");
        $st->closeCursor();
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        gzwrite($gz, "\n");
    }
    gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
    gzclose($gz);
    @chmod($file, 0600);
    $all = glob(db_backup_dir() . '/db-*.sql.gz');
    sort($all);
    while (count($all) > $keep) @unlink(array_shift($all));
    return $file;
}

function db_backup_list(): array
{
    $out = [];
    foreach (glob(db_backup_dir() . '/db-*.sql.gz') ?: [] as $f) {
        $out[] = ['name' => basename($f), 'size' => filesize($f), 'date' => date('Y-m-d H:i:s', filemtime($f))];
    }
    usort($out, fn($a, $b) => strcmp($b['name'], $a['name']));
    return $out;
}
