<?php
/**
 * Dochádzka a členovia.
 *
 * Kto čo smie:
 *  - Dochádzku udalosti zapisuje jej autor, administrátor, správca dochádzky pridaný autorom (attendance_managers)
 *    a používateľ s právom „Správa dochádzky“ (users.can_attendance, prideľuje administrátor).
 *  - Osobné údaje a foto člena ('full'): on sám (prepojený účet), administrátor a – iba kým člen nemá účet – ten, kto ho založil.
 *  - Správca dochádzky vidí ('basic') meno, družstvá a dochádzku iba z udalostí, ktoré smie spravovať. Kontakty nikdy.
 *  - Osobné údaje a fotky sú v databáze šifrované (AES-256-GCM), kľúč je mimo databázy.
 */

const ATT_STATUSES = ['present' => 'Účasť', 'late' => 'Neskoro', 'excused' => 'Ospravedlnené', 'absent' => 'Neúčasť'];
/** Osobné údaje člena: kľúč => [názov, max. dĺžka] */
const PERSON_FIELDS = [
    'birth_date' => ['Dátum narodenia', 10], 'phone' => ['Telefón', 32], 'email' => ['E-mail', 190], 'address' => ['Adresa', 255],
    'emergency_name' => ['Kontakt v núdzi – meno', 128], 'emergency_phone' => ['Kontakt v núdzi – telefón', 32], 'shirt' => ['Veľkosť oblečenia', 16],
];

/* ---------- práva ---------- */

/** Právo spravovať dochádzku všetkých udalostí (administrátor alebo pridelené administrátorom) */
function attendance_all(): bool
{
    static $cache = [];
    $u = current_user();
    if (!$u) return false;
    if ($u['role'] === 'admin') return true;
    $id = (int)$u['id'];
    if (!isset($cache[$id])) {
        try { $cache[$id] = (bool)q('SELECT can_attendance FROM ' . t('users') . ' WHERE id=?', [$id])->fetchColumn(); }
        catch (Throwable $e) { $cache[$id] = false; }
    }
    return $cache[$id];
}

/** SQL podmienka „aktuálny používateľ smie spravovať dochádzku udalosti“ (bez kontroly, či druh dochádzku sleduje) */
function attendance_manage_sql(string $a = 'e'): string
{
    $u = current_user();
    if (!$u) return '0';
    if (attendance_all()) return '1';
    $uid = (int)$u['id'];
    return '(' . $a . '.created_by=' . $uid . ' OR EXISTS (SELECT 1 FROM ' . t('attendance_managers') . ' am WHERE am.event_id=' . $a . '.id AND am.user_id=' . $uid . '))';
}

function attendance_tracked_sql(string $a = 'e'): string
{
    return 'EXISTS (SELECT 1 FROM ' . t('event_types') . ' att WHERE att.id=' . $a . '.event_type_id AND att.track_attendance=1)';
}

function can_manage_attendance(int $eventId): bool
{
    if (!current_user()) return false;
    try {
        return (bool)q('SELECT 1 FROM ' . t('events') . ' e WHERE e.id=? AND ' . attendance_tracked_sql() . ' AND ' . attendance_manage_sql(), [$eventId])->fetchColumn();
    } catch (Throwable $e) { return false; }
}

/** Spravuje používateľ dochádzku aspoň jednej udalosti? (zobrazenie položky v menu a prehľadu) */
function is_attendance_manager(): bool
{
    static $r = null;
    if ($r !== null) return $r;
    if (!current_user()) return $r = false;
    if (attendance_all()) return $r = true;
    try { return $r = (bool)q('SELECT 1 FROM ' . t('events') . ' e WHERE ' . attendance_tracked_sql() . ' AND ' . attendance_manage_sql() . ' LIMIT 1')->fetchColumn(); }
    catch (Throwable $e) { return $r = false; }
}

