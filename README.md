# Firesport v3

Webová aplikácia pre hasičský šport (požiarny útok): udalosti, pokusy, výsledkové listiny, ligové bodovanie, live tabuľka a stream overlay.

- `web/` – PHP 8 + MySQL + Bootstrap 5 + DataTables (AJAX, inline edit, modal) + Select2. Knižnice sú lokálne v `web/assets/vendor` (funguje aj bez CDN).
- Android aplikácia bola zrušená – všetko beží ako responzívny web (prihlásenie odtlačkom prsta cez WebAuthn funguje aj v mobilnom prehliadači).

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
- **Zapisovatelia**: autor udalosti môže na stránke pokusov (tlačidlo „Zapisovatelia“) pridať ďalších používateľov podľa prihlasovacieho mena. Zapisovateľ smie zapisovať časy, upravovať pokusy, poradie a základňu; udalosť samotnú a zoznam zapisovateľov spravuje iba autor (a admin).
- Číselníky spravuje iba administrátor; v každom číselníku je **Import** z XLS/XLSX/CSV (hlavička = názvy stĺpcov, stĺpec ID = úprava existujúceho záznamu, inak nový; chyba v súbore = neuloží sa nič) a tlačidlo na stiahnutie vzoru.
- **Viac účtov na zariadení** (ako na sociálnych sieťach): menu používateľa → Pridať účet / Prepnúť účet. Zariadenie si pamätá iba zoznam účtov (bez hesiel), prepnutie vždy vyžaduje heslo alebo odtlačok prsta – platí pre všetkých vrátane admina.
- Všetky tabuľky majú **Export** – kopírovať, CSV, Excel, PDF, tlač (exportujú sa vyfiltrované riadky).

## Zapamätať si ma a prepínanie účtov bez hesla (v3.23)

Každý účet uložený v zariadení dostane vlastný náhodný token (256 bitov).
- Všetky tokeny sú v jednej cookie `FS3SESSREM` v tvare `aktívny|selector:validator|…`, najviac 8 účtov.
- Cookie je iba pre cestu aplikácie, HttpOnly (JavaScript ju neprečíta), Secure na HTTPS a SameSite=Lax.
- V DB (`remember_tokens`, migrácia 10) je iba selector a SHA-256 validátora.
- Platnosť je 30 dní od posledného použitia.

Ako to funguje:
- Pri prihlásení je políčko „Zapamätať si ma“, predvolene zapnuté.
- Prepnutie na zapamätaný účet je jeden klik: `account_switch` (POST, rovnaký pôvod) a server overí token toho účtu.
- Účet bez platného tokenu pýta heslo alebo odtlačok. Ikona ⚡ v menu znamená bez hesla, 🔒 znamená treba heslo (`account_quick`).
- Keď session vyprší, prihlási sa späť aktívny účet a API si obnoví CSRF token.

Kedy sa token zruší:
- Odhlásenie zabudne iba tento účet v zariadení, ostatné uložené účty ostanú.
- „Odstrániť účet z tohto zariadenia“ (`account_forget`).
- Zmena hesla odhlási všetky ostatné zariadenia.
- Zmena hesla adminom, zablokovanie alebo zmazanie účtu zruší všetky jeho tokeny.

Zoznam zapamätaných zariadení je v Profile. Po prihlásení prehliadač ponúkne uloženie hesla.

Domovská stránka je vždy timeline. Prihlásený spravuje udalosti na `index.php?view=manage` (tlačidlo „Správa udalostí“). Na výsledkoch je pre toho, kto smie upravovať, tlačidlo „Upraviť pokusy“. Prihlásený bez oprávnenia vidí hlášku.

## Zabezpečenie
- Všetky SQL dotazy cez PDO prepared statements, názvy stĺpcov iba z pevných zoznamov.
- CSRF token pre všetky zmeny, session cookie `HttpOnly` + `SameSite=Lax` + `Secure` na HTTPS.
- Obmedzenie pokusov o prihlásenie (6 na meno / 20 na IP za 15 min) a registrácií (5 za hodinu z IP), pasca na roboty.
- Bezpečnostné hlavičky (CSP, X-Frame-Options, nosniff, HSTS), validácia vstupov a cudzích kľúčov.
- Akcie, ktoré niečo menia, prijíma API iba ako POST s CSRF tokenom; POST z cudzej stránky (Origin/Referer) sa odmietne – aj pri prihlásení a registrácii.
- Heslá min. 8 znakov, prihlásenie odtlačkom vyžaduje overenie používateľa na zariadení (UV).
- Ponuka zapisovateľov nevydáva zoznam všetkých účtov: bez písania iba doterajší zapisovatelia autora, inak hľadanie od 2 znakov (max. 10).
- Logo ligy: iba PNG/JPG/WebP ako overený obrázok (nie SVG), max. ~700 kB.
- `check.php` (diagnostika) po inštalácii funguje iba s kľúčom `?key=<update.cron_key>`; inštalátor nezobrazuje detaily chýb databázy.

