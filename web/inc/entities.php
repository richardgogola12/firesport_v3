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
            'title' => 'Družstvá', 'icon' => 'people', 'access' => 'admin', 'order' => 'name',
            'fields' => [
                'name' => ['label' => 'Názov', 'type' => 'text', 'required' => true],
                'city' => ['label' => 'Obec', 'type' => 'text'],
                'short_name' => ['label' => 'Skratka', 'type' => 'text'],
                'active' => ['label' => 'Aktívne', 'type' => 'bool', 'default' => 1],
            ],
        ],
        'event_types' => [
            'title' => 'Druhy udalostí', 'icon' => 'calendar-event', 'access' => 'admin', 'order' => 'sort_order, name',
            'fields' => [
                'name' => ['label' => 'Názov', 'type' => 'text', 'required' => true],
                'sort_order' => ['label' => 'Poradie', 'type' => 'int', 'default' => 0],
            ],
        ],
        'time_types' => [
            'title' => 'Druhy časov', 'icon' => 'stopwatch', 'access' => 'admin', 'order' => 'sort_order, code',
            'fields' => [
                'code' => ['label' => 'Kód', 'type' => 'text', 'required' => true],
                'name' => ['label' => 'Názov', 'type' => 'text'],
                'sort_order' => ['label' => 'Poradie', 'type' => 'int', 'default' => 0],
            ],
        ],
        'sex_types' => [
            'title' => 'Pohlavie', 'icon' => 'gender-ambiguous', 'access' => 'admin', 'order' => 'sort_order, code',
            'fields' => [
                'code' => ['label' => 'Kód', 'type' => 'text', 'required' => true],
                'name' => ['label' => 'Názov', 'type' => 'text'],
                'sort_order' => ['label' => 'Poradie', 'type' => 'int', 'default' => 0],
            ],
        ],
        'categ_types' => [
            'title' => 'Kategórie', 'icon' => 'tags', 'access' => 'admin', 'order' => 'sort_order, code',
            'fields' => [
                'code' => ['label' => 'Kód', 'type' => 'text', 'required' => true],
                'name' => ['label' => 'Názov', 'type' => 'text'],
                'sort_order' => ['label' => 'Poradie', 'type' => 'int', 'default' => 0],
            ],
        ],
        'flag_types' => [
            'title' => 'Verdikty (flagy)', 'icon' => 'flag', 'access' => 'admin', 'order' => 'sort_order, code',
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
            'title' => 'Ligy', 'icon' => 'trophy', 'access' => 'admin', 'order' => 'name',
            'fields' => [
                'name' => ['label' => 'Názov', 'type' => 'text', 'required' => true],
                'short_name' => ['label' => 'Skratka', 'type' => 'text'],
            ],
        ],
        'league_seasons' => [
            'title' => 'Ligové ročníky', 'icon' => 'calendar3', 'access' => 'admin', 'order' => 'year DESC, id DESC',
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
            'title' => 'Ligové bodovanie', 'icon' => 'list-ol', 'access' => 'admin', 'order' => 'season_id DESC, place',
            'fields' => [
                'season_id' => ['label' => 'Ročník', 'type' => 'select', 'ref' => 'SELECT ls.id, CONCAT(l.name, " ", ls.year, IF(ls.name<>"", CONCAT(" – ", ls.name), "")) AS text FROM ' . t('league_seasons') . ' ls LEFT JOIN ' . t('leagues') . ' l ON l.id=ls.league_id ORDER BY ls.year DESC', 'required' => true],
                'place' => ['label' => 'Miesto', 'type' => 'int', 'required' => true],
                'points' => ['label' => 'Body', 'type' => 'number', 'required' => true],
            ],
        ],
        'users' => [
            'title' => 'Používatelia', 'icon' => 'person-gear', 'access' => 'admin', 'order' => 'username',
            'fields' => [
                'username' => ['label' => 'Prihlasovacie meno', 'type' => 'text', 'required' => true],
                'name' => ['label' => 'Meno', 'type' => 'text'],
                'role' => ['label' => 'Rola', 'type' => 'select', 'options' => [['id' => 'user', 'text' => 'používateľ'], ['id' => 'admin', 'text' => 'administrátor']], 'default' => 'user'],
                'active' => ['label' => 'Aktívny', 'type' => 'bool', 'default' => 1],
                'password' => ['label' => 'Heslo (nové)', 'type' => 'password', 'list' => false, 'column' => 'password_hash'],
                'last_login' => ['label' => 'Posledné prihlásenie', 'type' => 'text', 'readonly' => true],
            ],
        ],
        'events' => [
            'title' => 'Udalosti', 'icon' => 'calendar-week', 'access' => 'user', 'order' => 'event_date DESC, id DESC',
            'fields' => [
                'event_date' => ['label' => 'Dátum', 'type' => 'date', 'required' => true, 'default' => date('Y-m-d')],
                'name1' => ['label' => 'Názov 1', 'type' => 'text', 'required' => true],
                'name2' => ['label' => 'Názov 2', 'type' => 'text'],
                'event_type_id' => ['label' => 'Druh', 'type' => 'select', 'ref' => 'SELECT id, name AS text FROM ' . t('event_types') . ' ORDER BY sort_order, name'],
                'league_season_id' => ['label' => 'Ligový ročník', 'type' => 'select', 'ref' => 'SELECT ls.id, CONCAT(l.name, " ", ls.year) AS text FROM ' . t('league_seasons') . ' ls LEFT JOIN ' . t('leagues') . ' l ON l.id=ls.league_id ORDER BY ls.year DESC'],
                'start_time' => ['label' => 'Začiatok', 'type' => 'time', 'list' => false],
                'place' => ['label' => 'Miesto konania', 'type' => 'text'],
                'organizer' => ['label' => 'Usporiadateľ', 'type' => 'text', 'list' => false],
                'entry_fee' => ['label' => 'Štartovné €', 'type' => 'number'],
                'note' => ['label' => 'Poznámka', 'type' => 'textarea', 'list' => false],
            ],
            'before_save' => function (array &$data, ?int $id) {
                if (!$id) $data['created_by'] = current_user()['id'] ?? null;
            },
            'before_delete' => function (int $id) {
                q('DELETE at FROM ' . t('attempt_times') . ' at JOIN ' . t('attempts') . ' a ON a.id=at.attempt_id WHERE a.event_id=?', [$id]);
                q('DELETE FROM ' . t('attempts') . ' WHERE event_id=?', [$id]);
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

function entity_options(array $field): array
{
    if (isset($field['options'])) return $field['options'];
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
            return ($v === '' || $v === null) ? null : $v;
        case 'date':
        case 'time':
            return ($v === '' || $v === null) ? null : (string)$v;
        default:
            return $v === null ? '' : trim((string)$v);
    }
}

function entity_list(array $e): array
{
    $rows = q('SELECT * FROM ' . t($e['name']) . ' ORDER BY ' . $e['order'])->fetchAll();
    $maps = [];
    foreach ($e['fields'] as $k => $f) {
        if ($f['type'] === 'select') {
            $maps[$k] = array_column(entity_options($f), 'text', 'id');
        }
    }
    foreach ($rows as &$r) {
        unset($r['password_hash']);
        foreach ($maps as $k => $m) $r[$k . '__label'] = $m[$r[$k]] ?? '';
    }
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
            if (array_key_exists('default', $f)) { $data[$k] = $f['default']; }
            continue;
        }
        $v = entity_cast($f, $input[$k]);
        if ($f['type'] === 'password') {
            if ($v === '') continue;
            $data[$f['column']] = password_hash($v, PASSWORD_DEFAULT);
            continue;
        }
        if (!empty($f['required']) && ($v === null || $v === '')) {
            throw new RuntimeException('Pole „' . $f['label'] . '“ je povinné.');
        }
        $data[$k] = $v;
    }
    if ($e['name'] === 'users' && !$id && empty($data['password_hash'])) {
        throw new RuntimeException('Nový používateľ musí mať heslo.');
    }
    if (isset($e['before_save'])) $e['before_save']($data, $id);
    if (!$data) return (int)$id;
    if ($id) {
        $sets = implode(',', array_map(fn($k) => "`$k`=?", array_keys($data)));
        q('UPDATE ' . t($e['name']) . " SET $sets WHERE id=?", array_merge(array_values($data), [$id]));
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
    q('DELETE FROM ' . t($e['name']) . ' WHERE id=?', [$id]);
}

/** Verejná definícia pre JS (bez SQL) */
function entity_public(array $e): array
{
    $fields = [];
    foreach ($e['fields'] as $k => $f) {
        $pf = ['name' => $k, 'label' => $f['label'], 'type' => $f['type'],
            'required' => !empty($f['required']), 'list' => $f['list'] ?? true,
            'readonly' => !empty($f['readonly']), 'default' => $f['default'] ?? null];
        if ($f['type'] === 'select') $pf['options'] = entity_options($f);
        $fields[] = $pf;
    }
    return ['name' => $e['name'], 'title' => $e['title'], 'fields' => $fields];
}