/** Členovia, ktorých daní používatelia poznajú: založili ich, sú s nimi v družstve alebo sú v dochádzke, ktorú spravujú (alias p) */
function person_scope_sql(array $uids): string
{
    $in = implode(',', array_map('intval', $uids)) ?: '0';
    $my = '(SELECT mt.team_id FROM ' . t('person_teams') . ' mt JOIN ' . t('persons') . ' mp ON mp.id=mt.person_id WHERE mp.active=1 AND mp.user_id IN (' . $in . '))';
    return '(p.created_by IN (' . $in . ') OR p.user_id IN (' . $in . ')'
        . ' OR p.id IN (SELECT pt.person_id FROM ' . t('person_teams') . ' pt WHERE pt.team_id IN ' . $my . ')'
        . ' OR p.id IN (SELECT ax.person_id FROM ' . t('attendance') . ' ax JOIN ' . t('events') . ' ex ON ex.id=ax.event_id WHERE ex.created_by IN (' . $in . ')'
        . ' OR ex.id IN (SELECT am2.event_id FROM ' . t('attendance_managers') . ' am2 WHERE am2.user_id IN (' . $in . '))))';
}

function person_viewer_scope_sql(): string
{
    $u = current_user();
    if (!$u) return '0';
    return attendance_all() ? '1' : person_scope_sql([(int)$u['id']]);
}

function person_row(int $id): ?array
{
    return q('SELECT p.id, p.user_id, p.created_by, p.active, p.name AS own_name, COALESCE(NULLIF(u.name,""), p.name) AS name, u.username
        FROM ' . t('persons') . ' p LEFT JOIN ' . t('users') . ' u ON u.id=p.user_id WHERE p.id=?', [$id])->fetch() ?: null;
}

/** 'full' = aj osobné údaje, 'basic' = meno a dochádzka zo spravovaných udalostí, 'none' */
function person_access(array $p): string
{
    $u = current_user();
    if (!$u) return 'none';
    $uid = (int)$u['id'];
    if ($u['role'] === 'admin') return 'full';
    if ($p['user_id'] !== null) { if ((int)$p['user_id'] === $uid) return 'full'; }
    elseif ((int)$p['created_by'] === $uid) return 'full';
    if (!is_attendance_manager()) return 'none';
    return q('SELECT 1 FROM ' . t('persons') . ' p WHERE p.id=? AND ' . person_viewer_scope_sql(), [(int)$p['id']])->fetchColumn() ? 'basic' : 'none';
}

/** Ktorých členov fotku smie aktuálny používateľ vidieť: plný prístup, právo na všetku dochádzku alebo spoločné družstvo */
function person_photo_allowed(array $ids): array
{
    $u = current_user();
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$u || !$ids) return [];
    if (attendance_all()) return $ids;
    $uid = (int)$u['id'];
    $my = '(SELECT mt.team_id FROM ' . t('person_teams') . ' mt JOIN ' . t('persons') . ' mp ON mp.id=mt.person_id WHERE mp.active=1 AND mp.user_id=' . $uid . ')';
    return array_map('intval', q('SELECT p.id FROM ' . t('persons') . ' p WHERE p.id IN (' . implode(',', $ids) . ') AND (p.user_id=' . $uid
        . ' OR (p.user_id IS NULL AND p.created_by=' . $uid . ')'
        . ' OR p.id IN (SELECT pt.person_id FROM ' . t('person_teams') . ' pt WHERE pt.team_id IN ' . $my . '))')->fetchAll(PDO::FETCH_COLUMN));
}

/* ---------- šifrovanie osobných údajov ---------- */

