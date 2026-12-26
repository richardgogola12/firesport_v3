<?php
/**
 * Skopíruj tento súbor ako config.local.php a doplň údaje.
 * config.local.php sa NIKDY necommituje do gitu a autoupdate ho neprepisuje.
 */
return [
    'db' => [
        'host'    => 'localhost',
        'name'    => 'database',
        'user'    => 'user',
        'pass'    => 'password',
        'charset' => 'utf8mb4',
    ],
    // prefix všetkých tabuliek
    'prefix' => 'firesport_v3_',

    // Verejná adresa aplikácie (bez lomky na konci) – potrebné pre WebAuthn (odtlačok prsta)
    // napr. 'https://firesport.example.sk'
    'base_url' => '',

    // Názov session cookie – musí byť unikátny na serveri, aby sa nebil s inými projektmi
    'session_name' => 'FS3SESS',
    // Životnosť prihlásenia v sekundách (default 12 hodín)
    'session_lifetime' => 43200,

    // Autoupdate z GitHubu
    'update' => [
        'repo'   => 'richardgogola12/firesport_v3',
        'branch' => 'main',
        'token'  => '', // len ak by bolo repo súkromné
        // tajný kľúč pre spustenie aktualizácie cez cron/URL: update.php?key=...
        'cron_key' => '',
    ],

    // Kľúč k osobným údajom členov (64 hex znakov). Prázdny = vytvorí sa sám vo var/person-key.php.
    // Bez kľúča sa osobné údaje a fotky nedajú prečítať, preto ho zálohuj oddelene od databázy.
    'data_key' => '',

    // Povoliť verejnú registráciu nových používateľov
    'registration' => true,

    'timezone' => 'Europe/Bratislava',
    'debug' => false,
];
