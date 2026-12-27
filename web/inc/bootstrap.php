<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

// polyfilly pre PHP 7.4
if (!function_exists('str_contains')) {
    function str_contains(string $h, string $n): bool { return $n === '' || strpos($h, $n) !== false; }
}
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $h, string $n): bool { return strncmp($h, $n, strlen($n)) === 0; }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with(string $h, string $n): bool { return $n === '' || substr($h, -strlen($n)) === $n; }
}
define('APP_VERSION', trim((string)@file_get_contents(APP_ROOT . '/VERSION')) ?: 'dev');

$cfgFile = APP_ROOT . '/config.local.php';
if (!is_file($cfgFile)) {
    if (basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'install.php') {
        header('Location: install.php');
        exit;
    }
    $CONFIG = require APP_ROOT . '/config.sample.php';
    $CONFIG['_missing'] = true;
} else {
    $CONFIG = array_replace_recursive(require APP_ROOT . '/config.sample.php', require $cfgFile);
}

date_default_timezone_set($CONFIG['timezone'] ?? 'Europe/Bratislava');
if (!empty($CONFIG['debug'])) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

function cfg(string $key, $default = null)
{
    global $CONFIG;
    $v = $CONFIG;
    foreach (explode('.', $key) as $k) {
        if (!is_array($v) || !array_key_exists($k, $v)) return $default;
        $v = $v[$k];
    }
    return $v;
}

/** Názov tabuľky s prefixom */
function t(string $name): string
{
    return '`' . cfg('prefix', 'firesport_v3_') . $name . '`';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $d = cfg('db');
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', $d['host'], $d['name'], $d['charset'] ?? 'utf8mb4');
        $pdo = new PDO($dsn, $d['user'], $d['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** Základná cesta aplikácie (napr. /firesport/) – kvôli izolácii cookies */
function base_path(): string
{
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $dir = rtrim($dir, '/') . '/';
    return $dir;
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443);
}

function base_url(): string
{
    $u = (string)cfg('base_url', '');
    if ($u !== '') return rtrim($u, '/');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return (is_https() ? 'https' : 'http') . '://' . $host . rtrim(base_path(), '/');
}

/**
 * Izolovaná session – na serveri beží veľa projektov, preto:
 *  - vlastný názov cookie,
 *  - cookie platí len pre cestu tejto aplikácie,
 *  - vlastný adresár pre session súbory (iný GC, žiadne miešanie s inými projektmi),
 *  - všetky dáta pod kľúčom $_SESSION['fs3'].
 */
function session_start_isolated(bool $force = false): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    // anonymných návštevníkov (výsledky, overlay) nezaťažujeme session súbormi
    if (!$force && !isset($_COOKIE[cfg('session_name', 'FS3SESS')])) return;
    $lifetime = (int)cfg('session_lifetime', 43200);
    $savePath = APP_ROOT . '/var/sessions';
    if (!is_dir($savePath)) @mkdir($savePath, 0700, true);
    if (is_dir($savePath) && is_writable($savePath)) {
        session_save_path($savePath);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
    }
    ini_set('session.gc_maxlifetime', (string)$lifetime);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name(cfg('session_name', 'FS3SESS'));
    session_set_cookie_params([
        'lifetime' => $lifetime,
        'path' => base_path(),
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    if (!isset($_SESSION['fs3']) || !is_array($_SESSION['fs3'])) {
        $_SESSION['fs3'] = [];
    }
}

function sess(string $key, $default = null)
{
    return $_SESSION['fs3'][$key] ?? $default;
}

function sess_set(string $key, $value): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) session_start_isolated(true);
    $_SESSION['fs3'][$key] = $value;
}

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) return $user;
    $id = sess('uid');
    if (!$id) $id = remember_restore();
    if (!$id) return $user = null;
    try {
        $user = q('SELECT id, username, name, role, active FROM ' . t('users') . ' WHERE id=?', [$id])->fetch() ?: null;
    } catch (Throwable $e) {
        $user = null;
    }
    if ($user && !$user['active']) $user = null;
    return $user;
}