/** Kľúč: config.local.php 'data_key' (64 hex), inak var/person-key.php (vytvorí sa sám pri prvom uložení) */
function person_key(bool $create = false): string
{
    static $key = null;
    if ($key !== null) return $key;
    $hex = (string)cfg('data_key', '');
    $file = APP_ROOT . '/var/person-key.php';
    if ($hex === '' && is_file($file)) $hex = (string)(require $file);
    if ($hex === '') {
        if (!$create) throw new RuntimeException('Chýba kľúč k osobným údajom (var/person-key.php).');
        // nový kľúč iba vtedy, keď ešte nič nie je zašifrované – inak by sa staré údaje potichu stratili
        if (q('SELECT 1 FROM ' . t('persons') . ' WHERE private_enc IS NOT NULL LIMIT 1')->fetchColumn() || q('SELECT 1 FROM ' . t('person_photos') . ' LIMIT 1')->fetchColumn()) {
            throw new RuntimeException('Chýba kľúč k osobným údajom (var/person-key.php). Obnov ho zo zálohy.');
        }
        $hex = bin2hex(random_bytes(32));
        $f = @fopen($file, 'x');
        if ($f === false) {
            clearstatcache();
            if (!is_file($file)) throw new RuntimeException('Priečinok var nie je zapisovateľný – kľúč k osobným údajom sa nedá uložiť.');
            usleep(100000); // kľúč práve vytvorila súbežná požiadavka
            $hex = (string)(require $file);
        } else {
            $php = "<?php\n// Kľúč k osobným údajom členov. Zálohuj ho oddelene od databázy, bez neho sa údaje nedajú prečítať.\nreturn '" . $hex . "';\n";
            $ok = fwrite($f, $php) === strlen($php);
            fclose($f);
            @chmod($file, 0600);
            if (!$ok) { @unlink($file); throw new RuntimeException('Kľúč k osobným údajom sa nepodarilo uložiť.'); }
        }
    }
    if (!preg_match('/^[0-9a-f]{64}$/i', $hex)) throw new RuntimeException('Neplatný kľúč k osobným údajom.');
    return $key = hex2bin($hex);
}

/** $ctx (napr. „private:12“) viaže šifrovaný text na konkrétny záznam – nedá sa preniesť k inému členovi */
function person_encrypt(string $plain, string $ctx): string
{
    $iv = random_bytes(12);
    $tag = '';
    $c = openssl_encrypt($plain, 'aes-256-gcm', person_key(true), OPENSSL_RAW_DATA, $iv, $tag, $ctx);
    if ($c === false) throw new RuntimeException('Údaje sa nepodarilo zašifrovať.');
    return 'v1:' . base64_encode($iv . $tag . $c);
}

function person_decrypt(string $enc, string $ctx): string
{
    $raw = strncmp($enc, 'v1:', 3) === 0 ? base64_decode(substr($enc, 3), true) : false;
    $p = $raw !== false && strlen($raw) >= 28 ? openssl_decrypt(substr($raw, 28), 'aes-256-gcm', person_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $ctx) : false;
    if ($p === false) throw new RuntimeException('Osobné údaje sa nedajú prečítať – nesedí kľúč (var/person-key.php).');
    return $p;
}

function person_private(int $id): array
{
    $enc = q('SELECT private_enc FROM ' . t('persons') . ' WHERE id=?', [$id])->fetchColumn();
    $d = $enc ? (array)json_decode(person_decrypt((string)$enc, 'private:' . $id), true) : [];
    $out = [];
    foreach (PERSON_FIELDS as $k => $_) $out[$k] = (string)($d[$k] ?? '');
    return $out;
}

function person_private_save(int $id, array $data): void
{
    $data = array_filter(array_intersect_key($data, PERSON_FIELDS), fn($v) => $v !== '');
    q('UPDATE ' . t('persons') . ' SET private_enc=? WHERE id=?', [$data ? person_encrypt((string)json_encode($data, JSON_UNESCAPED_UNICODE), 'private:' . $id) : null, $id]);
}

/** Overí a upraví zadané osobné údaje (iba známe polia, ktoré prišli) */
function person_private_clean(array $in): array
{
    $out = [];
    foreach (PERSON_FIELDS as $k => [$label, $max]) {
        if (!array_key_exists($k, $in)) continue;
        $v = is_scalar($in[$k]) ? trim((string)$in[$k]) : '';
        if (mb_strlen($v) > $max) throw new RuntimeException('Pole „' . $label . '“ je príliš dlhé.');
        if ($v !== '') {
            if ($k === 'birth_date') {
                if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || $v < '1900-01-01' || $v > date('Y-m-d')) throw new RuntimeException('Neplatný dátum narodenia.');
            }
            if ($k === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Neplatný e-mail.');
            if (($k === 'phone' || $k === 'emergency_phone') && !preg_match('#^\+?[0-9 ()/.-]{5,}$#', $v)) throw new RuntimeException('Neplatné telefónne číslo.');
        }
        $out[$k] = $v;
    }
    return $out;
}

