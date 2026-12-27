<?php
/**
 * Úplný reštart systému: overená záloha, nové prázdne tabuľky a výmena za staré.
 * Ostane iba účet administrátora, ktorý reštart spustil. Súbory config.local.php, var/person-key.php a zálohy sa nemenia.
 */
require_once __DIR__ . '/backup.php';

const RESET_WORD = 'VYMAZAŤ';

/** Tabuľky aplikácie podľa migrácií (bez prefixu). Iné tabuľky v databáze sa nikdy nedotkneme, ani keby mali podobný názov. */
function reset_tables(): array
{
    $prefix = preg_quote((string)cfg('prefix', 'firesport_v3_'), '/');
    $out = [];
    foreach (schema_migrations() as $stmts) {
        foreach ($stmts as $sql) if (preg_match('/^\s*CREATE TABLE IF NOT EXISTS `' . $prefix . '(\w+)`/', $sql, $m)) $out[$m[1]] = $m[1];
    }
    return array_values($out);
}

/** Čo je teraz v systéme (pre upozornenie na stránke) */
function reset_counts(): array
{
    $out = [];
    foreach (['events' => 'Udalosti', 'attempts' => 'Pokusy', 'teams' => 'Družstvá', 'persons' => 'Členovia', 'attendance' => 'Záznamy dochádzky', 'league_seasons' => 'Ligové ročníky', 'users' => 'Ostatné účty', 'audit_log' => 'História zmien'] as $tbl => $label) {
        $out[$label] = (int)q('SELECT COUNT(*) FROM ' . t($tbl))->fetchColumn();
    }
    $out['Ostatné účty'] = max(0, $out['Ostatné účty'] - 1); // vlastný účet administrátora ostane
    return $out;
}

function reset_drop(string $prefix, array $tables): void
{
    db()->exec('DROP TABLE IF EXISTS ' . implode(', ', array_map(fn($x) => "`$prefix$x`", $tables)));
}

/** Vráti názov zálohy a prípadné upozornenie. Ak čokoľvek zlyhá pred výmenou tabuliek, pôvodné údaje ostanú nedotknuté. */
function system_reset(int $adminId): array
{
    global $CONFIG;
    @set_time_limit(600);
    ignore_user_abort(true);
    $pdo = db();
    $prefix = (string)cfg('prefix', 'firesport_v3_');
    $new = $prefix . 'rstnew_';
    $old = $prefix . 'rstold_';
    $lock = substr($prefix . 'reset', 0, 64);
    if (!(int)q('SELECT GET_LOCK(?, 0)', [$lock])->fetchColumn()) throw new RuntimeException('Reštart už prebieha.');
    try {
        $tables = reset_tables();
        // zvyšky po prerušenom reštarte
        reset_drop($new, $tables);
        reset_drop($old, $tables);

        $backup = db_backup_create(20, true);

        // nové tabuľky vzniknú vedľa starých tými istými migráciami ako pri inštalácii
        $CONFIG['prefix'] = $new;
        try {
            schema_migrate();
        } finally {
            $CONFIG['prefix'] = $prefix;
        }
        // administrátor sa prihlási rovnako ako doteraz (heslo, odtlačok, zapamätané zariadenia)
        foreach (['users' => 'id', 'webauthn_credentials' => 'user_id', 'remember_tokens' => 'user_id'] as $tbl => $col) {
            $cols = '`' . implode('`,`', q("SHOW COLUMNS FROM `$new$tbl`")->fetchAll(PDO::FETCH_COLUMN)) . '`';
            q("INSERT INTO `$new$tbl` ($cols) SELECT $cols FROM `$prefix$tbl` WHERE `$col`=?", [$adminId]);
        }
        q("UPDATE `{$new}users` SET member_state=0 WHERE id=?", [$adminId]);
        // ID zmazaných účtov sa nepoužijú znova, aby staré prihlásenie nikdy neplatilo pre nový účet
        $next = (int)q("SELECT MAX(id)+1 FROM `{$prefix}users`")->fetchColumn();
        $pdo->exec("ALTER TABLE `{$new}users` AUTO_INCREMENT=$next");
        q("INSERT INTO `{$new}settings` (`key`,`value`) SELECT `key`,`value` FROM `{$prefix}settings` WHERE `key` IN ('installed_sha','updated_at')");
        if ((int)q("SELECT COUNT(*) FROM `{$new}users` WHERE id=? AND role='admin' AND active=1", [$adminId])->fetchColumn() !== 1) {
            throw new RuntimeException('Účet administrátora sa nepodarilo preniesť, nič sa nezmazalo.');
        }

        // výmena všetkých tabuliek naraz: iné požiadavky vidia buď starý, alebo nový systém
        $ren = [];
        foreach ($tables as $x) {
            $ren[] = "`$prefix$x` TO `$old$x`";
            $ren[] = "`$new$x` TO `$prefix$x`";
        }
        $pdo->exec('RENAME TABLE ' . implode(', ', $ren));

        // odhlásiť všetkých ostatných a zahodiť vypočítané štatistiky
        $keep = 'sess_' . session_id();
        foreach (glob(APP_ROOT . '/var/sessions/sess_*') ?: [] as $f) if (basename($f) !== $keep) @unlink($f);
        foreach (glob(APP_ROOT . '/var/cache/team_*') ?: [] as $f) @unlink($f);

        $warning = '';
        try {
            reset_drop($old, $tables);
        } catch (Throwable $e) {
            error_log('[firesport_v3] reset: ' . $e->getMessage());
            $warning = 'Systém je prázdny, ale staré tabuľky (' . $old . '…) sa nepodarilo odstrániť z databázy. Zmaž ich cez phpMyAdmin.';
        }
        return ['backup' => basename($backup), 'warning' => $warning];
    } catch (Throwable $e) {
        try { reset_drop($new, reset_tables()); } catch (Throwable $e2) { }
        throw $e;
    } finally {
        try { q('SELECT RELEASE_LOCK(?)', [$lock])->fetchColumn(); } catch (Throwable $e) { }
    }
}
