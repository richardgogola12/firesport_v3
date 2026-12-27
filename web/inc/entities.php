<?php
/**
 * Definície číselníkov / entít pre generický CRUD (DataTables + inline edit + modal).
 * type: text, int, number, bool, select, date, time, textarea, password
 */

function entities(): array
{
    $colors = [
        ['id' => 'success', 'text' => 'zelená'], ['id' => 'danger', 'text' => 'červená'],
        ['id' => 'warning', 'text' => 'žltá'], ['id' => 'secondary', 'text' => 'sivá'],
        ['id' => 'primary', 'text' => 'modrá'], ['id' => 'info', 'text' => 'tyrkysová'], ['id' => 'dark', 'text' => 'čierna'],
    ];
    return [
        'teams' => [
            'title' => 'Družstvá', 'desc' => 'Zbory a družstvá, ktoré štartujú na súťažiach', 'icon' => 'people', 'access' => 'admin', 'order' => 'name',
            'fields' => [
                'name' => ['label' => 'Názov', 'type' => 'text', 'required' => true],
                'city' => ['label' => 'Obec', 'type' => 'text'],
                'short_name' => ['label' => 'Skratka', 'type' => 'text'],
                'active' => ['label' => 'Aktívne', 'type' => 'bool', 'default' => 1],
            ],
        ],
        'event_types' => [
            'title' => 'Druhy udalostí', 'desc' => 'Súťaž, tréning a ďalšie typy udalostí', 'icon' => 'calendar-event', 'access' => 'admin', 'order' => 'sort_order, name',
            'fields' => [
                'name' => ['label' => 'Názov', 'type' => 'text', 'required' => true],
                'is_private' => ['label' => 'Neverejné (vidia iba členovia družstiev)', 'type' => 'bool', 'default' => 0],
                'track_attendance' => ['label' => 'Sledovať dochádzku', 'type' => 'bool', 'default' => 0],
                'sort_order' => ['label' => 'Poradie', 'type' => 'int', 'default' => 0],
            ],
        ],
        'time_types' => [
            'title' => 'Druhy časov', 'desc' => 'Terče, z ktorých sa počíta výsledný čas (LP, PP)', 'icon' => 'stopwatch', 'access' => 'admin', 'order' => 'sort_order, code',
            'fields' => [
                'code' => ['label' => 'Kód', 'type' => 'text', 'required' => true],
                'name' => ['label' => 'Názov', 'type' => 'text'],
                'sort_order' => ['label' => 'Poradie', 'type' => 'int', 'default' => 0],
            ],
        ],
        'sex_types' => [
            'title' => 'Pohlavie', 'desc' => 'Muži, ženy – delenie výsledkov', 'icon' => 'gender-ambiguous', 'access' => 'admin', 'order' => 'sort_order, code',
            'fields' => [
                'code' => ['label' => 'Kód', 'type' => 'text', 'required' => true],
                'name' => ['label' => 'Názov', 'type' => 'text'],
                'sort_order' => ['label' => 'Poradie', 'type' => 'int', 'default' => 0],
            ],
        ],
        'categ_types' => [
            'title' => 'Kategórie', 'desc' => 'Šport, klasika – delenie výsledkov', 'icon' => 'tags', 'access' => 'admin', 'order' => 'sort_order, code',
            'fields' => [
                'code' => ['label' => 'Kód', 'type' => 'text', 'required' => true],
                'name' => ['label' => 'Názov', 'type' => 'text'],
                'sort_order' => ['label' => 'Poradie', 'type' => 'int', 'default' => 0],
            ],
        ],
        'flag_types' => [
            'title' => 'Verdikty (flagy)', 'desc' => 'Stav pokusu: nebežali, úspešný, diskvalifikácia, nedokončený', 'icon' => 'flag', 'access' => 'admin', 'order' => 'sort_order, code',
            'fields' => [
                'code' => ['label' => 'Kód', 'type' => 'text', 'required' => true],
                'name' => ['label' => 'Názov', 'type' => 'text'],
                'is_valid' => ['label' => 'Platný čas (do poradia)', 'type' => 'bool', 'default' => 0],
                'is_pending' => ['label' => 'Ešte nebežali', 'type' => 'bool', 'default' => 0],
                'color' => ['label' => 'Farba', 'type' => 'select', 'options' => $colors, 'default' => 'secondary'],
                'sort_order' => ['label' => 'Poradie', 'type' => 'int', 'default' => 0],
            ],
        ],
        'leagues' => [
            'title' => 'Ligy', 'desc' => 'Ligové súťaže', 'icon' => 'trophy', 'access' => 'admin', 'order' => 'name',
            'fields' => [
                'name' => ['label' => 'Názov', 'type' => 'text', 'required' => true],
                'short_name' => ['label' => 'Skratka', 'type' => 'text'],
                'logo' => ['label' => 'Logo', 'type' => 'image'],
            ],
        ],
        'league_seasons' => [
            'title' => 'Ligové ročníky', 'desc' => 'Ročníky líg – nový ročník dostane bodovací kľúč automaticky', 'icon' => 'calendar3', 'access' => 'admin', 'order' => 'year DESC, id DESC',
            'fields' => [
                'league_id' => ['label' => 'Liga', 'type' => 'select', 'ref' => 'SELECT id, name AS text FROM ' . t('leagues') . ' ORDER BY name', 'required' => true],
                'year' => ['label' => 'Rok', 'type' => 'int', 'required' => true, 'default' => (int)date('Y')],
                'name' => ['label' => 'Názov ročníka', 'type' => 'text'],
                'active' => ['label' => 'Aktívny', 'type' => 'bool', 'default' => 1],
            ],
            'after_insert' => function (int $id) {
                // automaticky naplň bodovací kľúč podľa pravidiel PDHL
                foreach (default_points_key() as $place => $pts) {
                    q('INSERT IGNORE INTO ' . t('league_points') . ' (season_id, place, points) VALUES (?,?,?)', [$id, $place, $pts]);
                }
            },
        ],
        'league_points' => [
            'title' => 'Ligové bodovanie', 'desc' => 'Body za miesto, zvlášť pre pohlavie a kategóriu (všetky = spoločný kľúč)', 'icon' => 'list-ol', 'access' => 'admin', 'order' => 'season_id DESC, sex_type_id, categ_type_id, place',
            'fields' => [
                'season_id' => ['label' => 'Ročník', 'type' => 'select', 'ref' => 'SELECT ls.id, CONCAT(l.name, " ", ls.year, IF(ls.name<>"", CONCAT(" – ", ls.name), "")) AS text FROM ' . t('league_seasons') . ' ls LEFT JOIN ' . t('leagues') . ' l ON l.id=ls.league_id ORDER BY ls.year DESC', 'required' => true],
                'sex_type_id' => ['label' => 'Pohlavie', 'type' => 'select', 'ref' => 'SELECT 0 AS id, "všetky" AS text UNION ALL SELECT id, name FROM ' . t('sex_types'), 'required' => true, 'default' => 0],
                'categ_type_id' => ['label' => 'Kategória', 'type' => 'select', 'ref' => 'SELECT 0 AS id, "všetky" AS text UNION ALL SELECT id, name FROM ' . t('categ_types'), 'required' => true, 'default' => 0],
                'place' => ['label' => 'Miesto', 'type' => 'int', 'required' => true],
                'points' => ['label' => 'Body', 'type' => 'number', 'required' => true],
            ],
        ],
        'users' => [
            'title' => 'Používatelia', 'desc' => 'Účty, role a prístupy', 'icon' => 'person-gear', 'access' => 'admin', 'order' => 'username',
            'fields' => [
                'username' => ['label' => 'Prihlasovacie meno', 'type' => 'text', 'required' => true],
                'name' => ['label' => 'Meno', 'type' => 'text'],
                'email' => ['label' => 'E-mail', 'type' => 'text'],
                'role' => ['label' => 'Rola', 'type' => 'select', 'options' => [['id' => 'user', 'text' => 'používateľ'], ['id' => 'admin', 'text' => 'administrátor']], 'default' => 'user'],
                'can_attendance' => ['label' => 'Správa dochádzky (všetky udalosti)', 'type' => 'bool', 'default' => 0],
                'active' => ['label' => 'Aktívny', 'type' => 'bool', 'default' => 1],
                'password' => ['label' => 'Heslo (nové)', 'type' => 'password', 'list' => false, 'column' => 'password_hash'],
                'last_login' => ['label' => 'Posledné prihlásenie', 'type' => 'text', 'readonly' => true],
            ],
        ],
        'events' => [
            'title' => 'Udalosti', 'desc' => 'Súťaže a tréningy – upravovať môžeš iba udalosti, ktoré si založil', 'icon' => 'calendar-week', 'access' => 'user', 'order' => 'event_date DESC, id DESC',
            'owned' => true, // upravovať môže iba autor (created_by) alebo administrátor
            'fields' => [
                'event_date' => ['label' => 'Dátum', 'type' => 'date', 'required' => true, 'default' => date('Y-m-d')],
                'name1' => ['label' => 'Názov 1', 'type' => 'text', 'required' => true],
                'name2' => ['label' => 'Názov 2', 'type' => 'text'],
                'event_type_id' => ['label' => 'Druh', 'type' => 'select', 'ref' => 'SELECT id, name AS text FROM ' . t('event_types') . ' ORDER BY sort_order, name'],
                'team_id' => ['label' => 'Pre družstvo', 'type' => 'select', 'options_fn' => 'event_team_options', 'default_fn' => fn() => event_default_team() ?: null,
                    'hint' => 'Členovia družstva udalosť uvidia, aj keď je neverejná a nemá pokusy. V dochádzke sa ponúknu ich mená.'],
                'league_season_id' => ['label' => 'Ligový ročník', 'type' => 'select', 'ref' => 'SELECT ls.id, CONCAT(l.name, " ", ls.year) AS text FROM ' . t('league_seasons') . ' ls LEFT JOIN ' . t('leagues') . ' l ON l.id=ls.league_id ORDER BY ls.year DESC'],
                'start_time' => ['label' => 'Začiatok', 'type' => 'time', 'list' => false],
                'place' => ['label' => 'Miesto konania', 'type' => 'text'],
                'organizer' => ['label' => 'Usporiadateľ', 'type' => 'text', 'list' => false],
                'entry_fee' => ['label' => 'Štartovné €', 'type' => 'number'],
                'note' => ['label' => 'Poznámka', 'type' => 'textarea', 'list' => false],
            ],
            'before_save' => function (array &$data, ?int $id) {
                if (!$id) $data['created_by'] = current_user()['id'] ?? null;
                // cudzie družstvo smie ostať pri udalosti, ale nie byť nanovo vybrané
                if (!empty($data['team_id']) && !in_array((int)$data['team_id'], array_map('intval', array_column(person_assignable_teams(), 'id')), true)
                    && (!$id || (int)$data['team_id'] !== (int)q('SELECT team_id FROM ' . t('events') . ' WHERE id=?', [$id])->fetchColumn())) {
                    throw new RuntimeException('Udalosť môžeš priradiť iba svojmu družstvu.');
                }
            },
            'before_delete' => function (int $id) {
                q('DELETE at FROM ' . t('attempt_times') . ' at JOIN ' . t('attempts') . ' a ON a.id=at.attempt_id WHERE a.event_id=?', [$id]);
                q('DELETE FROM ' . t('attempts') . ' WHERE event_id=?', [$id]);
                try { q('DELETE FROM ' . t('event_editors') . ' WHERE event_id=?', [$id]); } catch (Throwable $e) { }
                q('DELETE FROM ' . t('attendance') . ' WHERE event_id=?', [$id]);
                q('DELETE FROM ' . t('attendance_managers') . ' WHERE event_id=?', [$id]);
            },
        ],
    ];
}

