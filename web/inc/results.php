<?php
/**
 * Výpočty výsledkov.
 *  - výsledný čas = väčší z časov (LP / PP)
 *  - pri rovnosti výsledného času rozhoduje rýchlejší terč (menší čas)
 *  - úplná rovnosť = rovnaké miesto, nasledujúce miesto sa vynechá
 *  - nesúťažné pokusy sa do výsledkov udalosti nezapočítavajú
 *  - ligové body dostávajú iba ligové pokusy (poradie sa počíta len medzi ligovými)
 */

/** Témy live tabuľky: kľúč => [názov, farby] */
function live_themes(): array
{
    return [
        'dark' => ['Tmavá', ['bg' => '#0f172a', 'cell' => '#1e293b', 'text' => '#ffffff', 'muted' => '#94a3b8', 'accent' => '#f59e0b', 'head1' => '#7f1d1d', 'head2' => '#b91c1c', 'place' => '#fbbf24']],
        'light' => ['Svetlá', ['bg' => '#eef2f7', 'cell' => '#ffffff', 'text' => '#0f172a', 'muted' => '#64748b', 'accent' => '#f59e0b', 'head1' => '#1e293b', 'head2' => '#334155', 'place' => '#c81e1e']],
        'fire' => ['Oheň', ['bg' => '#1a0505', 'cell' => '#3a0d0d', 'text' => '#ffffff', 'muted' => '#fca5a5', 'accent' => '#fbbf24', 'head1' => '#7f1d1d', 'head2' => '#ea580c', 'place' => '#fde047']],
        'blue' => ['Modrá', ['bg' => '#06122b', 'cell' => '#0f2557', 'text' => '#ffffff', 'muted' => '#93c5fd', 'accent' => '#38bdf8', 'head1' => '#1e3a8a', 'head2' => '#2563eb', 'place' => '#7dd3fc']],
        'green' => ['Zelená', ['bg' => '#052e16', 'cell' => '#14532d', 'text' => '#ffffff', 'muted' => '#86efac', 'accent' => '#facc15', 'head1' => '#14532d', 'head2' => '#16a34a', 'place' => '#fde047']],
        'midnight' => ['Polnoc', ['bg' => '#000000', 'cell' => '#141414', 'text' => '#ffffff', 'muted' => '#a3a3a3', 'accent' => '#ef4444', 'head1' => '#171717', 'head2' => '#404040', 'place' => '#ef4444']],
        'purple' => ['Fialová', ['bg' => '#1e0b36', 'cell' => '#2e1065', 'text' => '#ffffff', 'muted' => '#c4b5fd', 'accent' => '#f472b6', 'head1' => '#4c1d95', 'head2' => '#7c3aed', 'place' => '#f9a8d4']],
        'orange' => ['Oranžová', ['bg' => '#1c0f02', 'cell' => '#431407', 'text' => '#ffffff', 'muted' => '#fdba74', 'accent' => '#fb923c', 'head1' => '#9a3412', 'head2' => '#f97316', 'place' => '#fed7aa']],
        'teal' => ['Tyrkysová', ['bg' => '#022c2b', 'cell' => '#134e4a', 'text' => '#ffffff', 'muted' => '#99f6e4', 'accent' => '#facc15', 'head1' => '#115e59', 'head2' => '#0d9488', 'place' => '#5eead4']],
        'gold' => ['Zlatá', ['bg' => '#14110a', 'cell' => '#29220f', 'text' => '#fef3c7', 'muted' => '#d6c38a', 'accent' => '#eab308', 'head1' => '#713f12', 'head2' => '#a16207', 'place' => '#facc15']],
        'slate' => ['Grafit', ['bg' => '#1f2937', 'cell' => '#374151', 'text' => '#f9fafb', 'muted' => '#9ca3af', 'accent' => '#60a5fa', 'head1' => '#111827', 'head2' => '#4b5563', 'place' => '#93c5fd']],
        'sky' => ['Nebo (svetlá)', ['bg' => '#e0f2fe', 'cell' => '#ffffff', 'text' => '#0c4a6e', 'muted' => '#0369a1', 'accent' => '#0284c7', 'head1' => '#075985', 'head2' => '#0ea5e9', 'place' => '#0369a1']],
        'rose' => ['Ružová', ['bg' => '#2a0a18', 'cell' => '#4c0519', 'text' => '#ffffff', 'muted' => '#fda4af', 'accent' => '#fb7185', 'head1' => '#881337', 'head2' => '#e11d48', 'place' => '#fecdd3']],
        'sand' => ['Piesok (svetlá)', ['bg' => '#f5efe6', 'cell' => '#fffdf8', 'text' => '#3b2f20', 'muted' => '#8a7356', 'accent' => '#c2410c', 'head1' => '#7c2d12', 'head2' => '#b45309', 'place' => '#b45309']],
        'neon' => ['Neón', ['bg' => '#050510', 'cell' => '#10102a', 'text' => '#e0ffff', 'muted' => '#67e8f9', 'accent' => '#a3e635', 'head1' => '#be185d', 'head2' => '#7c3aed', 'place' => '#22d3ee']],
        'police' => ['Modro-červená', ['bg' => '#0b1020', 'cell' => '#18213b', 'text' => '#ffffff', 'muted' => '#a5b4fc', 'accent' => '#ef4444', 'head1' => '#1d4ed8', 'head2' => '#dc2626', 'place' => '#facc15']],
        'forest' => ['Les', ['bg' => '#1a2416', 'cell' => '#2b3a24', 'text' => '#f0fdf4', 'muted' => '#bef264', 'accent' => '#f59e0b', 'head1' => '#365314', 'head2' => '#4d7c0f', 'place' => '#d9f99d']],
        'contrast' => ['Vysoký kontrast', ['bg' => '#000000', 'cell' => '#000000', 'text' => '#ffff00', 'muted' => '#ffffff', 'accent' => '#00ff00', 'head1' => '#000000', 'head2' => '#0000cc', 'place' => '#ffff00']],
    ];
}