/* ---------- fotky ---------- */

/** Overí obrázok a znovu ho vykreslí (odstráni EXIF vrátane polohy). Vráti [foto, náhľad] ako JPEG data URL. */
function person_photo_process(string $dataUrl): array
{
    if (strlen($dataUrl) > 3000000) throw new RuntimeException('Fotka je príliš veľká.');
    if (!preg_match('#^data:image/(?:png|jpeg|webp);base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) throw new RuntimeException('Neplatná fotka – povolené sú PNG, JPG a WebP.');
    $bin = base64_decode($m[1], true);
    $info = $bin === false ? false : @getimagesizefromstring($bin);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) throw new RuntimeException('Súbor nie je platný obrázok.');
    if ($info[0] < 16 || $info[1] < 16 || $info[0] > 4000 || $info[1] > 4000) throw new RuntimeException('Fotka má nevhodné rozmery.');
    if (!function_exists('imagecreatefromstring')) throw new RuntimeException('Na serveri chýba PHP rozšírenie GD, fotku sa nedá bezpečne spracovať.');
    $src = @imagecreatefromstring($bin);
    if (!$src) throw new RuntimeException('Obrázok sa nepodarilo načítať.');
    $side = min($info[0], $info[1]);
    $make = function (int $size) use ($src, $info, $side): string {
        $size = min($size, $side);
        $dst = imagecreatetruecolor($size, $size);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, intdiv($info[0] - $side, 2), intdiv($info[1] - $side, 2), $size, $size, $side, $side);
        ob_start();
        imagejpeg($dst, null, 85);
        return 'data:image/jpeg;base64,' . base64_encode((string)ob_get_clean());
    };
    return [$make(640), $make(96)];
}

function person_photo(int $id): ?string
{
    $enc = q('SELECT photo_enc FROM ' . t('person_photos') . ' WHERE person_id=?', [$id])->fetchColumn();
    return $enc ? person_decrypt((string)$enc, 'photo:' . $id) : null;
}

/** Malé náhľady (data URL) pre členov, ktorých fotku smie používateľ vidieť */
function person_thumbs(array $ids): array
{
    $ids = person_photo_allowed($ids);
    if (!$ids) return [];
    $out = [];
    foreach (q('SELECT person_id, thumb_enc FROM ' . t('person_photos') . ' WHERE person_id IN (' . implode(',', $ids) . ')')->fetchAll() as $r) {
        try { $out[(int)$r['person_id']] = person_decrypt((string)$r['thumb_enc'], 'thumb:' . $r['person_id']); } catch (Throwable $e) { }
    }
    return $out;
}

function person_photo_store(int $id, string $photo, string $thumb): void
{
    q('INSERT INTO ' . t('person_photos') . ' (person_id, photo_enc, thumb_enc) VALUES (?,?,?) ON DUPLICATE KEY UPDATE photo_enc=VALUES(photo_enc), thumb_enc=VALUES(thumb_enc), updated_at=NOW()',
        [$id, person_encrypt($photo, 'photo:' . $id), person_encrypt($thumb, 'thumb:' . $id)]);
}

/* ---------- členovia ---------- */

/** SQL: účet nemá člena s dochádzkou (prázdna karta z „Môj prehľad“ sa neráta). Zaradenie do družstva označí účet za vyriešený, pozri person_add_teams(). $active = iba aktívne účty */
function account_waiting_sql(string $a = 'u', bool $active = true): string
{
    return '(' . ($active ? $a . '.active=1 AND ' : '') . 'NOT EXISTS (SELECT 1 FROM ' . t('persons') . ' wp JOIN ' . t('attendance') . ' wa ON wa.person_id=wp.id WHERE wp.user_id=' . $a . '.id))';
}

/** Koľko účtov čaká na spárovanie s členom (číslo v menu administrátora) */
function accounts_waiting_count(): int
{
    static $n = null;
    if ($n !== null) return $n;
    try { return $n = (int)q('SELECT COUNT(*) FROM ' . t('users') . ' u WHERE u.member_state=0 AND ' . account_waiting_sql())->fetchColumn(); }
    catch (Throwable $e) { return $n = 0; }
}