function entity(string $name): ?array
{
    $e = entities()[$name] ?? null;
    if ($e) $e['name'] = $name;
    return $e;
}

function entity_can(array $e): bool
{
    $u = current_user();
    if (!$u) return false;
    return $e['access'] === 'user' || $u['role'] === 'admin';
}

/** Kontrola vlastníctva záznamu (len pre entity s 'owned') */
function entity_can_row(array $e, int $id): bool
{
    if (empty($e['owned'])) return true;
    $u = current_user();
    if (!$u) return false;
    if ($u['role'] === 'admin') return true;
    $owner = q('SELECT created_by FROM ' . t($e['name']) . ' WHERE id=?', [$id])->fetchColumn();
    return $owner !== false && (int)$owner === (int)$u['id'];
}

function entity_options(array $field): array
{
    if (isset($field['options'])) return $field['options'];
    if (isset($field['options_fn'])) return $field['options_fn']();
    if (isset($field['ref'])) return q($field['ref'])->fetchAll();
    return [];
}

/** Prevedie vstupnú hodnotu podľa typu poľa */
function entity_cast(array $f, $v)
{
    switch ($f['type']) {
        case 'bool':
            return in_array($v, [1, '1', true, 'true', 'on', 'yes'], true) ? 1 : 0;
        case 'int':
            return ($v === '' || $v === null) ? null : (int)$v;
        case 'number':
            if ($v === '' || $v === null) return null;
            return (float)str_replace(',', '.', (string)$v);
        case 'select':
            if ($v === '' || $v === null) return null;
            $ids = array_map('strval', array_column(entity_options($f), 'id'));
            if (!in_array((string)$v, $ids, true)) throw new RuntimeException('Neplatná hodnota v poli „' . $f['label'] . '“.');
            return $v;
        case 'date':
            if ($v === '' || $v === null) return null;
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v)) throw new RuntimeException('Neplatný dátum.');
            return (string)$v;
        case 'time':
            if ($v === '' || $v === null) return null;
            if (!preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', (string)$v)) throw new RuntimeException('Neplatný čas.');
            return (string)$v;
        case 'image':
            // iba bitmapové obrázky ako data URL (žiadne SVG – mohlo by obsahovať skript)
            if ($v === '' || $v === null) return null;
            $v = (string)$v;
            if (strlen($v) > 1000000) throw new RuntimeException('Obrázok je príliš veľký (max. cca 700 kB).');
            if (!preg_match('#^data:image/(png|jpeg|webp);base64,([A-Za-z0-9+/=]+)$#', $v, $mm)) throw new RuntimeException('Neplatný obrázok – povolené sú PNG, JPG a WebP.');
            $bin = base64_decode($mm[2], true);
            if ($bin === false || !@getimagesizefromstring($bin)) throw new RuntimeException('Súbor nie je platný obrázok.');
            return $v;
        case 'password':
            return $v === null ? '' : (string)$v;
        case 'textarea':
            return $v === null ? '' : mb_substr(trim((string)$v), 0, 5000);
        default:
            return $v === null ? '' : mb_substr(trim((string)$v), 0, (int)($f['maxlength'] ?? 160));
    }
}

