<?php
/**
 * Databázové migrácie. Každá migrácia sa spustí iba raz (verzia v tabuľke settings).
 * Nové zmeny DB vždy pridávaj na KONIEC poľa – autoupdate ich spustí automaticky.
 */

function schema_migrations(): array
{
    $E = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_slovak_ci';
    return [
        1 => [
            "CREATE TABLE IF NOT EXISTS " . t('settings') . " (
                `key` VARCHAR(64) NOT NULL PRIMARY KEY,
                `value` TEXT NULL
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('users') . " (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(64) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                name VARCHAR(128) NOT NULL DEFAULT '',
                role ENUM('admin','user') NOT NULL DEFAULT 'user',
                active TINYINT(1) NOT NULL DEFAULT 1,
                last_login DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('webauthn_credentials') . " (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                credential_id VARCHAR(512) NOT NULL,
                public_key TEXT NOT NULL,
                sign_count INT UNSIGNED NOT NULL DEFAULT 0,
                name VARCHAR(128) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                last_used DATETIME NULL,
                UNIQUE KEY uq_cred (credential_id(255)),
                KEY k_user (user_id)
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('device_tokens') . " (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                token_hash CHAR(64) NOT NULL UNIQUE,
                device_name VARCHAR(128) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                last_used DATETIME NULL,
                KEY k_user (user_id)
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('teams') . " (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(128) NOT NULL,
                city VARCHAR(128) NOT NULL DEFAULT '',
                short_name VARCHAR(32) NOT NULL DEFAULT '',
                active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('event_types') . " (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(64) NOT NULL,
                sort_order INT NOT NULL DEFAULT 0
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('time_types') . " (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                code VARCHAR(16) NOT NULL UNIQUE,
                name VARCHAR(64) NOT NULL DEFAULT '',
                sort_order INT NOT NULL DEFAULT 0
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('sex_types') . " (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                code VARCHAR(8) NOT NULL UNIQUE,
                name VARCHAR(64) NOT NULL DEFAULT '',
                sort_order INT NOT NULL DEFAULT 0
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('categ_types') . " (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                code VARCHAR(8) NOT NULL UNIQUE,
                name VARCHAR(64) NOT NULL DEFAULT '',
                sort_order INT NOT NULL DEFAULT 0
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('flag_types') . " (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                code VARCHAR(8) NOT NULL UNIQUE,
                name VARCHAR(64) NOT NULL DEFAULT '',
                is_valid TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'pokus s platným časom – vstupuje do poradia',
                is_pending TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'ešte nebežali',
                color VARCHAR(16) NOT NULL DEFAULT 'secondary',
                sort_order INT NOT NULL DEFAULT 0
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('leagues') . " (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(128) NOT NULL,
                short_name VARCHAR(32) NOT NULL DEFAULT ''
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('league_seasons') . " (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                league_id INT UNSIGNED NOT NULL,
                year SMALLINT NOT NULL,
                name VARCHAR(128) NOT NULL DEFAULT '',
                active TINYINT(1) NOT NULL DEFAULT 1,
                KEY k_league (league_id)
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('league_points') . " (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                season_id INT UNSIGNED NOT NULL,
                place SMALLINT NOT NULL,
                points DECIMAL(6,2) NOT NULL DEFAULT 0,
                UNIQUE KEY uq_sp (season_id, place)
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('events') . " (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name1 VARCHAR(160) NOT NULL,
                name2 VARCHAR(160) NOT NULL DEFAULT '',
                event_date DATE NOT NULL,
                start_time TIME NULL,
                place VARCHAR(160) NOT NULL DEFAULT '',
                organizer VARCHAR(160) NOT NULL DEFAULT '',
                entry_fee DECIMAL(8,2) NULL,
                event_type_id INT UNSIGNED NULL,
                league_season_id INT UNSIGNED NULL,
                note TEXT NULL,
                base_attempt_id INT UNSIGNED NULL COMMENT 'pokus na základni',
                last_attempt_id INT UNSIGNED NULL COMMENT 'naposledy zapísaný čas',
                live_config TEXT NULL,
                created_by INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY k_date (event_date)
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('attempts') . " (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                event_id INT UNSIGNED NOT NULL,
                team_id INT UNSIGNED NOT NULL,
                team_label VARCHAR(32) NOT NULL DEFAULT '' COMMENT 'napr. A / B',
                sort_order INT NOT NULL DEFAULT 0,
                is_league TINYINT(1) NOT NULL DEFAULT 0,
                is_competitive TINYINT(1) NOT NULL DEFAULT 1,
                categ_type_id INT UNSIGNED NULL,
                sex_type_id INT UNSIGNED NULL,
                flag_type_id INT UNSIGNED NULL,
                final_time DECIMAL(8,3) NULL COMMENT 'väčší z časov (LP/PP)',
                best_time DECIMAL(8,3) NULL COMMENT 'menší z časov – rozhoduje pri rovnosti',
                note VARCHAR(255) NOT NULL DEFAULT '',
                created_by INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY k_event (event_id, sort_order)
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('attempt_times') . " (
                attempt_id INT UNSIGNED NOT NULL,
                time_type_id INT UNSIGNED NOT NULL,
                time_value DECIMAL(8,3) NULL,
                PRIMARY KEY (attempt_id, time_type_id)
            ) $E",
        ],
        // 2: základné číselníky podľa zadania
        2 => [
            "INSERT IGNORE INTO " . t('time_types') . " (code,name,sort_order) VALUES ('LP','Ľavý prúd',1),('PP','Pravý prúd',2)",
            "INSERT IGNORE INTO " . t('sex_types') . " (code,name,sort_order) VALUES ('M','Muži',1),('Z','Ženy',2)",
            "INSERT IGNORE INTO " . t('categ_types') . " (code,name,sort_order) VALUES ('S','Šport',1),('K','Klasika',2)",
            "INSERT IGNORE INTO " . t('flag_types') . " (code,name,is_valid,is_pending,color,sort_order) VALUES
                ('N/A','Ešte nebežali',0,1,'secondary',4),
                ('OK','Úspešný pokus',1,0,'success',1),
                ('NP','Nedokončený pokus',0,0,'warning',2),
                ('D','Diskvalifikácia',0,0,'danger',3)",
        ],
        // 3: registrácia a ochrana prihlásenia
        3 => [
            "ALTER TABLE " . t('users') . " ADD COLUMN email VARCHAR(190) NOT NULL DEFAULT '' AFTER name",
            "CREATE TABLE IF NOT EXISTS " . t('login_attempts') . " (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                ip VARCHAR(45) NOT NULL,
                username VARCHAR(64) NOT NULL DEFAULT '',
                kind VARCHAR(16) NOT NULL DEFAULT 'login',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY k_ip (ip, kind, created_at),
                KEY k_user (username, kind, created_at)
            ) $E",
        ],
        // 4: zaplatené štartovné pri pokuse
        4 => [
            "ALTER TABLE " . t('attempts') . " ADD COLUMN is_paid TINYINT(1) NOT NULL DEFAULT 0 AFTER is_competitive",
        ],
        // 5: ligové bodovanie podľa kategórie (pohlavie + kategória), 0 = platí pre všetky
        5 => [
            "ALTER TABLE " . t('league_points') . " ADD COLUMN sex_type_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER season_id, ADD COLUMN categ_type_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER sex_type_id",
            "ALTER TABLE " . t('league_points') . " DROP INDEX uq_sp, ADD UNIQUE KEY uq_scp (season_id, sex_type_id, categ_type_id, place)",
        ],
        // 6: zapisovatelia udalosti, história zmien, logo ligy
        6 => [
            "CREATE TABLE IF NOT EXISTS " . t('event_editors') . " (
                event_id INT UNSIGNED NOT NULL,
                user_id INT UNSIGNED NOT NULL,
                added_by INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (event_id, user_id),
                KEY k_user (user_id)
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('audit_log') . " (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                user_id INT UNSIGNED NULL,
                user_name VARCHAR(128) NOT NULL DEFAULT '',
                ip VARCHAR(45) NOT NULL DEFAULT '',
                action VARCHAR(32) NOT NULL,
                entity VARCHAR(40) NOT NULL,
                entity_id INT UNSIGNED NULL,
                event_id INT UNSIGNED NULL,
                summary VARCHAR(255) NOT NULL DEFAULT '',
                changes MEDIUMTEXT NULL,
                KEY k_event (event_id, id),
                KEY k_entity (entity, entity_id),
                KEY k_created (created_at)
            ) $E",
            "ALTER TABLE " . t('leagues') . " ADD COLUMN logo MEDIUMTEXT NULL",
        ],
        // 7: uložené nastavenia tabuliek (filtre, zoradenie, šírky stĺpcov) pri účte
        7 => [
            "CREATE TABLE IF NOT EXISTS " . t('user_ui_state') . " (
                user_id INT UNSIGNED NOT NULL,
                skey VARCHAR(120) NOT NULL,
                data MEDIUMTEXT NOT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id, skey)
            ) $E",
        ],
        // 8: indexy pre veľa dát (štatistiky družstiev, ligové tabuľky, zoznamy)
        8 => [
            "ALTER TABLE " . t('attempts') . " ADD KEY k_team (team_id, event_id)",
            "ALTER TABLE " . t('events') . " ADD KEY k_season (league_season_id, event_date), ADD KEY k_created (created_by)",
            "ALTER TABLE " . t('audit_log') . " ADD KEY k_user (user_id, id)",
        ],
        9 => [
            // neverejné druhy udalostí (tréningy) a členovia družstiev, ktorí ich smú vidieť
            "ALTER TABLE " . t('event_types') . " ADD COLUMN is_private TINYINT(1) NOT NULL DEFAULT 0",
            "CREATE TABLE IF NOT EXISTS " . t('team_members') . " (
                team_id INT NOT NULL,
                user_id INT NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (team_id, user_id),
                KEY k_user (user_id)
            ) $E",
        ],
        10 => [
            // „Zapamätať si ma“ – v DB je iba SHA-256 hash tajnej časti tokenu
            "CREATE TABLE IF NOT EXISTS " . t('remember_tokens') . " (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                selector CHAR(24) NOT NULL,
                validator_hash CHAR(64) NOT NULL,
                user_agent VARCHAR(190) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                last_used DATETIME NULL,
                expires_at DATETIME NOT NULL,
                UNIQUE KEY u_sel (selector),
                KEY k_user (user_id)
            ) $E",
        ],
        11 => [
            // dochádzka: členovia (aj bez účtu), ich družstvá, fotky, záznamy a správcovia dochádzky udalosti
            "CREATE TABLE IF NOT EXISTS " . t('persons') . " (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NULL COMMENT 'prepojený účet',
                name VARCHAR(128) NOT NULL,
                private_enc TEXT NULL COMMENT 'osobné údaje, šifrované',
                active TINYINT(1) NOT NULL DEFAULT 1,
                created_by INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY u_user (user_id),
                KEY k_created (created_by)
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('person_teams') . " (
                person_id INT UNSIGNED NOT NULL,
                team_id INT UNSIGNED NOT NULL,
                PRIMARY KEY (person_id, team_id),
                KEY k_team (team_id)
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('person_photos') . " (
                person_id INT UNSIGNED NOT NULL PRIMARY KEY,
                photo_enc MEDIUMTEXT NOT NULL,
                thumb_enc MEDIUMTEXT NOT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('attendance') . " (
                event_id INT UNSIGNED NOT NULL,
                person_id INT UNSIGNED NOT NULL,
                status ENUM('present','late','excused','absent') NOT NULL,
                note VARCHAR(160) NOT NULL DEFAULT '',
                marked_by INT UNSIGNED NULL,
                marked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (event_id, person_id),
                KEY k_person (person_id)
            ) $E",
            "CREATE TABLE IF NOT EXISTS " . t('attendance_managers') . " (
                event_id INT UNSIGNED NOT NULL,
                user_id INT UNSIGNED NOT NULL,
                added_by INT UNSIGNED NULL,
                PRIMARY KEY (event_id, user_id),
                KEY k_user (user_id)
            ) $E",
            // doterajší členovia družstiev s účtom sú hneď v ponuke
            "INSERT IGNORE INTO " . t('persons') . " (user_id, name) SELECT DISTINCT u.id, IF(u.name<>'', u.name, u.username) FROM " . t('users') . " u JOIN " . t('team_members') . " tm ON tm.user_id=u.id",
        ],
        12 => [
            "ALTER TABLE " . t('event_types') . " ADD COLUMN track_attendance TINYINT(1) NOT NULL DEFAULT 0 AFTER is_private",
        ],
        13 => [
            "ALTER TABLE " . t('users') . " ADD COLUMN can_attendance TINYINT(1) NOT NULL DEFAULT 0 AFTER role",
        ],
        14 => [
            // párovanie s členom: 0 = nevyriešené, 1 = vyriešené (spárovaný / nový člen), 2 = účet nie je člen
            "ALTER TABLE " . t('users') . " ADD COLUMN member_state TINYINT NOT NULL DEFAULT 0 AFTER can_attendance",
        ],
        15 => [
            // pre ktoré družstvo udalosť je – jeho členovia ju vidia, aj keď nemá pokusy ani dochádzku
            "ALTER TABLE " . t('events') . " ADD COLUMN team_id INT UNSIGNED NULL, ADD KEY k_team (team_id)",
            // staršie udalosti s dochádzkou: družstvo, z ktorého je v nej najviac ľudí
            "UPDATE " . t('events') . " e SET e.team_id=(SELECT pt.team_id FROM " . t('attendance') . " a JOIN " . t('person_teams') . " pt ON pt.person_id=a.person_id
                WHERE a.event_id=e.id GROUP BY pt.team_id ORDER BY COUNT(*) DESC, pt.team_id LIMIT 1) WHERE e.team_id IS NULL",
        ],
        16 => [
            // jediný zoznam členov družstva je person_teams (karta člena); účty z team_members sa doň prenesú.
            // team_members ostáva iba ako stará kópia, nič z nej už nečíta.
            "INSERT IGNORE INTO " . t('persons') . " (user_id, name) SELECT DISTINCT u.id, IF(u.name<>'', u.name, u.username) FROM " . t('users') . " u JOIN " . t('team_members') . " tm ON tm.user_id=u.id",
            // kto už mal družstvo na karte, je vyriešený; prenesené účty bez dochádzky naďalej čakajú na spárovanie
            "UPDATE " . t('users') . " u JOIN " . t('persons') . " p ON p.user_id=u.id JOIN " . t('person_teams') . " pt ON pt.person_id=p.id SET u.member_state=1 WHERE u.member_state<>1",
            "INSERT IGNORE INTO " . t('person_teams') . " (person_id, team_id) SELECT p.id, tm.team_id FROM " . t('team_members') . " tm JOIN " . t('persons') . " p ON p.user_id=tm.user_id JOIN " . t('teams') . " tt ON tt.id=tm.team_id",
            "UPDATE " . t('users') . " u JOIN " . t('persons') . " p ON p.user_id=u.id JOIN " . t('person_teams') . " pt ON pt.person_id=p.id SET u.member_state=1 WHERE u.member_state=2",
        ],
    ];
}