/** Môže aktuálny používateľ upravovať udalosť? (autor alebo administrátor) */
function can_edit_event(int $eventId): bool
{
    $u = current_user();
    if (!$u) return false;
    $owner = q('SELECT created_by FROM ' . t('events') . ' WHERE id=?', [$eventId])->fetchColumn();
    if ($owner === false) return false; // neexistujúca udalosť – nikto (ani admin)
    if ($u['role'] === 'admin') return true;
    if ((int)$owner === (int)$u['id']) return true;
    // pridaný zapisovateľ (pomocník autora)
    try {
        return (bool)q('SELECT 1 FROM ' . t('event_editors') . ' WHERE event_id=? AND user_id=?', [$eventId, (int)$u['id']])->fetchColumn();
    } catch (Throwable $e) { return false; }
}

/** Je používateľ autorom udalosti (alebo admin)? – iba ten spravuje zapisovateľov a udalosť samotnú */
function is_event_owner(int $eventId): bool
{
    $u = current_user();
    if (!$u) return false;
    $owner = q('SELECT created_by FROM ' . t('events') . ' WHERE id=?', [$eventId])->fetchColumn();
    if ($owner === false) return false; // neexistujúca udalosť
    return $u['role'] === 'admin' || (int)$owner === (int)$u['id'];
}

/* ---------- Neverejné udalosti (tréningy) ----------
 * Druh udalosti s is_private=1 nie je verejný. Plný prístup: admin, autor udalosti, zapisovatelia.
 * Člen družstva (team_members alebo karta člena spárovaná s účtom) vidí udalosť, v ktorej jeho družstvo štartuje,
 * a udalosť, kde má sám zapísanú dochádzku. Vždy však iba pokusy svojich družstiev.
 */

/** ID družstiev, ktorých je aktuálny používateľ členom (priradený účet alebo aktívna karta člena) */
function viewer_team_ids(): array
{
    static $cache = [];
    $u = current_user();
    if (!$u) return [];
    $k = (int)$u['id'];
    if (!isset($cache[$k])) {
        try { $cache[$k] = array_map('intval', q('SELECT team_id FROM ' . t('team_members') . ' WHERE user_id=?', [$k])->fetchAll(PDO::FETCH_COLUMN)); }
        catch (Throwable $e) { $cache[$k] = []; }
        try { $cache[$k] = array_values(array_unique(array_merge($cache[$k], array_map('intval', q('SELECT pt.team_id FROM ' . t('person_teams') . ' pt JOIN ' . t('persons') . ' p ON p.id=pt.person_id WHERE p.user_id=? AND p.active=1', [$k])->fetchAll(PDO::FETCH_COLUMN))))); }
        catch (Throwable $e) { } // pred migráciou dochádzky
    }
    return $cache[$k];
}

/** ID karty člena prihláseného používateľa (0 = nemá). Kartu nezakladá. */
function viewer_person_id(): int
{
    static $cache = [];
    $u = current_user();
    if (!$u) return 0;
    $k = (int)$u['id'];
    if (!isset($cache[$k])) {
        try { $cache[$k] = (int)q('SELECT id FROM ' . t('persons') . ' WHERE user_id=?', [$k])->fetchColumn(); }
        catch (Throwable $e) { $cache[$k] = 0; }
    }
    return $cache[$k];
}

function event_is_private(int $eventId): bool
{
    try {
        return (bool)q('SELECT et.is_private FROM ' . t('events') . ' e JOIN ' . t('event_types') . ' et ON et.id=e.event_type_id WHERE e.id=?', [$eventId])->fetchColumn();
    } catch (Throwable $e) { return false; }
}

/** 'full' = všetko, 'team' = iba pokusy vlastných družstiev, 'none' = bez prístupu */
function event_access(int $eventId): string
{
    static $cache = [];
    $uid = (int)(current_user()['id'] ?? 0);
    $ck = $eventId . ':' . $uid;
    if (isset($cache[$ck])) return $cache[$ck];
    if (!event_is_private($eventId) || can_edit_event($eventId)) return $cache[$ck] = 'full';
    $teams = viewer_team_ids();
    if ($teams && q('SELECT 1 FROM ' . t('attempts') . ' WHERE event_id=? AND team_id IN (' . implode(',', $teams) . ') LIMIT 1', [$eventId])->fetchColumn()) return $cache[$ck] = 'team';
    if ($teams && q('SELECT 1 FROM ' . t('events') . ' WHERE id=? AND team_id IN (' . implode(',', $teams) . ')', [$eventId])->fetchColumn()) return $cache[$ck] = 'team';
    $me = viewer_person_id();
    if ($me && q('SELECT 1 FROM ' . t('attendance') . ' WHERE event_id=? AND person_id=?', [$eventId, $me])->fetchColumn()) return $cache[$ck] = 'team';
    return $cache[$ck] = 'none';
}

