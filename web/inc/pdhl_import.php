<?php
/**
 * Import histórie PDHL (udalosti + výsledky kôl + konečné tabuľky) – iba pre administrátora.
 *
 * Vstup: hárky ako polia riadkov (prvý riadok s názvami stĺpcov môže byť kdekoľvek v prvých 10 riadkoch).
 *  - udalosti: Názov udalosti, Dátum, Čas začiatku, Typ, Kategória, Miesto, Usporiadateľ
 *  - vysledky: Ročník, Kolo, Miesto, Dátum, Kategória (Muži/Ženy), Poradie, Družstvo, ĽP, PP, Stav / poznámka
 *  - tabulky (nepovinné): Ročník, Kategória, Poradie, Družstvo, 1. kolo … 13. kolo, Spolu
 *
 * Náhľad aj import robia to isté v jednej transakcii – náhľad ju na konci vráti späť (rollback),
 * takže porovnanie s webom PDHL je presne to, čo vznikne po importe.
 */

const PDHL_MAX_ROWS = 6000;

function pdhl_deaccent(string $s): string
{
    static $map = null;
    if ($map === null) {
        $from = ['á','ä','à','â','ã','å','č','ć','ď','é','ě','ë','è','ê','í','ì','î','ï','ĺ','ľ','ł','ň','ń','ñ','ó','ô','ö','ő','ò','õ','ŕ','ř','š','ś','ť','ú','ů','ü','ű','ù','û','ý','ÿ','ž','ź','ż',
            'Á','Ä','À','Â','Ã','Å','Č','Ć','Ď','É','Ě','Ë','È','Ê','Í','Ì','Î','Ï','Ĺ','Ľ','Ł','Ň','Ń','Ñ','Ó','Ô','Ö','Ő','Ò','Õ','Ŕ','Ř','Š','Ś','Ť','Ú','Ů','Ü','Ű','Ù','Û','Ý','Ÿ','Ž','Ź','Ż'];
        $to = ['a','a','a','a','a','a','c','c','d','e','e','e','e','e','i','i','i','i','l','l','l','n','n','n','o','o','o','o','o','o','r','r','s','s','t','u','u','u','u','u','u','y','y','z','z','z',
            'A','A','A','A','A','A','C','C','D','E','E','E','E','E','I','I','I','I','L','L','L','N','N','N','O','O','O','O','O','O','R','R','S','S','T','U','U','U','U','U','U','Y','Y','Z','Z','Z'];
        $map = array_combine($from, $to);
    }
    return strtr($s, $map);
}

/** Kľúč na porovnávanie: bez diakritiky, malé písmená, iba písmená a čísla oddelené medzerou */
function pdhl_key(string $s): string
{
    $s = strtolower(pdhl_deaccent($s));
    return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
}

function pdhl_hkey($s): string
{
    return str_replace(' ', '', pdhl_key((string)$s));
}

/** Nájde riadok hlavičky a stĺpce podľa predpisov [pole => [prefixy kľúča]] */
function pdhl_header(array $aoa, array $spec, array $required, string $what): array
{
    for ($i = 0; $i < min(10, count($aoa)); $i++) {
        $row = is_array($aoa[$i]) ? array_values($aoa[$i]) : [];
        $cols = [];
        foreach ($row as $ci => $h) {
            $k = pdhl_hkey($h);
            if ($k === '') continue;
            foreach ($spec as $field => $prefixes) {
                if (isset($cols[$field])) continue;
                foreach ($prefixes as $p) {
                    if ($k === $p || ($p[-1] === '*' && strpos($k, substr($p, 0, -1)) === 0)) { $cols[$field] = $ci; continue 3; }
                }
            }
        }
        if (!array_diff($required, array_keys($cols))) return [$i, $cols];
    }
    throw new RuntimeException("$what: nenašla sa hlavička so stĺpcami " . implode(', ', $required) . '.');
}

function pdhl_cell(array $row, array $cols, string $f)
{
    if (!isset($cols[$f])) return null;
    $v = $row[$cols[$f]] ?? null;
    if (is_string($v)) { $v = trim($v); if ($v === '') return null; }
    return $v;
}

function pdhl_date($v): ?string
{
    if ($v === null) return null;
    $v = trim((string)$v);
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $v, $m)) return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
    if (preg_match('/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})/', $v, $m)) return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    if (is_numeric($v) && $v > 20000 && $v < 80000) return gmdate('Y-m-d', ((int)$v - 25569) * 86400); // sériové číslo Excelu
    return null;
}