/** Karta člena k používateľskému účtu (založí sa pri prvom použití) */
function person_for_user(int $userId): int
{
    $id = q('SELECT id FROM ' . t('persons') . ' WHERE user_id=?', [$userId])->fetchColumn();
    if ($id) return (int)$id;
    q('INSERT IGNORE INTO ' . t('persons') . ' (user_id, name) SELECT id, IF(name<>"", name, username) FROM ' . t('users') . ' WHERE id=?', [$userId]);
    return (int)q('SELECT id FROM ' . t('persons') . ' WHERE user_id=?', [$userId])->fetchColumn();
}

/** Družstvá členov podľa karty. [person_id => [['id','name'], …]] */
function person_teams_map(array $ids): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) return [];
    $in = implode(',', $ids);
    $out = [];
    foreach (q('SELECT pt.person_id, tt.id, tt.name FROM ' . t('person_teams') . ' pt JOIN ' . t('teams') . " tt ON tt.id=pt.team_id WHERE pt.person_id IN ($in) ORDER BY tt.name")->fetchAll() as $r) {
        $out[(int)$r['person_id']][] = ['id' => (int)$r['id'], 'name' => $r['name']];
    }
    return $out;
}

/** Družstvá, do ktorých smie používateľ zaradiť člena (správca všetkého: všetky, inak vlastné) */
function person_assignable_teams(): array
{
    if (attendance_all()) return q('SELECT id, name AS text FROM ' . t('teams') . ' WHERE active=1 ORDER BY name')->fetchAll();
    $ids = viewer_team_ids();
    return $ids ? q('SELECT id, name AS text FROM ' . t('teams') . ' WHERE id IN (' . implode(',', $ids) . ') ORDER BY name')->fetchAll() : [];
}

/** Predvolené družstvo novej udalosti: z poslednej vlastnej udalosti, inak prvé vlastné družstvo (0 = žiadne) */
function event_default_team(): int
{
    $u = current_user();
    if (!$u) return 0;
    $may = array_map('intval', array_column(person_assignable_teams(), 'id'));
    $last = (int)q('SELECT team_id FROM ' . t('events') . ' WHERE created_by=? AND team_id IS NOT NULL ORDER BY id DESC LIMIT 1', [(int)$u['id']])->fetchColumn();
    foreach (array_merge([$last], viewer_team_ids()) as $id) if (in_array($id, $may, true)) return $id;
    return 0;
}

/** Ponuka družstiev pri udalosti: prideliteľné (vlastné prvé) a tie, ktoré už vlastné udalosti majú */
function event_team_options(): array
{
    $u = current_user();
    if (!$u) return [];
    $own = implode(',', viewer_team_ids()) ?: '0';
    $w = attendance_all() ? 'tt.active=1 OR tt.id IN (SELECT e.team_id FROM ' . t('events') . ' e WHERE e.team_id IS NOT NULL)'
        : 'tt.id IN (' . $own . ') OR tt.id IN (SELECT e.team_id FROM ' . t('events') . ' e WHERE e.team_id IS NOT NULL AND e.created_by=' . (int)$u['id'] . ')';
    return q('SELECT tt.id, tt.name AS text FROM ' . t('teams') . ' tt WHERE ' . $w . ' ORDER BY (tt.id IN (' . $own . ')) DESC, tt.name')->fetchAll();
}

/** Pridá člena do družstiev. Ak má účet, je tým vyriešené aj jeho párovanie. Vráti počet nových zaradení. */
function person_add_teams(int $pid, array $ids): int
{
    $n = 0;
    foreach ($ids as $tid) $n += q('INSERT IGNORE INTO ' . t('person_teams') . ' (person_id, team_id) VALUES (?,?)', [$pid, (int)$tid])->rowCount();
    if ($ids) q('UPDATE ' . t('users') . ' u JOIN ' . t('persons') . ' p ON p.user_id=u.id SET u.member_state=1 WHERE p.id=?', [$pid]);
    return $n;
}

