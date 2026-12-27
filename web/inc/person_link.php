<?php
/** Párovanie účtov s členmi a hľadanie duplicít (iba administrátor). Návrhy sú len pomôcka, meno si pri registrácii volí každý sám. */
require_once __DIR__ . '/person_import.php'; // person_name_key

/** Účty s kartou, stavom (wait / paired / none) a dátumom registrácie */
function person_accounts(string $state): array
{
    $rows = q('SELECT u.id, u.username, IF(u.name<>"", u.name, u.username) AS name, u.email, DATE(u.created_at) AS created, p.id AS person_id, p.name AS person,
            IF(u.member_state=0 AND ' . account_waiting_sql('u') . ', "wait", IF(u.member_state=2 AND ' . account_waiting_sql('u', false) . ', "none", "paired")) AS state
        FROM ' . t('users') . ' u LEFT JOIN ' . t('persons') . ' p ON p.user_id=u.id WHERE u.active=1 ORDER BY u.created_at DESC, u.id DESC')->fetchAll();
    if ($state !== '') $rows = array_values(array_filter($rows, fn($r) => $r['state'] === $state));
    return array_map(fn($r) => ['id' => (int)$r['id'], 'username' => $r['username'], 'name' => $r['name'], 'email' => (string)$r['email'], 'created' => $r['created'], 'state' => $r['state'],
        'person_id' => $r['state'] === 'paired' && $r['person_id'] ? (int)$r['person_id'] : null, 'person' => $r['state'] === 'paired' ? (string)$r['person'] : ''], $rows);
}

/** Pre každý účet najpodobnejší členovia bez účtu: [user_id => [['id','name','score'], …]]. Porovnáva slová mena s menom, prihlasovacím menom a začiatkom e-mailu. */
function person_suggest(array $accounts, int $max = 3): array
{
    $people = [];
    foreach (q('SELECT id, name FROM ' . t('persons') . ' WHERE user_id IS NULL ORDER BY active DESC, id')->fetchAll() as $p) {
        $w = array_values(array_filter(preg_split('/[^a-z0-9]+/', person_name_key($p['name'])) ?: [], fn($x) => strlen($x) > 1));
        if ($w) $people[] = ['id' => (int)$p['id'], 'name' => $p['name'], 'w' => $w];
    }
    $out = [];
    foreach ($accounts as $a) {
        $mail = explode('@', $a['email'])[0];
        $words = array_flip(preg_split('/[^a-z0-9]+/', person_name_key($a['name'] . ' ' . $a['username'] . ' ' . $mail)) ?: []);
        $glued = [];
        foreach ([$a['name'], $a['username'], $mail] as $x) $glued[] = preg_replace('/[^a-z0-9]+/', '', person_name_key($x));
        $glued = implode(' ', $glued);
        $list = [];
        foreach ($people as $p) {
            $sum = 0; $all = 0; $last = count($p['w']) - 1;
            foreach ($p['w'] as $i => $w) {
                $weight = $i === $last ? 2 : 1; // priezvisko (posledné slovo) rozhoduje viac než krstné meno
                $all += $weight; $hit = 0;
                if (isset($words[$w])) $hit = 1;
                elseif (strlen($w) >= 4 && strpos($glued, $w) !== false) $hit = 0.9;
                elseif (strlen($w) >= 5) foreach ($words as $x => $_) if (abs(strlen((string)$x) - strlen($w)) <= 1 && levenshtein((string)$x, $w) === 1) { $hit = 0.7; break; }
                $sum += $weight * $hit;
            }
            if ($sum / $all >= 0.3) $list[] = ['id' => $p['id'], 'name' => $p['name'], 'score' => (int)round(100 * $sum / $all)];
        }
        usort($list, fn($x, $y) => $y['score'] <=> $x['score']);
        $out[$a['id']] = array_slice($list, 0, $max);
    }
    return $out;
}

/** Rozdiel dvoch mien rozdelených na slová: 0 = rovnaké (poradie nerozhoduje), 1 = podobné (preklep, iniciálka, slovo navyše), null = iní ľudia */
function person_name_diff(array $a, array $b): ?int
{
    $x = $a; $y = $b;
    foreach ($a as $i => $w) if (($j = array_search($w, $y, true)) !== false) { unset($x[$i], $y[$j]); }
    if (!$x && !$y) return 0;
    if (count($x) === count($a)) return null; // aspoň jedno slovo musí sedieť presne
    if (!$x || !$y) return min(count($a), count($b)) >= 2 ? 1 : null;
    if (count($x) !== 1 || count($y) !== 1) return null;
    $p = (string)reset($x); $r = (string)reset($y);
    if ($p[0] === $r[0] && min(strlen($p), strlen($r)) === 1) return 1;
    return min(strlen($p), strlen($r)) >= 4 && levenshtein($p, $r) === 1 ? 1 : null;
}

/** Dvojice kariet, ktoré môžu byť ten istý človek: [['same','keep','drop','both','birth'], …]. Dve karty s vlastnými účtami sa nedajú zlúčiť, preto sa nevypisujú. */
function person_dupes(int $max = 100): array
{
    $all = []; $block = [];
    foreach (q('SELECT p.id, p.user_id, p.active, COALESCE(NULLIF(u.name,""), p.name) AS name, u.username, COALESCE(a.n,0) AS n FROM ' . t('persons') . ' p LEFT JOIN ' . t('users') . ' u ON u.id=p.user_id
        LEFT JOIN (SELECT person_id, COUNT(*) AS n FROM ' . t('attendance') . ' GROUP BY person_id) a ON a.person_id=p.id ORDER BY p.user_id IS NULL, n DESC, p.id')->fetchAll() as $r) {
        $w = array_values(array_filter(preg_split('/[^a-z0-9]+/', person_name_key($r['name'])) ?: [], fn($x) => $x !== ''));
        if (!$w) continue;
        $i = count($all);
        $all[] = $r + ['w' => $w];
        foreach (array_unique($w) as $x) if (strlen((string)$x) > 1) $block[$x][] = $i;
    }
    // poradie v $all = ktorá karta sa ponechá: najprv s účtom, potom s väčšou dochádzkou
    $found = [];
    foreach ($block as $ids) {
        $n = count($ids);
        for ($i = 0; $i < $n; $i++) for ($j = $i + 1; $j < $n; $j++) {
            $k = $ids[$i] . '-' . $ids[$j];
            if (isset($found[$k])) continue;
            $a = $all[$ids[$i]]; $b = $all[$ids[$j]];
            if ($a['user_id'] !== null && $b['user_id'] !== null) continue;
            $d = person_name_diff($a['w'], $b['w']);
            if ($d !== null) $found[$k] = [$d, $ids[$i], $ids[$j]];
        }
    }
    usort($found, fn($x, $y) => $x <=> $y);
    // pri troch rovnakých kartách stačí každú navyše ukázať raz
    $seen = []; $pairs = [];
    foreach ($found as [$d, $i, $j]) { if (isset($seen[$j])) continue; $seen[$j] = true; $pairs[] = [$d, $all[$i], $all[$j]]; }
    $total = count($pairs);
    $pairs = array_slice($pairs, 0, $max);
    $ids = [];
    foreach ($pairs as $p) array_push($ids, $p[1]['id'], $p[2]['id']);
    $teams = person_teams_map($ids);
    $card = fn($p) => ['id' => (int)$p['id'], 'name' => $p['name'], 'username' => (string)$p['username'], 'active' => (int)$p['active'], 'n' => (int)$p['n'], 'teams' => implode(', ', array_column($teams[$p['id']] ?? [], 'name'))];
    $out = [];
    foreach ($pairs as [$d, $a, $b]) {
        $x = person_private((int)$a['id'])['birth_date']; $y = person_private((int)$b['id'])['birth_date'];
        $out[] = ['same' => $d === 0, 'keep' => $card($a), 'drop' => $card($b), 'birth' => $x !== '' && $y !== '' && $x !== $y,
            'both' => (int)q('SELECT COUNT(*) FROM ' . t('attendance') . ' x JOIN ' . t('attendance') . ' y ON y.event_id=x.event_id AND y.person_id=? WHERE x.person_id=?', [$b['id'], $a['id']])->fetchColumn()];
    }
    return ['data' => $out, 'total' => $total];
}