function pdhl_num($v): ?float
{
    if ($v === null || $v === '') return null;
    $v = str_replace(',', '.', trim((string)$v));
    if (!is_numeric($v)) return null;
    $f = round((float)$v, 3);
    return ($f > 0 && $f < 9999) ? $f : null;
}

/* ---------- družstvá ---------- */

/** Prípony názvu, ktoré znamenajú označenie družstva (A, B, Dorast…) – kľúč bez diakritiky => text označenia */
function pdhl_label_suffixes(): array
{
    return [
        'b dorast' => 'B Dorast', 'young ladies' => 'Young Ladies', 'young boys' => 'Young Boys', 'young boy' => 'Young Boys',
        'old warriors' => 'Old Warriors', 'ow' => 'Old Warriors', 'legends' => 'Legends', 'dorast' => 'Dorast', 'dor' => 'Dorast',
        'bajnokok' => 'Bajnokok', 'krpanky' => 'Krpánky', 'young' => 'Young', 'bp' => 'BP', '2000' => '2000', '13' => '13',
        'a' => 'A', 'b' => 'B', 'c' => 'C', 'g' => 'G', 'l' => 'Legends',
    ];
}

/** Skratky a preklepy obcí – kľúč bez diakritiky => [správny názov, predpona] */
function pdhl_aliases(): array
{
    return [
        'michal n ostrove' => ['Michal na Ostrove', 'DHZ'], 'michal n o' => ['Michal na Ostrove', 'DHZ'],
        'michal na o' => ['Michal na Ostrove', 'DHZ'], 'michal na ostr' => ['Michal na Ostrove', 'DHZ'],
        'hrnciarovce' => ['Hrnčiarovce nad Parnou', 'DHZ'], 'hrnciarovce n p' => ['Hrnčiarovce nad Parnou', 'DHZ'],
        'hrnciarovce nad p' => ['Hrnčiarovce nad Parnou', 'DHZ'], 'h n parnou' => ['Hrnčiarovce nad Parnou', 'DHZ'],
        'h nad parnou' => ['Hrnčiarovce nad Parnou', 'DHZ'],
        'orechova p' => ['Orechová Potôň', 'DHZ'], 'orechov poton' => ['Orechová Potôň', 'DHZ'], 'o poton' => ['Orechová Potôň', 'DHZ'],
        'trstena n o' => ['Trstená na Ostrove', 'DHZ'], 'krizovany n d' => ['Križovany nad Dudváhom', 'DHZ'],
        'imel' => ['Imeľ', 'DHZ'], 'padan' => ['Padáň', 'DHZ'], 'cicov' => ['Číčov', 'DHZ'], 'tomasikovo' => ['Tomášikovo', 'DHZ'],
        'velka paka' => ['Veľká Paka', 'DHZ'], 'allstars' => ['All Stars', ''], 'all stars' => ['All Stars', ''],
        'sdh velka bystrice' => ['Velká Bystřice', 'SDH'], 'velka bystrice' => ['Velká Bystřice', 'SDH'],
        'merotin' => ['Měrotín', 'SDH'], 'zlutice' => ['Žlutice', 'SDH'],
        'dunasjky klatov' => ['Dunajský Klátov', 'DHZ'], 'cilizska radvann' => ['Čiližská Radvaň', 'DHZ'], 'cilizska radvan' => ['Čiližská Radvaň', 'DHZ'],
        'hrnciarovce nad parnou' => ['Hrnčiarovce nad Parnou', 'DHZ'], 'orechova poton' => ['Orechová Potôň', 'DHZ'], 'michal na ostrove' => ['Michal na Ostrove', 'DHZ'],
        'zraloci kremnica' => ['Žraloci Kremnica', ''], 'lajosmizse' => ['Lajosmizse', ''], 'lovran' => ['Lovran', ''],
    ];
}

/** Celé názvy, ktoré samé osebe nie sú obec (napr. „BP“ = Imeľ BP) */
function pdhl_raw_aliases(): array
{
    return ['bp' => 'IMEĽ BP'];
}

