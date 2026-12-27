<?php
/** Hromadný import členov (volá iba administrátor cez person_import). Najprv sa zostaví plán, zapisuje sa až pri $commit. */
require_once __DIR__ . '/teams_dedupe.php';

/** Kľúč mena na porovnanie: malé písmená, bez diakritiky */
function person_name_key(string $n): string
{
    return strtr(mb_strtolower($n), ['á' => 'a', 'ä' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'í' => 'i', 'ĺ' => 'l', 'ľ' => 'l', 'ň' => 'n', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'ő' => 'o',
        'ŕ' => 'r', 'ř' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u', 'ů' => 'u', 'ü' => 'u', 'ű' => 'u', 'ý' => 'y', 'ž' => 'z']);
}

/** Dátum zo zoznamu („12. 4. 2008“, „12/4/2008“, „2008-04-12“) na RRRR-MM-DD; nerozpoznaný text vráti bez zmeny */
function person_import_date(string $v): string
{
    if (preg_match('#^(\d{1,2})\s*[./-]\s*(\d{1,2})\s*[./-]\s*(\d{4})$#', $v, $m)) return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $v, $m)) return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
    return $v;
}

/**
 * @param array $rows [['line','name','teams','username', + kľúče PERSON_FIELDS], …]
 * Vráti riadky s tým, čo sa stane (new / update / same / skip), počty, neznáme družstvá
 * a people = kľúč mena => id (0 = nový v náhľade, null = nejednoznačné meno). Beží aj vo vnútri cudzej transakcie.
 */
