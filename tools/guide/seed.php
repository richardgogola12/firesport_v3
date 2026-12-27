<?php
/**
 * Vymyslené údaje pre obrázky v návode a príručke. Spúšťaj IBA nad prázdnou testovacou databázou:
 *   FS_GUIDE_SEED=1 php tools/guide/seed.php
 */
if (PHP_SAPI !== 'cli' || getenv('FS_GUIDE_SEED') !== '1') exit("Nastav FS_GUIDE_SEED=1\n");
require __DIR__ . '/../../web/inc/bootstrap.php';
require __DIR__ . '/../../web/inc/results.php';
require __DIR__ . '/../../web/inc/entities.php';
if ((int)q('SELECT COUNT(*) FROM ' . t('events'))->fetchColumn() || (int)q('SELECT COUNT(*) FROM ' . t('users'))->fetchColumn() > 1) exit("Databáza nie je prázdna, končím.\n");
mt_srand(7);

$ins = function (string $tbl, array $d): int {
    q('INSERT INTO ' . t($tbl) . ' (`' . implode('`,`', array_keys($d)) . '`) VALUES (' . implode(',', array_fill(0, count($d), '?')) . ')', array_values($d));
    return (int)db()->lastInsertId();
};
$admin = (int)q('SELECT id FROM ' . t('users') . " WHERE role='admin'")->fetchColumn();
$hash = password_hash('ukazka-12345', PASSWORD_DEFAULT);

// družstvá – obce neexistujú
$teams = [];
foreach (['Horná Lúka', 'Dolná Lúka', 'Kamenný Brod', 'Vŕbová', 'Jasenová Dolina', 'Medvedie', 'Studnička', 'Podhájik', 'Lipový Vŕšok', 'Zlatá Osada', 'Rybníček', 'Orechovník'] as $c)
    $teams[$c] = $ins('teams', ['name' => 'DHZ ' . $c, 'city' => $c]);
$home = $teams['Horná Lúka'];

// druhy udalostí
$type = array_column(q('SELECT id, name FROM ' . t('event_types'))->fetchAll(), 'id', 'name');
q('UPDATE ' . t('event_types') . ' SET track_attendance=1');
q('UPDATE ' . t('event_types') . ' SET is_private=1 WHERE id=?', [$type['Tréning']]);
$type['Brigáda'] = $ins('event_types', ['name' => 'Brigáda', 'is_private' => 1, 'track_attendance' => 1, 'sort_order' => 3]);
$type['Teambuilding'] = $ins('event_types', ['name' => 'Teambuilding', 'is_private' => 1, 'track_attendance' => 1, 'sort_order' => 4]);

// liga
$league = $ins('leagues', ['name' => 'Lúčna hasičská liga', 'short_name' => 'LHL']);
$season = $ins('league_seasons', ['league_id' => $league, 'year' => (int)date('Y'), 'name' => '']);
foreach (default_points_key() as $place => $pts) $ins('league_points', ['season_id' => $season, 'place' => $place, 'points' => $pts]);

// účty a členovia
$people = ['Peter Hudák' => $admin];
foreach (['Jana Malá' => 'jana.mala', 'Marek Kráľ' => 'marek.kral', 'Eva Horská' => 'eva.horska'] as $n => $un)
    $people[$n] = $ins('users', ['username' => $un, 'password_hash' => $hash, 'name' => $n, 'email' => $un . '@example.com']);
foreach (['Tomáš Biely' => 'tomas.biely', 'Zuzana Lesná' => 'zuzka22'] as $n => $un)
    $ins('users', ['username' => $un, 'password_hash' => $hash, 'name' => $n, 'email' => $un . '@example.com']);
$pid = [];
foreach (['Peter Hudák', 'Jana Malá', 'Marek Kráľ', 'Eva Horská', 'Tomáš Biely', 'Zuzana Lesná', 'Ján Potočný', 'Lucia Brezová', 'Michal Dubový', 'Katarína Jasná', 'Filip Skalný'] as $n) {
    $pid[$n] = $ins('persons', ['user_id' => $people[$n] ?? null, 'name' => $n, 'created_by' => $admin]);
    $ins('person_teams', ['person_id' => $pid[$n], 'team_id' => $home]);
}
q('UPDATE ' . t('users') . ' SET member_state=1 WHERE id IN (' . implode(',', $people) . ')');
person_private_save($pid['Jana Malá'], ['birth_date' => '1998-04-12', 'phone' => '+421 900 000 001', 'email' => 'jana.mala@example.com', 'address' => 'Hlavná 1, Horná Lúka', 'emergency_name' => 'Ivan Malý', 'emergency_phone' => '+421 900 000 002', 'shirt' => 'M']);

$sex = array_column(q('SELECT id, code FROM ' . t('sex_types'))->fetchAll(), 'id', 'code');
$cat = array_column(q('SELECT id, code FROM ' . t('categ_types'))->fetchAll(), 'id', 'code');
$tt = array_column(q('SELECT id, code FROM ' . t('time_types'))->fetchAll(), 'id', 'code');
$flag = array_column(q('SELECT id, code FROM ' . t('flag_types'))->fetchAll(), 'id', 'code');

