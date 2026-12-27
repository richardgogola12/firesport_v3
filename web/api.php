<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/results.php';
require __DIR__ . '/inc/entities.php';
require __DIR__ . '/inc/webauthn.php';

session_start_isolated();
send_security_headers();
auto_migrate();

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$raw = file_get_contents('php://input');
$IN = $_POST;
if ($raw && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    $IN = json_decode($raw, true) ?: [];
}
$IN = array_merge($_GET, $IN);

// verejné akcie (bez prihlásenia a bez CSRF)
$public = ['login', 'register', 'logout', 'account_quick', 'account_switch', 'account_forget', 'me', 'wa_login_options', 'wa_login_verify', 'results', 'live', 'overlay', 'league', 'events_public', 'version'];

function need_login(): array
{
    $u = current_user();
    if (!$u) json_err('Nie si prihlásený.', 401);
    return $u;
}

function need_admin(): array
{
    $u = need_login();
    if ($u['role'] !== 'admin') json_err('Len pre administrátora.', 403);
    return $u;
}

function inp(string $k, $d = null)
{
    global $IN;
    return $IN[$k] ?? $d;
}
// bezpečné čítanie skalárov – pole / objekt namiesto čísla či textu sa berie ako prázdna hodnota (nie ako 1 / "Array")
function inp_int(string $k, int $d = 0): int
{
    $v = inp($k, $d);
    if (is_bool($v)) return (int)$v;
    if (!is_scalar($v) || !preg_match('/^\s*-?\d{1,18}\s*$/', (string)$v)) return $d;
    $v = (int)$v;
    return ($v > 2147483647 || $v < -2147483647) ? $d : $v;
}
function inp_str(string $k, string $d = ''): string
{
    $v = inp($k, $d);
    return is_scalar($v) ? (string)$v : $d;
}

// iba čítanie – smú ísť cez GET (nič nemenia)
$readOnly = ['me', 'version', 'account_quick', 'results', 'live', 'overlay', 'league', 'events_public', 'wa_login_options',
    'entity_def', 'entity_list', 'lookups', 'attempts', 'event_editors', 'event_editor_candidates', 'event_history',
    'audit_list', 'team_attempts', 'team_members', 'team_member_candidates', 'db_backup_list', 'ui_state_get', 'teams_dupes', 'my_credentials', 'update_check', 'wa_reg_options',
    'att_events', 'att_roster', 'att_candidates', 'att_team', 'att_managers', 'att_manager_candidates', 'att_matrix', 'persons_list', 'persons_dupes', 'person_pick', 'accounts_list', 'account_suggest', 'person_photo', 'person_attendance'];
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
// všetko, čo niečo mení, musí prísť ako POST (inak by stačil podvrhnutý odkaz – CSRF)
if (!in_array($action, $readOnly, true) && !$isPost) json_err('Táto akcia vyžaduje POST.', 405);
// POST z cudzej stránky odmietneme (kontrola Origin / Referer)
if ($isPost && !same_origin_request()) json_err('Požiadavka z cudzej stránky bola zablokovaná.', 403);
if (!in_array($action, $public, true) && $isPost) {
    $tok = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? inp('_csrf', '');
    if (!current_user()) json_err('Nie si prihlásený.', 401);
    if (!hash_equals(csrf_token(), (string)$tok)) json_err('Neplatný bezpečnostný token, obnov stránku.', 419);
}

function attempt_event_check(int $attemptId): array
{
    $a = q('SELECT * FROM ' . t('attempts') . ' WHERE id=?', [$attemptId])->fetch();
    if (!$a) json_err('Pokus neexistuje.', 404);
    need_event_owner((int)$a['event_id']);
    return $a;
}

/** Upravovať udalosť a všetko k nej môže iba jej autor (alebo administrátor) */
function need_event_owner(int $eventId): void
{
    need_login();
    if (!q('SELECT id FROM ' . t('events') . ' WHERE id=?', [$eventId])->fetchColumn()) json_err('Udalosť neexistuje.', 404);
    if (!can_edit_event($eventId)) json_err('Túto udalosť môže upravovať iba jej autor alebo pridaný zapisovateľ.', 403);
}

function snap(int $attemptId): ?array
{
    $s = attempt_snapshot($attemptId);
    if ($s) unset($s['_event_id']);
    return $s;
}

function entity_row_snapshot(array $e, int $id): ?array
{
    $r = q('SELECT * FROM ' . t($e['name']) . ' WHERE id=?', [$id])->fetch();
    if (!$r) return null;
    unset($r['password_hash'], $r['live_config']);
    if (array_key_exists('logo', $r)) $r['logo'] = $r['logo'] ? '(obrázok)' : null;
    return $r;
}

function touch_last(int $eventId, int $attemptId): void
{
    q('UPDATE ' . t('events') . ' SET last_attempt_id=? WHERE id=?', [$attemptId, $eventId]);
}

function default_flag_id(): ?int
{
    $id = q('SELECT id FROM ' . t('flag_types') . ' WHERE is_pending=1 ORDER BY sort_order LIMIT 1')->fetchColumn();
    return $id ? (int)$id : null;
}

function parse_time($v): ?float
{
    if ($v === null) return null;
    $v = trim(str_replace(',', '.', (string)$v));
    if ($v === '') return null;
    // podpora formátu m:ss.xx
    if (str_contains($v, ':')) {
        [$m, $s] = explode(':', $v, 2);
        return round((int)$m * 60 + (float)$s, 3);
    }
    if (!is_numeric($v)) throw new RuntimeException('Neplatný čas: ' . $v);
    return round((float)$v, 3);
}

/** Uloží časy pokusu a automaticky nastaví verdikt OK, ak ešte nebežali */
function save_times(int $attemptId, array $times, bool $autoFlag = true): void
{
    $valid = array_map('intval', array_column(time_types(), 'id'));
    foreach ($times as $ttId => $val) {
        if (!in_array((int)$ttId, $valid, true)) throw new RuntimeException('Neznámy druh času.');
        $t = parse_time($val);
        if ($t !== null && ($t < 0 || $t > 9999)) throw new RuntimeException('Čas mimo rozsahu.');
        q('INSERT INTO ' . t('attempt_times') . ' (attempt_id, time_type_id, time_value) VALUES (?,?,?) ON DUPLICATE KEY UPDATE time_value=VALUES(time_value)', [$attemptId, (int)$ttId, $t]);
    }
    attempt_recalc($attemptId);
    if ($autoFlag) {
        $a = q('SELECT a.final_time, f.is_pending FROM ' . t('attempts') . ' a LEFT JOIN ' . t('flag_types') . ' f ON f.id=a.flag_type_id WHERE a.id=?', [$attemptId])->fetch();
        if ($a && $a['final_time'] !== null && ($a['is_pending'] === null || (int)$a['is_pending'] === 1)) {
            $ok = q('SELECT id FROM ' . t('flag_types') . ' WHERE is_valid=1 ORDER BY sort_order LIMIT 1')->fetchColumn();
            if ($ok) q('UPDATE ' . t('attempts') . ' SET flag_type_id=? WHERE id=?', [$ok, $attemptId]);
        }
    }
}

function attempt_row_out(array $r): array
{
    $out = $r;
    foreach (time_types() as $tt) {
        $out['time_' . $tt['id']] = $r['times'][$tt['id']] ?? null;
    }
    unset($out['times']);
    return $out;
}

function live_default_config(): array
{
    return [
        'cols' => 6, 'rows' => 5, 'mode' => 'results', 'sort' => 'start', 'group' => 'rotate', 'refresh' => 3, 'rotate' => 10, 'font' => 100, 'title' => '',
        // veľkosť jednotlivých údajov v % (100 = predvolené)
        'sizes' => ['startno' => 100, 'place' => 100, 'team' => 100, 'cat' => 100, 'times' => 100, 'final' => 100, 'flag' => 100, 'pts' => 100, 'ticker' => 100],
        'theme' => 'dark', 'radius' => 12, 'gap' => 8, 'mobileAuto' => true,
        'colors' => ['bg' => '#0f172a', 'cell' => '#1e293b', 'text' => '#ffffff', 'muted' => '#94a3b8', 'accent' => '#f59e0b', 'head1' => '#7f1d1d', 'head2' => '#b91c1c', 'place' => '#fbbf24'],
        'show' => ['place' => true, 'time' => true, 'times' => true, 'league' => true, 'flag' => true, 'category' => true, 'startno' => true,
            'header' => true, 'clock' => true, 'ticker' => true, 'medals' => true, 'icons' => true, 'best' => true,
            'tk_base' => true, 'tk_next' => true, 'tk_last' => true],
    ];
}