function pdhl_title(string $s): string
{
    $s = mb_convert_case(mb_strtolower($s, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    return preg_replace_callback('/(?<=\s)(Na|Nad|Pod|Pri|Pri)(?=\s)/u', fn($m) => mb_strtolower($m[1], 'UTF-8'), $s);
}

/** Rozdelí surový názov na [kľúč obce, text obce (ako v súbore), označenie] */
function pdhl_split_team(string $raw): array
{
    $s = mb_strtoupper(trim($raw), 'UTF-8');
    $ra = pdhl_raw_aliases();
    if (isset($ra[pdhl_key($s)])) $s = $ra[pdhl_key($s)];
    $s = str_replace(['"', '„', '“', '”', "'"], ' ', $s);
    $label = '';
    if (preg_match('/\s2\.0\.?$/u', $s)) { $label = '2.0'; $s = preg_replace('/\s2\.0\.?$/u', '', $s); }
    $s = preg_replace('/\s*-\s*/u', ' - ', $s);
    $tokens = array_values(array_filter(preg_split('/[\s.\/]+/u', $s), fn($t) => $t !== ''));
    if ($label === '') {
        $keys = array_map(fn($t) => pdhl_key($t), $tokens);
        foreach (pdhl_label_suffixes() as $suf => $lab) {
            $suf = (string)$suf;
            $n = substr_count($suf, ' ') + 1;
            if (count($tokens) <= $n) continue;
            if (implode(' ', array_slice($keys, -$n)) === $suf) {
                $label = $lab;
                array_splice($tokens, -$n);
                break;
            }
        }
    }
    while ($tokens && end($tokens) === '-') array_pop($tokens);
    $text = implode(' ', $tokens);
    $key = pdhl_key($text);
    return [$key, $text, $label];
}

/** Kľúč existujúceho družstva v databáze (bez DHZ/SDH…) */
function pdhl_team_db_key(string $name): string
{
    $k = pdhl_key($name);
    return preg_replace('/^(dhz|sdh|dpo|ohz|hz|dhs|tjd)\s+/', '', $k);
}

/**
 * Návrh priradenia: surový názov => [name, label, team_id|null, base_key]
 * $override: surový názov => ['name' => ..., 'label' => ...] (úpravy z náhľadu)
 */
function pdhl_team_mapping(array $rawNames, array $override = []): array
{
    $aliases = pdhl_aliases();
    // najčastejší pravopis obce pre rovnaký kľúč (Padáň vs Padaň)
    $spell = [];
    foreach ($rawNames as $raw => $cnt) {
        [$k, $text] = pdhl_split_team((string)$raw);
        $spell[$k][$text] = ($spell[$k][$text] ?? 0) + $cnt;
    }
    $existing = [];
    foreach (q('SELECT id, name FROM ' . t('teams') . ' ORDER BY active DESC, id')->fetchAll() as $t) {
        $ek = pdhl_team_db_key($t['name']);
        if (!isset($existing[$ek])) $existing[$ek] = ['id' => (int)$t['id'], 'name' => $t['name']];
    }
    $out = [];
    foreach ($rawNames as $raw => $cnt) {
        $raw = (string)$raw;
        [$k, $text, $label] = pdhl_split_team($raw);
        if (isset($aliases[$k])) {
            [$city, $prefix] = $aliases[$k];
        } else {
            arsort($spell[$k]);
            $city = pdhl_title((string)array_key_first($spell[$k]));
            $prefix = 'DHZ';
        }
        $name = trim($prefix . ' ' . $city);
        if (isset($override[$raw]) && is_array($override[$raw])) {
            $o = $override[$raw];
            if (isset($o['name']) && trim((string)$o['name']) !== '') $name = mb_substr(trim((string)$o['name']), 0, 128);
            if (array_key_exists('label', $o)) $label = mb_substr(trim((string)$o['label']), 0, 32);
        }
        $dk = pdhl_team_db_key($name);
        $ex = $existing[$dk] ?? null;
        $out[$raw] = ['raw' => $raw, 'count' => $cnt, 'name' => $ex ? $ex['name'] : $name, 'label' => $label,
            'team_id' => $ex ? $ex['id'] : null, 'key' => $dk];
    }
    return $out;
}

/* ---------- čítanie hárkov ---------- */

function pdhl_parse(array $in): array
{
    $u = $in['udalosti'] ?? null;
    $v = $in['vysledky'] ?? null;
    $u = is_array($u) && count($u) > 1 ? $u : null;
    $v = is_array($v) && count($v) > 1 ? $v : null;
    if (!$u && !$v) throw new RuntimeException('Nahraj súbor udalostí, výsledkov alebo oba.');
    if (($u && count($u) > PDHL_MAX_ROWS) || ($v && count($v) > PDHL_MAX_ROWS)) throw new RuntimeException('Súbor má priveľa riadkov.');
    $events = [];
    $errors = [];
    $teams = [];
    $nRes = 0;
    if ($u) {
    [$hu, $cu] = pdhl_header($u, [
        'name' => ['nazovudalosti*', 'udalost*', 'nazov*'], 'date' => ['datum*'], 'time' => ['cas*'], 'type' => ['typ*'],
        'categ' => ['kategoria*'], 'place' => ['miesto*'], 'organizer' => ['usporiadatel*'],
    ], ['name', 'date', 'place'], 'Udalosti');
    foreach (array_slice($u, $hu + 1) as $i => $row) {
        if (!is_array($row)) continue;
        $row = array_values($row);
        $name = pdhl_cell($row, $cu, 'name');
        if ($name === null) continue;
        $date = pdhl_date(pdhl_cell($row, $cu, 'date'));
        $place = (string)pdhl_cell($row, $cu, 'place');
        if (!$date) { $errors[] = 'Udalosti, riadok ' . ($hu + $i + 2) . ': chýba alebo neplatný dátum.'; continue; }
        $time = pdhl_cell($row, $cu, 'time');
        $time = ($time !== null && preg_match('/^(\d{1,2}):(\d{2})/', (string)$time, $m)) ? sprintf('%02d:%02d:00', $m[1], $m[2]) : null;
        $k = $date . '|' . pdhl_key($place);
        if (isset($events[$k])) { $errors[] = "Udalosti: dve udalosti s rovnakým dátumom a miestom ($date, $place)."; continue; }
        $events[$k] = ['key' => $k, 'name' => mb_substr((string)$name, 0, 160), 'date' => $date, 'time' => $time,
            'type' => (string)(pdhl_cell($row, $cu, 'type') ?? 'súťaž'), 'categ' => (string)(pdhl_cell($row, $cu, 'categ') ?? 'šport'),
            'place' => mb_substr($place, 0, 160), 'organizer' => mb_substr((string)pdhl_cell($row, $cu, 'organizer'), 0, 160),
            'year' => (int)substr($date, 0, 4), 'results' => []];
    }
    if (!$events) throw new RuntimeException('V súbore udalostí nie je žiadna udalosť.');
    }

    if ($v) {

    [$hv, $cv] = pdhl_header($v, [
        'year' => ['rocnik*'], 'kolo_no' => ['koloc*'], 'kolo' => ['kolo'], 'place' => ['miesto*'], 'date' => ['datum*'],
        'sex' => ['kategoria*', 'pohlavie*'], 'rank' => ['poradie*'], 'team' => ['druzstvo*'],
        'lp' => ['lps', 'lp', 'lavyprud*'], 'pp' => ['pps', 'pp', 'pravyprud*'], 'note' => ['stav*', 'poznamka*'],
    ], ['date', 'place', 'sex', 'team'], 'Výsledky');
    foreach (array_slice($v, $hv + 1) as $i => $row) {
        if (!is_array($row)) continue;
        $row = array_values($row);
        $team = pdhl_cell($row, $cv, 'team');
        if ($team === null) continue;
        $line = $hv + $i + 2;
        $date = pdhl_date(pdhl_cell($row, $cv, 'date'));
        $place = (string)pdhl_cell($row, $cv, 'place');
        $k = $date . '|' . pdhl_key($place);
        if (!$date) { $errors[] = "Výsledky, riadok $line: chýba alebo neplatný dátum."; continue; }
        if (!isset($events[$k])) {
            // bez súboru udalostí: udalosť sa zostaví z riadku (alebo sa nájde existujúca v aplikácii)
            $kolo = trim((string)pdhl_cell($row, $cv, 'kolo'));
            $y = (int)substr($date, 0, 4);
            $events[$k] = ['key' => $k, 'name' => mb_substr('PDHL ' . $y . ($kolo !== '' ? ' – ' . $kolo : '') . ' – ' . $place, 0, 160),
                'date' => $date, 'time' => null, 'type' => 'súťaž', 'categ' => 'šport', 'place' => mb_substr($place, 0, 160),
                'organizer' => '', 'year' => $y, 'results' => [], 'from_results' => true];
        }
        $sexK = pdhl_key((string)pdhl_cell($row, $cv, 'sex'));
        $sex = strpos($sexK, 'zen') === 0 || $sexK === 'z' ? 'Z' : (strpos($sexK, 'muz') === 0 || $sexK === 'm' ? 'M' : null);
        if (!$sex) { $errors[] = "Výsledky, riadok $line: neznáma kategória „" . pdhl_cell($row, $cv, 'sex') . '“.'; continue; }
        $rank = pdhl_cell($row, $cv, 'rank');
        $teamS = mb_substr(trim((string)$team), 0, 100);
        $teams[$teamS] = ($teams[$teamS] ?? 0) + 1;
        $events[$k]['results'][] = ['line' => $line, 'sex' => $sex, 'team' => $teamS,
            'rank' => is_numeric($rank) ? (int)$rank : null, 'lp' => pdhl_num(pdhl_cell($row, $cv, 'lp')),
            'pp' => pdhl_num(pdhl_cell($row, $cv, 'pp')), 'note' => mb_substr((string)pdhl_cell($row, $cv, 'note'), 0, 255),
            'kolo_no' => pdhl_cell($row, $cv, 'kolo_no')];
        $nRes++;
    }
    if (!$nRes) throw new RuntimeException('V súbore výsledkov nie je žiadny výsledok.');
    }

    // konečné tabuľky (nepovinné) – na rozpoznanie hostí a porovnanie s webom
    $tables = [];
    $tb = $in['tabulky'] ?? null;
    if (is_array($tb) && count($tb) > 1 && count($tb) <= PDHL_MAX_ROWS) {
        try {
            [$ht, $ct] = pdhl_header($tb, ['year' => ['rocnik*'], 'sex' => ['kategoria*'], 'rank' => ['poradie*'],
                'team' => ['druzstvo*'], 'total' => ['spolu*']], ['year', 'sex', 'team', 'total'], 'Konečné tabuľky');
            foreach (array_slice($tb, $ht + 1) as $row) {
                if (!is_array($row)) continue;
                $row = array_values($row);
                $team = pdhl_cell($row, $ct, 'team');
                $year = (int)pdhl_cell($row, $ct, 'year');
                if ($team === null || !$year) continue;
                $sexK = pdhl_key((string)pdhl_cell($row, $ct, 'sex'));
                $sex = strpos($sexK, 'zen') === 0 ? 'Z' : 'M';
                $tables[$year][$sex][] = ['team' => mb_substr(trim((string)$team), 0, 100), 'rank' => pdhl_cell($row, $ct, 'rank'),
                    'total' => (float)pdhl_cell($row, $ct, 'total')];
            }
        } catch (RuntimeException $e) {
            $errors[] = $e->getMessage();
        }
    }
    return ['events' => array_values($events), 'teams' => $teams, 'tables' => $tables, 'errors' => $errors, 'results' => $nRes];
}

/* ---------- bodovacie kľúče (odvodené z konečných tabuliek PDHL) ---------- */

function pdhl_points_key(int $year): array
{
    if ($year <= 2018) $top = [16, 14, 12, 11];
    elseif ($year <= 2023) $top = [15, 13, 11, 10];
    else $top = [17, 15, 13, 12];
    $m = [];
    foreach ($top as $i => $p) $m[$i + 1] = $p;
    for ($p = $top[3] - 1, $pl = 5; $p >= 1; $p--, $pl++) $m[$pl] = $p;
    return $m;
}

/** Verdikt zo stĺpca Stav: [kód verdiktu, súťažný] */
function pdhl_flag(array $r): array
{
    $n = pdhl_key($r['note']);
    if (strpos($n, 'mimo poradia') !== false) return ['OK', false];
    $code = strtolower(trim(explode(' ', $n . ' ')[0]));
    if ($code === 'd') return ['NS', true];       // nedostavili sa
    if (in_array($code, ['np', 'nd', 'n'], true)) return ['NP', true];
    if ($r['lp'] !== null && $r['pp'] !== null) return ['OK', true];
    return ['NP', true];                            // chýba čas
}

/* ---------- import ---------- */

function pdhl_lookup_id(string $table, string $code, string $name, ?array $create = null): int
{
    $id = q('SELECT id FROM ' . t($table) . ' WHERE code=?', [$code])->fetchColumn();
    if ($id) return (int)$id;
    foreach (q('SELECT id, name FROM ' . t($table))->fetchAll() as $r) {
        if (pdhl_key($r['name']) === pdhl_key($name)) return (int)$r['id'];
    }
    if ($create === null) throw new RuntimeException("Chýba číselník $table: $name.");
    $cols = array_keys($create);
    q('INSERT INTO ' . t($table) . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($create));
    return (int)db()->lastInsertId();
}

/**
 * Spustí import. $commit=false → všetko sa vráti späť (náhľad).
 * Vráti správu: čo vzniklo, priradenie družstiev a porovnanie s webom PDHL.
 */
function pdhl_run(array $in, array $override, bool $commit, int $userId): array
{
    $P = pdhl_parse($in);
    $yearsAll = array_values(array_unique(array_column($P['events'], 'year')));
    sort($yearsAll);
    $years = array_map('intval', (array)($in['years'] ?? []));
    if ($years) {
        $P['events'] = array_values(array_filter($P['events'], fn($e) => in_array($e['year'], $years, true)));
        $P['teams'] = [];
        foreach ($P['events'] as $e) foreach ($e['results'] as $r) $P['teams'][$r['team']] = ($P['teams'][$r['team']] ?? 0) + 1;
        if (!$P['events']) throw new RuntimeException('Vo vybraných ročníkoch nie je žiadna udalosť.');
    }
    $pdo = db();
    @set_time_limit(600);
    $pdo->beginTransaction();
    try {
        $map = pdhl_team_mapping($P['teams'], $override);
        $rep = ['events_new' => 0, 'events_skipped' => [], 'attempts' => 0, 'teams_new' => [], 'seasons' => [],
            'events_filled' => [], 'errors' => $P['errors'], 'warnings' => [], 'flags' => [], 'years_all' => $yearsAll];

        // liga PDHL
        $leagueId = q('SELECT id FROM ' . t('leagues') . " WHERE short_name='PDHL' OR name LIKE '%PDHL%' OR name LIKE 'Podunajsk%' ORDER BY id LIMIT 1")->fetchColumn();
        if (!$leagueId) {
            q('INSERT INTO ' . t('leagues') . ' (name, short_name) VALUES (?,?)', ['Podunajská hasičská liga', 'PDHL']);
            $leagueId = $pdo->lastInsertId();
            $rep['league_new'] = true;
        }
        $leagueId = (int)$leagueId;

        $sexIds = ['M' => pdhl_lookup_id('sex_types', 'M', 'Muži'), 'Z' => pdhl_lookup_id('sex_types', 'Z', 'Ženy')];
        $flagIds = [
            'OK' => pdhl_lookup_id('flag_types', 'OK', 'Úspešný pokus'),
            'NP' => pdhl_lookup_id('flag_types', 'NP', 'Nedokončený pokus'),
            'NS' => pdhl_lookup_id('flag_types', 'NS', 'Nenastúpili', ['code' => 'NS', 'name' => 'Nenastúpili', 'is_valid' => 0, 'is_pending' => 0, 'color' => 'dark', 'sort_order' => 5]),
        ];
        $tt = [];
        foreach (time_types() as $x) $tt[$x['code']] = (int)$x['id'];
        if (!isset($tt['LP'], $tt['PP'])) throw new RuntimeException('Chýbajú druhy času LP a PP.');

        // družstvá
        $teamIds = [];
        foreach ($map as $raw => $m) {
            if ($m['team_id']) { $teamIds[$m['key']] = $m['team_id']; continue; }
            if (isset($teamIds[$m['key']])) continue;
            $city = trim(preg_replace('/^(DHZ|SDH|DPO|OHZ|HZ)\s+/u', '', $m['name']));
            q('INSERT INTO ' . t('teams') . ' (name, city, short_name, active) VALUES (?,?,?,1)', [$m['name'], $city, mb_substr($city, 0, 32)]);
            $teamIds[$m['key']] = (int)$pdo->lastInsertId();
            $rep['teams_new'][] = $m['name'];
        }

        // hostia: družstvo, ktoré v danom ročníku a kategórii nie je v konečnej tabuľke, nie je ligové
        $inTable = [];
        $tnames = [];
        foreach ($P['tables'] as $bySex) foreach ($bySex as $rows) foreach ($rows as $r) $tnames[$r['team']] = 1;
        $tmap = $tnames ? pdhl_team_mapping($tnames, $override) : [];
        foreach ($P['tables'] as $y => $bySex) {
            foreach ($bySex as $sx => $rows) {
                foreach ($rows as $r) {
                    $mm = $tmap[$r['team']];
                    $inTable[$y][$sx][$mm['key'] . '|' . pdhl_key($mm['label'])] = true;
                }
            }
        }

        $seasonIds = [];
        $typeIds = [];
        $createdEvents = [];
        foreach ($P['events'] as $ev) {
            $y = $ev['year'];
            if (!isset($seasonIds[$y])) {
                $sid = q('SELECT id FROM ' . t('league_seasons') . ' WHERE league_id=? AND year=?', [$leagueId, $y])->fetchColumn();
                $info = ['year' => $y, 'new' => false, 'points' => 'existujúce'];
                if (!$sid) {
                    q('INSERT INTO ' . t('league_seasons') . ' (league_id, year, name, active) VALUES (?,?,?,?)', [$leagueId, $y, 'PDHL ' . $y, $y >= (int)date('Y') ? 1 : 0]);
                    $sid = $pdo->lastInsertId();
                    $info['new'] = true;
                }
                $sid = (int)$sid;
                if (!q('SELECT COUNT(*) FROM ' . t('league_points') . ' WHERE season_id=?', [$sid])->fetchColumn()) {
                    $key = pdhl_points_key($y);
                    foreach ($key as $pl => $pts) {
                        q('INSERT INTO ' . t('league_points') . ' (season_id, sex_type_id, categ_type_id, place, points) VALUES (?,0,0,?,?)', [$sid, $pl, $pts]);
                    }
                    $info['points'] = implode(', ', array_slice($key, 0, 5)) . ' … 1';
                }
                $seasonIds[$y] = $sid;
                $rep['seasons'][] = $info;
            }
            // už existuje: rovnaký dátum a (rovnaký názov, miesto alebo ten istý ročník ligy) – import sa dá spustiť znova
            $exists = null;
            foreach (q('SELECT id, name1, place, league_season_id FROM ' . t('events') . ' WHERE event_date=?', [$ev['date']])->fetchAll() as $x) {
                if (isset($createdEvents[(int)$x['id']])) continue;
                if ($x['name1'] === $ev['name'] || pdhl_key($x['place']) === pdhl_key($ev['place']) || (int)$x['league_season_id'] === $seasonIds[$y]) { $exists = $x; break; }
            }
            if ($exists) {
                // existujúca udalosť bez pokusov – doplnia sa do nej výsledky (napr. udalosti a výsledky importované zvlášť)
                $has = (int)q('SELECT COUNT(*) FROM ' . t('attempts') . ' WHERE event_id=?', [$exists['id']])->fetchColumn();
                if (!$ev['results'] || $has) {
                    $rep['events_skipped'][] = $ev['date'] . ' ' . $ev['name'] . ' (už je: ' . $exists['name1'] . ($has ? ', má výsledky' : '') . ')';
                    continue;
                }
                $eid = (int)$exists['id'];
                $rep['events_filled'][] = $ev['date'] . ' ' . $exists['name1'];
            } else {

            $typeK = pdhl_key($ev['type']);
            $typeName = $typeK === 'trening' ? 'Tréning' : 'Súťaž';
            if (!isset($typeIds[$typeName])) {
                $typeIds[$typeName] = null;
                foreach (q('SELECT id, name FROM ' . t('event_types'))->fetchAll() as $x) {
                    if (pdhl_key($x['name']) === pdhl_key($typeName)) { $typeIds[$typeName] = (int)$x['id']; break; }
                }
                if (!$typeIds[$typeName]) {
                    q('INSERT INTO ' . t('event_types') . ' (name, sort_order) VALUES (?,?)', [$typeName, $typeName === 'Súťaž' ? 1 : 2]);
                    $typeIds[$typeName] = (int)$pdo->lastInsertId();
                }
            }
            $typeId = $typeIds[$typeName];
            q('INSERT INTO ' . t('events') . ' (name1, name2, event_date, start_time, place, organizer, event_type_id, league_season_id, note, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)', [
                $ev['name'], '', $ev['date'], $ev['time'], $ev['place'], $ev['organizer'], $typeId, $seasonIds[$y], 'Import histórie PDHL', $userId]);
            $eid = (int)$pdo->lastInsertId();
            $rep['events_new']++;
            }
            $createdEvents[$eid] = $ev;
            $categId = pdhl_key($ev['categ']) === 'klasika' ? pdhl_lookup_id('categ_types', 'K', 'Klasika') : pdhl_lookup_id('categ_types', 'S', 'Šport');

            $ins = $pdo->prepare('INSERT INTO ' . t('attempts') . ' (event_id, team_id, team_label, sort_order, is_league, is_competitive, is_paid, categ_type_id, sex_type_id, flag_type_id, final_time, best_time, note, created_by) VALUES (?,?,?,?,?,?,1,?,?,?,?,?,?,?)');
            $insT = $pdo->prepare('INSERT INTO ' . t('attempt_times') . ' (attempt_id, time_type_id, time_value) VALUES (?,?,?)');
            foreach ($ev['results'] as $n => $r) {
                $m = $map[$r['team']];
                [$flag, $comp] = pdhl_flag($r);
                $rep['flags'][$flag] = ($rep['flags'][$flag] ?? 0) + 1;
                $league = $comp;
                if ($comp && isset($inTable[$y][$r['sex']]) && !isset($inTable[$y][$r['sex']][$m['key'] . '|' . pdhl_key($m['label'])])) $league = false;
                $times = array_filter([$r['lp'], $r['pp']], fn($x) => $x !== null);
                $final = $times ? max($times) : null;
                $best = $times ? min($times) : null;
                $ins->execute([$eid, $teamIds[$m['key']], $m['label'], $n + 1, $league ? 1 : 0, $comp ? 1 : 0, $categId, $sexIds[$r['sex']],
                    $flagIds[$flag], $final, $best, $r['note'], $userId]);
                $aid = (int)$pdo->lastInsertId();
                $insT->execute([$aid, $tt['LP'], $r['lp']]);
                $insT->execute([$aid, $tt['PP'], $r['pp']]);
                $rep['attempts']++;
            }
        }

        $rep['compare'] = pdhl_compare($createdEvents, $P['tables'], $tmap, $seasonIds);
        $rep['teams'] = array_values(array_map(fn($m) => [
            'raw' => $m['raw'], 'count' => $m['count'], 'name' => $m['name'], 'label' => $m['label'],
            'existing' => (bool)$m['team_id'], 'new' => in_array($m['name'], $rep['teams_new'], true)], $map));
        usort($rep['teams'], fn($a, $b) => strcmp(pdhl_key($a['name'] . ' ' . $a['label']), pdhl_key($b['name'] . ' ' . $b['label'])) ?: strcmp($a['raw'], $b['raw']));
        $rep['events_total'] = count($P['events']);
        $rep['results_total'] = array_sum(array_map(fn($e) => count($e['results']), $P['events']));

        if ($commit) {
            $pdo->commit();
            audit('import', 'events', null, null, null, null, sprintf('Import histórie PDHL: %d udalostí, %d pokusov, %d nových družstiev',
                $rep['events_new'], $rep['attempts'], count($rep['teams_new'])));
        } else {
            $pdo->rollBack();
        }
        $rep['committed'] = $commit;
        return $rep;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Porovnanie s webom PDHL: poradie v kolách a body v konečných tabuľkách */
function pdhl_compare(array $createdEvents, array $tables, array $tmap, array $seasonIds): array
{
    $out = ['rank_total' => 0, 'rank_diff' => 0, 'rank_examples' => [], 'table_total' => 0, 'table_ok' => 0, 'table_diff' => []];
    foreach ($createdEvents as $eid => $ev) {
        $res = event_results($eid);
        $byLine = [];
        foreach ($ev['results'] as $n => $r) $byLine[$n + 1] = $r;
        foreach ($res['groups'] as $g) {
            foreach ($g['rows'] as $row) {
                $src = $byLine[(int)$row['sort_order']] ?? null;
                if (!$src || $src['rank'] === null || $row['place'] === null) continue;
                $out['rank_total']++;
                if ((int)$row['place'] !== $src['rank']) {
                    $out['rank_diff']++;
                    if (count($out['rank_examples']) < 40) {
                        $out['rank_examples'][] = ['event' => $ev['date'] . ' ' . $ev['name'], 'sex' => $g['sex_name'],
                            'team' => $src['team'], 'web' => $src['rank'], 'app' => (int)$row['place'], 'time' => $row['final_time']];
                    }
                }
            }
        }
    }
    foreach ($tables as $y => $bySex) {
        if (!isset($seasonIds[$y])) continue;
        $st = league_standings($seasonIds[$y]);
        $app = [];
        foreach ($st['groups'] as $g) {
            $sx = pdhl_key($g['sex_name']);
            $sx = strpos($sx, 'zen') === 0 ? 'Z' : 'M';
            foreach ($g['teams'] as $tm) $app[$sx][pdhl_key($tm['team'])] = ['total' => $tm['total'], 'rank' => $tm['rank']];
        }
        foreach ($bySex as $sx => $rows) {
            foreach ($rows as $r) {
                $m = $tmap[$r['team']];
                $disp = pdhl_key(trim($m['name'] . ' ' . $m['label']));
                $a = $app[$sx][$disp] ?? null;
                $out['table_total']++;
                if ($a && abs($a['total'] - $r['total']) < 0.01) { $out['table_ok']++; continue; }
                $out['table_diff'][] = ['year' => $y, 'sex' => $sx === 'Z' ? 'Ženy' : 'Muži', 'team' => $r['team'],
                    'web' => $r['total'], 'app' => $a ? $a['total'] : null, 'web_rank' => $r['rank'], 'app_rank' => $a ? $a['rank'] : null];
            }
        }
    }
    return $out;
}