function schema_version(): int
{
    try {
        $v = q('SELECT `value` FROM ' . t('settings') . " WHERE `key`='schema_version'")->fetchColumn();
        return (int)$v;
    } catch (Throwable $e) {
        return 0;
    }
}

/** Spustí všetky nové migrácie. Vráti zoznam spustených verzií. */
function schema_migrate(): array
{
    $done = [];
    $current = schema_version();
    foreach (schema_migrations() as $ver => $stmts) {
        if ($ver <= $current) continue;
        foreach ($stmts as $sql) {
            db()->exec($sql);
        }
        setting_set('schema_version', $ver);
        $done[] = $ver;
    }
    // event_types sú bez UNIQUE – doplň len ak je tabuľka prázdna
    if (in_array(2, $done, true)) {
        if (!(int)q('SELECT COUNT(*) FROM ' . t('event_types'))->fetchColumn()) {
            q('INSERT INTO ' . t('event_types') . " (name,sort_order) VALUES ('Súťaž',1),('Tréning',2)");
        }
    }
    return $done;
}

function schema_latest(): int
{
    return max(array_keys(schema_migrations()));
}

/** Automatické DB migrácie po aktualizácii (lacná kontrola jednej hodnoty) */
function auto_migrate(): void
{
    global $CONFIG;
    if (!empty($CONFIG['_missing'])) return;
    if (schema_version() < schema_latest()) {
        try { schema_migrate(); } catch (Throwable $e) { error_log('[firesport_v3] migrate: ' . $e->getMessage()); }
    }
}