/**
 * Zoznam záznamov pre CRUD tabuľku – hľadanie, filtre stĺpcov, zoradenie a stránkovanie na serveri.
 * $req = dt_request(); $mine = iba vlastné záznamy (entity s 'owned').
 */
function entity_list(array $e, array $req, bool $mine = false): array
{
    $tbl = t($e['name']);
    $u = current_user();
    $fields = array_filter($e['fields'], fn($f) => ($f['list'] ?? true) !== false && $f['type'] !== 'password');
    $opts = [];
    foreach ($fields as $k => $f) if ($f['type'] === 'select') $opts[$k] = array_column(entity_options($f), 'text', 'id');
    $ownerExpr = '(SELECT IF(ou.name<>"", ou.name, ou.username) FROM ' . t('users') . ' ou WHERE ou.id=x.created_by)';
    $col = fn($k) => 'x.`' . str_replace('`', '', $k) . '`';
    // podmienka „hodnota obsahuje text“ pre jeden stĺpec (pri výberových poliach podľa zobrazeného textu)
    $contains = function (string $k, string $v) use ($fields, $opts, $col, $ownerExpr): array {
        if ($k === '_owner') return [$ownerExpr . ' LIKE ?', [dt_like($v)]];
        $f = $fields[$k];
        switch ($f['type']) {
            case 'select':
                $ids = array_keys(array_filter($opts[$k], fn($t) => mb_stripos((string)$t, $v) !== false));
                if (!$ids) return ['0', []];
                return [$col($k) . ' IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', array_map('strval', $ids)];
            case 'bool':
                $t = mb_strtolower($v);
                if (in_array($t, ['áno', 'ano', '1'], true)) return [$col($k) . '=1', []];
                if (in_array($t, ['nie', '0'], true)) return [$col($k) . '=0', []];
                return ['0', []];
            case 'image':
                return ['0', []];
            case 'date':
                return ['(' . $col($k) . ' LIKE ? OR DATE_FORMAT(' . $col($k) . ', "%e. %c. %Y") LIKE ?)', [dt_like(dt_date_term($v)), dt_like($v)]];
            case 'number':
                return ['(CAST(' . $col($k) . ' AS CHAR) LIKE ? OR REPLACE(CAST(' . $col($k) . ' AS CHAR), ".", ",") LIKE ?)', [dt_like($v), dt_like($v)]];
            default:
                return ['CAST(' . $col($k) . ' AS CHAR) LIKE ?', [dt_like($v)]];
        }
    };
    $where = []; $par = [];
    $base = [];
    if (!empty($e['owned']) && $mine && $u) $base[] = 'x.created_by = ' . (int)$u['id'];
    if ($e['name'] === 'events') $base[] = event_visible_sql('x')[0]; // neverejné tréningy iba pre oprávnených
    $where = $base;
    // filtre v stĺpcoch: výber a áno/nie = presná hodnota, inak „obsahuje“
    foreach ($req['cols'] as $k => $v) {
        if ($k !== '_owner' && !isset($fields[$k])) continue;
        $type = $k === '_owner' ? 'text' : $fields[$k]['type'];
        if ($type === 'select' || $type === 'bool') {
            // viacnásobný výber „a|b|c“
            $vals = array_slice(array_values(array_filter(explode('|', $v), 'strlen')), 0, 50);
            if (!$vals) continue;
            $where[] = $col($k) . ' IN (' . implode(',', array_fill(0, count($vals), '?')) . ')'; array_push($par, ...$vals);
            continue;
        }
        if (in_array($type, ['int', 'number', 'date'], true) && ($rg = dt_range($v, $type === 'date' ? 'date' : 'num')) !== null) {
            [$sq, $sp] = dt_range_sql($col($k), $rg); $where[] = $sq; array_push($par, ...$sp);
            continue;
        }
        [$sq, $sp] = $contains($k, $v); $where[] = $sq; array_push($par, ...$sp);
    }
    // globálne hľadanie: každé slovo musí byť aspoň v jednom stĺpci
    $searchCols = array_keys($fields);
    if (!empty($e['owned'])) $searchCols[] = '_owner';
    foreach (dt_words($req['search']) as $w) {
        $or = [];
        foreach ($searchCols as $k) { [$sq, $sp] = $contains($k, $w); if ($sq !== '0') { $or[] = $sq; array_push($par, ...$sp); } }
        $where[] = $or ? '(' . implode(' OR ', $or) . ')' : '0';
    }
    $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    // zoradenie (výberové polia podľa textu, nie podľa ID)
    $ord = [];
    foreach ($req['order'] as [$k, $dir]) {
        if ($k === '_owner') { $ord[] = $ownerExpr . ' ' . $dir; continue; }
        if (!isset($fields[$k]) || $fields[$k]['type'] === 'image') continue;
        if ($fields[$k]['type'] === 'select') {
            $sorted = $opts[$k]; asort($sorted, SORT_NATURAL | SORT_FLAG_CASE);
            $ids = array_keys($sorted);
            $ord[] = $ids ? 'FIELD(' . $col($k) . ', ' . implode(',', array_map(fn($i) => db()->quote((string)$i), $ids)) . ') ' . $dir : $col($k) . ' ' . $dir;
        } else {
            $ord[] = $col($k) . ' ' . $dir;
        }
    }
    $orderSql = $ord ? implode(', ', $ord) . ', x.id DESC' : preg_replace('/(^|,\s*)([a-z_]+)/', '$1x.$2', $e['order']);
    $total = (int)q('SELECT COUNT(*) FROM ' . $tbl . ' x' . ($base ? ' WHERE ' . implode(' AND ', $base) : ''))->fetchColumn();
    $filtered = count($where) > count($base) ? (int)q('SELECT COUNT(*) FROM ' . $tbl . ' x' . $w, $par)->fetchColumn() : $total;
    $limit = $req['length'] < 0 ? '' : ' LIMIT ' . (int)$req['start'] . ', ' . (int)$req['length'];
    // súhrn číselných stĺpcov za celý filter (nie iba za zobrazenú stranu)
    $agg = [];
    $numF = array_keys(array_filter($fields, fn($f) => $f['type'] === 'number'));
    if ($numF) {
        $sel = implode(', ', array_map(fn($k) => 'COUNT(' . $col($k) . '), SUM(' . $col($k) . '), AVG(' . $col($k) . '), MIN(' . $col($k) . '), MAX(' . $col($k) . ')', $numF));
        $r = q('SELECT ' . $sel . ' FROM ' . $tbl . ' x' . $w, $par)->fetch(PDO::FETCH_NUM);
        foreach ($numF as $i => $k) {
            $o = $i * 5;
            $agg[$k] = ['n' => (int)$r[$o], 'sum' => $r[$o + 1] === null ? null : (float)$r[$o + 1], 'avg' => $r[$o + 2] === null ? null : (float)$r[$o + 2],
                'min' => $r[$o + 3] === null ? null : (float)$r[$o + 3], 'max' => $r[$o + 4] === null ? null : (float)$r[$o + 4]];
        }
    }
    $rows = q('SELECT x.* FROM ' . $tbl . ' x' . $w . ' ORDER BY ' . $orderSql . $limit, $par)->fetchAll();
    return ['draw' => $req['draw'], 'recordsTotal' => $total, 'recordsFiltered' => $filtered, 'data' => entity_rows_out($e, $rows), 'agg' => $agg, 'capped' => $req['capped'] && $filtered > $req['capped'] ? $req['capped'] : 0];
}