function time_types(): array
{
    static $tt = null;
    if ($tt === null) $tt = q('SELECT * FROM ' . t('time_types') . ' ORDER BY sort_order, id')->fetchAll();
    return $tt;
}

/** Prepočíta final_time a best_time pokusu z jeho časov */
function attempt_recalc(int $attemptId): void
{
    $vals = q('SELECT time_value FROM ' . t('attempt_times') . ' WHERE attempt_id=? AND time_value IS NOT NULL', [$attemptId])->fetchAll(PDO::FETCH_COLUMN);
    $final = $vals ? max(array_map('floatval', $vals)) : null;
    $best = $vals ? min(array_map('floatval', $vals)) : null;
    q('UPDATE ' . t('attempts') . ' SET final_time=?, best_time=? WHERE id=?', [$final, $best, $attemptId]);
}

/** Všetky pokusy udalosti so všetkými údajmi, v štartovom poradí */
/** Čitateľný stav pokusu pre históriu zmien */
function attempt_snapshot(int $id): ?array
{
    $r = q('SELECT a.event_id, a.team_label, a.is_league, a.is_competitive, a.is_paid, a.note, a.final_time, a.sort_order,
            tm.name AS team, s.code AS sex, c.code AS categ, f.code AS flag
        FROM ' . t('attempts') . ' a
        LEFT JOIN ' . t('teams') . ' tm ON tm.id=a.team_id
        LEFT JOIN ' . t('sex_types') . ' s ON s.id=a.sex_type_id
        LEFT JOIN ' . t('categ_types') . ' c ON c.id=a.categ_type_id
        LEFT JOIN ' . t('flag_types') . ' f ON f.id=a.flag_type_id WHERE a.id=?', [$id])->fetch();
    if (!$r) return null;
    $out = ['družstvo' => trim($r['team'] . ' ' . $r['team_label']), 'pohlavie' => $r['sex'], 'kategória' => $r['categ'],
        'súťažný' => (int)$r['is_competitive'], 'ligový' => (int)$r['is_league'], 'štartovné' => (int)$r['is_paid'],
        'verdikt' => $r['flag'], 'poznámka' => $r['note']];
    foreach (q('SELECT tt.code, at.time_value FROM ' . t('attempt_times') . ' at JOIN ' . t('time_types') . ' tt ON tt.id=at.time_type_id WHERE at.attempt_id=? ORDER BY tt.sort_order', [$id])->fetchAll() as $t) {
        $out[$t['code']] = $t['time_value'] === null ? null : fmt_time((float)$t['time_value']);
    }
    $out['výsledný čas'] = $r['final_time'] === null ? null : fmt_time((float)$r['final_time']);
    $out['_event_id'] = (int)$r['event_id'];
    return $out;
}

function event_attempts(int $eventId): array
{
    $rows = q('SELECT a.*, tm.name AS team_name, tm.city AS team_city, tm.short_name AS team_short,
            s.code AS sex_code, s.name AS sex_name, s.sort_order AS sex_sort,
            c.code AS categ_code, c.name AS categ_name, c.sort_order AS categ_sort,
            f.code AS flag_code, f.name AS flag_name, f.is_valid, f.is_pending, f.color AS flag_color, f.sort_order AS flag_sort
        FROM ' . t('attempts') . ' a
        LEFT JOIN ' . t('teams') . ' tm ON tm.id=a.team_id
        LEFT JOIN ' . t('sex_types') . ' s ON s.id=a.sex_type_id
        LEFT JOIN ' . t('categ_types') . ' c ON c.id=a.categ_type_id
        LEFT JOIN ' . t('flag_types') . ' f ON f.id=a.flag_type_id
        WHERE a.event_id=? ORDER BY a.sort_order, a.id', [$eventId])->fetchAll();
    if (!$rows) return [];
    $ids = array_column($rows, 'id');
    $in = implode(',', array_map('intval', $ids));
    $times = [];
    foreach (q('SELECT attempt_id, time_type_id, time_value FROM ' . t('attempt_times') . " WHERE attempt_id IN ($in)")->fetchAll() as $r) {
        $times[$r['attempt_id']][$r['time_type_id']] = $r['time_value'] === null ? null : (float)$r['time_value'];
    }
    $start = 0;
    foreach ($rows as &$r) {
        $r['start_no'] = ++$start;
        $r['times'] = $times[$r['id']] ?? [];
        $r['team_display'] = trim(($r['team_name'] ?? '?') . ' ' . $r['team_label']);
        $r['final_time'] = $r['final_time'] === null ? null : (float)$r['final_time'];
        $r['best_time'] = $r['best_time'] === null ? null : (float)$r['best_time'];
        $r['is_valid'] = (int)($r['is_valid'] ?? 0);
        $r['is_pending'] = $r['flag_type_id'] ? (int)$r['is_pending'] : 1;
        $r['ranked'] = $r['is_valid'] && $r['final_time'] !== null;
    }
    return $rows;
}

function cmp_attempts(array $a, array $b): int
{
    // platné s časom vpredu
    if ($a['ranked'] !== $b['ranked']) return $a['ranked'] ? -1 : 1;
    if ($a['ranked']) {
        if (abs($a['final_time'] - $b['final_time']) > 0.0001) return $a['final_time'] <=> $b['final_time'];
        if (abs(($a['best_time'] ?? 0) - ($b['best_time'] ?? 0)) > 0.0001) return ($a['best_time'] ?? 0) <=> ($b['best_time'] ?? 0);
        return 0;
    }
    // ostatné podľa poradia vlajky (NP, D, potom N/A) a štartového poradia
    $fa = $a['is_pending'] ? 999 : (int)$a['flag_sort'];
    $fb = $b['is_pending'] ? 999 : (int)$b['flag_sort'];
    if ($fa !== $fb) return $fa <=> $fb;
    return $a['sort_order'] <=> $b['sort_order'];
}

function same_result(array $a, array $b): bool
{
    return $a['ranked'] && $b['ranked']
        && abs($a['final_time'] - $b['final_time']) < 0.0001
        && abs(($a['best_time'] ?? 0) - ($b['best_time'] ?? 0)) < 0.0001;
}

/** Priradí miesta (pri rovnosti rovnaké miesto, ďalšie sa vynechá) */
function assign_places(array &$list, string $field): void
{
    $prev = null;
    $i = 0;
    foreach ($list as $k => &$r) {
        $i++;
        if (!$r['ranked']) { $r[$field] = null; continue; }
        if ($prev !== null && same_result($list[$prev], $r)) {
            $r[$field] = $list[$prev][$field];
        } else {
            $r[$field] = $i;
        }
        $prev = $k;
    }
}

/** Bodovacie kľúče ročníka podľa kategórie: ['pohlavie-kategória' => [miesto => body]], 0 = všetky */
function season_points_map(?int $seasonId): array
{
    if (!$seasonId) return [];
    $m = [];
    foreach (q('SELECT sex_type_id, categ_type_id, place, points FROM ' . t('league_points') . ' WHERE season_id=?', [$seasonId])->fetchAll() as $r) {
        $m[(int)$r['sex_type_id'] . '-' . (int)$r['categ_type_id']][(int)$r['place']] = (float)$r['points'];
    }
    return $m;
}

/** Bodovací kľúč pre konkrétnu kategóriu – najkonkrétnejší definovaný (pohlavie+kategória, potom iba pohlavie, iba kategória, všetky) */
function points_key_for(array $map, $sexId, $categId): array
{
    $s = (int)$sexId; $c = (int)$categId;
    foreach (["$s-$c", "$s-0", "0-$c", '0-0'] as $k) {
        if (isset($map[$k])) return $map[$k];
    }
    return [];
}

/**
 * Výsledky udalosti rozdelené do kategórií (pohlavie + kategória).
 * Vráti ['event'=>..., 'groups'=>[['key','sex_name','categ_name','rows'=>[...]]], 'non_competitive'=>[...]]
 */
function event_results(int $eventId): array
{
    $event = q('SELECT e.*, et.name AS event_type_name, ls.name AS season_name, ls.year AS season_year, l.name AS league_name
        FROM ' . t('events') . ' e
        LEFT JOIN ' . t('event_types') . ' et ON et.id=e.event_type_id
        LEFT JOIN ' . t('league_seasons') . ' ls ON ls.id=e.league_season_id
        LEFT JOIN ' . t('leagues') . ' l ON l.id=ls.league_id
        WHERE e.id=?', [$eventId])->fetch();
    if (!$event) return ['event' => null, 'groups' => [], 'non_competitive' => []];
    $pointsMap = season_points_map($event['league_season_id'] ? (int)$event['league_season_id'] : null);
    $all = event_attempts($eventId);
    $groups = [];
    $nonComp = [];
    foreach ($all as $r) {
        if (!$r['is_competitive']) { $nonComp[] = $r; continue; }
        $key = ($r['sex_type_id'] ?: 0) . '-' . ($r['categ_type_id'] ?: 0);
        if (!isset($groups[$key])) {
            $groups[$key] = [
                'key' => $key,
                'sex_type_id' => $r['sex_type_id'], 'categ_type_id' => $r['categ_type_id'],
                'sex_name' => $r['sex_name'] ?? '-', 'categ_name' => $r['categ_name'] ?? '-',
                'sort' => sprintf('%03d-%03d', (int)($r['sex_sort'] ?? 99), (int)($r['categ_sort'] ?? 99)),
                'rows' => [],
            ];
        }
        $groups[$key]['rows'][] = $r;
    }
    foreach ($groups as &$g) {
        usort($g['rows'], 'cmp_attempts');
        assign_places($g['rows'], 'place');
        // ligové poradie – iba medzi ligovými pokusmi
        $league = [];
        foreach ($g['rows'] as $idx => $r) {
            if ($r['is_league'] && $event['league_season_id']) $league[$idx] = $r;
        }
        $lp = array_values($league);
        $idxs = array_keys($league);
        assign_places($lp, 'league_place');
        $gPoints = points_key_for($pointsMap, $g['sex_type_id'], $g['categ_type_id']);
        foreach ($g['rows'] as &$r) { $r['league_place'] = null; $r['league_points'] = null; }
        unset($r);
        foreach ($lp as $n => $r) {
            $orig = $idxs[$n];
            $g['rows'][$orig]['league_place'] = $r['league_place'];
            $g['rows'][$orig]['league_points'] = $r['league_place'] !== null ? ($gPoints[$r['league_place']] ?? 0.0) : null;
        }
    }
    unset($g);
    foreach ($groups as &$g) best_shot($g);
    unset($g);
    uasort($groups, fn($a, $b) => strcmp($a['sort'], $b['sort']));
    return ['event' => $event, 'groups' => array_values($groups), 'non_competitive' => $nonComp];
}

/** Nájde pokus vo výsledkoch – vráti [group, row] */
function find_in_results(array $res, int $attemptId): ?array
{
    foreach ($res['groups'] as $g) {
        foreach ($g['rows'] as $r) {
            if ((int)$r['id'] === $attemptId) return [$g, $r];
        }
    }
    return null;
}

/** Celková ligová tabuľka ročníka */
function league_standings(int $seasonId): array
{
    $season = q('SELECT ls.*, l.name AS league_name FROM ' . t('league_seasons') . ' ls LEFT JOIN ' . t('leagues') . ' l ON l.id=ls.league_id WHERE ls.id=?', [$seasonId])->fetch();
    if (!$season) return ['season' => null, 'events' => [], 'groups' => []];
    // neverejné udalosti (tréningy) sa do ligy nikdy nepočítajú
    $events = q('SELECT e.id, e.name1, e.name2, e.event_date FROM ' . t('events') . ' e WHERE e.league_season_id=? AND ' . event_public_sql('e') . ' ORDER BY e.event_date, e.id', [$seasonId])->fetchAll();
    $groups = [];
    foreach ($events as $ev) {
        $res = event_results((int)$ev['id']);
        foreach ($res['groups'] as $g) {
            $gk = $g['key'];
            if (!isset($groups[$gk])) {
                $groups[$gk] = ['key' => $gk, 'sex_name' => $g['sex_name'], 'categ_name' => $g['categ_name'], 'sort' => $g['sort'], 'teams' => []];
            }
            foreach ($g['rows'] as $r) {
                if (!$r['is_league']) continue;
                $tk = $r['team_id'] . '|' . $r['team_label'];
                if (!isset($groups[$gk]['teams'][$tk])) {
                    $groups[$gk]['teams'][$tk] = ['team' => $r['team_display'], 'team_id' => $r['team_id'], 'total' => 0.0, 'per_event' => [], 'places' => [], 'best' => null];
                }
                $T = &$groups[$gk]['teams'][$tk];
                $pts = (float)($r['league_points'] ?? 0);
                $T['total'] += $pts;
                $T['per_event'][$ev['id']] = ['points' => $r['league_points'], 'place' => $r['league_place'], 'time' => $r['final_time'], 'flag' => $r['flag_code']];
                if ($r['league_place']) $T['places'][] = (int)$r['league_place'];
                if ($r['ranked'] && ($T['best'] === null || $r['final_time'] < $T['best'])) $T['best'] = $r['final_time'];
                unset($T);
            }
        }
    }
    foreach ($groups as &$g) {
        $teams = array_values($g['teams']);
        // pri rovnosti bodov rozhoduje väčší počet 1. miest, potom 2. miest, atď.
        usort($teams, function ($a, $b) {
            if (abs($a['total'] - $b['total']) > 0.001) return $b['total'] <=> $a['total'];
            for ($p = 1; $p <= 50; $p++) {
                $ca = count(array_filter($a['places'], fn($x) => $x === $p));
                $cb = count(array_filter($b['places'], fn($x) => $x === $p));
                if ($ca !== $cb) return $cb <=> $ca;
            }
            return strcmp($a['team'], $b['team']);
        });
        $prev = null;
        foreach ($teams as $i => &$tm) {
            $sorted = $tm['places'];
            sort($sorted);
            $tm['places_sorted'] = $sorted;
            $tie = $prev !== null && abs($prev['total'] - $tm['total']) < 0.001 && $prev['places_sorted'] === $sorted;
            $tm['rank'] = $tie ? $prev['rank'] : $i + 1;
            $prev = $tm;
        }
        unset($tm);
        $g['teams'] = $teams;
    }
    unset($g);
    uasort($groups, fn($a, $b) => strcmp($a['sort'], $b['sort']));
    return ['season' => $season, 'events' => $events, 'groups' => array_values($groups)];
}

/** Bodovací kľúč PDHL 2026: 1.=17, 2.=15, 3.=13, 4.–13. = 12..1 */
function default_points_key(): array
{
    $m = [1 => 17, 2 => 15, 3 => 13];
    for ($p = 4; $p <= 13; $p++) $m[$p] = 16 - $p;
    return $m;
}

/** Ďalší pokus po základni (prvý N/A podľa poradia po aktuálnom) */
function next_attempts(array $attempts, ?int $baseId, int $count = 3): array
{
    // pokusy, ktoré ešte nebežali, v štartovom poradí za základňou; keď sa dôjde na koniec listiny,
    // pokračuje sa od začiatku (vynechané / presunuté družstvá). Základňa mimo listiny = od začiatku.
    $idx = null;
    foreach (array_values($attempts) as $i => $a) if ($baseId !== null && (int)$a['id'] === $baseId) { $idx = $i; break; }
    $list = array_values($attempts);
    if ($idx !== null) $list = array_merge(array_slice($list, $idx + 1), array_slice($list, 0, $idx));
    $out = [];
    foreach ($list as $a) {
        if ($a['is_pending'] && (int)$a['id'] !== $baseId) $out[] = $a;
        if (count($out) >= $count) break;
    }
    // nikto nečaká (všetky pokusy už majú výsledok – napr. opravný beh alebo prehrávanie listiny):
    // nasledujú družstvá za základňou podľa štartového poradia (bez návratu na začiatok)
    if (!$out && $idx !== null) $out = array_slice(array_values($attempts), $idx + 1, $count);
    return $out;
}

/**
 * Štatistiky družstva: všetky pokusy družstva naprieč udalosťami (voliteľne iba v danom roku),
 * s umiestnením v kategórii, ligovými bodmi a súhrnmi.
 */
function team_stats(int $teamId, int $year = 0): array
{
    $team = q('SELECT * FROM ' . t('teams') . ' WHERE id=?', [$teamId])->fetch();
    if (!$team) return ['team' => null];
    $vis = team_event_visible_sql($teamId, 'e');
    $years = array_map('intval', q('SELECT DISTINCT YEAR(e.event_date) FROM ' . t('attempts') . ' a JOIN ' . t('events') . ' e ON e.id=a.event_id
        WHERE a.team_id=? AND ' . $vis . ' ORDER BY 1 DESC', [$teamId])->fetchAll(PDO::FETCH_COLUMN));
    $sql = 'SELECT DISTINCT e.id, e.name1, e.name2, e.event_date, e.place, et.name AS type_name, e.league_season_id
        FROM ' . t('attempts') . ' a JOIN ' . t('events') . ' e ON e.id=a.event_id
        LEFT JOIN ' . t('event_types') . ' et ON et.id=e.event_type_id
        WHERE a.team_id=? AND ' . $vis;
    $par = [$teamId];
    if ($year) { $sql .= ' AND YEAR(e.event_date)=?'; $par[] = $year; }
    $events = q($sql . ' ORDER BY e.event_date, e.id', $par)->fetchAll();
    $rows = [];
    foreach ($events as $ev) {
        $res = event_results((int)$ev['id']);
        $push = function (array $r, ?array $g) use (&$rows, $ev, $teamId) {
            if ((int)$r['team_id'] !== $teamId) return;
            $rows[] = [
                'id' => (int)$r['id'],
                'event_id' => (int)$ev['id'],
                'event' => trim($ev['name1'] . ($ev['name2'] ? ' – ' . $ev['name2'] : '')),
                'type' => $ev['type_name'],
                'date' => $ev['event_date'],
                'squad' => $r['team_display'],
                'cat_key' => ($r['sex_type_id'] ?: 0) . '-' . ($r['categ_type_id'] ?: 0),
                'cat' => trim(($r['sex_name'] ?? '-') . ' – ' . ($r['categ_name'] ?? '-')),
                'cat_sort' => sprintf('%03d-%03d', (int)($r['sex_sort'] ?? 99), (int)($r['categ_sort'] ?? 99)),
                'competitive' => (int)$r['is_competitive'],
                'league' => (int)$r['is_league'],
                'times' => $r['times'],
                'final' => $r['ranked'] ? $r['final_time'] : null,
                'flag' => $r['flag_code'], 'flag_name' => $r['flag_name'], 'flag_color' => $r['flag_color'],
                'pending' => (int)$r['is_pending'],
                'place' => $g ? $r['place'] : null,
                'of' => $g ? count($g['rows']) : null,
                'league_points' => $g ? $r['league_points'] : null,
            ];
        };
        foreach ($res['groups'] as $g) foreach ($g['rows'] as $r) $push($r, $g);
        foreach ($res['non_competitive'] as $r) $push($r, null);
    }
    // súhrn
    $done = array_values(array_filter($rows, fn($r) => !$r['pending']));
    $valid = array_values(array_filter($rows, fn($r) => $r['final'] !== null));
    $best = null;
    foreach ($valid as $r) if ($best === null || $r['final'] < $best['final']) $best = $r;
    $bestTT = [];
    foreach (time_types() as $tt) {
        $b = null;
        foreach ($valid as $r) {
            $v = $r['times'][$tt['id']] ?? null;
            if ($v !== null && ($b === null || $v < $b['v'])) $b = ['v' => $v, 'event' => $r['event'], 'date' => $r['date']];
        }
        $bestTT[] = ['code' => $tt['code'], 'name' => $tt['name'], 'best' => $b];
    }
    $cats = [];
    foreach ($valid as $r) {
        $k = $r['cat_key'];
        if (!isset($cats[$k])) $cats[$k] = ['key' => $k, 'name' => $r['cat'], 'sort' => $r['cat_sort'], 'n' => 0, 'sum' => 0.0, 'best' => null];
        $cats[$k]['n']++;
        $cats[$k]['sum'] += $r['final'];
        if ($cats[$k]['best'] === null || $r['final'] < $cats[$k]['best']['final']) $cats[$k]['best'] = $r;
    }
    uasort($cats, fn($a, $b) => strcmp($a['sort'], $b['sort']));
    $medals = [1 => 0, 2 => 0, 3 => 0];
    $points = 0.0;
    foreach ($rows as $r) {
        if ($r['place'] && $r['place'] <= 3) $medals[$r['place']]++;
        $points += (float)($r['league_points'] ?? 0);
    }
    return [
        'team' => $team,
        'years' => $years,
        'rows' => $rows,
        'summary' => [
            'attempts' => count($done),
            'valid' => count($valid),
            'success' => count($done) ? round(100 * count($valid) / count($done)) : null,
            'avg' => $valid ? array_sum(array_column($valid, 'final')) / count($valid) : null,
            'best' => $best,
            'best_tt' => $bestTT,
            'medals' => $medals,
            'league_points' => $points,
            'events' => count($events),
            'cats' => array_values($cats),
        ],
    ];
}

/**
 * Najlepší zostrek v kategórii = najnižší jednotlivý čas terča (LP alebo PP).
 * Počíta sa iba z pokusov, ktoré sú súťažné, majú zaplatené štartovné a verdikt OK.
 * Pri zhode má zostrek viac držiteľov (aj LP = PP v jednom pokuse).
 * Do skupiny doplní 'best_shot' => ['time', 'holders' => [['id','team','targets'=>['LP',...]]]] alebo null
 * a každému riadku 'best_targets' (kódy terčov s najlepším zostrekom).
 */
function best_shot(array &$g): void
{
    $codes = array_column(time_types(), 'code', 'id');
    $ok = fn($r) => (int)$r['is_competitive'] && (int)($r['is_paid'] ?? 0) && (int)$r['is_valid'] && !$r['is_pending'];
    $best = null;
    foreach ($g['rows'] as $r) {
        if (!$ok($r)) continue;
        foreach ($r['times'] as $v) if ($v !== null && $v > 0 && ($best === null || $v < $best - 0.0005)) $best = (float)$v;
    }
    $holders = [];
    foreach ($g['rows'] as &$r) {
        $r['best_targets'] = [];
        if ($best === null || !$ok($r)) continue;
        foreach ($r['times'] as $ttId => $v) {
            if ($v !== null && abs($v - $best) < 0.0005) $r['best_targets'][] = $codes[$ttId] ?? ('#' . $ttId);
        }
        if ($r['best_targets']) $holders[] = ['id' => (int)$r['id'], 'team' => $r['team_display'], 'targets' => $r['best_targets']];
    }
    unset($r);
    $g['best_shot'] = $best === null ? null : ['time' => $best, 'holders' => $holders];
}

/**
 * Zoradenie riadkov kategórie na zobrazenie (miesta sa nemenia):
 *  - time  = podľa výsledného času (poradie), potom NP, D, nebežali
 *  - flag  = podľa verdiktu (OK, NP, D…, nebežali), v rámci verdiktu podľa času, potom štartového čísla
 *  - start = podľa štartového čísla
 */
function sort_rows(array $rows, string $by): array
{
    if ($by === 'start') {
        usort($rows, fn($a, $b) => ((int)$a['start_no']) <=> ((int)$b['start_no']));
    } elseif ($by === 'flag') {
        $key = fn($r) => $r['is_pending'] ? 999 : ((int)($r['is_valid'] ?? 0) ? 0 : 1 + (int)($r['flag_sort'] ?? 0));
        usort($rows, function ($a, $b) use ($key) {
            $c = $key($a) <=> $key($b);
            if ($c) return $c;
            $ta = $a['ranked'] ? (float)$a['final_time'] : 99999; $tb = $b['ranked'] ? (float)$b['final_time'] : 99999;
            if (abs($ta - $tb) > 0.0001) return $ta <=> $tb;
            return ((int)$a['start_no']) <=> ((int)$b['start_no']);
        });
    }
    return $rows; // 'time' = pôvodné poradie z event_results
}

/** Povolené spôsoby zoradenia */
function sort_modes(): array
{
    return ['time' => ['Výsledný čas', 'stopwatch'], 'flag' => ['Verdikt', 'flag'], 'start' => ['Štartové číslo', '123']];
}

/**
 * team_stats s krátkodobou cache na disku (var/cache) – výpočet umiestnení cez všetky udalosti
 * je pri družstve s tisíckou udalostí drahý. Cache sa zneplatní pri každej zmene (posledné ID v histórii zmien).
 */
/** Ktoré udalosti sa započítajú do štatistík družstva: verejné + neverejné, ak je divák admin, autor, zapisovateľ alebo člen tohto družstva */
function team_event_visible_sql(int $teamId, string $a = 'e'): string
{
    $u = current_user();
    if ($u && $u['role'] === 'admin') return '1';
    if ($u && in_array($teamId, viewer_team_ids(), true)) return '1';
    $or = [event_public_sql($a)];
    if ($u) {
        $uid = (int)$u['id'];
        $or[] = $a . '.created_by=' . $uid;
        $or[] = 'EXISTS (SELECT 1 FROM ' . t('event_editors') . ' ee WHERE ee.event_id=' . $a . '.id AND ee.user_id=' . $uid . ')';
    }
    return '(' . implode(' OR ', $or) . ')';
}

function team_stats_cached(int $teamId, int $year = 0): array
{
    $dir = dirname(__DIR__) . '/var/cache';
    $ver = 0;
    try { $ver = (int)q('SELECT MAX(id) FROM ' . t('audit_log'))->fetchColumn(); } catch (Throwable $e) { return team_stats($teamId, $year); }
    // výsledok závisí od toho, kto sa pozerá (neverejné tréningy)
    $u = current_user();
    $who = !$u ? 'p' : ($u['role'] === 'admin' ? 'a' : 'u' . (int)$u['id']);
    $f = $dir . '/team_' . $teamId . '_' . $year . '_' . $who . '.json';
    if (is_file($f)) {
        $c = json_decode((string)@file_get_contents($f), true);
        if (is_array($c) && ($c['v'] ?? null) === $ver && ($c['app'] ?? '') === APP_VERSION && filemtime($f) > time() - 3600) return $c['st'];
    }
    $st = team_stats($teamId, $year);
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    @file_put_contents($f . '.tmp', json_encode(['v' => $ver, 'app' => APP_VERSION, 'st' => $st], JSON_UNESCAPED_UNICODE));
    @rename($f . '.tmp', $f);
    return $st;
}

/** Pokusy povolené pre aktuálneho diváka (pri prístupe „team“ iba vlastné družstvá) */
function viewer_filter_attempts(array $rows, string $access): array
{
    if ($access === 'full') return $rows;
    if ($access !== 'team') return [];
    $teams = array_flip(viewer_team_ids());
    return array_values(array_filter($rows, fn($r) => isset($teams[(int)$r['team_id']])));
}

/** event_results podľa oprávnení diváka – neverejná udalosť: null pre cudzích, iba vlastné družstvá pre členov */
function event_results_for_viewer(int $eventId): array
{
    $acc = event_access($eventId);
    $res = event_results($eventId);
    if ($acc === 'none') return ['event' => null, 'groups' => [], 'non_competitive' => [], 'access' => 'none', 'denied' => (bool)$res['event']];
    $res['access'] = $acc;
    if ($acc === 'team') {
        foreach ($res['groups'] as $i => &$g) {
            $g['rows'] = viewer_filter_attempts($g['rows'], $acc);
            best_shot($g);
        }
        unset($g);
        $res['groups'] = array_values(array_filter($res['groups'], fn($g) => $g['rows']));
        $res['non_competitive'] = viewer_filter_attempts($res['non_competitive'], $acc);
    }
    return $res;
}
