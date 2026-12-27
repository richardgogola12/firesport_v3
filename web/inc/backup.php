<?php
/** Záloha databázy – iba tabuľky tejto aplikácie (prefix), čisté PHP bez mysqldump. */

function db_backup_dir(): string
{
    $d = APP_ROOT . '/var/backup';
    if (!is_dir($d)) mkdir($d, 0700, true);
    if (!is_file($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "Require all denied\nDeny from all\n");
    return $d;
}

/** $permanent = záloha pred úplným reštartom: overí sa a nepočíta sa do posledných $keep záloh, takže ju ďalšie zálohy nevytlačia */
function db_backup_create(int $keep = 20, bool $permanent = false): string
{
    @set_time_limit(300);
    $pdo = db();
    $prefix = (string)cfg('prefix', 'firesport_v3_');
    $tables = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote(str_replace(['\\', '_', '%'], ['\\\\', '\\_', '\\%'], $prefix) . '%'))->fetchAll(PDO::FETCH_COLUMN);
    $file = db_backup_dir() . '/db-' . date('Ymd-His') . ($permanent ? '-restart' : '') . '.sql.gz';
    $gz = gzopen($file, 'wb6');
    if (!$gz) throw new RuntimeException('Zálohu sa nepodarilo vytvoriť (priečinok var/backup nie je zapisovateľný).');
    $write = function (string $s) use ($gz, $file): void {
        if (gzwrite($gz, $s) !== strlen($s)) { @unlink($file); throw new RuntimeException('Zálohu sa nepodarilo zapísať celú (asi je plný disk).'); }
    };
    $write("-- Firesport v3 – záloha databázy\n-- " . date('c') . " · verzia " . APP_VERSION . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
    foreach ($tables as $tbl) {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $tbl)) continue;
        $create = $pdo->query("SHOW CREATE TABLE `$tbl`")->fetch(PDO::FETCH_NUM)[1];
        $write("DROP TABLE IF EXISTS `$tbl`;\n$create;\n\n");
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
            if (count($batch) >= 200 || $size > 1000000) { $write("INSERT INTO `$tbl` $cols VALUES\n" . implode(",\n", $batch) . ";\n"); $batch = []; $size = 0; }
        }
        if ($batch) $write("INSERT INTO `$tbl` $cols VALUES\n" . implode(",\n", $batch) . ";\n");
        $st->closeCursor();
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        $write("\n");
    }
    $write("SET FOREIGN_KEY_CHECKS=1;\n");
    if (!gzclose($gz) || ($permanent && !db_backup_complete($file, count($tables)))) { @unlink($file); throw new RuntimeException('Záloha nie je úplná (asi je plný disk).'); }
    @chmod($file, 0600);
    $all = array_filter(glob(db_backup_dir() . '/db-*.sql.gz') ?: [], fn($f) => !str_ends_with($f, '-restart.sql.gz'));
    sort($all);
    while (count($all) > $keep) @unlink(array_shift($all));
    return $file;
}

/** Prečíta zálohu späť: musí obsahovať všetky tabuľky a posledný riadok */
function db_backup_complete(string $file, int $tables): bool
{
    $gz = @gzopen($file, 'rb');
    if (!$gz) return false;
    $n = 0; $last = ''; $start = true;
    while (($line = gzgets($gz, 65536)) !== false) {
        if ($start && strncmp($line, 'CREATE TABLE ', 13) === 0) $n++;
        if ($start) $last = $line;
        $start = substr($line, -1) === "\n"; // dlhý riadok sa číta po častiach
    }
    gzclose($gz);
    return $n === $tables && $last === "SET FOREIGN_KEY_CHECKS=1;\n";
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