/** Vyčistí nastavenia live tabuľky – iba známe kľúče a bezpečné hodnoty */
function live_sanitize(array $in): array
{
    $d = live_default_config();
    $c = $d;
    foreach (['cols' => [1, 12], 'rows' => [1, 12], 'refresh' => [1, 60], 'rotate' => [3, 300], 'font' => [40, 250], 'radius' => [0, 40], 'gap' => [0, 40]] as $k => [$min, $max]) {
        if (isset($in[$k])) $c[$k] = max($min, min($max, (int)$in[$k]));
    }
    if (isset($in['mode']) && in_array($in['mode'], ['results', 'start'], true)) $c['mode'] = $in['mode'];
    if (isset($in['sort']) && in_array($in['sort'], ['start', 'time', 'flag'], true)) $c['sort'] = $in['sort'];
    foreach ($d['sizes'] as $k => $v) {
        if (isset($in['sizes'][$k])) $c['sizes'][$k] = max(40, min(300, (int)$in['sizes'][$k]));
    }
    if (isset($in['group']) && preg_match('/^(rotate|all|\d+-\d+)$/', (string)$in['group'])) $c['group'] = (string)$in['group'];
    if (isset($in['theme']) && ($in['theme'] === 'custom' || isset(live_themes()[$in['theme']]))) $c['theme'] = $in['theme'];
    if (isset($in['title'])) $c['title'] = mb_substr(trim((string)$in['title']), 0, 80);
    if (isset($in['mobileAuto'])) $c['mobileAuto'] = (bool)$in['mobileAuto'];
    foreach ($d['colors'] as $k => $v) {
        if (isset($in['colors'][$k]) && preg_match('/^#[0-9a-fA-F]{6}$/', (string)$in['colors'][$k])) $c['colors'][$k] = strtolower($in['colors'][$k]);
    }
    foreach ($d['show'] as $k => $v) {
        if (isset($in['show'][$k])) $c['show'][$k] = (bool)$in['show'][$k];
    }
    return $c;
}