/** SQL podmienka „udalosť je verejná“ (nie je neverejného druhu) */
function event_public_sql(string $a = 'e'): string
{
    return 'NOT EXISTS (SELECT 1 FROM ' . t('event_types') . ' pt WHERE pt.id=' . $a . '.event_type_id AND pt.is_private=1)';
}

/** SQL podmienka „udalosť je pre aktuálneho používateľa viditeľná“ (alias tabuľky udalostí) */
function event_visible_sql(string $a = 'e'): array
{
    $pub = event_public_sql($a);
    $u = current_user();
    if ($u && $u['role'] === 'admin') return ['1', []];
    if (!$u) return [$pub, []];
    $uid = (int)$u['id'];
    $or = [$pub, $a . '.created_by=' . $uid, 'EXISTS (SELECT 1 FROM ' . t('event_editors') . ' ee WHERE ee.event_id=' . $a . '.id AND ee.user_id=' . $uid . ')'];
    $teams = viewer_team_ids();
    if ($teams) $or[] = $a . '.team_id IN (' . implode(',', $teams) . ')';
    if ($teams) $or[] = 'EXISTS (SELECT 1 FROM ' . t('attempts') . ' pa WHERE pa.event_id=' . $a . '.id AND pa.team_id IN (' . implode(',', $teams) . '))';
    if ($me = viewer_person_id()) $or[] = $a . '.id IN (SELECT va.event_id FROM ' . t('attendance') . ' va WHERE va.person_id=' . $me . ')';
    return ['(' . implode(' OR ', $or) . ')', []];
}

/** Zápis do histórie zmien. $before/$after = polia; uložia sa iba zmenené hodnoty. */
function audit(string $action, string $entity, ?int $entityId, ?int $eventId, ?array $before, ?array $after, string $summary = ''): void
{
    try {
        $changes = [];
        if ($before !== null && $after !== null) {
            foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $k) {
                $b = $before[$k] ?? null; $a = $after[$k] ?? null;
                if ((string)json_encode($b) !== (string)json_encode($a)) $changes[$k] = [$b, $a];
            }
            if (!$changes && $action === 'update') return; // nič sa nezmenilo
        } elseif ($after !== null) {
            foreach ($after as $k => $v) $changes[$k] = [null, $v];
        } elseif ($before !== null) {
            foreach ($before as $k => $v) $changes[$k] = [$v, null];
        }
        $u = current_user();
        q('INSERT INTO ' . t('audit_log') . ' (user_id, user_name, ip, action, entity, entity_id, event_id, summary, changes) VALUES (?,?,?,?,?,?,?,?,?)', [
            $u['id'] ?? null, $u ? ($u['name'] ?: $u['username']) : '', client_ip(), $action, $entity, $entityId, $eventId,
            mb_substr($summary, 0, 255), $changes ? json_encode($changes, JSON_UNESCAPED_UNICODE) : null]);
    } catch (Throwable $e) {
        error_log('[firesport_v3] audit: ' . $e->getMessage());
    }
}

function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/** Obmedzenie počtu pokusov (prihlásenie, registrácia) – vráti true ak je limit prekročený */
function rate_limited(string $kind, int $maxPerIp, int $minutes, string $username = '', int $maxPerUser = 0): bool
{
    try {
        q('DELETE FROM ' . t('login_attempts') . ' WHERE created_at < NOW() - INTERVAL 1 DAY');
        $n = (int)q('SELECT COUNT(*) FROM ' . t('login_attempts') . ' WHERE ip=? AND kind=? AND created_at > NOW() - INTERVAL ' . (int)$minutes . ' MINUTE', [client_ip(), $kind])->fetchColumn();
        if ($n >= $maxPerIp) return true;
        if ($username !== '' && $maxPerUser > 0) {
            $n = (int)q('SELECT COUNT(*) FROM ' . t('login_attempts') . ' WHERE username=? AND kind=? AND created_at > NOW() - INTERVAL ' . (int)$minutes . ' MINUTE', [$username, $kind])->fetchColumn();
            if ($n >= $maxPerUser) return true;
        }
    } catch (Throwable $e) {
    }
    return false;
}

function rate_hit(string $kind, string $username = ''): void
{
    try {
        q('INSERT INTO ' . t('login_attempts') . ' (ip, username, kind) VALUES (?,?,?)', [client_ip(), mb_substr($username, 0, 64), $kind]);
    } catch (Throwable $e) {
    }
}

