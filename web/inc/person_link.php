<?php
/** Párovanie účtov s členmi (iba administrátor). Návrhy sú len pomôcka, meno si pri registrácii volí každý sám. */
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