try {
    switch ($action) {
        /* ---------------- AUTH ---------------- */
        case 'login':
            $un = mb_substr(trim(inp_str('username')), 0, 64);
            if (rate_limited('login', 20, 15, $un, 6)) json_err('Príliš veľa neúspešných pokusov. Skús to znova o 15 minút.', 429);
            $u = q('SELECT * FROM ' . t('users') . ' WHERE username=? AND active=1', [$un])->fetch();
            if (!$u || !password_verify(inp_str('password'), $u['password_hash'])) {
                rate_hit('login', $un);
                usleep(700000);
                json_err('Nesprávne meno alebo heslo.', 401);
            }
            rate_clear('login', $un);
            if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                q('UPDATE ' . t('users') . ' SET password_hash=? WHERE id=?', [password_hash(inp_str('password'), PASSWORD_DEFAULT), $u['id']]);
            }
            login_user((int)$u['id']);
            // predvolene si zariadenie účet zapamätá (rýchle prepínanie bez hesla); remember=false = nezapamätať
            if (inp('remember') ?? true) remember_issue((int)$u['id']); else remember_forget((int)$u['id']);
            $out = ['ok' => true, 'csrf' => csrf_token(), 'user' => ['id' => (int)$u['id'], 'name' => $u['name'], 'username' => $u['username'], 'role' => $u['role']]];
            json_out($out);

        case 'register':
            if (!cfg('registration', true)) json_err('Registrácia je vypnutá.', 403);
            if (inp_str('website', '') !== '') json_err('Registrácia zlyhala.', 400); // honeypot proti botom
            if (rate_limited('register', 5, 60)) json_err('Príliš veľa registrácií z tejto adresy. Skús neskôr.', 429);
            $un = trim(inp_str('username'));
            $name = mb_substr(trim(inp_str('name')), 0, 128);
            $email = mb_substr(trim(inp_str('email')), 0, 190);
            $pw = inp_str('password');
            if (!preg_match('/^[A-Za-z0-9._-]{3,32}$/', $un)) json_err('Prihlasovacie meno: 3–32 znakov (písmená bez diakritiky, čísla, . _ -).');
            if ($name === '') json_err('Zadaj meno.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_err('Zadaj platný e-mail.');
            if (strlen($pw) < 8) json_err('Heslo musí mať aspoň 8 znakov.');
            if ($pw !== inp_str('password2')) json_err('Heslá sa nezhodujú.');
            if (q('SELECT id FROM ' . t('users') . ' WHERE username=?', [$un])->fetchColumn()) json_err('Toto prihlasovacie meno je obsadené.');
            if (q('SELECT id FROM ' . t('users') . ' WHERE email=?', [$email])->fetchColumn()) json_err('Účet s týmto e-mailom už existuje.');
            rate_hit('register', $un);
            q('INSERT INTO ' . t('users') . " (username, password_hash, name, email, role, active) VALUES (?,?,?,?,'user',1)", [$un, password_hash($pw, PASSWORD_DEFAULT), $name, $email]);
            login_user((int)db()->lastInsertId());
            remember_deactivate();
            json_out(['ok' => true, 'csrf' => csrf_token()]);

        case 'account_quick':
            // na ktoré účty sa v tomto zariadení dá prepnúť bez hesla (iba id – mená má zariadenie vo svojom zozname)
            json_out(['ok' => true, 'ids' => remember_user_ids()]);

        case 'account_switch':
            // prepnutie bez hesla: server overí tajný token toho účtu z HttpOnly cookie zariadenia
            $uid = inp_int('user_id');
            if (!$uid || !remember_switch($uid)) json_err('Na tento účet treba zadať heslo alebo odtlačok.', 403);
            $u = q('SELECT id, name, username, role FROM ' . t('users') . ' WHERE id=?', [$uid])->fetch();
            json_out(['ok' => true, 'csrf' => csrf_token(), 'user' => ['id' => (int)$u['id'], 'name' => $u['name'], 'username' => $u['username'], 'role' => $u['role']]]);

        case 'account_forget':
            remember_forget(inp_int('user_id'));
            json_out(['ok' => true]);

        case 'logout':
            logout_user();
            json_out(['ok' => true]);

        case 'me':
            $u = current_user();
            json_out(['ok' => true, 'user' => $u, 'csrf' => $u ? csrf_token() : null, 'version' => APP_VERSION]);

        case 'version':
            json_out(['ok' => true, 'version' => APP_VERSION, 'schema' => schema_version()]);

        case 'wa_login_options':
            json_out(['ok' => true, 'options' => wa_login_options(inp('username') ?: null)]);

        case 'wa_login_verify':
            $uid = wa_login_verify((array)inp('credential', []));
            $u = q('SELECT * FROM ' . t('users') . ' WHERE id=? AND active=1', [$uid])->fetch();
            if (!$u) json_err('Účet je neaktívny.', 403);
            login_user($uid);
            if (inp('remember') ?? true) remember_issue($uid); else remember_forget($uid);
            json_out(['ok' => true, 'csrf' => csrf_token(), 'user' => ['id' => (int)$u['id'], 'name' => $u['name'], 'username' => $u['username'], 'role' => $u['role']]]);

        case 'wa_reg_options':
            $u = need_login();
            json_out(['ok' => true, 'options' => wa_register_options($u)]);

        case 'wa_reg_verify':
            $u = need_login();
            wa_register_verify($u, (array)inp('credential', []), inp_str('name', 'Zariadenie'));
            json_out(['ok' => true]);

        case 'my_credentials':
            $u = need_login();
            $dev = remember_device_selectors();
            json_out(['ok' => true,
                'webauthn' => q('SELECT id, name, created_at, last_used FROM ' . t('webauthn_credentials') . ' WHERE user_id=? ORDER BY id', [$u['id']])->fetchAll(),
                'remembered' => array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['user_agent'], 'created_at' => $r['created_at'], 'last_used' => $r['last_used'], 'current' => in_array($r['selector'], $dev, true)],
                    q('SELECT id, selector, user_agent, created_at, last_used FROM ' . t('remember_tokens') . ' WHERE user_id=? AND expires_at > NOW() ORDER BY id', [$u['id']])->fetchAll())]);

        case 'my_credential_delete':
            $u = need_login();
            if (inp_str('kind') === 'remember') q('DELETE FROM ' . t('remember_tokens') . ' WHERE id=? AND user_id=?', [inp_int('id'), $u['id']]);
            else q('DELETE FROM ' . t('webauthn_credentials') . ' WHERE id=? AND user_id=?', [inp_int('id'), $u['id']]);
            json_out(['ok' => true]);

        case 'change_password':
            $u = need_login();
            $row = q('SELECT password_hash FROM ' . t('users') . ' WHERE id=?', [$u['id']])->fetch();
            if (!password_verify(inp_str('old'), $row['password_hash'])) json_err('Staré heslo nesedí.');
            if (strlen(inp_str('new')) < 8) json_err('Nové heslo musí mať aspoň 8 znakov.');
            q('UPDATE ' . t('users') . ' SET password_hash=? WHERE id=?', [password_hash(inp_str('new'), PASSWORD_DEFAULT), $u['id']]);
            session_regenerate_id(true);
            // nové heslo odhlási všetky ostatné zapamätané zariadenia (toto ostane)
            $dev = remember_device_selectors() ?: [''];
            q('DELETE FROM ' . t('remember_tokens') . ' WHERE user_id=? AND selector NOT IN (' . implode(',', array_fill(0, count($dev), '?')) . ')', array_merge([$u['id']], $dev));
            audit('password', 'user', (int)$u['id'], null, null, null, 'Zmena hesla');
            json_out(['ok' => true]);

        /* ---------------- GENERICKÝ CRUD ---------------- */
        case 'entity_def':
        case 'entity_list':
        case 'entity_save':
        case 'entity_field':
        case 'entity_delete':
            need_login();
            $e = entity(inp_str('entity'));
            if (!$e || !entity_can($e)) json_err('Neznáma entita alebo nemáš oprávnenie.', 403);
            if ($action === 'entity_def') json_out(['ok' => true, 'def' => entity_public($e)]);
            if ($action === 'entity_list') { require_once __DIR__ . '/inc/dt.php'; json_out(entity_list($e, dt_request(), inp_str('mine') === '1')); }
            if ($action !== 'entity_save' || inp('id')) {
                if ($action !== 'entity_def' && $action !== 'entity_list' && !entity_can_row($e, inp_int('id'))) {
                    json_err('Tento záznam môže upravovať iba jeho autor.', 403);
                }
            }
            $evOf = fn($id) => $e['name'] === 'events' ? $id : null;
            if ($action === 'entity_save') {
                $id = inp('id') ? inp_int('id') : null;
                $before = $id ? entity_row_snapshot($e, $id) : null;
                if ($id && $before === null) json_err('Záznam neexistuje (možno ho medzitým niekto zmazal).', 404);
                $id = entity_save($e, $id, (array)inp('data', []));
                audit($before ? 'update' : 'create', $e['name'], $id, $evOf($id), $before, entity_row_snapshot($e, $id), $e['title']);
                json_out(['ok' => true, 'id' => $id]);
            }
            if ($action === 'entity_field') {
                $field = inp_str('field');
                if (!isset($e['fields'][$field])) json_err('Neznáme pole.');
                $id = inp_int('id');
                $before = entity_row_snapshot($e, $id);
                if ($before === null) json_err('Záznam neexistuje (možno ho medzitým niekto zmazal).', 404);
                entity_save($e, $id, [$field => inp('value')], true);
                audit('update', $e['name'], $id, $evOf($id), $before, entity_row_snapshot($e, $id), $e['title']);
                json_out(['ok' => true]);
            }
            $id = inp_int('id');
            $before = entity_row_snapshot($e, $id);
            if ($before === null) json_err('Záznam neexistuje (možno ho už niekto zmazal).', 404);
            entity_delete($e, $id);
            audit('delete', $e['name'], $id, $evOf($id), $before, null, $e['title']);
            json_out(['ok' => true]);

        case 'entity_import':
            need_admin();
            $e = entity(inp_str('entity'));
            if (!$e || $e['access'] !== 'admin') json_err('Import je dostupný iba pre číselníky administrácie.', 403);
            $r = entity_import($e, (array)inp('rows', []));
            if (!$r['ok']) json_out(['ok' => false, 'error' => 'Import sa nevykonal – opravte chyby v súbore.', 'errors' => $r['errors']]);
            error_log('[firesport] import ' . $e['name'] . ' by user ' . current_user()['id'] . ': +' . $r['inserted'] . ' ~' . $r['updated']);
            json_out($r);

        case 'ui_state_get':
            // uložený stav tabuľky (DataTables) pre prihláseného používateľa
            $u = need_login();
            $key = inp_str('key', '');
            if (!preg_match('/^[\w\-.:#?=&]{1,120}$/', $key)) json_err('Neplatný kľúč.');
            $d = q('SELECT data FROM ' . t('user_ui_state') . ' WHERE user_id=? AND skey=?', [$u['id'], $key])->fetchColumn();
            json_out(['ok' => true, 'state' => $d ? json_decode($d, true) : null]);

        case 'ui_state_save':
            $u = need_login();
            $key = inp_str('key', '');
            if (!preg_match('/^[\w\-.:#?=&]{1,120}$/', $key)) json_err('Neplatný kľúč.');
            $state = inp('state');
            if ($state === null) {
                q('DELETE FROM ' . t('user_ui_state') . ' WHERE user_id=? AND skey=?', [$u['id'], $key]);
                json_out(['ok' => true]);
            }
            if (!is_array($state)) json_err('Neplatný stav.');
            $json = json_encode($state, JSON_UNESCAPED_UNICODE);
            if ($json === false || strlen($json) > 30000) json_err('Stav tabuľky je príliš veľký.');
            q('INSERT INTO ' . t('user_ui_state') . ' (user_id, skey, data) VALUES (?,?,?) ON DUPLICATE KEY UPDATE data=VALUES(data)', [$u['id'], $key, $json]);
            // najviac 300 uložených tabuliek na účet – najstaršie preč
            $n = (int)q('SELECT COUNT(*) FROM ' . t('user_ui_state') . ' WHERE user_id=?', [$u['id']])->fetchColumn();
            if ($n > 300) q('DELETE FROM ' . t('user_ui_state') . ' WHERE user_id=? ORDER BY updated_at LIMIT ' . ($n - 300), [$u['id']]);
            json_out(['ok' => true]);

        case 'teams_dupes':
            need_admin();
            require_once __DIR__ . '/inc/teams_dedupe.php';
            json_out(['ok' => true, 'groups' => team_duplicate_groups()]);

        case 'teams_merge':
            need_admin();
            require_once __DIR__ . '/inc/teams_dedupe.php';
            $sel = array_values(array_filter((array)inp('groups', []), 'is_array'));
            if (!$sel) json_err('Nie je vybraná žiadna skupina.');
            try { $r = team_merge($sel); } catch (Throwable $ex) { json_err('Nič sa nezlúčilo: ' . $ex->getMessage(), 422); }
            json_out(['ok' => true] + $r + ['groups' => team_duplicate_groups()]);

        case 'entity_update_bulk':
            // hromadná úprava jedného poľa – všetko alebo nič, každý záznam do histórie
            $u = need_login();
            $e = entity(inp_str('entity'));
            if (!$e || !entity_can($e)) json_err('Neznáma entita alebo nemáš oprávnenie.', 403);
            $field = inp_str('field');
            $f = $e['fields'][$field] ?? null;
            if (!$f || !empty($f['readonly']) || in_array($f['type'], ['password', 'image'], true) || ($f['list'] ?? true) === false) json_err('Toto pole sa nedá hromadne upraviť.');
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)inp('ids', [])))));
            if (!$ids) json_err('Nie je vybraný žiadny záznam.');
            if (count($ids) > 5000) json_err('Naraz môžeš upraviť najviac 5000 záznamov.');
            $changed = 0; $skipped = 0;
            $pdo = db();
            $pdo->beginTransaction();
            try {
                foreach ($ids as $id) {
                    // vlastný účet: rola a aktívnosť sa hromadne nemenia (ochrana pred zablokovaním sa)
                    if ($e['name'] === 'users' && $id === (int)$u['id'] && in_array($field, ['role', 'active'], true)) { $skipped++; continue; }
                    if (!entity_can_row($e, $id)) throw new RuntimeException('Záznam #' . $id . ' môže upravovať iba jeho autor.');
                    $before = entity_row_snapshot($e, $id);
                    if ($before === null) { $skipped++; continue; }
                    entity_save($e, $id, [$field => inp('value')], true);
                    $after = entity_row_snapshot($e, $id);
                    if ($after != $before) { audit('update', $e['name'], $id, $e['name'] === 'events' ? $id : null, $before, $after, $e['title'] . ' (hromadne)'); $changed++; }
                }
                $pdo->commit();
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                json_err('Nič sa nezmenilo: ' . $ex->getMessage(), 422);
            }
            json_out(['ok' => true, 'changed' => $changed, 'skipped' => $skipped]);

        case 'attempts_update_bulk':
            $eid = inp_int('event_id');
            need_event_owner($eid);
            $field = inp_str('field');
            $allowed = ['is_league' => 'bool', 'is_competitive' => 'bool', 'is_paid' => 'bool', 'categ_type_id' => 'categ_types', 'sex_type_id' => 'sex_types', 'flag_type_id' => 'flag_types', 'team_label' => 'str', 'note' => 'str'];
            if (!isset($allowed[$field])) json_err('Toto pole sa nedá hromadne upraviť.');
            $val = inp('value');
            if ($allowed[$field] === 'bool') $v = in_array($val, [1, '1', true, 'true', 'on'], true) ? 1 : 0;
            elseif ($allowed[$field] === 'str') $v = mb_substr(trim((string)$val), 0, $field === 'team_label' ? 32 : 255);
            else {
                $v = ((int)$val) ?: null;
                if ($v && !q('SELECT id FROM ' . t($allowed[$field]) . ' WHERE id=?', [$v])->fetchColumn()) json_err('Neplatná hodnota.');
                if ($field === 'flag_type_id' && !$v) json_err('Vyber verdikt.');
            }
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)inp('ids', [])))));
            if (!$ids) json_err('Nie je vybraný žiadny pokus.');
            if (count($ids) > 5000) json_err('Priveľa pokusov naraz.');
            $mine = array_map('intval', q('SELECT id FROM ' . t('attempts') . ' WHERE event_id=?', [$eid])->fetchAll(PDO::FETCH_COLUMN));
            if (array_diff($ids, $mine)) json_err('Niektoré pokusy nepatria k tejto udalosti.', 403);
            $pdo = db();
            $pdo->beginTransaction();
            $changed = 0;
            try {
                foreach ($ids as $id) {
                    $before = snap($id);
                    q('UPDATE ' . t('attempts') . " SET `$field`=? WHERE id=?", [$v, $id]);
                    $after = snap($id);
                    if ($after != $before) { audit('update', 'attempt', $id, $eid, $before, $after, 'Pokus (hromadne): ' . ($after['družstvo'] ?? '')); $changed++; }
                }
                $pdo->commit();
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                json_err('Nič sa nezmenilo: ' . $ex->getMessage(), 422);
            }
            json_out(['ok' => true, 'changed' => $changed, 'skipped' => 0]);

        case 'entity_delete_bulk':
            // hromadné mazanie záznamov číselníka / udalostí – všetko alebo nič, každý záznam do histórie
            $u = need_login();
            $e = entity(inp_str('entity'));
            if (!$e || !entity_can($e)) json_err('Neznáma entita alebo nemáš oprávnenie.', 403);
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)inp('ids', [])))));
            if (!$ids) json_err('Nie je vybraný žiadny záznam.');
            if (count($ids) > 5000) json_err('Naraz môžeš zmazať najviac 5000 záznamov.');
            $deleted = 0; $skipped = 0;
            $pdo = db();
            $pdo->beginTransaction();
            try {
                foreach ($ids as $id) {
                    if ($e['name'] === 'users' && $id === (int)$u['id']) { $skipped++; continue; } // seba nie
                    if (!entity_can_row($e, $id)) throw new RuntimeException('Záznam #' . $id . ' môže zmazať iba jeho autor.');
                    // záznamy, ktoré niečo používa, sa preskočia (inak by zostali pokusy bez družstva a pod.)
                    $usedBy = ['teams' => ['attempts', 'team_id'], 'leagues' => ['league_seasons', 'league_id'], 'league_seasons' => ['events', 'league_season_id'],
                        'sex_types' => ['attempts', 'sex_type_id'], 'categ_types' => ['attempts', 'categ_type_id'], 'flag_types' => ['attempts', 'flag_type_id'],
                        'event_types' => ['events', 'event_type_id'], 'time_types' => ['attempt_times', 'time_type_id']][$e['name']] ?? null;
                    if ($usedBy && q('SELECT 1 FROM ' . t($usedBy[0]) . ' WHERE ' . $usedBy[1] . '=? LIMIT 1', [$id])->fetchColumn()) { $skipped++; continue; }
                    $before = entity_row_snapshot($e, $id);
                    if ($before === null) { $skipped++; continue; }
                    entity_delete($e, $id);
                    audit('delete', $e['name'], $id, $e['name'] === 'events' ? $id : null, $before, null, $e['title'] . ' (hromadne)');
                    $deleted++;
                }
                $pdo->commit();
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                json_err('Nič sa nezmazalo: ' . $ex->getMessage(), 422);
            }
            json_out(['ok' => true, 'deleted' => $deleted, 'skipped' => $skipped]);

        case 'attempts_delete_bulk':
            $eid = inp_int('event_id');
            need_event_owner($eid);
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)inp('ids', [])))));
            if (!$ids) json_err('Nie je vybraný žiadny pokus.');
            if (count($ids) > 5000) json_err('Priveľa pokusov naraz.');
            $mine = array_map('intval', q('SELECT id FROM ' . t('attempts') . ' WHERE event_id=?', [$eid])->fetchAll(PDO::FETCH_COLUMN));
            if (array_diff($ids, $mine)) json_err('Niektoré pokusy nepatria k tejto udalosti.', 403);
            $pdo = db();
            $pdo->beginTransaction();
            try {
                foreach ($ids as $id) {
                    $before = snap($id);
                    audit('delete', 'attempt', $id, $eid, $before, null, 'Pokus (hromadne): ' . ($before['družstvo'] ?? ''));
                    q('DELETE FROM ' . t('attempt_times') . ' WHERE attempt_id=?', [$id]);
                    q('DELETE FROM ' . t('attempts') . ' WHERE id=?', [$id]);
                }
                $in = implode(',', $ids);
                q('UPDATE ' . t('events') . " SET base_attempt_id=IF(base_attempt_id IN ($in),NULL,base_attempt_id), last_attempt_id=IF(last_attempt_id IN ($in),NULL,last_attempt_id) WHERE id=?", [$eid]);
                $pdo->commit();
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                json_err('Nič sa nezmazalo: ' . $ex->getMessage(), 422);
            }
            json_out(['ok' => true, 'deleted' => count($ids), 'skipped' => 0]);

        case 'pdhl_import':
            // import histórie PDHL – náhľad (commit=0, všetko sa vráti späť) alebo ostrý import (commit=1)
            $u = need_admin();
            require_once __DIR__ . '/inc/pdhl_import.php';
            $commit = (bool)inp('commit', false);
            $override = inp('mapping', []);
            $years = array_values(array_filter(array_map('intval', (array)inp('years', []))));
            $in = ['udalosti' => inp('udalosti'), 'vysledky' => inp('vysledky'), 'tabulky' => inp('tabulky'), 'years' => $years];
            $backup = null;
            try {
                if ($commit) {
                    require_once __DIR__ . '/inc/backup.php';
                    $backup = basename(db_backup_create());
                }
                $r = pdhl_run($in, is_array($override) ? $override : [], $commit, (int)$u['id']);
            } catch (RuntimeException $e) {
                json_err($e->getMessage(), 422);
            }
            $r['backup'] = $backup;
            json_out(['ok' => true] + $r);

        case 'lookups':
            need_login();
            json_out(['ok' => true,
                'teams' => q('SELECT id, CONCAT(name, IF(city<>"" AND city<>name, CONCAT(", ", city), "")) AS text FROM ' . t('teams') . ' WHERE active=1 ORDER BY name')->fetchAll(),
                'sex' => q('SELECT id, code, name AS text FROM ' . t('sex_types') . ' ORDER BY sort_order, id')->fetchAll(),
                'categ' => q('SELECT id, code, name AS text FROM ' . t('categ_types') . ' ORDER BY sort_order, id')->fetchAll(),
                'flags' => q('SELECT id, code, name AS text, color, is_valid, is_pending FROM ' . t('flag_types') . ' ORDER BY sort_order, id')->fetchAll(),
                'time_types' => time_types(),
            ]);

        /* ---------------- POKUSY ---------------- */
        case 'attempts':
            need_login();
            $eid = inp_int('event_id');
            if (!can_edit_event($eid)) json_err('Pokusy tejto udalosti môže upravovať iba jej autor alebo zapisovateľ.', 403);
            $rows = event_attempts($eid);
            $res = event_results($eid);
            $places = [];
            foreach ($res['groups'] as $g) foreach ($g['rows'] as $r) $places[$r['id']] = ['place' => $r['place'], 'league_place' => $r['league_place'], 'league_points' => $r['league_points']];
            $out = [];
            foreach ($rows as $r) {
                $o = attempt_row_out($r);
                $o += $places[$r['id']] ?? ['place' => null, 'league_place' => null, 'league_points' => null];
                $out[] = $o;
            }
            json_out(['data' => $out, 'base_attempt_id' => $res['event']['base_attempt_id'] ?? null, 'can_edit' => can_edit_event($eid)]);

        case 'attempt_save':
            $u = need_login();
            $id = inp_int('id');
            $d = (array)inp('data', []);
            $fields = [
                'team_id' => (int)($d['team_id'] ?? 0) ?: null,
                'team_label' => trim((string)($d['team_label'] ?? '')),
                'is_league' => !empty($d['is_league']) ? 1 : 0,
                'is_competitive' => !empty($d['is_competitive']) ? 1 : 0,
                'is_paid' => !empty($d['is_paid']) ? 1 : 0,
                'categ_type_id' => (int)($d['categ_type_id'] ?? 0) ?: null,
                'sex_type_id' => (int)($d['sex_type_id'] ?? 0) ?: null,
                'flag_type_id' => (int)($d['flag_type_id'] ?? 0) ?: default_flag_id(),
                'note' => trim((string)($d['note'] ?? '')),
            ];
            if (!$fields['team_id'] || !q('SELECT id FROM ' . t('teams') . ' WHERE id=?', [$fields['team_id']])->fetchColumn()) json_err('Vyber družstvo.');
            foreach (['categ_type_id' => 'categ_types', 'sex_type_id' => 'sex_types', 'flag_type_id' => 'flag_types'] as $fk => $tbl) {
                if ($fields[$fk] && !q('SELECT id FROM ' . t($tbl) . ' WHERE id=?', [$fields[$fk]])->fetchColumn()) json_err('Neplatná hodnota.');
            }
            $fields['team_label'] = mb_substr($fields['team_label'], 0, 32);
            $fields['note'] = mb_substr($fields['note'], 0, 255);
            $before = null;
            if ($id) {
                $a = attempt_event_check($id);
                $eid = (int)$a['event_id'];
                $before = snap($id);
                $sets = implode(',', array_map(fn($k) => "`$k`=?", array_keys($fields)));
                q('UPDATE ' . t('attempts') . " SET $sets WHERE id=?", array_merge(array_values($fields), [$id]));
            } else {
                $eid = inp_int('event_id');
                need_event_owner($eid);
                $fields['event_id'] = $eid;
                $fields['created_by'] = $u['id'];
                $fields['sort_order'] = (int)q('SELECT COALESCE(MAX(sort_order),0)+1 FROM ' . t('attempts') . ' WHERE event_id=?', [$eid])->fetchColumn();
                $cols = implode(',', array_map(fn($k) => "`$k`", array_keys($fields)));
                q('INSERT INTO ' . t('attempts') . " ($cols) VALUES (" . implode(',', array_fill(0, count($fields), '?')) . ')', array_values($fields));
                $id = (int)db()->lastInsertId();
            }
            $times = [];
            foreach (time_types() as $tt) if (array_key_exists('time_' . $tt['id'], $d)) $times[$tt['id']] = $d['time_' . $tt['id']];
            if ($times) save_times($id, $times, !isset($d['flag_type_id']) || $d['flag_type_id'] === '');
            // „posledný pokus“ v live: zapísané časy alebo zmenený verdikt (napr. NP bez časov)
            if ($times || ($before && isset($fields['flag_type_id']) && (int)$fields['flag_type_id'] !== (int)($a['flag_type_id'] ?? 0))) touch_last($eid, $id);
            $after = snap($id);
            audit($before ? 'update' : 'create', 'attempt', $id, $eid, $before, $after, 'Pokus: ' . ($after['družstvo'] ?? ''));
            json_out(['ok' => true, 'id' => $id]);

        case 'attempt_field':
            need_login();
            $id = inp_int('id');
            $a = attempt_event_check($id);
            $field = inp_str('field');
            $val = inp('value');
            $before = snap($id);
            $logField = function () use ($id, $a, $before) { $af = snap($id); audit('update', 'attempt', $id, (int)$a['event_id'], $before, $af, 'Pokus: ' . ($af['družstvo'] ?? '')); };
            if (preg_match('/^time_(\d+)$/', $field, $m)) {
                save_times($id, [(int)$m[1] => $val]);
                touch_last((int)$a['event_id'], $id);
                $logField();
                json_out(['ok' => true]);
            }
            $allowed = ['team_id' => 'int', 'team_label' => 'str', 'is_league' => 'bool', 'is_competitive' => 'bool', 'is_paid' => 'bool', 'categ_type_id' => 'int', 'sex_type_id' => 'int', 'flag_type_id' => 'int', 'note' => 'str'];
            if (!isset($allowed[$field])) json_err('Pole sa nedá upraviť.');
            if ($allowed[$field] === 'int') $v = ((int)$val) ?: null;
            elseif ($allowed[$field] === 'bool') $v = in_array($val, [1, '1', true, 'true', 'on'], true) ? 1 : 0;
            else $v = trim((string)$val);
            $fkMap = ['team_id' => 'teams', 'categ_type_id' => 'categ_types', 'sex_type_id' => 'sex_types', 'flag_type_id' => 'flag_types'];
            if ($field === 'team_id' && !$v) json_err('Vyber družstvo.');
            if (isset($fkMap[$field]) && $v && !q('SELECT id FROM ' . t($fkMap[$field]) . ' WHERE id=?', [$v])->fetchColumn()) json_err('Neplatná hodnota.');
            if (is_string($v)) $v = mb_substr($v, 0, $field === 'team_label' ? 32 : 255);
            q('UPDATE ' . t('attempts') . " SET `$field`=? WHERE id=?", [$v, $id]);
            if ($field === 'flag_type_id') touch_last((int)$a['event_id'], $id);
            $logField();
            json_out(['ok' => true]);

        case 'attempt_delete':
            need_login();
            $id = inp_int('id');
            $a = attempt_event_check($id);
            $before = snap($id);
            audit('delete', 'attempt', $id, (int)$a['event_id'], $before, null, 'Pokus: ' . ($before['družstvo'] ?? ''));
            q('DELETE FROM ' . t('attempt_times') . ' WHERE attempt_id=?', [$id]);
            q('DELETE FROM ' . t('attempts') . ' WHERE id=?', [$id]);
            q('UPDATE ' . t('events') . ' SET base_attempt_id=IF(base_attempt_id=?,NULL,base_attempt_id), last_attempt_id=IF(last_attempt_id=?,NULL,last_attempt_id) WHERE id=?', [$id, $id, $a['event_id']]);
            json_out(['ok' => true]);

        case 'attempts_reorder':
            $eid = inp_int('event_id');
            need_event_owner($eid);
            $ids = array_map('intval', (array)inp('ids', []));
            db()->beginTransaction();
            foreach ($ids as $i => $aid) {
                q('UPDATE ' . t('attempts') . ' SET sort_order=? WHERE id=? AND event_id=?', [$i + 1, $aid, $eid]);
            }
            db()->commit();
            audit('reorder', 'attempt', null, $eid, null, null, 'Zmena štartového poradia');
            json_out(['ok' => true]);

        case 'attempts_bulk_add':
            $u = need_login();
            $eid = inp_int('event_id');
            need_event_owner($eid);
            $teamIds = array_values(array_unique(array_filter(array_map('intval', (array)inp('team_ids', [])))));
            if (!$teamIds) json_err('Vyber aspoň jedno družstvo.');
            if (count($teamIds) > 300) json_err('Naraz najviac 300 družstiev.');
            $known = array_map('intval', q('SELECT id FROM ' . t('teams') . ' WHERE id IN (' . implode(',', $teamIds) . ')')->fetchAll(PDO::FETCH_COLUMN));
            if (count($known) !== count($teamIds)) json_err('Neplatné družstvo.');
            foreach (['categ_type_id' => 'categ_types', 'sex_type_id' => 'sex_types'] as $fk => $tbl) {
                $v = inp_int($fk);
                if ($v && !q('SELECT id FROM ' . t($tbl) . ' WHERE id=?', [$v])->fetchColumn()) json_err('Neplatná hodnota.');
            }
            $order = (int)q('SELECT COALESCE(MAX(sort_order),0) FROM ' . t('attempts') . ' WHERE event_id=?', [$eid])->fetchColumn();
            $flag = default_flag_id();
            foreach ($teamIds as $tid) {
                q('INSERT INTO ' . t('attempts') . ' (event_id, team_id, sort_order, is_league, is_competitive, categ_type_id, sex_type_id, flag_type_id, created_by) VALUES (?,?,?,?,?,?,?,?,?)', [
                    $eid, $tid, ++$order, inp('is_league') ? 1 : 0, inp('is_competitive', 1) ? 1 : 0,
                    (inp_int('categ_type_id')) ?: null, (inp_int('sex_type_id')) ?: null, $flag, $u['id']]);
            }
            audit('create', 'attempt', null, $eid, null, null, 'Hromadne pridané pokusy: ' . count($teamIds));
            json_out(['ok' => true, 'count' => count($teamIds)]);

        case 'set_base':
            $eid = inp_int('event_id');
            need_event_owner($eid);
            $aid = inp_int('attempt_id') ?: null;
            if ($aid) {
                $a = attempt_event_check($aid);
                if ((int)$a['event_id'] !== $eid) json_err('Pokus nepatrí do udalosti.');
            }
            q('UPDATE ' . t('events') . ' SET base_attempt_id=? WHERE id=?', [$aid, $eid]);
            audit('base', 'attempt', $aid, $eid, null, null, $aid ? 'Na základňu: ' . (snap($aid)['družstvo'] ?? '') : 'Základňa vyprázdnená');
            json_out(['ok' => true]);

        case 'base_next':
            // posunie základňu na ďalší pokus, ktorý ešte nebežal
            $eid = inp_int('event_id');
            need_event_owner($eid);
            $ev = q('SELECT base_attempt_id FROM ' . t('events') . ' WHERE id=?', [$eid])->fetch();
            $next = next_attempts(event_attempts($eid), $ev['base_attempt_id'] ? (int)$ev['base_attempt_id'] : null, 1);
            $nid = $next ? (int)$next[0]['id'] : null;
            q('UPDATE ' . t('events') . ' SET base_attempt_id=? WHERE id=?', [$nid, $eid]);
            json_out(['ok' => true, 'base_attempt_id' => $nid]);

        case 'live_config_save':
            $eid = inp_int('event_id');
            need_event_owner($eid);
            $cfg = live_sanitize((array)inp('config', []));
            q('UPDATE ' . t('events') . ' SET live_config=? WHERE id=?', [json_encode($cfg, JSON_UNESCAPED_UNICODE), $eid]);
            audit('config', 'event', $eid, $eid, null, null, 'Nastavenie live tabuľky');
            json_out(['ok' => true, 'config' => $cfg]);

        /* ---------------- ZAPISOVATELIA UDALOSTI ---------------- */
        case 'event_editors':
            $eid = inp_int('event_id');
            need_event_owner($eid);
            json_out(['ok' => true, 'is_owner' => is_event_owner($eid), 'data' => q('SELECT u.id, u.username, u.name, ee.created_at FROM ' . t('event_editors') . ' ee JOIN ' . t('users') . ' u ON u.id=ee.user_id WHERE ee.event_id=? ORDER BY u.name, u.username', [$eid])->fetchAll()]);

        case 'event_editor_candidates':
            need_login();
            $eid = inp_int('event_id');
            if (!is_event_owner($eid)) json_err('Zapisovateľov môže spravovať iba autor udalosti.', 403);
            $owner = (int)q('SELECT created_by FROM ' . t('events') . ' WHERE id=?', [$eid])->fetchColumn();
            $term = mb_substr(trim(inp_str('q', '')), 0, 40);
            $base = 'SELECT u.id, u.username, u.name FROM ' . t('users') . ' u WHERE u.active=1 AND u.id<>? AND u.id NOT IN (SELECT user_id FROM ' . t('event_editors') . ' WHERE event_id=?)';
            if (mb_strlen($term) >= 2) {
                // vyhľadávanie podľa mena / prihlasovacieho mena (max. 10 výsledkov – zoznam všetkých účtov sa nevydáva)
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term) . '%';
                $rows = q($base . ' AND (u.username LIKE ? OR u.name LIKE ?) ORDER BY COALESCE(NULLIF(u.name, ""), u.username) LIMIT 10', [$owner, $eid, $like, $like])->fetchAll();
            } else {
                // bez hľadania: ponúkni ľudí, ktorí už boli zapisovateľmi v mojich udalostiach
                $rows = q($base . ' AND u.id IN (SELECT ee.user_id FROM ' . t('event_editors') . ' ee JOIN ' . t('events') . ' e ON e.id=ee.event_id WHERE e.created_by=?)
                    ORDER BY COALESCE(NULLIF(u.name, ""), u.username) LIMIT 20', [$owner, $eid, $owner])->fetchAll();
            }
            json_out(['ok' => true, 'data' => $rows]);

        case 'event_editor_add':
        case 'event_editor_remove':
            $u = need_login();
            $eid = inp_int('event_id');
            if (!is_event_owner($eid)) json_err('Zapisovateľov môže spravovať iba autor udalosti.', 403);
            if ($action === 'event_editor_remove') {
                $uid = inp_int('user_id');
                if (q('DELETE FROM ' . t('event_editors') . ' WHERE event_id=? AND user_id=?', [$eid, $uid])->rowCount()) audit('editor_remove', 'event', $eid, $eid, null, null, 'Odobratý zapisovateľ #' . $uid);
                json_out(['ok' => true]);
            }
            $tid = inp_int('user_id');
            $target = $tid
                ? q('SELECT id, username, name FROM ' . t('users') . ' WHERE id=? AND active=1', [$tid])->fetch()
                : q('SELECT id, username, name FROM ' . t('users') . ' WHERE username=? AND active=1', [trim(inp_str('username'))])->fetch();
            if (!$target) json_err('Vyber používateľa zo zoznamu.');
            $owner = (int)q('SELECT created_by FROM ' . t('events') . ' WHERE id=?', [$eid])->fetchColumn();
            if ((int)$target['id'] === $owner) json_err('Autor udalosti už má všetky práva.');
            q('INSERT IGNORE INTO ' . t('event_editors') . ' (event_id, user_id, added_by) VALUES (?,?,?)', [$eid, $target['id'], $u['id']]);
            audit('editor_add', 'event', $eid, $eid, null, null, 'Pridaný zapisovateľ: ' . ($target['name'] ?: $target['username']));
            json_out(['ok' => true]);

        /* ---------------- HISTÓRIA ZMIEN ---------------- */
        case 'event_history':
            $eid = inp_int('event_id');
            need_event_owner($eid);
            // mená z dochádzky vidí iba ten, kto ju smie spravovať (zapisovateľ pokusov nie)
            $noAtt = can_manage_attendance($eid) ? '' : ' AND entity<>"attendance"';
            json_out(['ok' => true, 'data' => q('SELECT id, created_at, user_name, action, entity, entity_id, summary, changes FROM ' . t('audit_log') . ' WHERE event_id=?' . $noAtt . ' ORDER BY id DESC LIMIT 1000', [$eid])->fetchAll()]);

        case 'audit_list':
            need_admin();
            require_once __DIR__ . '/inc/dt.php';
            // stránkovanie, hľadanie a zoradenie na serveri (DataTables serverSide) – história môže mať milióny riadkov
            $req = dt_request();
            $where = []; $par = [];
            $multi = fn(string $v) => array_slice(array_values(array_filter(array_map('trim', explode('|', $v)), 'strlen')), 0, 20);
            foreach (dt_words($req['search']) as $g) {
                $where[] = '(al.user_name LIKE ? OR al.ip LIKE ? OR al.summary LIKE ? OR e.name1 LIKE ?)';
                array_push($par, dt_like($g), dt_like($g), dt_like($g), dt_like($g));
            }
            foreach ($req['cols'] as $n => $v) {
                switch ($n) {
                    case 'created_at':
                        if (($rg = dt_range($v, 'date')) !== null) {
                            if ($rg[1] !== null && strlen((string)$rg[1]) === 10) $rg[1] .= ' 23:59:59';
                            [$sq, $sp] = dt_range_sql('al.created_at', $rg); $where[] = $sq; array_push($par, ...$sp);
                        } else { $where[] = 'al.created_at LIKE ?'; $par[] = dt_like(dt_date_term($v)); }
                        break;
                    case 'user_name': $where[] = '(al.user_name LIKE ? OR al.ip LIKE ?)'; array_push($par, dt_like($v), dt_like($v)); break;
                    case 'action':
                    case 'entity':
                        $vals = $multi($v);
                        if ($vals) { $where[] = 'al.' . $n . ' IN (' . implode(',', array_fill(0, count($vals), '?')) . ')'; array_push($par, ...$vals); }
                        break;
                    case 'event_name': $where[] = 'e.name1 LIKE ?'; $par[] = dt_like($v); break;
                    case 'summary': $where[] = 'al.summary LIKE ?'; $par[] = dt_like($v); break;
                }
            }
            $from = ' FROM ' . t('audit_log') . ' al LEFT JOIN ' . t('events') . ' e ON e.id=al.event_id';
            $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
            $ordCols = ['created_at' => 'al.id', 'user_name' => 'al.user_name', 'action' => 'al.action', 'entity' => 'al.entity', 'event_name' => 'e.name1', 'summary' => 'al.summary'];
            $ord = [];
            foreach ($req['order'] as [$n, $dir]) if (isset($ordCols[$n])) $ord[] = $ordCols[$n] . ' ' . $dir;
            $ord[] = 'al.id DESC';
            // „Všetko“ na obrazovke najviac 5 000 riadkov (dt_request), export najviac 100 000
            if ($req['capped']) $req['capped'] = $req['length'] = 2000; // riadky histórie sú ťažké (zmeny) – na obrazovke najviac 2 000
            $len = $req['length'] < 0 ? 100000 : min($req['length'], 100000);
            $total = (int)q('SELECT COUNT(*) FROM ' . t('audit_log'))->fetchColumn();
            $filtered = $where ? (int)q('SELECT COUNT(*)' . $from . $w, $par)->fetchColumn() : $total;
            $data = q('SELECT al.id, al.created_at, al.user_name, al.ip, al.action, al.entity, al.entity_id, al.event_id, al.summary, al.changes, e.name1 AS event_name'
                . $from . $w . ' ORDER BY ' . implode(', ', $ord) . ' LIMIT ' . (int)$req['start'] . ', ' . (int)$len, $par)->fetchAll();
            json_out(['draw' => $req['draw'], 'recordsTotal' => $total, 'recordsFiltered' => $filtered, 'data' => $data, 'capped' => $req['capped'] && $filtered > $req['capped'] ? $req['capped'] : 0]);

        case 'team_attempts':
            // pokusy družstva pre tabuľku na team.php – hľadanie, filtre (aj rozsahy od–do), súhrn a stránkovanie na serveri
            require_once __DIR__ . '/inc/dt.php';
            $st = team_stats_cached(inp_int('team_id'), inp_int('year', 0));
            if (!$st['team']) json_err('Družstvo neexistuje.', 404);
            $fmt = fn($v) => $v === null ? '' : fmt_time($v);
            $cols = [
                'date' => ['text' => fn($r) => $r['date'] . ' ' . date('j. n. Y', strtotime($r['date'])), 'sort' => fn($r) => $r['date'] . sprintf('%09d', $r['id']), 'range' => 'date', 'val' => fn($r) => $r['date']],
                'event' => ['text' => fn($r) => $r['event']],
                'type' => ['text' => fn($r) => (string)$r['type'] . ($r['competitive'] ? '' : ' mimo súťaž')],
                'squad' => ['text' => fn($r) => $r['squad']],
                'cat' => ['text' => fn($r) => $r['cat'], 'exact' => true, 'sort' => fn($r) => $r['cat_sort']],
                'final' => ['text' => fn($r) => $fmt($r['final']), 'sort' => fn($r) => $r['final'] ?? 9999, 'range' => 'num', 'val' => fn($r) => $r['final'], 'agg' => fn($r) => $r['final']],
                'flag' => ['text' => fn($r) => (string)$r['flag'], 'exact' => true],
                'place' => ['text' => fn($r) => $r['place'] ? (string)$r['place'] : '', 'sort' => fn($r) => $r['place'] ?: 999, 'range' => 'num', 'val' => fn($r) => $r['place'] ?: null, 'agg' => fn($r) => $r['place'] ?: null],
                'league_points' => ['text' => fn($r) => $r['league_points'] !== null ? (string)$r['league_points'] : '', 'sort' => fn($r) => $r['league_points'] ?? -1, 'range' => 'num', 'val' => fn($r) => $r['league_points'], 'agg' => fn($r) => $r['league_points']],
            ];
            foreach (time_types() as $tt) {
                $tid = (int)$tt['id'];
                $cols['t' . $tid] = ['text' => fn($r) => $fmt($r['times'][$tid] ?? null), 'sort' => fn($r) => $r['times'][$tid] ?? 9999, 'range' => 'num', 'val' => fn($r) => $r['times'][$tid] ?? null, 'agg' => fn($r) => $r['times'][$tid] ?? null];
            }
            $out = dt_array($st['rows'], $cols, dt_request());
            foreach ($out['data'] as &$r) { foreach (time_types() as $tt) $r['t' . (int)$tt['id']] = $r['times'][$tt['id']] ?? null; unset($r['times']); }
            unset($r);
            json_out($out);

        /* ---------------- ČLENOVIA DRUŽSTIEV (prístup k neverejným tréningom) ---------------- */
        case 'team_members':
            need_admin();
            $tid = inp_int('team_id');
            json_out(['ok' => true, 'data' => q('SELECT u.id, u.username, u.name, tm.created_at FROM ' . t('team_members') . ' tm JOIN ' . t('users') . ' u ON u.id=tm.user_id
                WHERE tm.team_id=? ORDER BY COALESCE(NULLIF(u.name, ""), u.username)', [$tid])->fetchAll()]);

        case 'team_member_candidates':
            need_admin();
            $tid = inp_int('team_id');
            $term = mb_substr(trim(inp_str('q', '')), 0, 40);
            if (mb_strlen($term) < 2) json_out(['ok' => true, 'data' => []]);
            $rows = q('SELECT u.id, u.username, u.name FROM ' . t('users') . ' u WHERE u.active=1
                AND u.id NOT IN (SELECT user_id FROM ' . t('team_members') . ' WHERE team_id=?)
                AND (u.username LIKE ? OR u.name LIKE ? OR u.email LIKE ?) ORDER BY COALESCE(NULLIF(u.name, ""), u.username) LIMIT 15',
                [$tid, dt_like_esc($term), dt_like_esc($term), dt_like_esc($term)])->fetchAll();
            json_out(['ok' => true, 'data' => $rows]);

        case 'team_member_add':
        case 'team_member_remove':
            need_admin();
            $tid = inp_int('team_id'); $uid = inp_int('user_id');
            $team = q('SELECT id, name FROM ' . t('teams') . ' WHERE id=?', [$tid])->fetch();
            $usr = q('SELECT id, username, name FROM ' . t('users') . ' WHERE id=?', [$uid])->fetch();
            if (!$team || !$usr) json_err('Družstvo alebo používateľ neexistuje.', 404);
            $who = $usr['name'] ?: $usr['username'];
            if ($action === 'team_member_add') {
                $n = q('INSERT IGNORE INTO ' . t('team_members') . ' (team_id, user_id) VALUES (?,?)', [$tid, $uid])->rowCount();
                person_for_user($uid); // hneď sa ponúka v dochádzke
                if ($n) audit('create', 'team_members', $tid, null, null, ['user' => $who], 'Člen družstva ' . $team['name'] . ': ' . $who);
            } else {
                $n = q('DELETE FROM ' . t('team_members') . ' WHERE team_id=? AND user_id=?', [$tid, $uid])->rowCount();
                if ($n) audit('delete', 'team_members', $tid, null, ['user' => $who], null, 'Odobratý člen družstva ' . $team['name'] . ': ' . $who);
            }
            json_out(['ok' => true]);

        /* ---------------- ZÁLOHA DATABÁZY ---------------- */
        case 'db_backup':
            need_admin();
            require __DIR__ . '/inc/backup.php';
            $f = db_backup_create();
            audit('backup', 'database', null, null, null, null, 'Záloha databázy: ' . basename($f));
            json_out(['ok' => true, 'file' => basename($f), 'list' => db_backup_list()]);

        case 'db_backup_list':
            need_admin();
            require __DIR__ . '/inc/backup.php';
            json_out(['ok' => true, 'list' => db_backup_list()]);

        case 'system_reset':
            // úplný reštart: slovo na potvrdenie + heslo, potom overená záloha a prázdne tabuľky (inc/reset.php)
            $u = need_admin();
            require __DIR__ . '/inc/reset.php';
            if (inp_str('confirm') !== RESET_WORD) json_err('Na potvrdenie napíš ' . RESET_WORD . '.');
            if (rate_limited('reset', 20, 15, $u['username'], 6)) json_err('Príliš veľa neúspešných pokusov. Skús to znova o 15 minút.', 429);
            if (!password_verify(inp_str('password'), (string)q('SELECT password_hash FROM ' . t('users') . ' WHERE id=?', [$u['id']])->fetchColumn())) {
                rate_hit('reset', $u['username']);
                usleep(700000);
                json_err('Nesprávne heslo. Nič sa nezmazalo.', 403);
            }
            $r = system_reset((int)$u['id']);
            audit('reset', 'database', null, null, null, null, 'Úplný reštart systému. Pôvodné údaje: ' . $r['backup']);
            json_out(['ok' => true] + $r);

        /* ---------------- VEREJNÉ VÝSTUPY ---------------- */
        case 'events_public':
            [$vis] = event_visible_sql('e');
            json_out(['ok' => true, 'data' => q('SELECT e.id, e.name1, e.name2, e.event_date, e.place, et.name AS type_name FROM ' . t('events') . ' e LEFT JOIN ' . t('event_types') . ' et ON et.id=e.event_type_id WHERE ' . $vis . ' ORDER BY e.event_date DESC, e.id DESC LIMIT 200')->fetchAll()]);

        case 'results':
            $res = event_results_for_viewer(inp_int('event_id'));
            if (!empty($res['denied'])) json_err('Neverejná udalosť.', 403);
            if (!$res['event']) json_err('Udalosť neexistuje.', 404);
            foreach ($res['groups'] as &$g) $g['rows'] = array_map('attempt_row_out', $g['rows']);
            unset($g);
            $res['non_competitive'] = array_map('attempt_row_out', $res['non_competitive']);
            $res['time_types'] = time_types();
            json_out(['ok' => true] + $res);

        case 'live':
        case 'overlay':
            $eid = inp_int('event_id');
            $res = event_results_for_viewer($eid);
            if (!empty($res['denied'])) json_err('Neverejná udalosť.', 403);
            if (!$res['event']) json_err('Udalosť neexistuje.', 404);
            $ev = $res['event'];
            $stamp = md5(json_encode([$res, $ev['base_attempt_id'], $ev['last_attempt_id'], $ev['live_config'], $action === 'live' ? can_edit_event($eid) : 0]));
            // nič sa nezmenilo – pošli iba krátku odpoveď (live sa obnovuje každých pár sekúnd)
            if (inp_str('stamp', '') === $stamp) json_out(['ok' => true, 'same' => true, 'stamp' => $stamp]);
            $all = viewer_filter_attempts(event_attempts($eid), $res['access']);
            $cfg = live_sanitize(json_decode((string)$ev['live_config'], true) ?: []);
            $baseId = $ev['base_attempt_id'] ? (int)$ev['base_attempt_id'] : null;
            $find = function (?int $id) use ($res, $all) {
                if (!$id) return null;
                $f = find_in_results($res, $id);
                if ($f) {
                    [$g, $r] = $f;
                    $r = attempt_row_out($r);
                    $r['group_name'] = $g['sex_name'] . ' – ' . $g['categ_name'];
                    $r['group_count'] = count(array_filter($g['rows'], fn($x) => $x['ranked']));
                    return $r;
                }
                foreach ($all as $a) if ((int)$a['id'] === $id) { $a = attempt_row_out($a); $a['place'] = null; $a['group_name'] = 'mimo súťaž'; return $a; }
                return null;
            };
            $out = [
                'ok' => true,
                'event' => ['id' => $ev['id'], 'name1' => $ev['name1'], 'name2' => $ev['name2'], 'event_date' => $ev['event_date'], 'place' => $ev['place'], 'league' => $ev['league_name'] ? $ev['league_name'] . ' ' . $ev['season_year'] : null],
                'config' => $cfg,
                'time_types' => time_types(),
                'base' => $find($baseId),
                'last' => $find($ev['last_attempt_id'] ? (int)$ev['last_attempt_id'] : null),
                'next' => array_map(fn($a) => $find((int)$a['id']), next_attempts($all, $baseId, 3)),
                'stamp' => $stamp,
            ];
            if ($action === 'live') {
                foreach ($res['groups'] as &$g) $g['rows'] = array_map('attempt_row_out', $g['rows']);
                unset($g);
                $out['groups'] = $res['groups'];
                $out['start_list'] = array_map('attempt_row_out', $all);
                $out['can_edit'] = can_edit_event($eid);
                $out['csrf'] = current_user() ? csrf_token() : null;
            }
            json_out($out);

        case 'league':
            $sid = inp_int('season_id');
            if (!$sid) $sid = (int)q('SELECT id FROM ' . t('league_seasons') . ' ORDER BY active DESC, year DESC, id DESC LIMIT 1')->fetchColumn();
            $st = league_standings($sid);
            $st['seasons'] = q('SELECT ls.id, CONCAT(l.name, " ", ls.year) AS text FROM ' . t('league_seasons') . ' ls LEFT JOIN ' . t('leagues') . ' l ON l.id=ls.league_id ORDER BY ls.year DESC, ls.id DESC')->fetchAll();
            json_out(['ok' => true] + $st);

        /* ---------------- AUTOUPDATE ---------------- */
        case 'update_check':
            need_admin();
            require __DIR__ . '/inc/updater.php';
            json_out(['ok' => true] + updater_check());

        case 'update_run':
            need_admin();
            require __DIR__ . '/inc/updater.php';
            json_out(['ok' => true] + updater_run());

        case 'migrate':
            need_admin();
            json_out(['ok' => true, 'done' => schema_migrate(), 'schema' => schema_version()]);

        default:
            // dochádzka a členovia (att_*, person*, párovanie účtov)
            if (preg_match('/^(att_|persons?_|accounts_list$|account_(suggest|state)$)/', $action)) {
                require __DIR__ . '/inc/attendance_api.php';
                attendance_api($action);
            }
            json_err('Neznáma akcia.', 404);
    }
} catch (PDOException $e) {
    if (db()->inTransaction()) db()->rollBack();
    error_log('[firesport_v3] ' . $e->getMessage());
    json_err(cfg('debug') ? $e->getMessage() : 'Chyba databázy.' . (str_contains($e->getMessage(), 'Duplicate') ? ' Záznam už existuje.' : ''), 500);
} catch (RuntimeException $e) {
    // očakávané chyby (validácia) – správa je určená používateľovi
    json_err($e->getMessage(), 400);
} catch (Throwable $e) {
    error_log('[firesport_v3] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    json_err(cfg('debug') ? $e->getMessage() : 'Nastala chyba servera.', 500);
}