/** POST musí prísť z tejto istej stránky (Origin, prípadne Referer) – ochrana proti CSRF aj pri verejných akciách */
function same_origin_request(): bool
{
    $src = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($src === '' || $src === 'null') $src = (string)($_SERVER['HTTP_REFERER'] ?? '');
    if ($src === '') return true; // staré prehliadače / nástroje bez hlavičiek – chráni CSRF token
    $host = strtolower((string)parse_url($src, PHP_URL_HOST));
    $port = parse_url($src, PHP_URL_PORT);
    $own = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $allowed = [$own, strtolower((string)parse_url(base_url(), PHP_URL_HOST))];
    return in_array($host . ($port ? ':' . $port : ''), $allowed, true) || in_array($host, $allowed, true);
}

function rate_clear(string $kind, string $username): void
{
    try {
        // mazať iba podľa mena – úspešné prihlásenie do vlastného účtu nesmie vynulovať limit pre IP
        q('DELETE FROM ' . t('login_attempts') . ' WHERE kind=? AND username=?', [$kind, $username]);
    } catch (Throwable $e) {
    }
}

/** Bezpečnostné HTTP hlavičky */
function send_security_headers(bool $allowFraming = false): void
{
    if (headers_sent()) return;
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('X-Permitted-Cross-Domain-Policies: none');
    $fa = $allowFraming ? '*' : "'self'";
    if (!$allowFraming) header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors $fa");
    if (is_https()) header('Strict-Transport-Security: max-age=15552000');
}

function is_admin(): bool
{
    $u = current_user();
    return $u && $u['role'] === 'admin';
}

function login_user(int $userId): void
{
    session_start_isolated(true);
    session_regenerate_id(true);
    $_SESSION['fs3'] = []; // pri prepnutí účtu nič nezostane z predchádzajúceho
    sess_set('uid', $userId);
    sess_set('csrf', bin2hex(random_bytes(16)));
    q('UPDATE ' . t('users') . ' SET last_login=NOW() WHERE id=?', [$userId]);
}

/* ---------- „Zapamätať si ma“ a rýchle prepínanie účtov ----------
 * Každý účet uložený v zariadení má vlastný náhodný token (256 bitov). Všetky sú v jednej cookie FS3SESSREM
 * („aktívny|selector:validator|…“) – iba pre cestu aplikácie, HttpOnly (JavaScript ju neprečíta), Secure na HTTPS, SameSite=Lax.
 * V DB je iba selector a SHA-256 validátora, takže ani únik DB nedá platnú cookie. Platnosť 30 dní od posledného použitia.
 * Prepnutie na účet bez hesla = server overí token toho účtu z cookie (POST + CSRF + rovnaký pôvod).
 * Zmena hesla odhlási ostatné zariadenia; zablokovanie, zmazanie alebo zmena hesla adminom zruší všetky tokeny účtu. */