## História zmien a záloha
- Každá zmena pokusov, udalostí a číselníkov sa zapisuje do histórie (kto, kedy, IP, čo sa zmenilo pred → po). Pri udalosti tlačidlo „História“, celková história: Administrácia → História zmien (`audit.php`).
- Záloha databázy: Administrácia → Záloha databázy (`backup.php`) – všetky tabuľky s prefixom aplikácie do `var/backup/db-RRRRMMDD-HHMMSS.sql.gz` (mimo dosahu webu, uchováva sa 20 posledných). Automaticky cez cron: `php /cesta/k/web/backup.php` alebo URL `backup.php?key=<update.cron_key>`. Obnova: súbor rozbaliť a importovať (phpMyAdmin → Import).

## Úplný reštart (v3.30)

Administrácia → **Úplný reštart** (`reset.php`, API `system_reset`, logika `inc/reset.php`). Iba administrátor, vyžaduje slovo VYMAZAŤ a heslo.
- Najprv záloha `db-…-restart.sql.gz`, ktorá sa prečíta späť a overí. Nepočíta sa do 20 posledných, takže ju ďalšie zálohy nevytlačia. Bez úplnej zálohy sa nič nezmaže.
- Nové tabuľky vzniknú z migrácií vedľa starých a vymenia sa jedným príkazom `RENAME TABLE`. Chyba pred výmenou nechá pôvodné údaje bez zmeny.
- Mažú sa iba tabuľky vymenované v `inc/schema.php`, nie všetko s podobným názvom.
- Ostane účet administrátora, ktorý reštart spustil (heslo, odtlačky, zapamätané zariadenia), `config.local.php`, `var/person-key.php` a zálohy. Ostatní sa odhlásia.

## Import histórie PDHL (iba admin)

Administrácia → **Import histórie PDHL** (`import_pdhl.php`). Nahrajú sa XLSX súbory (spolu alebo zvlášť): udalosti (Názov, Dátum, Miesto…) a výsledky (hárky „Výsledky kôl“ a „Konečné tabuľky“).

- Najprv **náhľad**: import sa celý vykoná v transakcii a vráti späť, takže porovnanie s webom PDHL (poradie v kolách, body v konečných tabuľkách) ukazuje presne to, čo vznikne.
- Názvy družstiev sa zlúčia (skratky, úvodzovky, diakritika) na družstvo obce + označenie (A, B, Dorast…); dajú sa upraviť v tabuľke. Existujúce družstvá sa použijú.
- Vytvorí sa liga PDHL a ročníky s historickým bodovaním (2018: 16‑14‑12‑11…1, 2019–2023: 15‑13‑11‑10…1, 2024+: 17‑15‑13‑12…1); existujúce ročníky a ich bodovanie zostávajú.
- Hostia (družstvo nie je v konečnej tabuľke ročníka) sú neligoví, „mimo poradia“ je nesúťažný. Verdikty: D → NS (Nenastúpili), NP/ND/N → NP.
- Súbory sa dajú importovať aj **každý zvlášť**: iba udalosti (bez výsledkov), alebo iba výsledky – tie sa doplnia do existujúcej udalosti bez pokusov (rovnaký deň a miesto/ročník), chýbajúca udalosť sa vytvorí z riadkov výsledkov.
- Udalosť sa preskočí, ak už existuje udalosť v ten istý deň s rovnakým názvom, miestom alebo v tom istom ročníku. Pred ostrým importom sa urobí záloha DB; všetko alebo nič.

## Hromadné mazanie

V každej upravovateľnej tabuľke (číselníky, udalosti, pokusy udalosti) je pri vyhľadávaní tlačidlo **Hromadne zmazať**. Zmaže buď zaškrtnuté riadky (políčko v stĺpci akcií), alebo všetko, čo práve zobrazuje vyhľadávanie a filtre v stĺpcoch. Pred zmazaním ukáže zoznam a treba potvrdiť. Na serveri: oprávnenie pre každý záznam, všetko alebo nič, každý záznam do histórie zmien. Používané záznamy (družstvo s pokusmi, ročník s udalosťami, číselník v použití) a vlastný účet sa preskočia. História zmien sa hromadne mazať nedá.