/** Doplní k riadkom texty výberových polí, autora a oprávnenia */
function entity_rows_out(array $e, array $rows): array
{
    $maps = [];
    foreach ($e['fields'] as $k => $f) if ($f['type'] === 'select') $maps[$k] = array_column(entity_options($f), 'text', 'id');
    $u = current_user();
    $owners = []; $editorOf = [];
    if (!empty($e['owned']) && $rows) {
        $ids = array_values(array_unique(array_filter(array_map(fn($r) => (int)$r['created_by'], $rows))));
        if ($ids) $owners = array_column(q('SELECT id, IF(name<>"", name, username) AS n FROM ' . t('users') . ' WHERE id IN (' . implode(',', $ids) . ')')->fetchAll(), 'n', 'id');
    }
    if ($e['name'] === 'events' && $u) {
        try { $editorOf = array_flip(array_map('intval', q('SELECT event_id FROM ' . t('event_editors') . ' WHERE user_id=?', [(int)$u['id']])->fetchAll(PDO::FETCH_COLUMN))); } catch (Throwable $ex) { }
    }
    // udalosti, pri ktorých sa sleduje dochádzka a používateľ ju smie zapisovať
    $attOf = [];
    if ($e['name'] === 'events' && $u && $rows) {
        $attOf = array_flip(q('SELECT e.id FROM ' . t('events') . ' e WHERE e.id IN (' . implode(',', array_map(fn($r) => (int)$r['id'], $rows)) . ') AND ' . attendance_tracked_sql() . ' AND ' . attendance_manage_sql())->fetchAll(PDO::FETCH_COLUMN));
    }
    foreach ($rows as &$r) {
        unset($r['password_hash']);
        foreach ($maps as $k => $m) $r[$k . '__label'] = $m[$r[$k]] ?? '';
        if (!empty($e['owned'])) {
            $r['_owner'] = $owners[$r['created_by']] ?? '';
            $r['_can_edit'] = $u && ($u['role'] === 'admin' || (int)$r['created_by'] === (int)$u['id']);
            // interné zaradenie: cudzie družstvo sa bežnému používateľovi neprezradí
            if ($e['name'] === 'events' && !$r['_can_edit'] && $r['team_id__label'] === '') $r['team_id'] = null;
            if ($e['name'] === 'events') $r['_can_attendance'] = isset($attOf[$r['id']]);
            if ($e['name'] === 'events') $r['_can_attempts'] = $r['_can_edit'] || ($u && isset($editorOf[(int)$r['id']]));
        }
    }
    unset($r);
    return $rows;
}