const REMEMBER_DAYS = 30;
const REMEMBER_MAX = 8;
function remember_cookie_name(): string { return cfg('session_name', 'FS3SESS') . 'REM'; }
/** ['active' => selector|null, 'list' => [selector => validator]] */
function remember_jar(): array
{
    $c = $_COOKIE[remember_cookie_name()] ?? '';
    $jar = ['active' => null, 'list' => []];
    if (!is_string($c) || strlen($c) > 1200) return $jar;
    $parts = explode('|', $c);
    $act = array_shift($parts);
    foreach (array_slice($parts, 0, REMEMBER_MAX) as $p) {
        if (preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $p, $m)) $jar['list'][$m[1]] = $m[2];
    }
    if (is_string($act) && isset($jar['list'][$act])) $jar['active'] = $act;
    return $jar;
}
function remember_save_jar(array $jar): void
{
    $list = array_slice($jar['list'], 0, REMEMBER_MAX, true);
    $name = remember_cookie_name();
    if (!$list) {
        if (isset($_COOKIE[$name])) setcookie($name, '', ['expires' => time() - 3600, 'path' => base_path(), 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
        unset($_COOKIE[$name]);
        return;
    }
    $v = ($jar['active'] && isset($list[$jar['active']]) ? $jar['active'] : '-');
    foreach ($list as $sel => $val) $v .= '|' . $sel . ':' . $val;
    setcookie($name, $v, ['expires' => time() + REMEMBER_DAYS * 86400, 'path' => base_path(), 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    $_COOKIE[$name] = $v;
}
/** Platné tokeny zariadenia: [selector => ['id', 'user_id']]; neplatné vyhodí z cookie aj z DB */
function remember_valid(array &$jar): array
{
    if (!$jar['list']) return [];
    try {
        $rows = q('SELECT rt.id, rt.user_id, rt.selector, rt.validator_hash, rt.expires_at, u.active FROM ' . t('remember_tokens') . ' rt JOIN ' . t('users') . ' u ON u.id=rt.user_id WHERE rt.selector IN (' . implode(',', array_fill(0, count($jar['list']), '?')) . ')', array_keys($jar['list']))->fetchAll();
    } catch (Throwable $e) { return []; } // tabuľka ešte neexistuje (pred migráciou)
    $ok = [];
    foreach ($rows as $r) {
        if (hash_equals($r['validator_hash'], hash('sha256', $jar['list'][$r['selector']])) && strtotime($r['expires_at']) >= time() && $r['active']) $ok[$r['selector']] = ['id' => (int)$r['id'], 'user_id' => (int)$r['user_id']];
        elseif (!hash_equals($r['validator_hash'], hash('sha256', $jar['list'][$r['selector']]))) { /* cudzí validátor – riadok nemažeme, len ho nepoužijeme */ }
        else q('DELETE FROM ' . t('remember_tokens') . ' WHERE id=?', [$r['id']]);
    }
    $changed = false;
    foreach (array_keys($jar['list']) as $sel) if (!isset($ok[$sel])) { unset($jar['list'][$sel]); $changed = true; }
    if ($jar['active'] && !isset($jar['list'][$jar['active']])) $jar['active'] = null;
    if ($changed) remember_save_jar($jar);
    return $ok;
}
/** Selector aktívneho tokenu zariadenia (pre profil a zmenu hesla) */
function remember_parse(): ?array
{
    $j = remember_jar();
    return $j['active'] ? [$j['active'], $j['list'][$j['active']]] : null;
}
function remember_device_selectors(): array { return array_keys(remember_jar()['list']); }
/** Vydá nový token pre účet a nastaví ho ako aktívny (starý token toho účtu v zariadení zruší) */
function remember_issue(int $userId): void
{
    $jar = remember_jar();
    remember_drop_user($jar, $userId);
    $sel = bin2hex(random_bytes(12)); $val = bin2hex(random_bytes(32));
    q('INSERT INTO ' . t('remember_tokens') . ' (user_id, selector, validator_hash, user_agent, expires_at) VALUES (?,?,?,?,?)',
        [$userId, $sel, hash('sha256', $val), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 190), date('Y-m-d H:i:s', time() + REMEMBER_DAYS * 86400)]);
    $jar['list'] = [$sel => $val] + $jar['list'];
    // najviac REMEMBER_MAX účtov – najstarší vypadne aj z DB
    foreach (array_slice(array_keys($jar['list']), REMEMBER_MAX) as $old) { q('DELETE FROM ' . t('remember_tokens') . ' WHERE selector=?', [$old]); unset($jar['list'][$old]); }
    $jar['active'] = $sel;
    remember_save_jar($jar);
    if (mt_rand(1, 20) === 1) q('DELETE FROM ' . t('remember_tokens') . ' WHERE expires_at < NOW()');
}
function remember_drop_user(array &$jar, int $userId): void
{
    if (!$jar['list']) return;
    try {
        $sels = q('SELECT selector FROM ' . t('remember_tokens') . ' WHERE user_id=? AND selector IN (' . implode(',', array_fill(0, count($jar['list']), '?')) . ')', array_merge([$userId], array_keys($jar['list'])))->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) { return; }
    foreach ($sels as $sel) { q('DELETE FROM ' . t('remember_tokens') . ' WHERE selector=?', [$sel]); unset($jar['list'][$sel]); }
    if ($jar['active'] && !isset($jar['list'][$jar['active']])) $jar['active'] = null;
}
/** Zabudne účet na tomto zariadení (odhlásenie, prihlásenie bez zapamätania, „Odstrániť účet zo zariadenia“) */
function remember_forget(?int $userId = null): void
{
    $jar = remember_jar();
    if ($userId === null) { $u = current_user(); $userId = $u ? (int)$u['id'] : 0; }
    if ($userId) remember_drop_user($jar, $userId);
    if (!$userId) $jar['active'] = null;
    remember_save_jar($jar);
}
/** Prihlásený účet sa už nemá obnovovať (napr. prihlásenie bez zapamätania), ostatné účty v zariadení ostanú */
function remember_deactivate(): void
{
    $jar = remember_jar();
    $jar['active'] = null;
    remember_save_jar($jar);
}
/** Ak session vypršala a aktívny účet zariadenia má platný token, prihlási ho späť. */
function remember_restore(): ?int
{
    static $done = false;
    if ($done) return null;
    $done = true;
    $jar = remember_jar();
    if (!$jar['active']) return null;
    $ok = remember_valid($jar);
    if (!$jar['active'] || !isset($ok[$jar['active']])) return null;
    $t = $ok[$jar['active']];
    q('UPDATE ' . t('remember_tokens') . ' SET last_used=NOW(), expires_at=? WHERE id=?', [date('Y-m-d H:i:s', time() + REMEMBER_DAYS * 86400), $t['id']]);
    remember_save_jar($jar); // posuvná platnosť cookie
    login_user($t['user_id']);
    return $t['user_id'];
}
/** Prepnutie na účet uložený v zariadení bez hesla – iba ak má zariadenie jeho platný token */
function remember_switch(int $userId): bool
{
    $jar = remember_jar();
    foreach (remember_valid($jar) as $sel => $t) {
        if ($t['user_id'] !== $userId) continue;
        q('UPDATE ' . t('remember_tokens') . ' SET last_used=NOW(), expires_at=? WHERE id=?', [date('Y-m-d H:i:s', time() + REMEMBER_DAYS * 86400), $t['id']]);
        $jar['active'] = $sel;
        remember_save_jar($jar);
        login_user($userId);
        return true;
    }
    return false;
}
/** Id účtov, na ktoré sa dá v tomto zariadení prepnúť bez hesla */
function remember_user_ids(): array
{
    $jar = remember_jar();
    return array_values(array_unique(array_map(fn($t) => $t['user_id'], remember_valid($jar))));
}

function logout_user(): void
{
    // odhlásenie = tento účet sa zo zariadenia zabudne (ostatné uložené účty ostanú)
    remember_forget();
    if (session_status() !== PHP_SESSION_ACTIVE) return;
    $_SESSION['fs3'] = [];
    session_regenerate_id(true);
}

function csrf_token(): string
{
    $t = sess('csrf');
    if (!$t) {
        $t = bin2hex(random_bytes(16));
        sess_set('csrf', $t);
    }
    return $t;
}

/** Stránka neverejnej udalosti bez prístupu: neprihláseného pošle na prihlásenie, inak 403 */
function deny_private_page(): void
{
    require_login_page();
    http_response_code(403);
    page_header('Neverejná udalosť', 'events');
    echo '<div class="empty-state py-5"><i class="bi bi-lock"></i><h4>Neverejná udalosť</h4><p class="text-muted">Vidia ju iba členovia družstiev, ktoré na nej štartovali, a členovia so zapísanou dochádzkou. O spárovanie účtu s členom požiadaj administrátora.</p><a class="btn btn-fs" href="index.php">Späť na udalosti</a></div>';
    page_footer();
    exit;
}

function require_login_page(): array
{
    $u = current_user();
    if (!$u) {
        header('Location: login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? ''));
        exit;
    }
    return $u;
}

function require_admin_page(): array
{
    $u = require_login_page();
    if ($u['role'] !== 'admin') {
        http_response_code(403);
        exit('Prístup len pre administrátora.');
    }
    return $u;
}

function json_out($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function json_err(string $msg, int $code = 400): void
{
    json_out(['ok' => false, 'error' => $msg], $code);
}

function setting(string $key, $default = null)
{
    try {
        $v = q('SELECT `value` FROM ' . t('settings') . ' WHERE `key`=?', [$key])->fetchColumn();
        return $v === false ? $default : $v;
    } catch (Throwable $e) {
        return $default;
    }
}

function setting_set(string $key, $value): void
{
    q('INSERT INTO ' . t('settings') . ' (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)', [$key, (string)$value]);
}

/** Formát času 12.345 -> "12,34" */
function fmt_time($v): string
{
    if ($v === null || $v === '') return '';
    return number_format((float)$v, 2, ',', '');
}

require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/attendance.php';

/** Hodnota pre LIKE '%…%' s ošetrenými zástupnými znakmi */
function dt_like_esc(string $v): string
{
    return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $v) . '%';
}
