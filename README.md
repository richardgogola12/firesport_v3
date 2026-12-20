# Firesport v3

Web a Android aplikácia pre hasičský šport (požiarny útok): udalosti, pokusy, výsledkové listiny, ligové bodovanie, live tabuľka a stream overlay.

- `web/` – PHP 8 + MySQL + Bootstrap 5 + DataTables (AJAX, inline edit, modal) + Select2. Knižnice sú lokálne v `web/assets/vendor` (funguje aj bez CDN).
- `android/` – Android aplikácia (Kotlin, WebView) s prihlásením odtlačkom prsta a autoupdate z GitHub Releases.

## Inštalácia webu

1. Obsah priečinka `web/` nahraj na server (napr. `https://rgogola-wms.eu/firesportv3/`).
2. Vytvor `config.local.php` podľa `config.sample.php` (alebo otvor `install.php` a vyplň formulár).
3. Otvor `install.php` – vytvoria sa tabuľky (prefix `firesport_v3_`), základné číselníky a administrátor.
4. Priečinok `var/` musí byť zapisovateľný (sessions, cache, zálohy).

`config.local.php` sa **nikdy** necommituje (repo je verejné) a autoupdate ho neprepisuje.

### Sessions
Na serveri beží viac projektov, preto má aplikácia vlastný názov session cookie (`FS3SESS`), cookie platí len pre cestu aplikácie, session súbory sú vo vlastnom `var/sessions` a všetky dáta sú pod kľúčom `$_SESSION['fs3']`. Anonymní návštevníci (výsledky, overlay) session nedostanú vôbec.

### Autoupdate webu
- Administrácia → Aktualizácia → „Aktualizovať teraz“, alebo
- cron: `php /cesta/k/web/update.php`, alebo URL `update.php?key=<update.cron_key>`.

Stiahne vetvu `main` z GitHubu, prepíše súbory (okrem `config.local.php` a `var/`), urobí zálohu do `var/backup/` a spustí DB migrácie (`inc/schema.php`).

## Používatelia a oprávnenia
- Registrácia (`register.php`) – vypnúť sa dá v `config.local.php`: `'registration' => false`.
- Udalosť a všetko k nej (pokusy, časy, poradie, základňa, nastavenie live tabuľky) môže upravovať **iba používateľ, ktorý ju založil**, a administrátor. Ostatní vidia výsledky.
- Číselníky spravuje iba administrátor.

## Zabezpečenie
- Všetky SQL dotazy cez PDO prepared statements, názvy stĺpcov iba z pevných zoznamov.
- CSRF token pre všetky zmeny, session cookie `HttpOnly` + `SameSite=Lax` + `Secure` na HTTPS.
- Obmedzenie pokusov o prihlásenie (6 na meno / 20 na IP za 15 min) a registrácií (5 za hodinu z IP), pasca na roboty.
- Bezpečnostné hlavičky (CSP, X-Frame-Options, nosniff, HSTS), validácia vstupov a cudzích kľúčov.

## Pravidlá výpočtu
- Výsledný čas = väčší z časov LP / PP.
- Pri rovnosti výsledného času rozhoduje rýchlejší terč (menší čas); úplná rovnosť = rovnaké miesto, ďalšie miesto sa vynechá.
- Poradie: platné pokusy (verdikt OK) podľa času, potom NP, D, a nakoniec tí, čo ešte nebežali.
- Nesúťažné pokusy sa do výsledkov nezapočítavajú (zobrazia sa „mimo súťaž“).
- Ligové body iba pre ligové pokusy v udalosti priradenej k ligovému ročníku; poradie sa počíta len medzi ligovými. Bodovací kľúč PDHL 2026: 17, 15, 13, 12 … 1 (1.–13. miesto) – nový ročník ho dostane automaticky, dá sa upraviť v „Ligové bodovanie“.
- Celková liga: súčet bodov, pri rovnosti viac 1. miest, potom 2. miest, atď.

## Stránky
| Stránka | Popis |
|---|---|
| `index.php` | zoznam udalostí (prihlásený: správa udalostí) |
| `event.php?id=` | pokusy – inline edit, modal, drag & drop poradia, základňa, rýchly zápis času |
| `results.php?id=` | výsledková listina podľa kategórií, ligové body, tlač |
| `league.php` | celková ligová tabuľka |
| `live.php?id=` | live tabuľka (predvolene 6×5), nastaviteľná; parametre `cols, rows, mode, group, font, refresh, rotate, show` |
| `overlay.php?id=` | stream overlay pre OBS (priehľadný), parametre `pos=top`, `scale=120`, `chroma=1`, `show=base,last,next` |
| `admin.php?e=` | číselníky (len admin) |
| `profile.php` | odtlačok prsta (WebAuthn), zmena hesla |

## Android
GitHub Actions (`.github/workflows/android.yml`) pri zmene v `android/` zostaví podpísané APK a vydá ho ako GitHub Release `android-vN` s assetom `firesport-N.apk`. Aplikácia pri štarte kontroluje nové releasy a ponúkne aktualizáciu.

Secrets v repozitári: `ANDROID_KEYSTORE_B64`, `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS`, `ANDROID_KEY_PASSWORD`.

Prihlásenie odtlačkom v aplikácii: po prvom prihlásení heslom si aplikácia vyžiada token zariadenia, ktorý zašifruje kľúčom v Android Keystore viazaným na odtlačok prsta. Nabudúce stačí priložiť prst.
