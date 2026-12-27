<?php
/** Import členov spolu s dochádzkou z tabuľky „udalosti × členovia“ (volá iba administrátor cez person_import). */
require_once __DIR__ . '/person_import.php';

/** Stav z bunky; '' = bez záznamu, null = nerozpoznaný text */
function attendance_import_status($v): ?string
{
    $k = trim(person_name_key(is_scalar($v) ? trim((string)$v) : '?'), " .");
    if ($k === '' || $k === '-' || $k === '–') return '';
    static $map = ['p' => 'present', 'pritomny' => 'present', 'pritomna' => 'present', 'ucast' => 'present', 'ano' => 'present', '1' => 'present',
        'm' => 'late', 'meskal' => 'late', 'meskala' => 'late', 'neskoro' => 'late', 'neskory prichod' => 'late',
        'o' => 'excused', 'ospravedlneny' => 'excused', 'ospravedlnena' => 'excused',
        'n' => 'absent', 'nepritomny' => 'absent', 'nepritomna' => 'absent', 'neucast' => 'absent', 'nie' => 'absent', '0' => 'absent'];
    return $map[$k] ?? null;
}

/**
 * Členovia aj dochádzka naraz, všetko alebo nič. Bez $commit iba náhľad.
 * @param array $att ['people' => [mená stĺpcov], 'events' => [['line','date','name','type','place','st' => [stav podľa stĺpca]], …]]
 * Udalosť s rovnakým dátumom a názvom sa použije, inak sa založí. Existujúci záznam dochádzky sa neprepíše.
 * $track = zapnúť sledovanie dochádzky pri existujúcich druhoch, ktoré ho nemajú
 */