## Nastavenia tabuliek

Každá tabuľka si pamätá hľadanie, filtre v stĺpcoch (aj či sú zobrazené), zoradenie, počet riadkov, stranu a šírky stĺpcov. Prihlásený používateľ ich má uložené pri účte (tabuľka `user_ui_state`, akcie `ui_state_get` / `ui_state_save`), takže platia na každom zariadení; neprihlásený iba v prehliadači. Šírku stĺpca zmeníš ťahaním za pravý okraj hlavičky (myš aj dotyk), dvojklik vráti pôvodnú. Tlačidlo ↺ pri vyhľadávaní vráti tabuľku do pôvodného stavu.

### Vymoženosti tabuliek (v3.21)

Tlačidlo s posuvníkmi pri vyhľadávaní otvorí menu tabuľky:
- **Stĺpce**: skryť alebo zobraziť stĺpec a ťahaním zmeniť ich poradie. Odkaz „Pôvodné poradie“ ich vráti.
- **Ukotviť stĺpce vľavo** (0, 1 alebo 2): pri vodorovnom posúvaní ostanú stáť.
- **Zoskupiť podľa** stĺpca: skupiny sa dajú zbaliť kliknutím.
- **Súhrn filtra**: pre číselné stĺpce a časy ukáže počet, súčet, priemer, minimum a maximum. Počíta sa za celý filter na serveri, nie iba za zobrazenú stranu.
- **Hustota riadkov** (kompaktná, normálna, voľná). Platí pre všetky tabuľky.
- **Uložené pohľady**: pomenované nastavenie filtrov, stĺpcov a zoradenia. Ukladajú sa k účtu.
- **Klávesnica**: `/` hľadanie, šípky a PgUp/PgDn pohyb, Enter otvorí úpravu, Delete zmaže, medzerník označí riadok.

Ďalšie vymoženosti:
- **Filtre v stĺpcoch**:
  - rozsahy `3..5`, `10 - 20`, `>15`, `<=14,5`;
  - dátumy `1. 6. 2026 - 31. 7. 2026` alebo rok `2025`;
  - výberové stĺpce majú viacnásobný výber.
- **Zvýraznenie**: hľadaný text sa v riadkoch zvýrazní.
- **Hromadná úprava**: jedno pole pre označené riadky alebo pre všetko vo filtri (`entity_update_bulk`, `attempts_update_bulk`). Je všetko alebo nič a každý záznam ide do histórie.
- **Export „Iba vybrané riadky“**. Export berie iba zobrazené stĺpce.

„Všetko“ na obrazovke ukáže najviac 5 000 riadkov, v histórii zmien najviac 2 000. Pri počte záznamov sa vtedy zobrazí upozornenie. Export „všetko“ dostane naozaj všetky riadky.

Dvojité odoslanie: rovnaká zmena, ktorá ešte beží, sa druhýkrát nepošle a tlačidlo je počas ukladania vypnuté.

## Výkon pri veľa dátach

Overené vo v3.21 na 2 000 udalostiach, 50 000 pokusoch, 2 000 družstvách, 3 000 používateľoch a 200 000 záznamoch histórie:
- stránky sa načítajú do 0,4 s;
- „Všetko“ pri 2–3 tisíc riadkoch sa vykreslí za približne 2 s.

Liga s viac ako 30 kolami v ročníku nezobrazuje stĺpce po kolách, iba súčet. Inak by tabuľka mala milióny buniek.

Overené na testovacej databáze s 1 750 udalosťami, 41 000 pokusmi, 2 100 družstvami, 3 000 používateľmi a 200 000 záznamami histórie. Všetky stránky a API odpovedajú do 0,3 s. Výnimkou je štatistika družstva s 1 600 udalosťami, ktorá trvá okolo 1,4 s.
- Indexy (migrácia 8): `attempts(team_id, event_id)`, `events(league_season_id, event_date)`, `events(created_by)`, `audit_log(user_id, id)`.
- História zmien: stránkovanie, hľadanie, filtre a zoradenie na serveri (`audit_list` = DataTables serverSide), takže je dostupná celá história, nielen posledných 5 000.
- Live: klient posiela `stamp`. Keď sa nič nezmenilo, server vráti krátku odpoveď `{same:true}` a neposiela celé výsledky.
- Záloha DB číta tabuľky nebufferovane, takže pamäť nerastie s veľkosťou tabuliek (200 000 riadkov: 2 MB namiesto 49 MB).
- DataTables: `deferRender`, vykresľuje sa iba zobrazená strana.

