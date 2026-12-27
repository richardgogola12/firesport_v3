<?php
/**
 * Duplicity družstiev – rozpoznanie rovnakého zboru pod rôznymi názvami
 * („IMEĽ A“, „Imel“, „DHZ Imeľ“ = DHZ Imeľ, označenie A patrí k pokusu, nie k družstvu).
 * Používa ho import družstiev (preskočí duplicity) aj zlúčenie duplicít v databáze.
 */
require_once __DIR__ . '/pdhl_import.php';

/** [kľúč zboru, obec, predpona, označenie] */
function team_canon(string $name): array
{
    $raw = trim($name);
    $prefix = 'DHZ';
    if (preg_match('/^(DHZ|SDH|DPO|OHZ|HZ)\s+/iu', $raw, $m)) {
        $prefix = mb_strtoupper($m[1]);
        $raw = mb_substr($raw, mb_strlen($m[0]));
    }
    $mladez = false;
    if (preg_match('/\s*-\s*ml[aá]de[zž]\s*$/iu', $raw)) { $raw = preg_replace('/\s*-\s*ml[aá]de[zž]\s*$/iu', '', $raw); $mladez = true; }
    [$k, $text, $label] = pdhl_split_team($raw);
    if ($mladez) $label = trim($label . ' Mládež');
    $al = pdhl_aliases();
    if (isset($al[$k])) {
        [$city, $p] = $al[$k];
        $prefix = $p;
    } else {
        $city = $text === mb_strtoupper($text) ? pdhl_title($text) : $text;
        if ($prefix === 'DHZ' && in_array($k, ['all stars', 'allstars'], true)) $prefix = '';
    }
    // kľúč podľa výslednej obce – rôzne skratky (H. N. PARNOU, Hrnčiarovce n.P.) dajú ten istý kľúč
    return [pdhl_key($city), $city, $prefix, $label];
}

/** Počet znakov s diakritikou – pri výbere správneho pravopisu vyhráva ten s diakritikou */
function team_diacritics(string $s): int
{
    return (int)preg_match_all('/[^\x00-\x7F]/u', $s);
}

/** Skupiny duplicitných družstiev v databáze */
function team_duplicate_groups(): array
{
    $rows = q('SELECT tm.id, tm.name, tm.city, tm.short_name, tm.active, COUNT(a.id) AS n
        FROM ' . t('teams') . ' tm LEFT JOIN ' . t('attempts') . ' a ON a.team_id=tm.id
        GROUP BY tm.id, tm.name, tm.city, tm.short_name, tm.active ORDER BY tm.id')->fetchAll();
    $g = [];
    foreach ($rows as $r) {
        [$k, $city, $prefix, $label] = team_canon($r['name']);
        if ($k === '') continue;
        $g[$k][] = ['id' => (int)$r['id'], 'name' => $r['name'], 'attempts' => (int)$r['n'], 'active' => (int)$r['active'],
            'label' => $label, 'city' => $city, 'prefix' => $prefix];
    }
    $out = [];
    foreach ($g as $k => $members) {
        if (count($members) < 2) continue;
        // cieľ: družstvo bez označenia s najviac pokusmi
        usort($members, fn($a, $b) => [$a['label'] !== '', -$a['attempts'], $a['id']] <=> [$b['label'] !== '', -$b['attempts'], $b['id']]);
        $best = $members[0]['city'];
        $al = pdhl_aliases();
        if (!in_array($k, array_map(fn($x) => pdhl_key($x[0]), $al), true)) {
            foreach ($members as $m) if (team_diacritics($m['city']) > team_diacritics($best)) $best = $m['city'];
        }
        $prefix = $members[0]['prefix'];
        $out[] = ['key' => $k, 'target_id' => $members[0]['id'], 'name' => trim($prefix . ' ' . $best), 'city' => $best,
            'attempts' => array_sum(array_column($members, 'attempts')), 'members' => $members];
    }
    usort($out, fn($a, $b) => strcmp(pdhl_key($a['city']), pdhl_key($b['city'])));
    return $out;
}

/**
 * Zlúči vybrané skupiny: pokusy prejdú na cieľové družstvo (označenie z názvu sa zapíše k pokusu,
 * ak pokus ešte nemá vlastné), ostatné družstvá sa zmažú. Všetko alebo nič.
 * $sel: [['key' => ..., 'name' => voliteľný nový názov]]
 */
function team_merge(array $sel): array
{
    $groups = [];
    foreach (team_duplicate_groups() as $g) $groups[$g['key']] = $g;
    $pdo = db();
    $pdo->beginTransaction();
    $merged = 0; $moved = 0; $deleted = 0; $labeled = 0;
    try {
        foreach ($sel as $s) {
            $g = $groups[(string)($s['key'] ?? '')] ?? null;
            if (!$g) continue;
            $target = (int)$g['target_id'];
            $name = trim((string)($s['name'] ?? '')) !== '' ? mb_substr(trim((string)$s['name']), 0, 128) : $g['name'];
            $before = q('SELECT name, city, active FROM ' . t('teams') . ' WHERE id=?', [$target])->fetch();
            foreach ($g['members'] as $m) {
                $mid = (int)$m['id'];
                if ($m['label'] !== '') {
                    $labeled += q('UPDATE ' . t('attempts') . " SET team_label=? WHERE team_id=? AND team_label=''", [mb_substr($m['label'], 0, 32), $mid])->rowCount();
                }
                if ($mid === $target) continue;
                q('UPDATE ' . t('events') . ' SET team_id=? WHERE team_id=?', [$target, $mid]);
                $moved += q('UPDATE ' . t('attempts') . ' SET team_id=? WHERE team_id=?', [$target, $mid])->rowCount();
                // členovia zlúčeného družstva prejdú na cieľové
                try {
                    q('INSERT IGNORE INTO ' . t('team_members') . ' (team_id, user_id, created_at) SELECT ?, user_id, created_at FROM ' . t('team_members') . ' WHERE team_id=?', [$target, $mid]);
                    q('DELETE FROM ' . t('team_members') . ' WHERE team_id=?', [$mid]);
                    q('INSERT IGNORE INTO ' . t('person_teams') . ' (person_id, team_id) SELECT person_id, ? FROM ' . t('person_teams') . ' WHERE team_id=?', [$target, $mid]);
                    q('DELETE FROM ' . t('person_teams') . ' WHERE team_id=?', [$mid]);
                } catch (Throwable $ex) { }
                q('DELETE FROM ' . t('teams') . ' WHERE id=?', [$mid]);
                audit('delete', 'teams', $mid, null, ['name' => $m['name'], 'pokusy' => $m['attempts']], null, 'Zlúčené do: ' . $name);
                $deleted++;
            }
            $active = max(array_column($g['members'], 'active'));
            q('UPDATE ' . t('teams') . ' SET name=?, city=?, active=? WHERE id=?', [$name, $g['city'], $active, $target]);
            audit('update', 'teams', $target, null, $before ?: null, ['name' => $name, 'city' => $g['city'], 'active' => $active],
                'Zlúčenie duplicít (' . count($g['members']) . ' názvov)');
            $merged++;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    return ['merged' => $merged, 'deleted' => $deleted, 'moved' => $moved, 'labeled' => $labeled];
}
