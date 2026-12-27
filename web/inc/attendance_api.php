<?php
/** API dochádzky a členov (volá sa z api.php; prihlásenie, POST, CSRF a pôvod požiadavky už skontroloval api.php) */
require_once __DIR__ . '/dt.php';

/** Udalosť, ktorej dochádzku smie používateľ spravovať – inak skončí chybou */
function att_need_event(int $eid): array
{
    need_login();
    $ev = q('SELECT id, name1, event_date, event_type_id, team_id, created_by FROM ' . t('events') . ' WHERE id=?', [$eid])->fetch();
    if (!$ev) json_err('Udalosť neexistuje.', 404);
    if (!can_manage_attendance($eid)) json_err('Dochádzku tejto udalosti nemôžeš spravovať.', 403);
    return $ev;
}

function att_need_manager(): void
{
    need_login();
    if (!is_attendance_manager()) json_err('Nemáš právo spravovať dochádzku.', 403);
}

function att_need_person(int $id, string $level = 'full'): array
{
    need_login();
    $p = person_row($id);
    $acc = $p ? person_access($p) : 'none';
    // rovnaká odpoveď pre neexistujúceho aj cudzieho člena
    if ($acc === 'none' || ($level === 'full' && $acc !== 'full')) json_err('Člen neexistuje alebo k nemu nemáš prístup.', 403);
    return $p + ['access' => $acc];
}

/** Účty, z ktorých sa ponúkajú členovia udalosti: prihlásený + autor udalosti */
function att_event_uids(array $ev): array
{
    return array_values(array_unique(array_filter([(int)current_user()['id'], (int)$ev['created_by']])));
}

/** Členovia družstva, pre ktoré udalosť je */
function att_team_sql(array $ev): string
{
    $tid = (int)$ev['team_id'];
    return $tid ? '(p.id IN (SELECT pe.person_id FROM ' . t('person_teams') . ' pe WHERE pe.team_id=' . $tid . ') OR p.user_id IN (SELECT te.user_id FROM ' . t('team_members') . ' te WHERE te.team_id=' . $tid . '))' : '0';
}

/** Rozsah členov, ktorých možno do dochádzky udalosti pridať */
function att_event_scope(array $ev): string
{
    return attendance_all() ? '1' : '(' . person_scope_sql(att_event_uids($ev)) . ' OR ' . att_team_sql($ev) . ')';
}

/** Predchádzajúce udalosti rovnakého druhu a autora s vyplnenou dochádzkou (najnovšie prvé) */
function att_previous(array $ev, int $limit = 10): array
{
    return q('SELECT e.id, e.name1, e.event_date FROM ' . t('events') . ' e WHERE e.id<>? AND e.event_type_id<=>? AND e.created_by<=>? AND (e.event_date < ? OR (e.event_date = ? AND e.id < ?))
        AND EXISTS (SELECT 1 FROM ' . t('attendance') . ' a WHERE a.event_id=e.id) ORDER BY e.event_date DESC, e.id DESC LIMIT ' . $limit,
        [$ev['id'], $ev['event_type_id'], $ev['created_by'], $ev['event_date'], $ev['event_date'], $ev['id']])->fetchAll();
}

/** Riadky hárku pre daných členov */
function att_rows(array $ev, array $ids, array $prev): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) return [];
    $in = implode(',', $ids);
    $people = q('SELECT p.id, p.user_id, COALESCE(NULLIF(u.name,""), p.name) AS name FROM ' . t('persons') . ' p LEFT JOIN ' . t('users') . " u ON u.id=p.user_id WHERE p.id IN ($in) ORDER BY name, p.id")->fetchAll();
    $rec = array_column(q('SELECT person_id, status, note FROM ' . t('attendance') . " WHERE event_id=? AND person_id IN ($in)", [$ev['id']])->fetchAll(), null, 'person_id');
    $freq = []; $last = [];
    if ($prev) {
        foreach (q('SELECT person_id, event_id, status FROM ' . t('attendance') . " WHERE person_id IN ($in) AND event_id IN (" . implode(',', array_map('intval', array_column($prev, 'id'))) . ')')->fetchAll() as $r) {
            if ($r['status'] === 'present' || $r['status'] === 'late') $freq[$r['person_id']] = ($freq[$r['person_id']] ?? 0) + 1;
            if ((int)$r['event_id'] === (int)$prev[0]['id']) $last[$r['person_id']] = $r['status'];
        }
    }
    $teams = person_teams_map($ids);
    $thumbs = person_thumbs($ids);
    return array_map(fn($p) => ['id' => (int)$p['id'], 'name' => $p['name'], 'account' => $p['user_id'] !== null, 'teams' => $teams[$p['id']] ?? [], 'thumb' => $thumbs[$p['id']] ?? null,
        'status' => $rec[$p['id']]['status'] ?? null, 'note' => $rec[$p['id']]['note'] ?? '', 'freq' => $freq[$p['id']] ?? 0, 'last' => $last[$p['id']] ?? null], $people);
}

