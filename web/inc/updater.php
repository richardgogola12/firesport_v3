<?php
/**
 * Autoupdate webu z GitHubu.
 * Stiahne ZIP vetvy, rozbalí obsah priečinka web/ do koreňa aplikácie
 * (okrem config.local.php a var/), a spustí DB migrácie.
 */

function updater_http(string $url, ?string $saveTo = null): string
{
    $ch = curl_init($url);
    $headers = ['User-Agent: firesport-v3-updater', 'Accept: application/vnd.github+json'];
    $token = (string)cfg('update.token', '');
    if ($token !== '') $headers[] = 'Authorization: Bearer ' . $token;
    $opts = [
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 120,
        CURLOPT_CONNECTTIMEOUT => 15,
    ];
    $fh = null;
    if ($saveTo) {
        $fh = fopen($saveTo, 'wb');
        $opts[CURLOPT_FILE] = $fh;
    } else {
        $opts[CURLOPT_RETURNTRANSFER] = true;
    }
    curl_setopt_array($ch, $opts);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($fh) fclose($fh);
    if ($res === false || $code >= 400) throw new RuntimeException("Sťahovanie zlyhalo ($code) $err: $url");
    return $saveTo ? '' : (string)$res;
}

function updater_check(): array
{
    $repo = cfg('update.repo');
    $branch = cfg('update.branch', 'main');
    $commit = json_decode(updater_http("https://api.github.com/repos/$repo/commits/$branch"), true);
    $remoteVersion = '';
    try {
        $remoteVersion = trim(updater_http("https://raw.githubusercontent.com/$repo/{$commit['sha']}/web/VERSION"));
    } catch (Throwable $e) {
    }
    $installed = (string)setting('installed_sha', '');
    return [
        'local_version' => APP_VERSION,
        'local_sha' => $installed,
        'remote_version' => $remoteVersion,
        'remote_sha' => $commit['sha'] ?? '',
        'remote_date' => $commit['commit']['committer']['date'] ?? '',
        'remote_message' => $commit['commit']['message'] ?? '',
        'update_available' => ($commit['sha'] ?? '') !== '' && ($commit['sha'] ?? '') !== $installed,
    ];
}

function updater_rrmdir(string $dir): void
{
    if (!is_dir($dir)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    @rmdir($dir);
}

function updater_run(): array
{
    if (!class_exists('ZipArchive')) throw new RuntimeException('Na serveri chýba PHP rozšírenie zip.');
    $info = updater_check();
    $repo = cfg('update.repo');
    $sha = $info['remote_sha'];
    $cache = APP_ROOT . '/var/cache';
    if (!is_dir($cache)) mkdir($cache, 0700, true);
    $zipFile = $cache . '/update.zip';
    updater_http("https://codeload.github.com/$repo/zip/$sha", $zipFile);

    $zip = new ZipArchive();
    if ($zip->open($zipFile) !== true) throw new RuntimeException('Neplatný ZIP.');

    // záloha aktuálnych súborov aplikácie
    $backupDir = APP_ROOT . '/var/backup';
    if (!is_dir($backupDir)) mkdir($backupDir, 0700, true);
    $bk = new ZipArchive();
    $bk->open($backupDir . '/backup-' . date('Ymd-His') . '.zip', ZipArchive::CREATE);
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(APP_ROOT, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $rel = substr($f->getPathname(), strlen(APP_ROOT) + 1);
        $rel = str_replace('\\', '/', $rel);
        if (str_starts_with($rel, 'var/')) continue;
        $bk->addFile($f->getPathname(), $rel);
    }
    $bk->close();
    // drž iba posledných 5 záloh
    $bks = glob($backupDir . '/backup-*.zip');
    sort($bks);
    while (count($bks) > 5) @unlink(array_shift($bks));

    $written = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        // "firesport_v3-<sha>/web/xyz"
        $pos = strpos($name, '/web/');
        if ($pos === false) continue;
        $rel = substr($name, $pos + 5);
        if ($rel === '' || str_ends_with($rel, '/')) continue;
        if (str_contains($rel, '..')) continue;
        if ($rel === 'config.local.php' || str_starts_with($rel, 'var/')) continue;
        $target = APP_ROOT . '/' . $rel;
        $dir = dirname($target);
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $data = $zip->getFromIndex($i);
        if ($data === false) continue;
        $tmp = $target . '.tmp-upd';
        file_put_contents($tmp, $data);
        rename($tmp, $target);
        $written++;
    }
    $zip->close();
    @unlink($zipFile);
    if (function_exists('opcache_reset')) @opcache_reset();

    setting_set('installed_sha', $sha);
    setting_set('updated_at', date('Y-m-d H:i:s'));
    // migrácie spusti v novom procese (nový kód schema.php) – cez HTTP volanie samého seba nie je potrebné,
    // stačí znova načítať súbor schémy
    $migrated = [];
    try {
        $migrated = updater_migrate_fresh();
    } catch (Throwable $e) {
        $migrated = ['chyba: ' . $e->getMessage()];
    }
    return ['files' => $written, 'sha' => $sha, 'version' => trim((string)@file_get_contents(APP_ROOT . '/VERSION')), 'migrated' => $migrated];
}

/** Načíta nové migrácie zo stiahnutého súboru a spustí ich */
function updater_migrate_fresh(): array
{
    $code = file_get_contents(APP_ROOT . '/inc/schema.php');
    // premenuj funkcie, aby sa nebili s už načítanými
    $suffix = '_u' . substr(md5((string)microtime(true)), 0, 6);
    // všetky funkcie deklarované v súbore (schema_*, auto_migrate, …) aj ich volania dostanú príponu,
    // inak by PHP skončilo chybou „Cannot redeclare“ (fatálna chyba = HTTP 500)
    preg_match_all('/function\s+(\w+)\s*\(/', $code, $m);
    foreach (array_unique($m[1]) as $fname) {
        $code = preg_replace('/\b' . preg_quote($fname, '/') . '\s*\(/', $fname . $suffix . '(', $code);
    }
    $tmp = APP_ROOT . '/var/cache/schema' . $suffix . '.php';
    file_put_contents($tmp, $code);
    require $tmp;
    @unlink($tmp);
    $fn = 'schema_migrate' . $suffix;
    return $fn();
}
