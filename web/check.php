<?php
// Diagnostika servera – po vyriešení problému môžeš súbor zmazať.
header('Content-Type: text/plain; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
// Po inštalácii je diagnostika dostupná iba s kľúčom z config.local.php (update.cron_key): check.php?key=...
if (is_file(__DIR__ . '/config.local.php')) {
    $lc = @include __DIR__ . '/config.local.php';
    $ck = is_array($lc) ? (string)($lc['update']['cron_key'] ?? '') : '';
    if ($ck === '' || !hash_equals($ck, (string)($_GET['key'] ?? ''))) { http_response_code(403); exit("Diagnostika je dostupná iba s kľúčom: check.php?key=<update.cron_key z config.local.php>\n"); }
}
ini_set('display_errors', '1');
error_reporting(E_ALL);
echo "PHP verzia: " . PHP_VERSION . "\n";
echo "Potrebné: 7.4 alebo novšie\n\n";
foreach (array('pdo_mysql', 'json', 'mbstring', 'openssl', 'curl', 'zip', 'session') as $e) {
    echo str_pad($e, 12) . (extension_loaded($e) ? 'OK' : 'CHÝBA') . "\n";
}
echo "\nvar/ zapisovateľné: " . (is_writable(__DIR__ . '/var') ? 'áno' : 'NIE') . "\n";
echo "config.local.php: " . (is_file(__DIR__ . '/config.local.php') ? 'existuje' : 'chýba') . "\n";
if (version_compare(PHP_VERSION, '7.4.0', '<')) { echo "\n!!! Príliš stará verzia PHP – v správe hostingu prepni na PHP 8.x\n"; exit; }
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], array(E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR))) {
        echo "\nFATAL: {$e['message']} v {$e['file']}:{$e['line']}\n";
    }
});
echo "\nNačítavam aplikáciu…\n";
$_SERVER['SCRIPT_NAME'] = dirname($_SERVER['SCRIPT_NAME']) . '/install.php';
require __DIR__ . '/inc/bootstrap.php';
ini_set('display_errors', '1');
echo "bootstrap OK\n";
try {
    db();
    echo "Databáza: pripojenie OK, schéma v" . schema_version() . "\n";
} catch (Throwable $e) {
    echo "Databáza: CHYBA – " . $e->getMessage() . "\n";
}