function attendance_import(array $rows, int $defaultTeam, bool $createTeams, array $att, bool $track, bool $commit): array
{
    $names = is_array($att['people'] ?? null) ? array_values($att['people']) : [];
    $events = is_array($att['events'] ?? null) ? array_values($att['events']) : [];
    if (!$events || !$names) throw new RuntimeException('Hárok s dochádzkou nemá udalosti alebo stĺpce s menami členov.');
    if (count($events) > 1000 || count($names) > 500) throw new RuntimeException('Naraz môžeš importovať najviac 1000 udalostí a 500 členov.');

    // členovia zo stĺpcov, ktorí nie sú v zozname členov
    $known = [];
    foreach ($rows as $r) if (is_array($r) && is_scalar($r['name'] ?? null)) $known[person_name_key(trim((string)$r['name']))] = true;
    foreach ($names as $i => $n) {
        $names[$i] = $n = person_clean_name($n);
        if (!isset($known[person_name_key($n)])) { $rows[] = ['line' => 1, 'name' => $n]; $known[person_name_key($n)] = true; }
    }

    $pdo = db();
    $uid = (int)current_user()['id'];
    if ($commit) $pdo->beginTransaction();
    try {
        $res = person_import($rows, $defaultTeam, $createTeams, $commit);
        $people = $res['people'];
        $cols = []; $used = []; $badPeople = [];
        foreach ($names as $i => $n) {
            $k = person_name_key($n);
            if (!isset($people[$k]) || isset($used[$k])) { $badPeople[] = $n; continue; } // nejednoznačné meno alebo druhý rovnaký stĺpec
            $used[$k] = true; $cols[$i] = $people[$k];
        }

        $types = [];
        foreach (q('SELECT id, name, is_private, track_attendance FROM ' . t('event_types') . ' ORDER BY sort_order, id')->fetchAll() as $r) $types[person_name_key(trim($r['name']))] = $types[person_name_key(trim($r['name']))] ?? $r;
        $newTypes = []; $useTypes = [];
        $byDate = [];
        $counts = ['new' => 0, 'known' => 0, 'skip' => 0, 'records' => 0, 'kept' => 0, 'public' => 0];
        $out = []; $plan = []; $seen = [];
        foreach ($events as $i => $ev) {
            $get = fn(string $k): string => is_array($ev) && is_scalar($ev[$k] ?? null) ? trim((string)preg_replace('/\s+/u', ' ', (string)$ev[$k])) : '';
            $r = ['line' => (int)$get('line') ?: $i + 2, 'date' => person_import_date($get('date')), 'name' => mb_substr($get('name'), 0, 160), 'type' => mb_substr($get('type'), 0, 64), 'action' => 'skip', 'records' => 0, 'notes' => []];
            $skip = function (string $why) use (&$r, &$out, &$counts): void { $r['notes'][] = $why; $counts['skip']++; $out[] = $r; };
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $r['date'], $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || $r['date'] < '1990-01-01' || $r['date'] > '2100-01-01') { $skip('Neplatný dátum.'); continue; }
            if ($r['name'] === '') { $skip('Chýba názov udalosti.'); continue; }
            $key = $r['date'] . '|' . person_name_key($r['name']);
            if (isset($seen[$key])) { $skip('Tá istá udalosť je v súbore viackrát.'); continue; }

            if (!isset($byDate[$r['date']])) {
                $byDate[$r['date']] = [];
                foreach (q('SELECT e.id, e.name1, et.name AS type FROM ' . t('events') . ' e LEFT JOIN ' . t('event_types') . ' et ON et.id=e.event_type_id WHERE e.event_date=? ORDER BY e.id', [$r['date']])->fetchAll() as $x) {
                    $k = person_name_key(trim((string)preg_replace('/\s+/u', ' ', $x['name1'])));
                    $byDate[$r['date']][$k] = $byDate[$r['date']][$k] ?? $x;
                }
            }
            $old = $byDate[$r['date']][person_name_key($r['name'])] ?? null;
            if ($old) $r['type'] = (string)$old['type'];
            if ($r['type'] === '') { $skip('Chýba druh udalosti.'); continue; }
            $seen[$key] = true;
            $tk = person_name_key($r['type']);
            if (isset($types[$tk])) $useTypes[$tk] = $types[$tk]; else $newTypes[$tk] = $newTypes[$tk] ?? $r['type'];

            $st = []; $bad = 0;
            foreach ($cols as $c => $pid) {
                $s = attendance_import_status(is_array($ev['st'] ?? null) ? $ev['st'][$c] ?? '' : '');
                if ($s === null) $bad++; elseif ($s !== '') $st[$c] = $s;
            }
            if ($bad) $r['notes'][] = 'Nerozpoznané hodnoty (vynechajú sa): ' . $bad . '.';
            if ($old) {
                $have = array_flip(array_map('intval', q('SELECT person_id FROM ' . t('attendance') . ' WHERE event_id=?', [$old['id']])->fetchAll(PDO::FETCH_COLUMN)));
                $kept = count($st);
                $st = array_filter($st, fn($c) => !$cols[$c] || !isset($have[$cols[$c]]), ARRAY_FILTER_USE_KEY);
                $counts['kept'] += $kept - count($st);
            }
            $r['action'] = $old ? 'known' : 'new';
            $r['records'] = count($st);
            $counts[$r['action']]++; $counts['records'] += count($st);
            if (!$old && isset($types[$tk]) && !(int)$types[$tk]['is_private']) $counts['public']++;
            $out[] = $r;
            $plan[] = ['id' => $old ? (int)$old['id'] : 0, 'tk' => $tk, 'r' => $r, 'place' => mb_substr($get('place'), 0, 160), 'st' => $st];
        }
        $untracked = array_filter($useTypes, fn($x) => !(int)$x['track_attendance']);

        if ($commit) {
            foreach ($newTypes as $k => $n) {
                // nový druh je neverejný, aby sa interné akcie neukázali verejnosti bez rozhodnutia administrátora
                q('INSERT INTO ' . t('event_types') . ' (name, is_private, track_attendance, sort_order) VALUES (?,1,1,50)', [$n]);
                $types[$k] = ['id' => (int)$pdo->lastInsertId()];
                audit('create', 'event_types', $types[$k]['id'], null, null, ['name' => $n, 'is_private' => 1, 'track_attendance' => 1], 'Druh udalosti z importu dochádzky: ' . $n);
            }
            if ($track) foreach ($untracked as $x) {
                q('UPDATE ' . t('event_types') . ' SET track_attendance=1 WHERE id=?', [$x['id']]);
                audit('update', 'event_types', (int)$x['id'], null, ['track_attendance' => 0], ['track_attendance' => 1], 'Zapnuté sledovanie dochádzky: ' . $x['name']);
            }
            $vals = [];
            $flush = function () use (&$vals): void {
                if ($vals) q('INSERT IGNORE INTO ' . t('attendance') . ' (event_id, person_id, status, marked_by) VALUES ' . implode(',', array_fill(0, intdiv(count($vals), 4), '(?,?,?,?)')), $vals);
                $vals = [];
            };
            // nové udalosti patria družstvu, z ktorého je v súbore najviac ľudí
            $pids = implode(',', array_filter(array_map('intval', $cols)));
            $team = $pids === '' ? 0 : (int)q('SELECT team_id FROM ' . t('person_teams') . ' WHERE person_id IN (' . $pids . ') GROUP BY team_id ORDER BY COUNT(*) DESC, team_id LIMIT 1')->fetchColumn();
            $team = $team ?: event_default_team();
            foreach ($plan as $p) {
                $eid = $p['id'];
                if (!$eid) {
                    q('INSERT INTO ' . t('events') . ' (name1, event_date, place, event_type_id, team_id, created_by) VALUES (?,?,?,?,?,?)', [$p['r']['name'], $p['r']['date'], $p['place'], $types[$p['tk']]['id'], $team ?: null, $uid]);
                    $eid = (int)$pdo->lastInsertId();
                    audit('create', 'events', $eid, $eid, null, ['name1' => $p['r']['name'], 'event_date' => $p['r']['date']], 'Udalosť z importu dochádzky: ' . $p['r']['name']);
                }
                foreach ($p['st'] as $c => $s) { array_push($vals, $eid, $cols[$c], $s, $uid); if (count($vals) >= 2000) $flush(); }
                if ($p['st']) audit('update', 'attendance', $eid, $eid, null, null, 'Dochádzka z importu: ' . count($p['st']) . ' záznamov');
            }
            $flush();
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($commit && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    $res['att'] = ['rows' => $out, 'counts' => $counts, 'new_types' => array_values($newTypes), 'untracked' => array_values(array_column($untracked, 'name')),
        'public_types' => array_values(array_column(array_filter($useTypes, fn($x) => !(int)$x['is_private']), 'name')), 'bad_people' => $badPeople];
    return $res;
}