## Duplicity družstiev

- **Import družstiev** (Administrácia → Družstvá → Import) preskočí duplicity v súbore aj v databáze. Zbor sa porovnáva bez „DHZ/SDH“, diakritiky, úvodzoviek a označenia, takže „IMEĽ A“, „Imel“ aj „DHZ Imeľ“ je ten istý zbor.
- **Administrácia → Duplicity družstiev** (`teams_dupes.php`) nájde zbory zapísané v databáze viackrát a zlúči ich. Pokusy sa presunú na jedno družstvo a označenie z názvu (A, B, Dorast…) sa zapíše k pokusu. Pred zlúčením sa urobí záloha a zlúčenie prebehne celé, alebo vôbec. Logika je v `inc/teams_dedupe.php`.

## Pravidlá výpočtu
- Výsledný čas = väčší z časov LP / PP.
- Pri rovnosti výsledného času rozhoduje rýchlejší terč (menší čas); úplná rovnosť = rovnaké miesto, ďalšie miesto sa vynechá.
- Poradie: platné pokusy (verdikt OK) podľa času, potom NP, D, a nakoniec tí, čo ešte nebežali.
- Nesúťažné pokusy sa do výsledkov nezapočítavajú (zobrazia sa „mimo súťaž“).
- Ligové body iba pre ligové pokusy v udalosti priradenej k ligovému ročníku; poradie sa počíta len medzi ligovými. Bodovací kľúč PDHL 2026: 17, 15, 13, 12 … 1 (1.–13. miesto) – nový ročník ho dostane automaticky, dá sa upraviť v „Ligové bodovanie“. Bodovanie je **kategorizované**: v „Ligové bodovanie“ sa dá pre ročník zadať samostatný kľúč pre pohlavie a/alebo kategóriu (napr. ženy – šport). Použije sa najkonkrétnejší: pohlavie+kategória → iba pohlavie → iba kategória → „všetky“. Ligové poradie aj celková tabuľka sa počítajú vždy zvlášť v každej kategórii (muži/ženy × šport/klasika).
- Celková liga: súčet bodov, pri rovnosti viac 1. miest, potom 2. miest, atď.
- **Najlepší zostrek** v kategórii = najnižší jednotlivý čas LP alebo PP. Počíta sa iba z pokusov, ktoré sú súťažné, majú zaplatené štartovné a verdikt OK. Pri zhode (aj LP = PP v jednom pokuse) má zostrek viac držiteľov. Zobrazuje sa vo výsledkovej listine, v PDF a v live tabuľke (dá sa vypnúť v nastaveniach).

## Stránky
| Stránka | Popis |
|---|---|
| `index.php` | zoznam udalostí (prihlásený: správa udalostí) |
| `event.php?id=` | pokusy – inline edit, modal, drag & drop poradia, základňa, rýchly zápis času |
| `results.php?id=` | výsledková listina podľa kategórií, zoradenie podľa výsledného času (predvolené) / verdiktu / štartového čísla (`&sort=`), štartové čísla, ligové body, tlač; **PDF** s logom ligy a podpismi; **Zdieľať / QR** – QR kód a plagát pre divákov (`&live=1` = automatická obnova, banner „Na základni“) |
| `league.php` | celková ligová tabuľka |
| `team.php?id=` | štatistiky družstva – osobný rekord, priemer, úspešnosť, medaily, ligové body, najlepší LP/PP, graf vývoja času, všetky pokusy; filter podľa sezóny |
| `live.php?id=` | live tabuľka (predvolene 6×5), nastaviteľná, 18 farebných tém + vlastná; zoradenie v kategórii (predvolene štartové číslo / výsledný čas / verdikt), výrazné štartové číslo, veľkosť každého údaja zvlášť (záložka Veľkosti), spodný pás s voliteľnými položkami: na základni, nasleduje, posledný, najlepší zostrek |
| `overlay.php?id=` | stream overlay pre OBS (priehľadný), parametre `pos=top`, `scale=120`, `chroma=1`, `show=base,last,next` |
| `admin.php?e=` | číselníky (len admin), import XLS/XLSX; logo ligy sa nahrá v „Ligy“ (PNG/JPG/WebP) |
| `navod.php` | obrázkový návod pre nového používateľa, menu Pomoc, pripravený na tlač na A4 |
| `prirucka.php` | kompletná príručka vrátane administrátora, menu Pomoc, pripravená na tlač na A4 |
| `cookies.php` | informácie o cookies |