function person_import(array $rows, int $defaultTeam, bool $createTeams, bool $commit): array
{
    if (!$rows) throw new RuntimeException('Súbor neobsahuje žiadne mená.');
    if (count($rows) > 3000) throw new RuntimeException('Naraz môžeš importovať najviac 3000 členov.');
    $pdo = db();
    $uid = (int)current_user()['id'];

    // družstvá podľa presného názvu a podľa obce
    $teams = []; $exact = []; $canon = [];
    foreach (q('SELECT id, name FROM ' . t('teams') . ' ORDER BY active DESC, id')->fetchAll() as $r) {
        $teams[(int)$r['id']] = $r['name'];
        $exact[mb_strtolower(trim($r['name']))] = $exact[mb_strtolower(trim($r['name']))] ?? (int)$r['id'];
        $k = team_canon($r['name'])[0];
        if ($k !== '') $canon[$k] = $canon[$k] ?? (int)$r['id'];
    }
    if ($defaultTeam && !isset($teams[$defaultTeam])) throw new RuntimeException('Vybrané družstvo neexistuje.');
    $findTeam = function (string $n) use (&$exact, &$canon): ?int {
        $k = team_canon($n)[0];
        return $exact[mb_strtolower($n)] ?? ($k !== '' ? $canon[$k] ?? null : null);
    };
    $newTeams = []; // kľúč => názov

    // známi členovia podľa mena
    $byName = []; $byUser = [];
    foreach (q('SELECT p.id, p.user_id, COALESCE(NULLIF(u.name,""), p.name) AS name FROM ' . t('persons') . ' p LEFT JOIN ' . t('users') . ' u ON u.id=p.user_id ORDER BY p.id')->fetchAll() as $r) {
        $e = ['id' => (int)$r['id'], 'user' => $r['user_id'] === null ? null : (int)$r['user_id']];
        $byName[person_name_key($r['name'])][] = $e;
        if ($e['user']) $byUser[$e['user']] = $e;
    }
    $users = [];
    foreach (q('SELECT id, username, IF(name<>"", name, username) AS name FROM ' . t('users') . ' WHERE active=1')->fetchAll() as $r) $users[mb_strtolower($r['username'])] = $r;
    $priv = []; // osobné údaje známych členov, čítajú sa iba pri zhode mena
    $getPriv = function (int $id) use (&$priv): array { return $priv[$id] = $priv[$id] ?? person_private($id); };

    $out = []; $plan = []; $done = []; $doneNew = []; $people = [];
    $counts = ['new' => 0, 'update' => 0, 'same' => 0, 'skip' => 0];
    foreach (array_values($rows) as $i => $row) {
        $get = fn(string $k): string => is_array($row) && is_scalar($row[$k] ?? null) ? trim((string)$row[$k]) : '';
        $res = ['line' => (int)$get('line') ?: $i + 2, 'name' => mb_substr($get('name'), 0, 128), 'teams' => [], 'action' => 'skip', 'notes' => []];
        $finish = function (string $action) use (&$res, &$out, &$counts): void { $res['action'] = $action; $counts[$action]++; $out[] = $res; };
        try { $name = $res['name'] = person_clean_name($get('name')); }
        catch (RuntimeException $e) { $res['notes'][] = $e->getMessage(); $finish('skip'); continue; }

        // osobné údaje: neplatné pole sa vynechá s upozornením
        $data = [];
        foreach (PERSON_FIELDS as $k => [$label]) {
            $v = $k === 'birth_date' ? person_import_date($get($k)) : $get($k);
            if ($v === '') continue;
            try { $data += person_private_clean([$k => $v]); }
            catch (RuntimeException $e) { $res['notes'][] = $label . ' sa vynechá (neplatná hodnota).'; }
        }

        // družstvá; názov môže obsahovať čiarku, preto sa najprv skúsi celý
        $ids = []; $keys = [];
        $txt = $get('teams');
        $parts = $txt === '' ? [] : ($findTeam($txt) ? [$txt] : preg_split('/\s*[;,\n]\s*/u', $txt, -1, PREG_SPLIT_NO_EMPTY));
        foreach ($parts as $n) {
            $n = mb_substr(trim($n), 0, 128);
            if ($n === '') continue;
            if ($tid = $findTeam($n)) { $ids[$tid] = $tid; continue; }
            $k = team_canon($n)[0] ?: mb_strtolower($n);
            $newTeams[$k] = $newTeams[$k] ?? $n;
            if ($createTeams) $keys[$k] = $k;
        }
        if (!$parts && $defaultTeam) $ids[$defaultTeam] = $defaultTeam;
        $res['teams'] = array_merge(array_map(fn($x) => $teams[$x], array_values($ids)), array_map(fn($k) => $newTeams[$k], array_values($keys)));

        // účet iba podľa výslovne zadaného prihlasovacieho mena
        $user = null;
        if (($un = $get('username')) !== '') {
            $acc = $users[mb_strtolower($un)] ?? null;
            if (!$acc) $res['notes'][] = 'Účet „' . mb_substr($un, 0, 64) . '“ neexistuje, člen bude bez účtu.';
            else {
                $user = (int)$acc['id'];
                if (person_name_key($acc['name']) !== person_name_key($name)) $res['notes'][] = 'Účet patrí menu „' . $acc['name'] . '“, skontroluj ho.';
            }
        }

        $nk = person_name_key($name);
        $birth = $data['birth_date'] ?? '';
        $target = $user ? $byUser[$user] ?? null : null;
        if (!$target) {
            $cand = array_values(array_filter($byName[$nk] ?? [], function ($c) use ($user, $birth, $getPriv) {
                if ($user && $c['user']) return false; // karta patrí inému účtu
                if ($birth === '') return true;
                $b = $getPriv($c['id'])['birth_date'];
                return $b === '' || $b === $birth;
            }));
            if (count($cand) > 1 && $birth !== '') {
                $same = array_values(array_filter($cand, fn($c) => $getPriv($c['id'])['birth_date'] === $birth));
                if (count($same) === 1) $cand = $same;
            }
            if (count($cand) > 1 && $ids) {
                $tm = person_teams_map(array_column($cand, 'id'));
                $same = array_values(array_filter($cand, fn($c) => array_intersect(array_column($tm[$c['id']] ?? [], 'id'), $ids)));
                if (count($same) === 1) $cand = $same;
            }
            if (count($cand) > 1) { $res['notes'][] = 'V systéme je viac členov s týmto menom, uprav ho ručne.'; $people[$nk] = null; $finish('skip'); continue; }
            $target = $cand[0] ?? null;
        }
        // ten istý človek dvakrát v súbore
        $dup = $target && isset($done[$target['id']]);
        foreach ($doneNew[$nk] ?? [] as $d) {
            if (!$target && ($user === null || $d['user'] === null || $d['user'] === $user) && ($birth === '' || $d['birth'] === '' || $d['birth'] === $birth)) $dup = true;
        }
        if ($user && isset($done['u' . $user])) $dup = true;
        if ($dup) { $res['notes'][] = 'Ten istý člen je v súbore viackrát.'; $finish('skip'); continue; }
        if ($user) $done['u' . $user] = true;

        // dvaja rôzni ľudia s rovnakým menom v súbore: podľa mena ich už nemožno rozlíšiť
        $people[$nk] = array_key_exists($nk, $people) ? null : ($target['id'] ?? 0);
        if (!$target) {
            $doneNew[$nk][] = ['user' => $user, 'birth' => $birth];
            $plan[] = ['id' => 0, 'name' => $name, 'user' => $user, 'data' => $data, 'ids' => $ids, 'keys' => $keys];
            $finish('new');
            continue;
        }
        $pid = $target['id'];
        $done[$pid] = true;
        $old = $getPriv($pid);
        $add = array_filter($data, fn($v, $k) => $old[$k] === '', ARRAY_FILTER_USE_BOTH);
        $kept = array_filter($data, fn($v, $k) => $old[$k] !== '' && $old[$k] !== $v, ARRAY_FILTER_USE_BOTH);
        if ($kept) $res['notes'][] = 'Ostáva pôvodné: ' . implode(', ', array_map(fn($k) => PERSON_FIELDS[$k][0], array_keys($kept))) . '.';
        $ids = array_diff($ids, array_column(person_teams_map([$pid])[$pid] ?? [], 'id'));
        $link = $user && !$target['user'] ? $user : null;
        if (!$add && !$ids && !$keys && !$link) { $finish('same'); continue; }
        $plan[] = ['id' => $pid, 'name' => $name, 'user' => $link, 'data' => $add ? array_merge($old, $add) : [], 'ids' => $ids, 'keys' => $keys];
        $finish('update');
    }

    if ($commit && $plan) {
        $own = !$pdo->inTransaction();
        if ($own) $pdo->beginTransaction();
        try {
            $made = [];
            foreach ($plan as $p) {
                foreach ($p['keys'] as $k) {
                    if (!isset($made[$k])) {
                        q('INSERT INTO ' . t('teams') . ' (name) VALUES (?)', [$newTeams[$k]]);
                        $made[$k] = (int)$pdo->lastInsertId();
                        audit('create', 'teams', $made[$k], null, null, ['name' => $newTeams[$k]], 'Družstvo z importu členov');
                    }
                    $p['ids'][] = $made[$k];
                }
                $pid = $p['id'];
                if (!$pid) {
                    q('INSERT INTO ' . t('persons') . ' (user_id, name, created_by) VALUES (?,?,?)', [$p['user'], $p['name'], $uid]);
                    $pid = (int)$pdo->lastInsertId();
                    if (isset($people[person_name_key($p['name'])])) $people[person_name_key($p['name'])] = $pid;
                } elseif ($p['user']) {
                    q('UPDATE ' . t('persons') . ' SET user_id=? WHERE id=? AND user_id IS NULL', [$p['user'], $pid]);
                }
                if ($p['data']) person_private_save($pid, $p['data']);
                foreach ($p['ids'] as $tid) q('INSERT IGNORE INTO ' . t('person_teams') . ' (person_id, team_id) VALUES (?,?)', [$pid, $tid]);
            }
            if ($own) $pdo->commit();
        } catch (Throwable $e) {
            if ($own && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        audit('create', 'persons', null, null, null, null, 'Import členov: noví ' . $counts['new'] . ', doplnení ' . $counts['update']);
    }
    return ['rows' => $out, 'counts' => $counts, 'unknown_teams' => array_values($newTeams), 'people' => $people];
}
