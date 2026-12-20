<?php
/**
 * Výpočty výsledkov.
 *  - výsledný čas = väčší z časov (LP / PP)
 *  - pri rovnosti výsledného času rozhoduje rýchlejší terč (menší čas)
 *  - úplná rovnosť = rovnaké miesto, nasledujúce miesto sa vynechá
 *  - nesúťažné pokusy sa do výsledkov udalosti nezapočítavajú
 *  - ligové body dostávajú iba ligové pokusy (poradie sa počíta len medzi ligovými)
 */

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

function season_points_map(?int $seasonId): array
{
    if (!$seasonId) return [];
    $m = [];
    foreach (q('SELECT place, points FROM ' . t('league_points') . ' WHERE season_id=?', [$seasonId])->fetchAll() as $r) {
        $m[(int)$r['place']] = (float)$r['points'];
    }
    return $m;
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
        foreach ($g['rows'] as &$r) { $r['league_place'] = null; $r['league_points'] = null; }
        unset($r);
        foreach ($lp as $n => $r) {
            $orig = $idxs[$n];
            $g['rows'][$orig]['league_place'] = $r['league_place'];
            $g['rows'][$orig]['league_points'] = $r['league_place'] !== null ? ($pointsMap[$r['league_place']] ?? 0.0) : null;
        }
    }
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
    $events = q('SELECT id, name1, name2, event_date FROM ' . t('events') . ' WHERE league_season_id=? ORDER BY event_date, id', [$seasonId])->fetchAll();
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
    $out = [];
    $after = $baseId === null;
    foreach ($attempts as $a) {
        if (!$after) {
            if ((int)$a['id'] === $baseId) $after = true;
            continue;
        }
        if ($a['is_pending'] && (int)$a['id'] !== $baseId) $out[] = $a;
        if (count($out) >= $count) break;
    }
    return $out;
}
