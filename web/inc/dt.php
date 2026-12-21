<?php
/**
 * Spracovanie požiadaviek DataTables „serverSide“ – stránkovanie, hľadanie, filtre stĺpcov
 * a zoradenie sa robia na serveri, takže sa nájde aj to, čo tabuľka práve nemá načítané.
 * Názvy stĺpcov z požiadavky sa nikdy nevkladajú do SQL – mapujú sa na whitelist.
 */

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
        $n = (string)($c['data'] ?? '');
        $names[(int)$i] = $n;
        $v = trim((string)($c['search']['value'] ?? ''));
        if ($n !== '' && $v !== '') $byName[$n] = mb_substr($v, 0, 200);
    }
    $order = [];
    foreach (array_slice((array)inp('order', []), 0, 3) as $o) {
        $n = $names[(int)($o['column'] ?? -1)] ?? '';
        if ($n !== '') $order[] = [$n, strtolower((string)($o['dir'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC'];
    }
    $len = (int)inp('length', 10);
    return [
        'draw' => (int)inp('draw', 0),
        'start' => max(0, (int)inp('start', 0)),
        'length' => $len < 1 ? -1 : min($len, 100000),
        'search' => mb_substr(trim((string)(inp('search', [])['value'] ?? '')), 0, 200),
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

/**
 * Spracovanie nad poľom už vypočítaných riadkov (napr. pokusy družstva s umiestnením).
 * $cols: data-názov => ['text' => fn($row): string (hľadanie), 'sort' => fn($row) (zoradenie), 'exact' => bool]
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
            $txt = $norm(($cols[$n]['text'])($r));
            if (!empty($cols[$n]['exact']) ? $txt !== $norm($v) : mb_strpos($txt, $norm($v)) === false) return false;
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
    $page = $req['length'] < 0 ? array_slice($rows, $req['start']) : array_slice($rows, $req['start'], $req['length']);
    return ['draw' => $req['draw'], 'recordsTotal' => $total, 'recordsFiltered' => $filtered, 'data' => $page];
}