/** Ponuka členov udalosti: zapísaní, štartujúce družstvá, kto chodieval; ostatní známi členovia idú do „more“ */
function att_roster(array $ev): array
{
    $eid = (int)$ev['id'];
    $prev = att_previous($ev);
    $evTeams = '(SELECT at2.team_id FROM ' . t('attempts') . ' at2 WHERE at2.event_id=' . $eid . ')';
    $inEv = '(p.id IN (SELECT pt2.person_id FROM ' . t('person_teams') . ' pt2 WHERE pt2.team_id IN ' . $evTeams . ') OR p.user_id IN (SELECT tm3.user_id FROM ' . t('team_members') . ' tm3 WHERE tm3.team_id IN ' . $evTeams . ') OR ' . att_team_sql($ev) . ')';
    $prevIn = $prev ? 'p.id IN (SELECT a3.person_id FROM ' . t('attendance') . ' a3 WHERE a3.event_id IN (' . implode(',', array_map('intval', array_column($prev, 'id'))) . '))' : '0';
    $scope = '(' . person_scope_sql(att_event_uids($ev)) . ' OR ' . att_team_sql($ev) . ')';
    $rows = q('SELECT p.id, (p.id IN (SELECT a2.person_id FROM ' . t('attendance') . ' a2 WHERE a2.event_id=' . $eid . ')) AS rec, (' . $inEv . ' OR ' . $prevIn . ') AS sug
        FROM ' . t('persons') . ' p WHERE p.id IN (SELECT a1.person_id FROM ' . t('attendance') . ' a1 WHERE a1.event_id=' . $eid . ')
        OR (p.active=1 AND (' . $scope . (attendance_all() ? ' OR ' . $inEv : '') . ')) ORDER BY rec DESC, sug DESC, p.name LIMIT 600')->fetchAll();
    $anySug = (bool)array_filter($rows, fn($r) => $r['sug']);
    $main = array_column(array_filter($rows, fn($r) => $r['rec'] || $r['sug'] || !$anySug), 'id');
    $list = att_rows($ev, array_column($rows, 'id'), $prev);
    foreach ($list as &$r) $r['more'] = !in_array($r['id'], $main);
    unset($r);
    return ['data' => $list, 'prev' => $prev ? ['name' => $prev[0]['name1'], 'date' => $prev[0]['event_date'], 'count' => count($prev)] : null];
}

/** Záznamy udalostí v tvare pre filter roka a druhu v prehľadoch */
function att_period(): array
{
    $w = ''; $p = [];
    if ($y = inp_int('year')) { $w .= ' AND e.event_date BETWEEN ? AND ?'; array_push($p, sprintf('%04d-01-01', $y), sprintf('%04d-12-31', $y)); }
    if ($ty = inp_int('type_id')) { $w .= ' AND e.event_type_id=?'; $p[] = $ty; }
    return [$w, $p];
}

function att_ids(string $key, int $max): array
{
    $v = inp($key, []);
    $ids = array_values(array_unique(array_filter(array_map(fn($x) => is_scalar($x) ? (int)$x : 0, is_array($v) ? $v : []), fn($x) => $x > 0)));
    if (count($ids) > $max) json_err('Priveľa položiek naraz.');
    return $ids;
}

/** Zaradenie člena do družstiev; meniť možno iba družstvá, ktoré smie používateľ prideľovať */
function att_set_teams(int $pid, array $ids): void
{
    $allowed = array_map('intval', array_column(person_assignable_teams(), 'id'));
    if (array_diff($ids, $allowed)) json_err('Do tohto družstva nemôžeš člena zaradiť.', 403);
    if ($allowed) q('DELETE FROM ' . t('person_teams') . ' WHERE person_id=? AND team_id IN (' . implode(',', $allowed) . ')', [$pid]);
    foreach ($ids as $tid) q('INSERT IGNORE INTO ' . t('person_teams') . ' (person_id, team_id) VALUES (?,?)', [$pid, $tid]);
}

function attendance_api(string $action): void
{
    $u = need_login();
    $uid = (int)$u['id'];
    $admin = $u['role'] === 'admin';
    $pdo = db();
    switch ($action) {
        /* ---------- hárok udalosti ---------- */
        case 'att_roster':
            $ev = att_need_event(inp_int('event_id'));
            json_out(['ok' => true] + att_roster($ev));

        case 'att_team':
            // celé družstvo naraz do hárku (zatiaľ neoznačené)
            $ev = att_need_event(inp_int('event_id'));
            $tid = inp_int('team_id');
            $ids = q('SELECT p.id FROM ' . t('persons') . ' p WHERE p.active=1 AND (p.id IN (SELECT person_id FROM ' . t('person_teams') . ' WHERE team_id=?) OR p.user_id IN (SELECT user_id FROM ' . t('team_members') . ' WHERE team_id=?))
                AND ' . att_event_scope($ev) . ' LIMIT 300', [$tid, $tid])->fetchAll(PDO::FETCH_COLUMN);
            json_out(['ok' => true, 'data' => att_rows($ev, $ids, att_previous($ev))]);

        case 'att_candidates':
            $ev = att_need_event(inp_int('event_id'));
            $term = mb_substr(trim(inp_str('q')), 0, 60);
            $like = dt_like_esc($term);
            $scope = att_event_scope($ev);
            $cl = ' COLLATE utf8mb4_general_ci LIKE ?';
            $people = mb_strlen($term) < 2 ? [] : q('SELECT p.id, COALESCE(NULLIF(u.name,""), p.name) AS name FROM ' . t('persons') . ' p LEFT JOIN ' . t('users') . ' u ON u.id=p.user_id
                WHERE COALESCE(NULLIF(u.name,""), p.name)' . $cl . ' AND ' . $scope . ' ORDER BY p.active DESC, name LIMIT 20', [$like])->fetchAll();
            $tm = person_teams_map(array_column($people, 'id'));
            foreach ($people as &$p) $p['teams'] = implode(', ', array_column($tm[$p['id']] ?? [], 'name'));
            unset($p);
            // účty, ktoré ešte nemajú kartu člena, ponúka iba administrátorovi
            $users = $admin && mb_strlen($term) >= 2 ? q('SELECT id, username, name FROM ' . t('users') . ' WHERE active=1 AND id NOT IN (SELECT user_id FROM ' . t('persons') . ' WHERE user_id IS NOT NULL)
                AND (name' . $cl . ' OR username' . $cl . ') ORDER BY name LIMIT 10', [$like, $like])->fetchAll() : [];
            $members = 'SELECT p.id AS pid, mt.team_id FROM ' . t('persons') . ' p JOIN ' . t('person_teams') . ' mt ON mt.person_id=p.id WHERE p.active=1 AND ' . $scope
                . ' UNION SELECT p.id, mu.team_id FROM ' . t('persons') . ' p JOIN ' . t('team_members') . ' mu ON mu.user_id=p.user_id WHERE p.active=1 AND ' . $scope;
            $teams = q('SELECT tt.id, tt.name, COUNT(DISTINCT m.pid) AS n FROM (' . $members . ') m JOIN ' . t('teams') . ' tt ON tt.id=m.team_id WHERE tt.name' . $cl . ' GROUP BY tt.id, tt.name ORDER BY tt.name LIMIT 10', [$like])->fetchAll();
            json_out(['ok' => true, 'people' => $people, 'users' => $users, 'teams' => $teams]);

        case 'att_set':
            // zápis stavu a poznámky; status null = zrušiť záznam. Všetko alebo nič.
            $ev = att_need_event(inp_int('event_id'));
            $eid = (int)$ev['id'];
            $items = [];
            foreach (is_array(inp('items')) ? inp('items') : [] as $it) {
                if (!is_array($it) || !is_scalar($it['id'] ?? null) || !preg_match('/^\d{1,10}$/', (string)$it['id'])) json_err('Neplatné údaje.');
                $st = $it['status'] ?? null;
                if ($st !== null && (!is_string($st) || !isset(ATT_STATUSES[$st]))) json_err('Neplatný stav dochádzky.');
                $note = $it['note'] ?? null;
                $items[(int)$it['id']] = ['status' => $st, 'note' => is_scalar($note) ? mb_substr(trim((string)$note), 0, 160) : null];
            }
            if (!$items) json_err('Nie je vybraný žiadny člen.');
            if (count($items) > 600) json_err('Priveľa členov naraz.');
            $in = implode(',', array_keys($items));
            $names = array_column(q('SELECT p.id, COALESCE(NULLIF(u.name,""), p.name) AS name FROM ' . t('persons') . ' p LEFT JOIN ' . t('users') . " u ON u.id=p.user_id WHERE p.id IN ($in)
                AND (p.id IN (SELECT person_id FROM " . t('attendance') . ' WHERE event_id=?) OR ' . att_event_scope($ev) . ')', [$eid])->fetchAll(), 'name', 'id');
            if (count($names) !== count($items)) json_err('Niektorého člena nemôžeš do tejto dochádzky zapísať.', 403);
            $pdo->beginTransaction();
            $old = array_column(q('SELECT person_id, status, note FROM ' . t('attendance') . " WHERE event_id=? AND person_id IN ($in) FOR UPDATE", [$eid])->fetchAll(), null, 'person_id');
            $before = $after = [];
            foreach ($items as $pid => $it) {
                $o = $old[$pid] ?? null;
                if ($it['status'] === null) {
                    if ($o) q('DELETE FROM ' . t('attendance') . ' WHERE event_id=? AND person_id=?', [$eid, $pid]);
                } else {
                    q('INSERT INTO ' . t('attendance') . ' (event_id, person_id, status, note, marked_by) VALUES (?,?,?,?,?)
                        ON DUPLICATE KEY UPDATE status=VALUES(status), note=VALUES(note), marked_by=VALUES(marked_by), marked_at=NOW()', [$eid, $pid, $it['status'], $it['note'] ?? ($o['note'] ?? ''), $uid]);
                }
                if (($o['status'] ?? null) !== $it['status']) {
                    $k = $names[$pid] . (isset($before[$names[$pid]]) || array_key_exists($names[$pid], $before) ? ' #' . $pid : '');
                    $before[$k] = $o ? ATT_STATUSES[$o['status']] : null; $after[$k] = $it['status'] ? ATT_STATUSES[$it['status']] : null;
                } elseif ($o && $it['note'] !== null && $it['note'] !== $o['note']) {
                    // obsah poznámky sa do histórie nepíše (môže byť citlivý)
                    $before[$names[$pid] . ' – poznámka'] = null; $after[$names[$pid] . ' – poznámka'] = 'zmenená';
                }
            }
            $pdo->commit();
            if ($after) audit('update', 'attendance', $eid, $eid, $before, $after, 'Dochádzka: ' . (count($after) === 1 ? array_key_first($after) : count($after) . ' zmien'));
            json_out(['ok' => true, 'changed' => count($after)]);

        case 'att_add_people':
            // noví členovia podľa mena (alebo účty – iba admin) a hneď účasť; známe meno sa nezaloží druhýkrát
            $ev = att_need_event(inp_int('event_id'));
            $eid = (int)$ev['id'];
            $userIds = att_ids('user_ids', 50);
            if ($userIds && !$admin) json_err('Účty môže pridávať iba administrátor.', 403);
            $names = [];
            foreach (is_array(inp('names')) ? inp('names') : [] as $n) {
                if (!is_scalar($n) || trim((string)$n) === '') continue;
                $n = person_clean_name($n);
                $names[mb_strtolower($n)] = $names[mb_strtolower($n)] ?? $n;
            }
            if (count($names) > 100) json_err('Naraz môžeš pridať najviac 100 mien.');
            if (!$names && !$userIds) json_err('Zadaj aspoň jedno meno.');
            $team = inp_int('team_id');
            if ($team && !in_array($team, array_map('intval', array_column(person_assignable_teams(), 'id')), true)) json_err('Do tohto družstva nemôžeš člena zaradiť.', 403);
            $ids = []; $created = 0; $reused = [];
            $pdo->beginTransaction();
            foreach ($names as $n) {
                $id = (int)q('SELECT p.id FROM ' . t('persons') . ' p LEFT JOIN ' . t('users') . ' u ON u.id=p.user_id WHERE LOWER(COALESCE(NULLIF(u.name,""), p.name))=? AND ' . att_event_scope($ev) . ' ORDER BY p.active DESC, p.id LIMIT 1', [mb_strtolower($n)])->fetchColumn();
                if ($id) $reused[] = $n;
                else {
                    q('INSERT INTO ' . t('persons') . ' (name, created_by) VALUES (?,?)', [$n, $uid]);
                    $id = (int)$pdo->lastInsertId();
                    if ($team) q('INSERT IGNORE INTO ' . t('person_teams') . ' (person_id, team_id) VALUES (?,?)', [$id, $team]);
                    audit('create', 'persons', $id, null, null, ['meno' => $n], 'Nový člen: ' . $n);
                    $created++;
                }
                $ids[] = $id;
            }
            foreach ($userIds as $x) if ($id = person_for_user($x)) $ids[] = $id;
            foreach (array_unique($ids) as $id) q('INSERT IGNORE INTO ' . t('attendance') . ' (event_id, person_id, status, marked_by) VALUES (?,?,"present",?)', [$eid, $id, $uid]);
            $pdo->commit();
            audit('update', 'attendance', $eid, $eid, null, null, 'Dochádzka: pridaní členovia (' . count($ids) . ')');
            json_out(['ok' => true, 'ids' => $ids, 'created' => $created, 'reused' => $reused]);

        /* ---------- správcovia dochádzky udalosti ---------- */
        case 'att_managers':
        case 'att_manager_candidates':
        case 'att_manager_add':
        case 'att_manager_remove':
            $ev = att_need_event(inp_int('event_id'));
            $eid = (int)$ev['id'];
            if (!is_event_owner($eid)) json_err('Právo na dochádzku prideľuje iba autor udalosti.', 403);
            $owner = (int)$ev['created_by'];
            if ($action === 'att_managers') json_out(['ok' => true, 'data' => q('SELECT u.id, u.username, u.name FROM ' . t('attendance_managers') . ' am JOIN ' . t('users') . ' u ON u.id=am.user_id WHERE am.event_id=? ORDER BY u.name, u.username', [$eid])->fetchAll()]);
            if ($action === 'att_manager_candidates') {
                $term = mb_substr(trim(inp_str('q')), 0, 40);
                $base = 'SELECT u.id, u.username, u.name FROM ' . t('users') . ' u WHERE u.active=1 AND u.id<>? AND u.id NOT IN (SELECT user_id FROM ' . t('attendance_managers') . ' WHERE event_id=?)';
                // bez písania iba ľudia, ktorí už autorovi pomáhali; inak hľadanie od 2 znakov
                $rows = mb_strlen($term) >= 2
                    ? q($base . ' AND (u.username LIKE ? OR u.name LIKE ?) ORDER BY COALESCE(NULLIF(u.name, ""), u.username) LIMIT 10', [$owner, $eid, dt_like_esc($term), dt_like_esc($term)])->fetchAll()
                    : q($base . ' AND (u.id IN (SELECT am.user_id FROM ' . t('attendance_managers') . ' am JOIN ' . t('events') . ' e ON e.id=am.event_id WHERE e.created_by=?)
                        OR u.id IN (SELECT ee.user_id FROM ' . t('event_editors') . ' ee JOIN ' . t('events') . ' e ON e.id=ee.event_id WHERE e.created_by=?)) ORDER BY COALESCE(NULLIF(u.name, ""), u.username) LIMIT 20', [$owner, $eid, $owner, $owner])->fetchAll();
                json_out(['ok' => true, 'data' => $rows]);
            }
            $x = inp_int('user_id');
            if ($action === 'att_manager_remove') {
                if (q('DELETE FROM ' . t('attendance_managers') . ' WHERE event_id=? AND user_id=?', [$eid, $x])->rowCount()) audit('editor_remove', 'attendance', $eid, $eid, null, null, 'Odobratý správca dochádzky #' . $x);
                json_out(['ok' => true]);
            }
            $target = q('SELECT id, username, name FROM ' . t('users') . ' WHERE id=? AND active=1', [$x])->fetch();
            if (!$target) json_err('Vyber používateľa zo zoznamu.');
            if ((int)$target['id'] === $owner) json_err('Autor udalosti už má všetky práva.');
            q('INSERT IGNORE INTO ' . t('attendance_managers') . ' (event_id, user_id, added_by) VALUES (?,?,?)', [$eid, $target['id'], $uid]);
            audit('editor_add', 'attendance', $eid, $eid, null, null, 'Pridaný správca dochádzky: ' . ($target['name'] ?: $target['username']));
            json_out(['ok' => true]);

        /* ---------- prehľady ---------- */
        case 'att_events':
            att_need_manager();
            [$w, $p] = att_period();
            $cnt = implode(', ', array_map(fn($s) => 'COALESCE(SUM(a.status="' . $s . '"),0) AS ' . $s, array_keys(ATT_STATUSES)));
            $rows = q('SELECT e.id, e.event_date AS date, e.name1, e.name2, e.place, et.name AS type, ' . $cnt . ', COUNT(a.person_id) AS total FROM ' . t('events') . ' e JOIN ' . t('event_types') . ' et ON et.id=e.event_type_id AND et.track_attendance=1
                LEFT JOIN ' . t('attendance') . ' a ON a.event_id=e.id WHERE ' . attendance_manage_sql() . $w . ' GROUP BY e.id, e.event_date, e.name1, e.name2, e.place, et.name ORDER BY e.event_date DESC, e.id DESC', $p)->fetchAll();
            foreach ($rows as &$r) {
                foreach (array_merge(['id', 'total'], array_keys(ATT_STATUSES)) as $k) $r[$k] = (int)$r[$k];
                $r['event'] = trim($r['name1'] . ($r['name2'] !== '' ? ' – ' . $r['name2'] : ''));
                $r['pct'] = $r['total'] ? (int)round(100 * ($r['present'] + $r['late']) / $r['total']) : null;
            }
            unset($r);
            $num = fn($k) => ['text' => fn($r) => (string)$r[$k], 'sort' => fn($r) => $r[$k] ?? -1, 'range' => 'num', 'val' => fn($r) => $r[$k], 'agg' => fn($r) => $r[$k]];
            $cols = ['date' => ['text' => fn($r) => $r['date'] . ' ' . date('j. n. Y', strtotime($r['date'])), 'sort' => fn($r) => $r['date'] . sprintf('%09d', $r['id']), 'range' => 'date', 'val' => fn($r) => $r['date']],
                'event' => ['text' => fn($r) => $r['event']], 'type' => ['text' => fn($r) => $r['type']], 'place' => ['text' => fn($r) => $r['place']], 'pct' => $num('pct')];
            foreach (array_keys(ATT_STATUSES) as $k) $cols[$k] = $num($k);
            json_out(dt_array($rows, $cols, dt_request()));

        case 'persons_list':
            att_need_manager();
            [$w, $p] = att_period();
            $rows = q('SELECT p.id, p.active, p.user_id, COALESCE(NULLIF(u.name,""), p.name) AS name, u.username, COALESCE(s.total,0) AS total, COALESCE(s.inn,0) AS inn, s.last
                FROM ' . t('persons') . ' p LEFT JOIN ' . t('users') . ' u ON u.id=p.user_id
                LEFT JOIN (SELECT a.person_id, COUNT(*) AS total, SUM(a.status IN ("present","late")) AS inn, MAX(IF(a.status IN ("present","late"), e.event_date, NULL)) AS last
                    FROM ' . t('attendance') . ' a JOIN ' . t('events') . ' e ON e.id=a.event_id WHERE e.event_date <= CURDATE() AND ' . attendance_manage_sql() . $w . ' GROUP BY a.person_id) s ON s.person_id=p.id
                WHERE ' . person_viewer_scope_sql() . ' ORDER BY name, p.id', $p)->fetchAll();
            $teams = person_teams_map(array_column($rows, 'id'));
            foreach ($rows as &$r) {
                $r = ['id' => (int)$r['id'], 'name' => $r['name'], 'teams' => implode(', ', array_column($teams[$r['id']] ?? [], 'name')), 'account' => $r['user_id'] !== null ? 1 : 0, 'active' => (int)$r['active'],
                    'total' => (int)$r['total'], 'inn' => (int)$r['inn'], 'pct' => $r['total'] ? (int)round(100 * $r['inn'] / $r['total']) : null, 'last' => $r['last']];
            }
            unset($r);
            $num = fn($k) => ['text' => fn($r) => (string)$r[$k], 'sort' => fn($r) => $r[$k] ?? -1, 'range' => 'num', 'val' => fn($r) => $r[$k], 'agg' => fn($r) => $r[$k]];
            $bool = fn($k) => ['text' => fn($r) => $r[$k] ? '1' : '0', 'exact' => true];
            $ascii = fn($s) => mb_strtolower(strtr($s, ['Č' => 'Cz', 'č' => 'cz', 'Š' => 'Sz', 'š' => 'sz', 'Ž' => 'Zz', 'ž' => 'zz', 'Ľ' => 'L', 'ľ' => 'l', 'Á' => 'A', 'á' => 'a', 'Ď' => 'D', 'ď' => 'd', 'É' => 'E', 'é' => 'e', 'Í' => 'I', 'í' => 'i', 'Ť' => 'T', 'ť' => 't', 'Ú' => 'U', 'ú' => 'u', 'Ý' => 'Y', 'ý' => 'y', 'Ň' => 'N', 'ň' => 'n']));
            json_out(dt_array($rows, ['name' => ['text' => fn($r) => $r['name'], 'sort' => fn($r) => $ascii($r['name'])], 'teams' => ['text' => fn($r) => $r['teams']], 'account' => $bool('account'), 'active' => $bool('active'),
                'inn' => $num('inn'), 'total' => $num('total'), 'pct' => $num('pct'),
                'last' => ['text' => fn($r) => $r['last'] ? $r['last'] . ' ' . date('j. n. Y', strtotime($r['last'])) : '', 'sort' => fn($r) => (string)$r['last'], 'range' => 'date', 'val' => fn($r) => $r['last']]], dt_request()));

        case 'att_matrix':
            // členovia × posledné udalosti (najviac 40) za rok a druh
            att_need_manager();
            [$w, $p] = att_period();
            $evs = q('SELECT e.id, e.name1, e.event_date FROM ' . t('events') . ' e WHERE ' . attendance_tracked_sql() . ' AND ' . attendance_manage_sql() . $w . ' AND EXISTS (SELECT 1 FROM ' . t('attendance') . ' a WHERE a.event_id=e.id)
                ORDER BY e.event_date DESC, e.id DESC LIMIT 41', $p)->fetchAll();
            $capped = count($evs) > 40;
            $evs = array_reverse(array_slice($evs, 0, 40));
            $people = [];
            if ($evs) {
                foreach (q('SELECT a.event_id, a.status, p.id, COALESCE(NULLIF(u.name,""), p.name) AS name FROM ' . t('attendance') . ' a JOIN ' . t('persons') . ' p ON p.id=a.person_id LEFT JOIN ' . t('users') . ' u ON u.id=p.user_id
                    WHERE a.event_id IN (' . implode(',', array_map(fn($e) => (int)$e['id'], $evs)) . ') ORDER BY name, p.id')->fetchAll() as $r) {
                    $people[$r['id']] = $people[$r['id']] ?? ['id' => (int)$r['id'], 'name' => $r['name'], 's' => []];
                    $people[$r['id']]['s'][$r['event_id']] = $r['status'];
                }
                $tm = person_teams_map(array_keys($people));
                foreach ($people as $k => $x) $people[$k]['teams'] = implode(', ', array_column($tm[$k] ?? [], 'name'));
            }
            json_out(['ok' => true, 'events' => $evs, 'people' => array_values($people), 'capped' => $capped]);

        /* ---------- karta člena ---------- */
        case 'person_attendance':
            $per = att_need_person(inp_int('id'), 'basic');
            $rows = person_attendance_rows((int)$per['id'], $per['access']);
            if ($y = inp_int('year')) $rows = array_values(array_filter($rows, fn($r) => (int)substr($r['date'], 0, 4) === $y));
            json_out(dt_array($rows, [
                'date' => ['text' => fn($r) => $r['date'] . ' ' . date('j. n. Y', strtotime($r['date'])), 'sort' => fn($r) => $r['date'] . sprintf('%09d', $r['event_id']), 'range' => 'date', 'val' => fn($r) => $r['date']],
                'event' => ['text' => fn($r) => $r['event']], 'type' => ['text' => fn($r) => $r['type']], 'place' => ['text' => fn($r) => $r['place']],
                'status' => ['text' => fn($r) => $r['status_label'], 'exact' => true], 'note' => ['text' => fn($r) => $r['note']],
                'best' => ['text' => fn($r) => fmt_time($r['best']), 'sort' => fn($r) => $r['best'] ?? 9999, 'range' => 'num', 'val' => fn($r) => $r['best'], 'agg' => fn($r) => $r['best']],
            ], dt_request()));

        case 'person_photo':
            $pid = inp_int('id');
            if (!person_photo_allowed([$pid])) json_err('K fotke nemáš prístup.', 403);
            session_write_close();
            $ph = person_photo($pid);
            if ($ph === null) json_err('Bez fotky.', 404);
            header('Content-Type: image/jpeg');
            header('Cache-Control: private, no-store');
            header('Content-Disposition: inline; filename="foto.jpg"');
            echo base64_decode(substr($ph, strpos($ph, ',') + 1));
            exit;

        case 'person_photo_save':
            $per = att_need_person(inp_int('id'));
            [$ph, $th] = person_photo_process(inp_str('photo'));
            person_photo_store((int)$per['id'], $ph, $th);
            audit('update', 'persons', (int)$per['id'], null, null, ['foto' => 'zmenená'], 'Foto člena: ' . $per['name']);
            json_out(['ok' => true]);

        case 'person_photo_delete':
            $per = att_need_person(inp_int('id'));
            if (q('DELETE FROM ' . t('person_photos') . ' WHERE person_id=?', [$per['id']])->rowCount()) audit('update', 'persons', (int)$per['id'], null, null, ['foto' => 'zmazaná'], 'Foto člena: ' . $per['name']);
            json_out(['ok' => true]);

        case 'person_save':
            $per = att_need_person(inp_int('id'));
            $pid = (int)$per['id'];
            $d = is_array(inp('data')) ? inp('data') : [];
            $isSelf = $per['user_id'] !== null && (int)$per['user_id'] === $uid;
            $manage = $admin || !$isSelf; // meno, družstvá a stav mení iba administrátor alebo zakladateľ karty bez účtu
            if (!$manage && array_intersect(['name', 'team_ids', 'active'], array_keys($d))) json_err('Meno a družstvá mení administrátor.', 403);
            $clean = person_private_clean($d);
            $name = array_key_exists('name', $d) && $per['user_id'] === null ? person_clean_name($d['name']) : null;
            $pdo->beginTransaction();
            $chg = [];
            if ($clean) {
                $old = person_private($pid);
                foreach ($clean as $k => $v) if ($v !== $old[$k]) $chg[PERSON_FIELDS[$k][0]] = 'zmenené';
                if ($chg) person_private_save($pid, array_merge($old, $clean));
            }
            if ($name !== null && $name !== $per['own_name']) { q('UPDATE ' . t('persons') . ' SET name=? WHERE id=?', [$name, $pid]); $chg['meno'] = $name; }
            if (array_key_exists('active', $d)) {
                $act = in_array($d['active'], [1, '1', true], true) ? 1 : 0;
                if ($act !== (int)$per['active']) { q('UPDATE ' . t('persons') . ' SET active=? WHERE id=?', [$act, $pid]); $chg['aktívny'] = $act; }
            }
            if (array_key_exists('team_ids', $d)) {
                $own = fn() => q('SELECT team_id FROM ' . t('person_teams') . ' WHERE person_id=? ORDER BY team_id', [$pid])->fetchAll(PDO::FETCH_COLUMN);
                $was = $own();
                att_set_teams($pid, array_values(array_unique(array_filter(array_map(fn($x) => is_scalar($x) ? (int)$x : 0, (array)$d['team_ids'])))));
                if ($own() !== $was) $chg['družstvá'] = 'zmenené'; // záznam v histórii zneplatní aj uložené štatistiky družstva
            }
            $pdo->commit();
            // do histórie iba názvy zmenených polí, nikdy nie osobné údaje samotné
            if ($chg) audit('update', 'persons', $pid, null, null, $chg, 'Karta člena: ' . ($name ?? $per['name']));
            json_out(['ok' => true]);

        case 'person_export':
            // kompletný export – iba s plným prístupom, zapisuje sa do histórie
            $per = att_need_person(inp_int('id'));
            $pid = (int)$per['id'];
            $rows = person_attendance_rows($pid, 'full');
            $sum = attendance_summary($rows);
            audit('export', 'persons', $pid, null, null, null, 'Export údajov člena: ' . $per['name']);
            json_out(['ok' => true, 'name' => $per['name'], 'username' => $per['username'], 'teams' => array_column(person_teams_map([$pid])[$pid] ?? [], 'name'),
                'fields' => array_map(fn($f) => $f[0], PERSON_FIELDS), 'private' => person_private($pid), 'photo' => person_photo($pid),
                'summary' => ['total' => $sum['total'], 'counts' => $sum['counts'], 'pct' => $sum['pct']], 'statuses' => ATT_STATUSES,
                'attendance' => array_map(fn($r) => array_diff_key($r, ['vis' => 1, 'status' => 1]), $rows)]);

        case 'person_wipe':
            $per = att_need_person(inp_int('id'));
            q('UPDATE ' . t('persons') . ' SET private_enc=NULL WHERE id=?', [$per['id']]);
            q('DELETE FROM ' . t('person_photos') . ' WHERE person_id=?', [$per['id']]);
            audit('update', 'persons', (int)$per['id'], null, null, ['osobné údaje a foto' => 'vymazané'], 'Karta člena: ' . $per['name']);
            json_out(['ok' => true]);

        case 'person_delete':
            $per = att_need_person(inp_int('id'));
            $pid = (int)$per['id'];
            if (!$admin && $per['user_id'] !== null) json_err('Kartu s účtom môže zmazať iba administrátor.', 403);
            if (!$admin && (int)q('SELECT COUNT(*) FROM ' . t('attendance') . ' a JOIN ' . t('events') . ' e ON e.id=a.event_id WHERE a.person_id=? AND NOT ' . attendance_manage_sql(), [$pid])->fetchColumn()) {
                json_err('Člen je aj v dochádzke, ktorú nespravuješ. Namiesto zmazania ho označ ako neaktívneho.', 409);
            }
            $pdo->beginTransaction();
            person_remove($pid);
            if ($per['user_id'] !== null) q('UPDATE ' . t('users') . ' SET member_state=0 WHERE id=?', [$per['user_id']]); // účet sa dá spárovať znova
            $pdo->commit();
            audit('delete', 'persons', $pid, null, ['meno' => $per['name']], null, 'Zmazaný člen: ' . $per['name']);
            json_out(['ok' => true]);

        case 'person_delete_bulk':
            // hromadné mazanie členov aj s dochádzkou – všetko alebo nič, každý člen do histórie
            need_admin();
            $ids = att_ids('ids', 5000);
            if (!$ids) json_err('Nie je vybraný žiadny člen.');
            $deleted = 0;
            $pdo->beginTransaction();
            foreach ($ids as $pid) {
                if (!$per = person_row($pid)) continue;
                person_remove($pid);
                if ($per['user_id'] !== null) q('UPDATE ' . t('users') . ' SET member_state=0 WHERE id=?', [$per['user_id']]);
                audit('delete', 'persons', $pid, null, ['meno' => $per['name']], null, 'Zmazaný člen (hromadne): ' . $per['name']);
                $deleted++;
            }
            $pdo->commit();
            json_out(['ok' => true, 'deleted' => $deleted, 'skipped' => count($ids) - $deleted]);

        case 'persons_dupes':
            need_admin();
            require_once __DIR__ . '/person_link.php';
            json_out(['ok' => true] + person_dupes());

        case 'person_import':
            // hromadný import členov a dochádzky – bez commit iba náhľad, nič sa nezapíše
            need_admin();
            require_once __DIR__ . '/attendance_import.php';
            $rows = is_array(inp('rows')) ? inp('rows') : [];
            $commit = inp('commit') === true;
            $r = is_array(inp('attendance'))
                ? attendance_import($rows, inp_int('team_id'), inp('create_teams') === true, inp('attendance'), inp('track') === true, $commit)
                : person_import($rows, inp_int('team_id'), inp('create_teams') === true, $commit);
            unset($r['people']);
            json_out(['ok' => true] + $r);

        /* ---------- párovanie účtov s členmi ---------- */
        case 'accounts_list':
            need_admin();
            require_once __DIR__ . '/person_link.php';
            $rows = person_accounts(in_array(inp_str('state'), ['wait', 'paired', 'none'], true) ? inp_str('state') : '');
            $r = dt_array($rows, ['name' => ['text' => fn($r) => $r['name']], 'username' => ['text' => fn($r) => $r['username']], 'email' => ['text' => fn($r) => $r['email']], 'person' => ['text' => fn($r) => $r['person']],
                'created' => ['text' => fn($r) => $r['created'] . ' ' . date('j. n. Y', strtotime($r['created'])), 'sort' => fn($r) => $r['created'], 'range' => 'date', 'val' => fn($r) => $r['created']]], dt_request());
            // návrhy iba pre zobrazené riadky
            $s = person_suggest(array_slice(array_values(array_filter($r['data'], fn($x) => $x['state'] === 'wait')), 0, 200), 1);
            foreach ($r['data'] as &$x) $x['suggest'] = ($s[$x['id']][0]['score'] ?? 0) >= 60 ? $s[$x['id']][0]['name'] : '';
            unset($x);
            json_out($r + ['waiting' => accounts_waiting_count()]);

        case 'account_suggest':
            need_admin();
            require_once __DIR__ . '/person_link.php';
            $acc = q('SELECT id, name, username, email FROM ' . t('users') . ' WHERE id=? AND active=1', [inp_int('user_id')])->fetch();
            if (!$acc) json_err('Účet neexistuje.', 404);
            $list = person_suggest([$acc], 5)[$acc['id']];
            $tm = person_teams_map(array_column($list, 'id'));
            foreach ($list as &$x) $x['teams'] = implode(', ', array_column($tm[$x['id']] ?? [], 'name'));
            unset($x);
            // člen bez družstva by neverejné udalosti nevidel, preto sa družstvo ponúkne hneď pri párovaní
            $def = event_default_team();
            json_out(['ok' => true, 'data' => $list, 'team' => $def ? q('SELECT id, name FROM ' . t('teams') . ' WHERE id=?', [$def])->fetch() : null]);

        case 'account_state':
            // 0 = vrátiť medzi čakajúce, 1 = nový člen (vlastná karta), 2 = účet nie je člen
            need_admin();
            $st = inp_int('state', -1);
            $acc = q('SELECT id, username FROM ' . t('users') . ' WHERE id=? AND active=1', [inp_int('user_id')])->fetch();
            if (!$acc) json_err('Účet neexistuje.', 404);
            if (!in_array($st, [0, 1, 2], true)) json_err('Neplatný stav.');
            q('UPDATE ' . t('users') . ' SET member_state=? WHERE id=?', [$st, $acc['id']]);
            $pid = $st === 1 ? person_for_user((int)$acc['id']) : 0;
            $team = person_first_team($pid, inp_int('team_id'));
            audit('update', 'users', (int)$acc['id'], null, null, null, 'Účet @' . $acc['username'] . ': ' . ['vrátený na spárovanie', 'nový člen', 'nie je člen'][$st] . ($team !== '' ? ', družstvo ' . $team : ''));
            json_out(['ok' => true, 'id' => $pid]);

        case 'person_unlink':
            // zrušenie omylom spravenej väzby: dochádzka ostane členovi, majiteľ účtu k nej stratí prístup
            need_admin();
            $per = att_need_person(inp_int('id'));
            if ($per['user_id'] === null) json_err('Člen nemá prepojený účet.');
            $pdo->beginTransaction();
            // created_by sa zruší, aby údaje zadané majiteľom účtu neuvidel zakladateľ karty, iba administrátor
            q('UPDATE ' . t('persons') . ' SET user_id=NULL, created_by=NULL WHERE id=?', [$per['id']]);
            q('UPDATE ' . t('users') . ' SET member_state=0 WHERE id=?', [$per['user_id']]);
            if (inp('wipe') === true) {
                q('UPDATE ' . t('persons') . ' SET private_enc=NULL WHERE id=?', [$per['id']]);
                q('DELETE FROM ' . t('person_photos') . ' WHERE person_id=?', [$per['id']]);
            }
            $pdo->commit();
            audit('update', 'persons', (int)$per['id'], null, null, null, 'Člen ' . $per['own_name'] . ' odpojený od účtu @' . $per['username'] . (inp('wipe') === true ? ', osobné údaje vymazané' : ''));
            json_out(['ok' => true, 'id' => (int)$per['id']]);

        case 'person_pick':
            // výber účtu alebo karty na prepojenie / zlúčenie
            need_admin();
            $like = dt_like_esc(mb_substr(trim(inp_str('q')), 0, 60));
            if (mb_strlen(trim(inp_str('q'))) < 2) json_out(['ok' => true, 'data' => []]);
            if (inp_str('kind') === 'team') json_out(['ok' => true, 'data' => q('SELECT id, name, city AS sub FROM ' . t('teams') . ' WHERE active=1 AND (name COLLATE utf8mb4_general_ci LIKE ? OR city COLLATE utf8mb4_general_ci LIKE ?) ORDER BY name LIMIT 15', [$like, $like])->fetchAll()]);
            if (inp_str('kind') === 'free') json_out(['ok' => true, 'data' => q('SELECT p.id, p.name, COALESCE((SELECT GROUP_CONCAT(tt.name ORDER BY tt.name SEPARATOR ", ") FROM ' . t('person_teams') . ' pt JOIN ' . t('teams') . ' tt ON tt.id=pt.team_id WHERE pt.person_id=p.id), "bez družstva") AS sub
                FROM ' . t('persons') . ' p WHERE p.user_id IS NULL AND p.name COLLATE utf8mb4_general_ci LIKE ? ORDER BY p.active DESC, p.name LIMIT 15', [$like])->fetchAll()]);
            json_out(['ok' => true, 'data' => inp_str('kind') === 'user'
                ? q('SELECT id, IF(name<>"", name, username) AS name, username AS sub FROM ' . t('users') . ' WHERE active=1 AND (name LIKE ? OR username LIKE ? OR email LIKE ?) ORDER BY name LIMIT 15', [$like, $like, $like])->fetchAll()
                : q('SELECT p.id, COALESCE(NULLIF(u.name,""), p.name) AS name, IF(p.user_id IS NULL, "bez účtu", u.username) AS sub FROM ' . t('persons') . ' p LEFT JOIN ' . t('users') . ' u ON u.id=p.user_id WHERE p.id<>? AND COALESCE(NULLIF(u.name,""), p.name) LIKE ? ORDER BY name LIMIT 15', [inp_int('id'), $like])->fetchAll()]);

        case 'person_link':
        case 'person_merge':
            need_admin();
            $per = att_need_person(inp_int('id'));
            $pid = (int)$per['id'];
            $target = inp_int('target');
            $pdo->beginTransaction();
            if ($action === 'person_link') {
                if ($per['user_id'] !== null) json_err('Člen už má prepojený účet.');
                $acc = q('SELECT id, username, name FROM ' . t('users') . ' WHERE id=? AND active=1', [$target])->fetch();
                if (!$acc) json_err('Účet neexistuje.', 404);
                // ak už účet kartu má, zlúčia sa; pri rozdiele platí to, čo si zadal majiteľ účtu
                $own = (int)q('SELECT id FROM ' . t('persons') . ' WHERE user_id=?', [$target])->fetchColumn();
                if ($own) person_merge($own, $pid, true);
                q('UPDATE ' . t('persons') . ' SET user_id=?, active=1 WHERE id=?', [$target, $pid]);
                q('UPDATE ' . t('users') . ' SET member_state=1 WHERE id=?', [$target]);
                $msg = 'Člen ' . $per['name'] . ' prepojený s účtom @' . $acc['username'];
                // zoznamy ukazujú meno účtu, preto ho možno zjednotiť s menom člena
                if (inp('rename') === true && $acc['name'] !== $per['own_name']) {
                    q('UPDATE ' . t('users') . ' SET name=? WHERE id=?', [$per['own_name'], $target]);
                    $msg .= ', účet premenovaný z „' . $acc['name'] . '“';
                }
                if (($team = person_first_team($pid, inp_int('team_id'))) !== '') $msg .= ', družstvo ' . $team;
            } else {
                $into = person_row($target);
                if (!$into || $target === $pid) json_err('Vyber iného člena.');
                if ($per['user_id'] !== null && $into['user_id'] !== null) json_err('Obaja členovia majú vlastný účet, nedajú sa zlúčiť.');
                // karta s účtom vždy ostáva
                [$from, $keep] = $per['user_id'] !== null ? [$target, $pid] : [$pid, $target];
                person_merge($from, $keep);
                $msg = 'Zlúčení členovia: ' . $per['name'] . ' + ' . $into['name'];
                $pid = $keep;
            }
            $pdo->commit();
            audit('update', 'persons', $pid, null, null, null, $msg);
            json_out(['ok' => true, 'id' => $pid]);
    }
    json_err('Neznáma akcia.', 404);
}