/** Zaradí člena bez družstva do daného družstva; členovi, ktorý už družstvo má, nič nemení. Vráti názov družstva alebo ''. */
function person_first_team(int $pid, int $teamId): string
{
    if (!$pid || !$teamId || q('SELECT 1 FROM ' . t('person_teams') . ' WHERE person_id=? LIMIT 1', [$pid])->fetchColumn()) return '';
    $name = (string)q('SELECT name FROM ' . t('teams') . ' WHERE id=?', [$teamId])->fetchColumn();
    if ($name !== '') person_add_teams($pid, [$teamId]);
    return $name;
}

function person_clean_name($v): string
{
    $v = trim((string)preg_replace('/[\s\p{C}]+/u', ' ', is_scalar($v) ? (string)$v : ''));
    if (mb_strlen($v) < 2 || mb_strlen($v) > 128) throw new RuntimeException('Meno musí mať 2 až 128 znakov.');
    return $v;
}

/** Zlúči kartu $from do $into (dochádzka, družstvá, chýbajúce osobné údaje, foto). $preferFrom = pri rozdiele platia údaje z $from. */
function person_merge(int $from, int $into, bool $preferFrom = false): void
{
    if ($from === $into) return;
    $a = person_private($into); $b = person_private($from);
    $m = [];
    foreach ($a as $k => $v) $m[$k] = $preferFrom ? ($b[$k] !== '' ? $b[$k] : $v) : ($v !== '' ? $v : $b[$k]);
    if ($m !== $a) person_private_save($into, $m);
    $hasInto = (bool)q('SELECT 1 FROM ' . t('person_photos') . ' WHERE person_id=?', [$into])->fetchColumn();
    if (($preferFrom || !$hasInto) && ($ph = person_photo($from)) !== null) {
        $th = person_decrypt((string)q('SELECT thumb_enc FROM ' . t('person_photos') . ' WHERE person_id=?', [$from])->fetchColumn(), 'thumb:' . $from);
        person_photo_store($into, $ph, $th);
    }
    q('INSERT IGNORE INTO ' . t('attendance') . ' (event_id, person_id, status, note, marked_by, marked_at) SELECT event_id, ?, status, note, marked_by, marked_at FROM ' . t('attendance') . ' WHERE person_id=?', [$into, $from]);
    q('INSERT IGNORE INTO ' . t('person_teams') . ' (person_id, team_id) SELECT ?, team_id FROM ' . t('person_teams') . ' WHERE person_id=?', [$into, $from]);
    person_remove($from);
}

function person_remove(int $id): void
{
    foreach (['attendance', 'person_teams', 'person_photos'] as $tb) q('DELETE FROM ' . t($tb) . ' WHERE person_id=?', [$id]);
    q('DELETE FROM ' . t('persons') . ' WHERE id=?', [$id]);
}

/** Zmazanie účtu: dochádzka ostane pod menom, osobné údaje a foto sa vymažú (inak by sa k nim dostal zakladateľ karty) */
function person_detach_user(int $userId): void
{
    $p = q('SELECT p.id, COALESCE(NULLIF(u.name,""), p.name) AS name FROM ' . t('persons') . ' p LEFT JOIN ' . t('users') . ' u ON u.id=p.user_id WHERE p.user_id=?', [$userId])->fetch();
    if ($p) {
        q('DELETE FROM ' . t('person_photos') . ' WHERE person_id=?', [$p['id']]);
        q('UPDATE ' . t('persons') . ' SET user_id=NULL, private_enc=NULL, active=0, name=? WHERE id=?', [mb_substr($p['name'], 0, 128), $p['id']]);
    }
    q('DELETE FROM ' . t('attendance_managers') . ' WHERE user_id=?', [$userId]);
}

/* ---------- dochádzka člena ---------- */

