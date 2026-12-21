<?php
/**
 * Spracovanie požiadaviek DataTables „serverSide“ – stránkovanie, hľadanie, filtre stĺpcov
 * a zoradenie sa robia na serveri, takže sa nájde aj to, čo tabuľka práve nemá načítané.
 * Názvy stĺpcov z požiadavky sa nikdy nevkladajú do SQL – mapujú sa na whitelist.
 */

const DT_SHOW_MAX = 5000;

function dt_like(string $v): string
{
    return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $v) . '%';
}

/** Parametre požiadavky: start, length (-1 = všetko), globálne hľadanie, filtre a zoradenie podľa „data“ názvu stĺpca */
function dt_request(): array
{
    $cols = (array)inp('columns', []);
    $byName = []; $names = [];
    foreach ($cols as $i => $c) {
        if (!is_array($c) || !is_scalar($c['data'] ?? '')) continue;
        $n = (string)($c['data'] ?? '');
        $names[(int)$i] = $n;
        $v = is_array($c['search'] ?? null) && is_scalar($c['search']['value'] ?? '') ? trim((string)($c['search']['value'] ?? '')) : '';
        if ($n !== '' && $v !== '') $byName[$n] = mb_substr($v, 0, 200);
    }
    $order = [];
    foreach (array_slice((array)inp('order', []), 0, 3) as $o) {
        if (!is_array($o)) continue;
        $n = $names[(int)($o['column'] ?? -1)] ?? '';
        if ($n !== '') $order[] = [$n, strtolower((string)($o['dir'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC'];
    }
    $len = inp_int('length', 10);
    $draw = inp_int('draw', 0);
    $sv = (array)inp('search', []);
    // „Všetko“ na obrazovke = najviac DT_SHOW_MAX riadkov (prehliadač by väčšie množstvo vykresľoval desiatky sekúnd);
    // export (draw=0, FS.dtFetchAll) dostane naozaj všetko – nič sa nevykresľuje
    $cap = $len < 1 && $draw > 0 ? DT_SHOW_MAX : 0;
    return [
        'draw' => $draw,
        'start' => max(0, min(inp_int('start', 0), 100000000)),
        'length' => $cap ?: ($len < 1 ? -1 : min($len, 100000)),
        'capped' => $cap,
        'search' => mb_substr(trim(is_scalar($sv['value'] ?? '') ? (string)($sv['value'] ?? '') : ''), 0, 200),
        'cols' => $byName,
        'order' => $order,
    ];
}

/** Slová globálneho hľadania (každé slovo musí sedieť aspoň v jednom stĺpci) */
function dt_words(string $s): array
{
    return array_slice(array_values(array_filter(preg_split('/\s+/u', $s) ?: [], fn($w) => $w !== '')), 0, 6);
}

/** Dátum zo slovenského zápisu „1. 6. 2026“ / „1.6.“ → časť ISO dátumu na LIKE */
function dt_date_term(string $v): string
{
    if (preg_match('/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})$/', $v, $m)) return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    if (preg_match('/^(\d{1,2})\.\s*(\d{1,2})\.?$/', $v, $m)) return sprintf('-%02d-%02d', $m[2], $m[1]);
    return $v;
}

/** Číslo zo slovenského zápisu (15,30 / 15.3) alebo null */
function dt_num(string $v): ?float
{
    $v = str_replace([' ', ','], ['', '.'], trim($v));
    return is_numeric($v) ? (float)$v : null;
}

/** Dátum „1. 6. 2026“ / „2026-06-01“ → „2026-06-01“ alebo null */
function dt_date(string $v): ?string
{
    $v = trim($v);
    if (preg_match('/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})$/', $v, $m) && checkdate((int)$m[2], (int)$m[1], (int)$m[3])) return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return $v;
    if (preg_match('/^(\d{4})$/', $v)) return $v; // celý rok
    return null;
}

/**
 * Rozsah vo filtri: „a..b“, „a - b“, „a – b“, „>a“, „>=a“, „<b“, „<=b“ (čísla aj dátumy).
 * Vráti [min, max, minIncl, maxIncl] alebo null, ak to nie je rozsah. Rok pri dátume = celý rok.
 */
function dt_range(string $v, string $type): ?array
{
    $v = trim($v);
    $conv = function (string $x, bool $isMax) use ($type) {
        if ($type === 'date') {
            $d = dt_date($x);
            if ($d !== null && strlen($d) === 4) return $isMax ? $d . '-12-31' : $d . '-01-01';
            return $d;
        }
        return dt_num($x);
    };
    if (preg_match('/^(>=|<=|>|<)\s*(.+)$/u', $v, $m)) {
        $x = $conv($m[2], $m[1][0] === '<');
        if ($x === null) return null;
        return $m[1][0] === '>' ? [$x, null, $m[1] === '>=', true] : [null, $x, true, $m[1] === '<='];
    }
    $parts = preg_split('/\s*(?:\.\.|–|—|\s-\s)\s*/u', $v);
    if (count($parts) !== 2 && $type !== 'date') $parts = preg_split('/\s*-\s*/', $v); // „15-16“ pri číslach
    if (count($parts) !== 2) return null;
    $a = $parts[0] === '' ? null : $conv($parts[0], false);
    $b = $parts[1] === '' ? null : $conv($parts[1], true);
    if (($parts[0] !== '' && $a === null) || ($parts[1] !== '' && $b === null) || ($a === null && $b === null)) return null;
    return [$a, $b, true, true];
}

/** SQL podmienka rozsahu pre výraz */
function dt_range_sql(string $expr, array $r): array
{
    $w = []; $p = [];
    if ($r[0] !== null) { $w[] = $expr . ($r[2] ? ' >= ?' : ' > ?'); $p[] = $r[0]; }
    if ($r[1] !== null) { $w[] = $expr . ($r[3] ? ' <= ?' : ' < ?'); $p[] = $r[1]; }
    return ['(' . implode(' AND ', $w) . ')', $p];
}

/** Hodnota v rozsahu? */
function dt_in_range($x, array $r): bool
{
    if ($x === null || $x === '') return false;
    if ($r[0] !== null && ($r[2] ? $x < $r[0] : $x <= $r[0])) return false;
    if ($r[1] !== null && ($r[3] ? $x > $r[1] : $x >= $r[1])) return false;
    return true;
}

/** Súhrn čísel (počet, súčet, priemer, min, max) */
function dt_agg(array $vals): array
{
    $vals = array_values(array_filter($vals, fn($v) => $v !== null && $v !== ''));
    $n = count($vals);
    return ['n' => $n, 'sum' => $n ? array_sum($vals) : null, 'avg' => $n ? array_sum($vals) / $n : null, 'min' => $n ? min($vals) : null, 'max' => $n ? max($vals) : null];
}

/**
 * Spracovanie nad poľom už vypočítaných riadkov (napr. pokusy družstva s umiestnením).
 * $cols: data-názov => ['text' => fn($row): string (hľadanie), 'sort' => fn($row) (zoradenie), 'exact' => bool (výber; viac hodnôt „a|b“),
 *         'range' => 'num'|'date' + 'val' => fn($row) (filter od–do), 'agg' => fn($row): ?float (súhrn za celý filter)]
 */
function dt_array(array $rows, array $cols, array $req): array
{
    $norm = fn($s) => mb_strtolower(strtr((string)$s, ['á' => 'a', 'ä' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'í' => 'i', 'ĺ' => 'l', 'ľ' => 'l', 'ň' => 'n', 'ó' => 'o', 'ô' => 'o', 'ŕ' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u', 'ý' => 'y', 'ž' => 'z',
        'Á' => 'A', 'Ä' => 'A', 'Č' => 'C', 'Ď' => 'D', 'É' => 'E', 'Í' => 'I', 'Ĺ' => 'L', 'Ľ' => 'L', 'Ň' => 'N', 'Ó' => 'O', 'Ô' => 'O', 'Ŕ' => 'R', 'Š' => 'S', 'Ť' => 'T', 'Ú' => 'U', 'Ý' => 'Y', 'Ž' => 'Z']));
    $total = count($rows);
    $words = array_map($norm, dt_words($req['search']));
    $rows = array_values(array_filter($rows, function ($r) use ($cols, $req, $words, $norm) {
        foreach ($req['cols'] as $n => $v) {
            if (!isset($cols[$n])) continue;
            $c = $cols[$n];
            if (!empty($c['range']) && ($rg = dt_range($v, $c['range'] === 'date' ? 'date' : 'num')) !== null) {
                if (!dt_in_range(($c['val'] ?? $c['sort'])($r), $rg)) return false;
                continue;
            }
            $txt = $norm(($c['text'])($r));
            if (!empty($c['exact'])) {
                if (!in_array($txt, array_map($norm, explode('|', $v)), true)) return false;
            } elseif (mb_strpos($txt, $norm($v)) === false) return false;
        }
        if ($words) {
            $hay = $norm(implode(' ', array_map(fn($c) => ($c['text'])($r), $cols)));
            foreach ($words as $w) if (mb_strpos($hay, $w) === false) return false;
        }
        return true;
    }));
    $order = array_values(array_filter($req['order'], fn($o) => isset($cols[$o[0]])));
    if ($order) {
        usort($rows, function ($a, $b) use ($order, $cols) {
            foreach ($order as [$n, $dir]) {
                $f = $cols[$n]['sort'] ?? $cols[$n]['text'];
                $c = $f($a) <=> $f($b);
                if ($c) return $dir === 'DESC' ? -$c : $c;
            }
            return 0;
        });
    }
    $filtered = count($rows);
    $agg = [];
    foreach ($cols as $n => $c) if (isset($c['agg'])) $agg[$n] = dt_agg(array_map($c['agg'], $rows));
    $page = $req['length'] < 0 ? array_slice($rows, $req['start']) : array_slice($rows, $req['start'], $req['length']);
    return ['draw' => $req['draw'], 'recordsTotal' => $total, 'recordsFiltered' => $filtered, 'data' => $page, 'agg' => $agg, 'capped' => $req['capped'] && $filtered > $req['capped'] ? $req['capped'] : 0];
}