function entity_save(array $e, ?int $id, array $input, bool $partial = false): int
{
    $data = [];
    foreach ($e['fields'] as $k => $f) {
        if (!empty($f['readonly'])) continue;
        if (!array_key_exists($k, $input)) {
            if ($partial || $id) continue;
            if ($f['type'] === 'bool') { $data[$k] = 0; continue; }
            if (isset($f['default_fn'])) { $data[$k] = $f['default_fn'](); }
            elseif (array_key_exists('default', $f)) { $data[$k] = $f['default']; }
            continue;
        }
        $v = entity_cast($f, $input[$k]);
        if ($f['type'] === 'password') {
            if ($v === '') continue;
            if (strlen($v) < 8) throw new RuntimeException('Heslo musí mať aspoň 8 znakov.');
            $data[$f['column']] = password_hash($v, PASSWORD_DEFAULT);
            continue;
        }
        if (!empty($f['required']) && ($v === null || $v === '')) {
            throw new RuntimeException('Pole „' . $f['label'] . '“ je povinné.');
        }
        $data[$k] = $v;
    }
    if ($e['name'] === 'users') {
        if (isset($data['username']) && !preg_match('/^[A-Za-z0-9._-]{3,32}$/', (string)$data['username'])) throw new RuntimeException('Prihlasovacie meno: 3–32 znakov (písmená, čísla, . _ -).');
        if (!empty($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Neplatný e-mail.');
        if (isset($data['role']) && !in_array($data['role'], ['admin', 'user'], true)) throw new RuntimeException('Neplatná rola.');
    }
    if ($e['name'] === 'users' && !$id && empty($data['password_hash'])) {
        throw new RuntimeException('Nový používateľ musí mať heslo.');
    }
    if (isset($e['before_save'])) $e['before_save']($data, $id);
    if (!$data) return (int)$id;
    if ($id) {
        $sets = implode(',', array_map(fn($k) => "`$k`=?", array_keys($data)));
        q('UPDATE ' . t($e['name']) . " SET $sets WHERE id=?", array_merge(array_values($data), [$id]));
        // admin zmenil heslo alebo zablokoval účet → zapamätané zariadenia toho účtu sa odhlásia
        if ($e['name'] === 'users' && (isset($data['password_hash']) || (array_key_exists('active', $data) && !$data['active']))) {
            try { q('DELETE FROM ' . t('remember_tokens') . ' WHERE user_id=?', [$id]); } catch (Throwable $ex) { }
        }
        return $id;
    }
    $cols = implode(',', array_map(fn($k) => "`$k`", array_keys($data)));
    $ph = implode(',', array_fill(0, count($data), '?'));
    q('INSERT INTO ' . t($e['name']) . " ($cols) VALUES ($ph)", array_values($data));
    $newId = (int)db()->lastInsertId();
    if (isset($e['after_insert'])) $e['after_insert']($newId);
    return $newId;
}

function entity_delete(array $e, int $id): void
{
    if ($e['name'] === 'users' && $id === (int)(current_user()['id'] ?? 0)) {
        throw new RuntimeException('Nemôžeš zmazať sám seba.');
    }
    if (isset($e['before_delete'])) $e['before_delete']($id);
    if ($e['name'] === 'users') {
        q('DELETE FROM ' . t('user_ui_state') . ' WHERE user_id=?', [$id]);
        try { q('DELETE FROM ' . t('remember_tokens') . ' WHERE user_id=?', [$id]); } catch (Throwable $ex) { }
        person_detach_user($id);
    }
    if ($e['name'] === 'teams') {
        q('DELETE FROM ' . t('person_teams') . ' WHERE team_id=?', [$id]);
        q('UPDATE ' . t('events') . ' SET team_id=NULL WHERE team_id=?', [$id]);
    }
    if ($e['name'] === 'users' || $e['name'] === 'teams') {
        try { q('DELETE FROM ' . t('team_members') . ' WHERE ' . ($e['name'] === 'users' ? 'user_id' : 'team_id') . '=?', [$id]); } catch (Throwable $ex) { }
    }
    q('DELETE FROM ' . t($e['name']) . ' WHERE id=?', [$id]);
}

/** Prevedie hodnotu z importovaného XLS/XLSX na hodnotu poľa (výber podľa ID alebo textu, áno/nie, d.m.rrrr) */
function entity_import_value(array $f, $v)
{
    if (is_string($v)) $v = trim($v);
    if ($v === null || $v === '') return $f['type'] === 'bool' ? 0 : '';
    switch ($f['type']) {
        case 'bool':
            $l = mb_strtolower((string)$v);
            return in_array($l, ['1', 'áno', 'ano', 'a', 'yes', 'y', 'true', 'pravda', 'x', 'on'], true) ? 1 : 0;
        case 'select':
            $opts = entity_options($f);
            foreach ($opts as $o) if ((string)$o['id'] === (string)$v) return $o['id'];
            $l = mb_strtolower((string)$v);
            foreach ($opts as $o) if (mb_strtolower(trim((string)$o['text'])) === $l) return $o['id'];
            foreach ($opts as $o) if (mb_strtolower(trim(explode(' ', (string)$o['text'])[0])) === $l) return $o['id'];
            throw new RuntimeException('Neznáma hodnota „' . $v . '“ v poli „' . $f['label'] . '“.');
        case 'date':
            if (preg_match('/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})$/', (string)$v, $m)) return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
            if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', (string)$v, $m)) return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
            return (string)$v;
        default:
            return is_scalar($v) ? (string)$v : '';
    }
}

/** Hromadný import riadkov (všetko alebo nič). $rows = [[pole => hodnota, 'id' => voliteľné], ...] */
function entity_import(array $e, array $rows): array
{
    if (count($rows) > 5000) throw new RuntimeException('Naraz je možné importovať najviac 5000 riadkov.');
    $ins = $upd = 0;
    $errors = [];
    $skipped = [];
    // družstvá: duplicity (v súbore aj v databáze) sa preskočia – „IMEĽ A“, „Imel“ aj „DHZ Imeľ“ je ten istý zbor
    $seen = null;
    if ($e['name'] === 'teams') {
        require_once __DIR__ . '/teams_dedupe.php';
        $seen = [];
        foreach (q('SELECT name FROM ' . t('teams'))->fetchAll(PDO::FETCH_COLUMN) as $n) $seen[team_canon((string)$n)[0]] = true;
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        foreach ($rows as $i => $row) {
            if (!is_array($row)) continue;
            $line = $i + 2; // riadok v hárku (1 = hlavička)
            try {
                $id = isset($row['id']) && $row['id'] !== '' && $row['id'] !== null ? (int)$row['id'] : null;
                if ($id && !q('SELECT id FROM ' . t($e['name']) . ' WHERE id=?', [$id])->fetchColumn()) $id = null;
                if ($seen !== null && !$id) {
                    $k = team_canon(trim((string)($row['name'] ?? '')))[0];
                    if ($k !== '' && isset($seen[$k])) { $skipped[] = trim((string)$row['name']); continue; }
                    if ($k !== '') $seen[$k] = true;
                }
                $data = [];
                foreach ($e['fields'] as $k => $f) {
                    if (!empty($f['readonly']) || !array_key_exists($k, $row)) continue;
                    $data[$k] = entity_import_value($f, $row[$k]);
                }
                if (!$data) continue;
                entity_save($e, $id, $data, (bool)$id);
                $id ? $upd++ : $ins++;
            } catch (RuntimeException $ex) {
                $errors[] = 'Riadok ' . $line . ': ' . $ex->getMessage();
                if (count($errors) >= 20) break;
            } catch (PDOException $ex) {
                $errors[] = 'Riadok ' . $line . ': chyba databázy (duplicitná alebo neplatná hodnota).';
                if (count($errors) >= 20) break;
            }
        }
        if ($errors) { $pdo->rollBack(); return ['ok' => false, 'errors' => $errors]; }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
    return ['ok' => true, 'inserted' => $ins, 'updated' => $upd, 'skipped' => count($skipped), 'skipped_names' => array_slice($skipped, 0, 200)];
}

/** Verejná definícia pre JS (bez SQL) */
function entity_public(array $e): array
{
    $fields = [];
    foreach ($e['fields'] as $k => $f) {
        if (($f['type'] ?? '') === 'text' && empty($f['maxlength'])) $f['maxlength'] = 160;
        $pf = ['name' => $k, 'maxlength' => $f['maxlength'] ?? null, 'label' => $f['label'], 'type' => $f['type'],
            'required' => !empty($f['required']), 'list' => $f['list'] ?? true,
            'readonly' => !empty($f['readonly']), 'default' => isset($f['default_fn']) ? $f['default_fn']() : ($f['default'] ?? null), 'hint' => $f['hint'] ?? null];
        if ($f['type'] === 'select') $pf['options'] = entity_options($f);
        $fields[] = $pf;
    }
    return ['name' => $e['name'], 'title' => $e['title'], 'desc' => $e['desc'] ?? '', 'icon' => $e['icon'] ?? 'table', 'fields' => $fields, 'owned' => !empty($e['owned'])];
}