$event = function (string $name, string $date, string $kind, string $place, bool $isLeague = false, string $name2 = '') use ($ins, $type, $season, $admin, $home) {
    return $ins('events', ['name1' => $name, 'name2' => $name2, 'event_date' => $date, 'start_time' => $kind === 'Súťaž' ? '14:00' : '17:30', 'place' => $place, 'organizer' => $kind === 'Súťaž' ? 'DHZ ' . $place : '', 'entry_fee' => $kind === 'Súťaž' ? 20 : null,
        'event_type_id' => $type[$kind], 'league_season_id' => $isLeague ? $season : null, 'created_by' => $admin, 'team_id' => $home]);
};
$run = function (int $ev, array $list, string $s, bool $isLeague, int $order, int $pending = 0) use ($ins, $sex, $cat, $tt, $flag, $admin) {
    $n = count($list);
    foreach (array_values($list) as $i => $tid) {
        $wait = $i >= $n - $pending;
        $f = $wait ? 'N/A' : ($i === 4 ? 'NP' : 'OK');
        $base = $s === 'M' ? 13.6 : 16.2;
        $lp = $f === 'OK' ? round($base + mt_rand(0, 420) / 100, 2) : null;
        $pp = $f === 'OK' ? round($base + mt_rand(0, 420) / 100, 2) : null;
        $a = $ins('attempts', ['event_id' => $ev, 'team_id' => $tid, 'sort_order' => ++$order, 'is_league' => $isLeague ? 1 : 0, 'is_competitive' => 1, 'is_paid' => 1,
            'categ_type_id' => $cat['S'], 'sex_type_id' => $sex[$s], 'flag_type_id' => $flag[$f], 'final_time' => $lp ? max($lp, $pp) : null, 'best_time' => $lp ? min($lp, $pp) : null, 'created_by' => $admin]);
        if ($lp) { $ins('attempt_times', ['attempt_id' => $a, 'time_type_id' => $tt['LP'], 'time_value' => $lp]); $ins('attempt_times', ['attempt_id' => $a, 'time_type_id' => $tt['PP'], 'time_value' => $pp]); }
        if (!$wait) $last = $a; elseif (!isset($next)) $next = $a;
    }
    if (isset($next)) q('UPDATE ' . t('events') . ' SET base_attempt_id=?, last_attempt_id=? WHERE id=?', [$next, $last ?? null, $ev]);
    return $order;
};
$attend = function (int $ev, array $exc = []) use ($ins, $pid, $admin) {
    foreach ($pid as $n => $p) {
        $r = mt_rand(1, 100);
        $st = $exc[$n] ?? ($r <= 76 ? 'present' : ($r <= 84 ? 'late' : ($r <= 94 ? 'excused' : 'absent')));
        $ins('attendance', ['event_id' => $ev, 'person_id' => $p, 'status' => $st, 'marked_by' => $admin]);
    }
};

$y = date('Y');
$all = array_values($teams);
foreach ([['Pohár obce Dolná Lúka', "$y-05-16", 'Dolná Lúka'], ['Memoriál pri potoku', "$y-06-13", 'Kamenný Brod'], ['Nočná súťaž', "$y-07-11", 'Vŕbová'], ['O pohár starostu', "$y-08-22", 'Horná Lúka'], ['Finále ligy', "$y-09-19", 'Medvedie']] as $i => [$n, $d, $p]) {
    $ev = $event($n, $d, 'Súťaž', $p, true, ($i + 1) . '. kolo');
    $list = $all; shuffle($list); $list = array_slice($list, 0, 9);
    if (!in_array($home, $list, true)) $list[2] = $home;
    $o = $run($ev, $list, 'M', true, 0);
    $list = $all; shuffle($list); $run($ev, array_slice($list, 0, 5), 'Z', true, $o);
    $attend($ev);
}
foreach (['03-07', '04-11', '04-25', '05-09', '06-06', '07-04', '08-08', '09-12', '10-10'] as $d) $attend($event('Tréning na ihrisku', "$y-$d", 'Tréning', 'Horná Lúka'));
$attend($event('Jarná brigáda v zbrojnici', "$y-03-28", 'Brigáda', 'Horná Lúka'));
$attend($event('Príprava dreva na zimu', "$y-11-14", 'Brigáda', 'Horná Lúka'));
$attend($event('Splav a opekačka', "$y-08-29", 'Teambuilding', 'Zlatá Osada'));
// dnešná súťaž, ktorá práve beží (základňa, live)
$ev = $event('Zimný pohár', date('Y-m-d'), 'Súťaž', 'Horná Lúka', false, 'Ukážková súťaž');
$run($ev, array_slice(array_unique(array_merge([$teams['Vŕbová'], $teams['Medvedie'], $teams['Kamenný Brod']], $all)), 0, 10), 'M', false, 0, 4);
$cup = $ev;
// udalosti bez pokusov, zatiaľ bez dochádzky
$event('Vianočná brigáda', date('Y-m-d', strtotime('-1 day')), 'Brigáda', 'Horná Lúka');
$event('Novoročný teambuilding', date('Y-m-d', strtotime('+3 days')), 'Teambuilding', 'Studnička');
// ukážka histórie zmien
foreach ([['create', 'events', 'Udalosti: Novoročný teambuilding', null], ['create', 'events', 'Udalosti: Zimný pohár', null], ['create', 'attempt', 'Hromadne pridané pokusy: 10', null],
    ['update', 'attempt', 'Pokus: DHZ Medvedie', [['LP' => null, 'PP' => null], ['LP' => 13.73, 'PP' => 13.77]]], ['update', 'events', 'Udalosti: Zimný pohár', [['Miesto konania' => 'Vŕbová'], ['Miesto konania' => 'Horná Lúka']]]] as $i => [$a, $e, $sum, $ch])
    $ins('audit_log', ['created_at' => date('Y-m-d H:i:s', time() - 3600 + $i * 400), 'user_id' => $admin, 'user_name' => 'Peter Hudák', 'ip' => '192.0.2.10', 'action' => $a, 'entity' => $e, 'event_id' => $i ? $cup : null, 'summary' => $sum, 'changes' => null]);
echo "Hotovo\n";