## PWA
Web sa dá nainštalovať ako aplikácia (Android/Chrome: tlačidlo „Inštalovať“ v menu, iPhone: Safari → Zdieľať → Pridať na plochu). `manifest.json` + service worker `sw.php` (cache statických súborov podľa verzie, stránky a API vždy zo siete, bez pripojenia sa zobrazí `offline.html`). Po aktualizácii webu aplikácia ponúkne „Obnoviť“. PWA vyžaduje HTTPS. Pozor: `id` v manifeste sa počíta voči koreňu domény, preto je napevno `/firesportv3/` (pri `./` by sa aplikácia zliala s inými PWA na rovnakej doméne).
| `profile.php` | odtlačok prsta (WebAuthn), zmena hesla |

## Neverejné tréningy a členovia družstiev

- V **Administrácia → Druhy udalostí** zaškrtni pri druhu (napr. Tréning) **Neverejné**. Udalosti tohto druhu sa nezobrazia verejne, nepočítajú sa do ligy ani do verejných štatistík.
- Členstvo v družstve má jediný zoznam (`person_teams`, v3.31): je na karte člena a to isté ukazuje **Administrácia → Družstvá → Členovia družstva**. Člen môže byť vo viacerých družstvách.
- Neverejné udalosti družstva vidí účet spárovaný s aktívnym členom tohto družstva. Účet sa s členom páruje v **Dochádzka → Účty**. Kto čo vidí, ukazuje štítok pri mene v zozname členov družstva.
- Staršia tabuľka `team_members` (účty pridané priamo k družstvu) sa migráciou 16 preniesla do `person_teams` a už sa nečíta.
- Pri udalosti je pole **Pre družstvo** (`events.team_id`, v3.29). Členovia tohto družstva udalosť vidia, aj keď je neverejná a nemá pokusy ani dochádzku (brigáda, teambuilding, plánovaný tréning), a v dochádzke sa ponúknu ich mená.
- Pole sa vypĺňa samo: družstvo z poslednej udalosti autora, inak jeho prvé vlastné. Bežný používateľ môže vybrať iba svoje družstvo. Starším udalostiam s dochádzkou ho doplní migrácia 15 podľa toho, odkiaľ je v dochádzke najviac ľudí; ostatným sa dá nastaviť cez **Hromadne upraviť**.
- Pri párovaní účtu sa členovi bez družstva hneď ponúkne družstvo. Bez družstva by tieto udalosti nevidel.
- Člen vidí aj neverejné udalosti, kde má sám zapísanú dochádzku, hoci družstvo neštartovalo (v3.28).
- Člen vidí neverejné udalosti, na ktorých jeho družstvo štartovalo – iba pokusy svojich družstiev (výsledky, live, štatistiky družstva).
- Všetko vidí administrátor, autor udalosti a jej zapisovatelia.

## Dochádzka a karta člena (v3.24)

**Zapnutie:** Administrácia → Druhy udalostí → zaškrtni **Sledovať dochádzku** (predvolene je vypnuté).

**Kto zapisuje** (`can_manage_attendance()` v `inc/attendance.php`):
- autor udalosti a administrátor;
- ten, koho autor pridá v hárku dochádzky tlačidlom „Kto môže zapisovať“ (`attendance_managers`);
- používateľ s príznakom „Správa dochádzky (všetky udalosti)“, ktorý nastavuje admin v Používateľoch.

Zapisovateľ pokusov dochádzku nevidí, ani v histórii udalosti.

**Hárok** (`attendance.php?id=`):
- Mená sa ponúkajú samé: členovia štartujúcich družstiev a ľudia z posledných 10 udalostí rovnakého druhu a autora.
- Dá sa pridať celé družstvo, označiť „Ako naposledy“ alebo všetkých neoznačených naraz.
- Nové meno sa píše raz. Člen nemusí mať účet (`persons`); admin ho môže neskôr prepojiť s účtom alebo zlúčiť duplicitu.

**Prehľad** (`attendance.php`): udalosti, členovia a tabuľka „Kto kedy bol“.