/** Záznamy dochádzky člena viditeľné pre aktuálneho používateľa, najnovšie prvé */
function person_attendance_rows(int $pid, string $access): array
{
    if ($access === 'none') return [];
    [$vis] = event_visible_sql('e');
    $rows = q('SELECT e.id AS event_id, e.event_date AS date, e.name1, e.name2, e.place, COALESCE(et.name,"") AS type, a.status, a.note, (' . $vis . ') AS vis
        FROM ' . t('attendance') . ' a JOIN ' . t('events') . ' e ON e.id=a.event_id LEFT JOIN ' . t('event_types') . ' et ON et.id=e.event_type_id
        WHERE a.person_id=?' . ($access === 'full' ? '' : ' AND ' . attendance_manage_sql()) . ' ORDER BY e.event_date DESC, e.id DESC', [$pid])->fetchAll();
    $best = [];
    $teams = array_column(person_teams_map([$pid])[$pid] ?? [], 'id');
    if ($rows && $teams) {
        // najlepší čas družstva člena na udalosti – iba tam, kde pokusy smie prihlásený vidieť
        $mine = viewer_team_ids();
        $u = current_user(); $uid = (int)$u['id'];
        $ok = $u['role'] === 'admin' ? '1' : '(' . event_public_sql('e') . ' OR e.created_by=' . $uid . ' OR EXISTS (SELECT 1 FROM ' . t('event_editors') . ' ee WHERE ee.event_id=e.id AND ee.user_id=' . $uid . ')'
            . ($mine ? ' OR t.team_id IN (' . implode(',', $mine) . ')' : '') . ')';
        $best = array_column(q('SELECT t.event_id, MIN(t.final_time) AS best FROM ' . t('attempts') . ' t JOIN ' . t('events') . ' e ON e.id=t.event_id JOIN ' . t('flag_types') . ' f ON f.id=t.flag_type_id AND f.is_valid=1
            WHERE t.final_time IS NOT NULL AND t.team_id IN (' . implode(',', $teams) . ') AND t.event_id IN (' . implode(',', array_map(fn($r) => (int)$r['event_id'], $rows)) . ') AND ' . $ok . ' GROUP BY t.event_id')->fetchAll(), 'best', 'event_id');
    }
    return array_map(fn($r) => ['event_id' => (int)$r['event_id'], 'date' => $r['date'], 'event' => trim($r['name1'] . ($r['name2'] !== '' ? ' – ' . $r['name2'] : '')), 'type' => $r['type'], 'place' => $r['place'],
        'status' => $r['status'], 'status_label' => ATT_STATUSES[$r['status']] ?? '', 'note' => $r['note'], 'vis' => (bool)$r['vis'],
        'best' => in_array($r['status'], ['present', 'late'], true) && isset($best[$r['event_id']]) ? (float)$best[$r['event_id']] : null], $rows);
}

/** Súhrn dochádzky: počty, %, séria účastí, mesiace a druhy (udalosti do dneška) */
function attendance_summary(array $rows): array
{
    $zero = array_fill_keys(array_keys(ATT_STATUSES), 0);
    $s = ['total' => 0, 'counts' => $zero, 'pct' => null, 'streak' => 0, 'best' => null, 'months' => [], 'types' => []];
    $run = true;
    foreach ($rows as $r) { // najnovšie prvé
        if ($r['date'] > date('Y-m-d')) continue;
        $st = $r['status'];
        $s['total']++; $s['counts'][$st]++;
        $in = $st === 'present' || $st === 'late';
        if ($run && $in) $s['streak']++; else $run = false;
        if ($r['best'] !== null && ($s['best'] === null || $r['best'] < $s['best']['v'])) $s['best'] = ['v' => $r['best'], 'event' => $r['event'], 'date' => $r['date']];
        $m = substr($r['date'], 0, 7);
        $s['months'][$m] = $s['months'][$m] ?? $zero; $s['months'][$m][$st]++;
        $k = $r['type'] !== '' ? $r['type'] : 'Bez druhu';
        $s['types'][$k] = $s['types'][$k] ?? ['total' => 0, 'in' => 0];
        $s['types'][$k]['total']++; if ($in) $s['types'][$k]['in']++;
    }
    if ($s['total']) $s['pct'] = (int)round(100 * ($s['counts']['present'] + $s['counts']['late']) / $s['total']);
    ksort($s['months']); ksort($s['types']);
    return $s;
}