**Karta člena** (`member.php`): percento účasti, séria, mesiace, záznamy, osobné údaje, foto a export (ZIP, Excel, PDF).

**Ochrana osobných údajov:**
- Osobné údaje vidí iba sám člen a administrátor. Kým člen nemá účet, aj ten, kto ho založil.
- Správca dochádzky vidí meno, družstvo a dochádzku zo svojich udalostí. Foto iba pri spoločnom družstve alebo s právom na všetky udalosti.
- Údaje a fotky sú v databáze šifrované (AES-256-GCM). Kľúč je vo `var/person-key.php` (vytvorí sa sám) alebo v `data_key` v `config.local.php`. **Zálohuj ho oddelene od databázy**, bez neho sa údaje nedajú obnoviť.
- Foto server znovu vykreslí, takže sa odstráni EXIF aj poloha.
- História zmien obsahuje iba názvy zmenených polí. Export sa do nej zapíše.
- Zmazanie účtu vymaže osobné údaje a foto, dochádzka ostane pod menom.

### Párovanie účtov s členmi (v3.26, iba admin)

Dochádzka → **Účty** (`inc/person_link.php`). Číslo pri „Dochádzka“ v menu hovorí, koľko aktívnych účtov ešte nemá člena.
- Návrh vychádza z mena, prihlasovacieho mena a začiatku e-mailu. Nikdy sa nespáruje sám, lebo meno si pri registrácii volí každý.
- Účet možno spárovať, založiť ako nového člena alebo označiť, že nie je člen (`users.member_state`).
- Pri párovaní možno účet premenovať na meno člena. Zoznamy ukazujú meno účtu.
- Omyl sa dá zrušiť odpojením. Dochádzka ostane členovi, osobné údaje vidí iba admin alebo sa vymažú.

### Duplicity a mazanie členov (v3.27, iba admin)

Dochádzka → Členovia. **Nájsť duplicity** ukáže karty s rovnakým alebo podobným menom (iné poradie, preklep, iniciálka) a zlúči ich. Kôš zmaže jedného člena, **Hromadne zmazať** viacerých. S členom zanikne aj jeho dochádzka, účet ostane.

### Import členov a dochádzky (v3.25, iba admin)

Dochádzka → **Import** (XLSX, XLS, ODS, CSV, vzor na stiahnutie). Povinné je iba meno. Logika je v `inc/person_import.php`.
- Najprv je náhľad, zapíše sa až po potvrdení, všetko alebo nič.
- Známy člen sa nezaloží druhýkrát (veľkosť písmen a diakritika nerozhodujú). Doplnia sa mu iba prázdne údaje a chýbajúce družstvá, nič sa neprepíše. Rovnaké meno s iným dátumom narodenia je iný človek.
- Družstvo sa hľadá aj podľa obce („Imel“ = „DHZ Imeľ“). Neznáme sa založí iba so zapnutou voľbou.
- S účtom sa karta prepojí iba podľa stĺpca „Prihlasovacie meno“, nikdy nie podľa e-mailu (ten pri registrácii nie je overený).
- Neplatný telefón, e-mail či dátum sa vynechá a náhľad naň upozorní.
- Hárok s dochádzkou (`inc/attendance_import.php`) spozná podľa stĺpcov „Dátum“ a „Udalosť“. Ostatné sú Druh, Miesto a jeden stĺpec na člena s hodnotou P, M, O alebo N. Stĺpce začínajúce „Kontrola“ a stĺpce so súčtami sa ignorujú.
- Udalosť s rovnakým dátumom a názvom sa použije, inak sa založí. Zapísaná dochádzka sa neprepíše, takže súbor možno doplniť a nahrať znova. Nový druh udalosti sa založí ako neverejný so sledovaním dochádzky.

## Menu, návod a príručka (v3.29)

- Menu Administrácia je rozdelené do skupín v `admin_menu()` (`inc/layout.php`). Nový číselník z `entities()` sa zaradí sám.
- Spoločné časti dokumentov sú v `inc/guide.php`, vzhľad a tlač v `assets/guide.css`. Pri zmene správania uprav aj text v `navod.php` a `prirucka.php`.
- Obrázky `assets/guide/*.webp` sa robia automaticky z testovacej inštalácie s vymyslenými údajmi: prázdna databáza, `FS_GUIDE_SEED=1 php tools/guide/seed.php`, potom `node tools/guide/capture.js` (jeden obrázok: `capture.js harok`). Nikdy ich nerob z ostrej databázy, repozitár je verejný.
