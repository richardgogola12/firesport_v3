<?php
/** Príručka: celý systém vrátane administrátora (menu Pomoc). Obrázky: tools/guide/capture.js */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/guide.php';
$ch = [
    'zaklady' => 'Ako systém funguje', 'zaciatok' => 'Prvé spustenie systému', 'ucet' => 'Účet a prihlásenie', 'udalosti' => 'Udalosti', 'dochadzka' => 'Dochádzka',
    'sutaz' => 'Súťaž a zapisovanie časov', 'vysledky' => 'Výsledky, live tabuľka a stream', 'liga' => 'Liga a štatistiky družstiev', 'prehlad' => 'Môj prehľad a osobné údaje',
    'tabulky' => 'Práca s tabuľkami', 'admin' => 'Administrácia', 'problemy' => 'Keď niečo nefunguje',
];
$h2 = function (string $id) use ($ch): void { echo '<h2><span class="no">' . (array_search($id, array_keys($ch), true) + 1) . '</span> ' . h($ch[$id]) . '</h2>'; };
guide_start('prirucka', 'Kompletný popis systému pre členov, zapisovateľov aj administrátora', $ch);
?>
<section class="g-chapter" id="zaklady">
  <?php $h2('zaklady'); ?>
  <p>Firesport eviduje, čo družstvo robí: súťaže, tréningy, brigády, teambuildingy a čokoľvek ďalšie. Pri súťažiach počíta výsledky a ligové body, pri všetkých udalostiach vie sledovať dochádzku.</p>
  <ol class="g-flow">
    <li><i class="bi bi-gear"></i><b>Administrátor</b>nastaví družstvá, druhy udalostí a účty.</li>
    <li><i class="bi bi-calendar-event"></i><b>Udalosť</b>založí ju ktorýkoľvek prihlásený.</li>
    <li><i class="bi bi-clipboard-check"></i><b>Zápis</b>dochádzka, pri súťaži aj časy.</li>
    <li><i class="bi bi-person-lines-fill"></i><b>Člen</b>vidí udalosti družstva a svoju účasť.</li>
  </ol>
  <h3>Pojmy, ktoré sa oplatí rozlišovať</h3>
  <table class="g-table">
    <tr><td>Družstvo</td><td>Zbor, ktorý štartuje na súťažiach. V systéme ich môžu byť tisíce, vaši ľudia patria do jedného alebo niekoľkých.</td></tr>
    <tr><td>Člen</td><td>Človek z družstva, ktorému sa zapisuje dochádzka. Nemusí mať účet.</td></tr>
    <tr><td>Účet</td><td>Prihlasovacie meno a heslo. Administrátor ho spáruje s členom a ten potom vidí svoju dochádzku.</td></tr>
    <tr><td>Udalosť</td><td>Čokoľvek s dátumom. Druh udalosti určuje, či je verejná a či sa pri nej sleduje dochádzka.</td></tr>
    <tr><td>Pokus</td><td>Jeden štart družstva na súťaži s časmi LP a PP. Brigáda ani teambuilding pokusy nemajú.</td></tr>
  </table>
  <h3>Kto čo môže</h3>
  <div class="g-scroll"><table class="g-table">
    <thead><tr><th>Činnosť</th><th>Návštevník</th><th>Člen s účtom</th><th>Autor udalosti</th><th>Administrátor</th></tr></thead>
    <?php $y = '<span class="yes">áno</span>'; $n = '<span class="no">nie</span>';
    foreach ([
        ['Verejné udalosti, výsledky, liga', $y, $y, $y, $y],
        ['Neverejné udalosti', $n, 'svojho družstva a tie, kde má dochádzku', 'svoje', 'všetky'],
        ['Založiť udalosť', $n, $y, $y, $y],
        ['Upraviť udalosť a jej pokusy', $n, 'iba časy, ak je zapisovateľ', 'svoju', 'všetky'],
        ['Zapisovať dochádzku', $n, 'iba s povolením', 'svojej udalosti', 'všetky'],
        ['Osobné údaje', $n, 'svoje', 'svoje', 'všetkých'],
        ['Číselníky, účty, zálohy', $n, $n, $n, $y],
    ] as $r) echo '<tr><td>' . implode('</td><td>', $r) . '</td></tr>'; ?>
  </table></div>
</section>

<section class="g-chapter" id="zaciatok">
  <?php $h2('zaciatok'); ?>
  <p>Táto kapitola je pre administrátora. Keď prejdeš týchto päť krokov, systém je pripravený na bežné používanie.</p>
  <h3>Krok 1: Skontroluj svoje družstvo</h3>
  <p>Otvor <span class="path">Administrácia → Družstvá</span> a vyhľadaj svoje družstvo. Ak chýba, pridaj ho. Ostatné družstvá v zozname neprekážajú, slúžia ako ponuka súperov na súťažiach.</p>
  <p>Tlačidlo <b>Členovia družstva</b> pri družstve ukáže, kto doň patrí a kto z nich vidí jeho neverejné udalosti. Je to ten istý zoznam ako družstvo na karte člena, takže stačí meniť ho na jednom mieste.</p>
  <h3>Krok 2: Nastav druhy udalostí</h3>
  <p>V <span class="path">Administrácia → Druhy udalostí</span> pridaj druhy, ktoré používate, napríklad Brigáda alebo Teambuilding.</p>
  <?php guide_fig('druhy', 'Druhy udalostí', ['Pridá nový druh.', '<b>Neverejné</b>: udalosť uvidia iba členovia družstva. Odporúčame pre brigády, tréningy a teambuildingy.', '<b>Sledovať dochádzku</b>: pri udalosti pribudne tlačidlo Dochádzka.']); ?>
  <h3>Krok 3: Pridaj členov</h3>
  <p>Mená členov môžeš písať priamo do prvej dochádzky, každé iba raz. Ak máš zoznam v Exceli, nahraj ho cez <span class="path">Dochádzka → Import</span>. Podrobnosti sú v kapitole 5.</p>
  <h3>Krok 4: Spáruj účty s členmi</h3>
  <p>Povedz ľuďom, nech sa zaregistrujú. Žlté číslo pri položke <b>Dochádzka</b> v menu ukazuje, koľko účtov čaká na spárovanie. Otvor <span class="path">Dochádzka → Účty</span>.</p>
  <?php guide_fig('ucty', 'Účty čakajúce na spárovanie', ['Záložka <b>Účty</b> s počtom čakajúcich.', '<b>Spárovať</b> otvorí okno s návrhom člena.'], 'mid2');
  guide_fig('sparovat', 'Okno párovania', [], 'mid'); ?>
  <ul>
    <li><b>Spárovať</b> spojí účet s vybraným členom. Ak člen ešte nemá družstvo, vyber mu ho.</li>
    <li><b>Je to nový člen</b> založí člena podľa účtu.</li>
    <li><b>Nie je člen</b> odloží účet, ktorý k vám nepatrí, napríklad hosťa z iného zboru.</li>
  </ul>
  <?php guide_tip('Meno si pri registrácii píše každý sám. Pred spárovaním si over, že účet naozaj patrí tomu človeku. Uvidí totiž dochádzku aj osobné údaje člena.', 'warn'); ?>
  <h3>Krok 5: Založ prvú udalosť</h3>
  <p>Otvor <span class="path">Udalosti → Správa udalostí → Pridať</span>. V poli <b>Pre družstvo</b> vyber svoje družstvo. Pri ďalšej udalosti sa už predvyplní samo.</p>
</section>

<section class="g-chapter" id="ucet">
  <?php $h2('ucet'); ?>
  <div class="g-pair">
  <?php guide_fig('m-registracia', 'Registrácia', ['Celé meno, pod ktorým ťa poznajú.', 'Prihlasovacie meno bez diakritiky, 3 až 32 znakov.', 'Heslo má aspoň 8 znakov. Potom <b>Zaregistrovať</b>.']);
  guide_fig('m-prihlasenie', 'Prihlásenie', ['Prihlasovacie meno a heslo.', 'Zapamätanie platí 30 dní od posledného použitia.', '<b>Prihlásiť</b>.']); ?>
  </div>
  <h3>Odtlačok prsta alebo Face ID</h3>
  <?php guide_fig('m-odtlacok', 'Profil: prihlásenie odtlačkom', ['Pomenuj si zariadenie, napríklad Môj mobil.', 'Klikni na <b>Pridať odtlačok</b> a potvrď ho na zariadení. Odtlačok samotný zariadenie neopustí.'], 'side small'); ?>
  <h3>Viac účtov na jednom zariadení</h3>
  <p>Klikni na svoje meno v menu a zvoľ <b>Pridať účet</b>. Medzi zapamätanými účtami potom prepínaš jedným klikom. Odhlásenie zabudne iba účet, z ktorého sa odhlasuješ.</p>
  <h3>Zmena hesla</h3>
  <p>Heslo zmeníš v <span class="path">Tvoje meno → Profil</span>. Zmena odhlási všetky ostatné zariadenia. Na zabudnuté heslo ti nové nastaví administrátor.</p>
  <h3>Aplikácia na ploche</h3>
  <p>Na Androide a v počítači klikni na <span class="path">Pomoc → Inštalovať ako aplikáciu</span>. Na iPhone otvor stránku v Safari, ťukni na Zdieľať a na <b>Pridať na plochu</b>.</p>
</section>

<section class="g-chapter" id="udalosti">
  <?php $h2('udalosti'); ?>
  <p>Stránka <b>Udalosti</b> ukazuje rok po mesiacoch, najnovšie hore. Prihlásený má navyše tlačidlo <b>Správa udalostí</b>, kde udalosti zakladá a upravuje.</p>
  <?php guide_fig('sprava', 'Správa udalostí', ['Nová udalosť.', '<b>Pokusy</b>: družstvá a časy.', '<b>Dochádzka</b>: kto prišiel.', 'Výsledky, live tabuľka, stream.', 'Úprava údajov udalosti.']);
  guide_fig('nova-udalost', 'Formulár udalosti', ['Dátum je povinný.', '<b>Názov 1</b> je hlavný. <b>Názov 2</b> sa hodí na podnadpis, napríklad 3. kolo.', '<b>Druh</b> určuje viditeľnosť a dochádzku.', '<b>Pre družstvo</b>: ktorých členov sa udalosť týka. Predvyplní sa podľa tvojej poslednej udalosti.', 'Ulož. <b>Ligový ročník</b> vyplň iba pri ligovom kole.'], 'side form'); ?>
  <h3>Kto udalosť uvidí</h3>
  <table class="g-table">
    <thead><tr><th>Udalosť</th><th>Kto ju vidí</th></tr></thead>
    <tr><td>Verejná (napr. súťaž)</td><td>Všetci, aj bez prihlásenia.</td></tr>
    <tr><td>Neverejná (napr. brigáda)</td><td>Aktívni členovia družstva z poľa <b>Pre družstvo</b> so spárovaným účtom. Tiež členovia, ktorí na nej majú zapísanú dochádzku alebo na nej ich družstvo štartovalo. Nemusí mať žiadny pokus.</td></tr>
  </table>
  <?php guide_fig('m-detail', 'Neverejná akcia, ako ju vidí člen', ['Namiesto výsledkov je pri nej tlačidlo <b>Detail</b>. Ukazuje začiatok, miesto, usporiadateľa a po zapísaní dochádzky aj to, či si prišiel.'], 'side nolist'); ?>
  <h3>Staršie udalosti bez družstva</h3>
  <p>Udalostiam so zapísanou dochádzkou systém doplnil družstvo sám. Ostatným ho nastavíš naraz: v Správe udalostí ich označ, klikni na <b>Hromadne upraviť</b> a vyber pole <b>Pre družstvo</b>.</p>
</section>

<section class="g-chapter" id="dochadzka">
  <?php $h2('dochadzka'); ?>
  <p>Dochádzku zapisuje autor udalosti, administrátor a ľudia, ktorým to jeden z nich povolí. Klikni pri udalosti na <b>Dochádzka</b>. Ukladá sa hneď po kliknutí.</p>
  <?php guide_fig('harok', 'Hárok dochádzky', ['Pridá člena alebo celé družstvo.', 'Pridá nové mená, aj viac naraz.', 'Označí všetkých, ktorí ešte nemajú stav.', 'Stav člena. Druhé kliknutie na ten istý stav ho zruší.', 'Pridelí právo zapisovať túto udalosť inému používateľovi.']); ?>
  <table class="g-table">
    <thead><tr><th>Stav</th><th>Ako sa počíta</th></tr></thead>
    <tr><td>Účasť</td><td>Bol na udalosti.</td></tr>
    <tr><td>Neskoro</td><td>Prišiel neskôr. Do percenta účasti sa ráta ako účasť.</td></tr>
    <tr><td>Ospravedlnené</td><td>Neprišiel a dal vedieť. Percento účasti znižuje.</td></tr>
    <tr><td>Neúčasť</td><td>Neprišiel. Percento účasti znižuje.</td></tr>
  </table>
  <p>Percento účasti sa počíta iba z udalostí, kde má člen zapísaný stav. Bublina na konci riadka slúži na poznámku, uvidí ju aj samotný člen.</p>
  <h3>Prehľad celého družstva</h3>
  <p>Položka <b>Dochádzka</b> v menu má záložky Udalosti, Členovia a Kto kedy bol. Hore vyberieš rok a druh udalosti.</p>
  <?php guide_fig('kto-kedy', 'Kto kedy bol', ['Vysvetlenie farieb.', 'Stiahne celú tabuľku do Excelu.'], 'tall');
  guide_fig('clenovia', 'Zoznam členov (administrátor)', ['Nájde toho istého človeka zapísaného dvakrát a spojí aj dochádzku.', 'Karta člena s grafmi a údajmi.', 'Zmaže člena aj s jeho dochádzkou.'], 'mid2'); ?>
  <?php guide_tip('Zlúčenie ani zmazanie člena sa nedá vrátiť. Predtým sprav zálohu v <span class="path">Administrácia → Záloha databázy</span>. Dvojníka vždy zlučuj, zmazaním by sa jeho dochádzka stratila.', 'warn'); ?>
  <h3>Import z Excelu (administrátor)</h3>
  <p>V <span class="path">Dochádzka → Import</span> si stiahni vzor, vyplň ho a nahraj. Povinné je iba meno. Druhý hárok môže obsahovať dochádzku: stĺpce Dátum, Udalosť, Druh, Miesto a za nimi jeden stĺpec pre každého člena s písmenom:</p>
  <ul><li><b>P</b> účasť, <b>M</b> neskoro, <b>O</b> ospravedlnené, <b>N</b> neúčasť</li></ul>
  <p>Najprv uvidíš náhľad a až potom potvrdíš zápis. Čo už je zapísané, import neprepíše, takže súbor môžeš doplniť a nahrať znova.</p>
</section>

<section class="g-chapter" id="sutaz">
  <?php $h2('sutaz'); ?>
  <h3>Pred súťažou: štartová listina</h3>
  <p>Pri udalosti klikni na <b>Pokusy</b>. Družstvá pridaj po jednom alebo naraz.</p>
  <?php guide_fig('hromadne', 'Hromadné pridanie družstiev', ['Družstvá v poradí, v akom pôjdu na štart.', 'Pohlavie a kategória platia pre všetky vybrané.', '<b>Pridať</b>. Pri ligovom kole predtým zapni <b>Ligové</b>.'], 'side'); ?>
  <p>Označenie A alebo B, zaplatené štartovné a poznámku doplníš ceruzkou pri družstve. Poradie zmeníš potiahnutím riadka.</p>
  <h3>Počas súťaže: základňa</h3>
  <?php guide_fig('zakladna', 'Družstvo na základni', ['Časy LP a PP. Desatinnú časť píš s čiarkou.', 'Verdikt pokusu.', 'Uloží čas. Družstvo ostane na základni.', 'Posunie na základňu ďalšie družstvo.', 'Pridá ďalšie družstvá.']);
  guide_fig('pokusy', 'Celá stránka pokusov, žltý riadok je na základni', [], 'tall'); ?>
  <h3>Verdikty</h3>
  <table class="g-table">
    <tr><td>OK</td><td>Platný pokus, vstupuje do poradia.</td></tr>
    <tr><td>NP</td><td>Nedokončený pokus.</td></tr>
    <tr><td>D</td><td>Diskvalifikácia.</td></tr>
    <tr><td>N/A</td><td>Družstvo ešte nebežalo.</td></tr>
  </table>
  <h3>Ako sa počíta výsledok</h3>
  <div class="g-calc"><div>ľavý prúd<b>15,42</b></div><div>pravý prúd<b>14,88</b></div><span>platí horší čas</span><div class="res">výsledný čas<b>15,42</b></div></div>
  <ul>
    <li>Pri rovnakom výslednom čase rozhoduje rýchlejší prúd. Ak je rovnaký aj ten, družstvá majú rovnaké miesto a ďalšie sa vynechá.</li>
    <li>Nesúťažný pokus sa ukáže mimo súťaže a do poradia nevstupuje.</li>
    <li><b>Najlepší zostrek</b> je najnižší jednotlivý čas v kategórii. Počíta sa iba zo súťažných pokusov s verdiktom OK a zaplateným štartovným.</li>
  </ul>
  <h3>Pomoc so zapisovaním</h3>
  <p>Tlačidlom <b>Zapisovatelia</b> pridáš ďalších používateľov. Môžu zapisovať časy, upravovať pokusy, meniť poradie a základňu. Údaje udalosti nezmenia a dochádzku nevidia. Tlačidlo <b>História</b> ukáže, kto čo zmenil.</p>
</section>

<section class="g-chapter" id="vysledky">
  <?php $h2('vysledky'); ?>
  <?php guide_fig('vysledky', 'Výsledková listina', ['QR kód pre divákov.', 'PDF na podpis a vyvesenie. Vedľa je tlač.', 'Zoradenie podľa času, verdiktu alebo štartového čísla.']);
  guide_fig('zdielat', 'Výsledky do mobilu divákov', ['Vytlač plagát s QR kódom a vyves ho pri trati. Diváci uvidia priebežné výsledky, ktoré sa samy obnovujú.'], 'side nolist'); ?>
  <h3>Live tabuľka na obrazovku</h3>
  <p>Otvor <b>Live</b> na televízore alebo projektore a prepni na celú obrazovku. Tabuľka sa obnovuje sama. Dole beží družstvo na základni, nasledujúce, posledný čas a najlepší zostrek.</p>
  <?php guide_fig('live', 'Live tabuľka', [], 'mid2'); guide_fig('live-nastavenia', 'Nastavenia live tabuľky', [], 'mid2'); ?>
  <p>Ikona posuvníkov vpravo hore otvorí nastavenia: počet stĺpcov a riadkov, zobrazené údaje, veľkosti a farebné témy. <b>Použiť len na tejto obrazovke</b> uloží nastavenie do adresy, takže každá obrazovka môže vyzerať inak. <b>Uložiť pre všetkých</b> vidí iba ten, kto smie udalosť upravovať.</p>
  <h3>Popisky do živého vysielania</h3>
  <?php guide_fig('overlay', 'Overlay nad obrazom kamery (pozadie je ilustračné)', [], 'mid2 low'); ?>
  <p>V programe OBS pridaj zdroj Prehliadač a vlož adresu, ktorú otvára tlačidlo <b>Overlay</b>. Pozadie je priehľadné. K adrese môžeš pridať <code>&amp;pos=top</code> (popisky hore), <code>&amp;scale=120</code> (veľkosť v percentách) alebo <code>&amp;chroma=1</code> (zelené pozadie).</p>
</section>

<section class="g-chapter" id="liga">
  <?php $h2('liga'); ?>
  <p>Ligová tabuľka sa počíta sama z udalostí priradených k ligovému ročníku. Každá kategória má vlastné poradie.</p>
  <?php guide_fig('liga', 'Tabuľka ligového ročníka', [], 'tall'); ?>
  <h3>Založenie ligy (administrátor)</h3>
  <ol>
    <li>V <span class="path">Administrácia → Ligy</span> pridaj ligu, môžeš aj logo.</li>
    <li>V <span class="path">Ligové ročníky</span> pridaj rok. Bodovanie 17, 15, 13, 12 až 1 dostane automaticky.</li>
    <li>V <span class="path">Ligové bodovanie</span> body podľa potreby uprav, aj zvlášť pre mužov, ženy či kategóriu.</li>
    <li>Pri udalosti vyber <b>Ligový ročník</b> a pri pokusoch zapni <b>Ligový pokus</b>.</li>
  </ol>
  <p>Pri rovnosti bodov rozhoduje viac prvých miest, potom druhých a tak ďalej. Neverejné udalosti sa do ligy nepočítajú.</p>
  <h3>Štatistiky družstva</h3>
  <p>Položka <b>Družstvá</b> v menu ukáže osobný rekord, priemer, medaily a vývoj časov ktoréhokoľvek družstva.</p>
  <?php guide_fig('druzstvo', 'Štatistiky družstva', [], 'tall'); ?>
</section>

<section class="g-chapter" id="prehlad">
  <?php $h2('prehlad'); ?>
  <p>Stránku <b>Môj prehľad</b> má každý prihlásený. Ukazuje jeho účasť, graf po mesiacoch a zoznam udalostí.</p>
  <div class="g-pair big">
  <?php guide_fig('m-prehlad', 'Môj prehľad', ['Pridať alebo zmeniť fotku.', 'Percento účasti za vybraný rok alebo celkovo.', 'Graf po mesiacoch a pod ním účasť podľa druhu udalosti.']);
  guide_fig('m-udaje', 'Osobné údaje', ['Kontakt na teba.', 'Kontakt pre prípad núdze.', 'Zmeny platia až po uložení.']); ?>
  </div>
  <h3>Kto vidí moje údaje</h3>
  <ul>
    <li>Kontakty, adresu a dátum narodenia vidíš iba ty a administrátor. Kým člen nemá účet, vidí ich aj ten, kto ho založil.</li>
    <li>Ten, kto zapisuje dochádzku, vidí meno, fotku, družstvo a dochádzku. Kontakty nie.</li>
    <li>Údaje a fotky sú v databáze šifrované.</li>
  </ul>
  <p>Tlačidlo <b>Export</b> stiahne tvoje údaje a dochádzku do Excelu, PDF alebo ZIP. V ponuke <b>Ďalšie</b> môžeš svoje osobné údaje a fotku vymazať.</p>
</section>

<section class="g-chapter" id="tabulky">
  <?php $h2('tabulky'); ?>
  <p>Všetky tabuľky sa ovládajú rovnako a pamätajú si tvoje nastavenie na každom zariadení, kde sa prihlásiš.</p>
  <?php guide_fig('tabulka', 'Ovládanie tabuľky', ['Export do Excelu, CSV, PDF alebo tlač. Exportujú sa vyfiltrované riadky.', 'Filter v stĺpci. Vie aj rozsah <code>3..5</code>, <code>&gt;15</code> alebo rok <code>2026</code>.', 'Hľadanie v celej tabuľke.', 'Stĺpce, zoskupenie, hustota riadkov a uložené pohľady.']); ?>
  <ul>
    <li><b>Úprava</b>: klikni na bunku alebo na ceruzku. Pri pokusoch dvojklik na riadok.</li>
    <li><b>Viac riadkov naraz</b>: zaškrtni ich a použi <b>Hromadne upraviť</b> alebo <b>Hromadne zmazať</b>. Bez zaškrtnutia sa použijú všetky riadky, ktoré prešli filtrom.</li>
    <li><b>Šírka stĺpca</b>: potiahni pravý okraj hlavičky, dvojklik ju vráti.</li>
    <li><b>Pôvodný stav</b>: tlačidlo so šípkou vedľa hľadania zruší filtre aj nastavenia.</li>
    <li><b>Na mobile</b> tabuľku posúvaj prstom do strany.</li>
  </ul>
</section>

<section class="g-chapter" id="admin">
  <?php $h2('admin'); ?>
  <p>Menu <b>Administrácia</b> vidí iba administrátor. Položky sú zoradené do štyroch skupín.</p>
  <?php guide_fig('menu-admin', 'Menu Administrácia'); ?>
  <table class="g-table">
    <thead><tr><th>Položka</th><th>Na čo slúži</th></tr></thead>
    <?php foreach ([
        'Používatelia' => 'Účty, role, nové heslo, zablokovanie účtu.', 'Družstvá' => 'Zoznam družstiev, ich členovia a import.', 'Duplicity družstiev' => 'Nájde to isté družstvo zapísané viackrát a zlúči ho. Predtým sa sama urobí záloha.',
        'Ligy, Ligové ročníky, Ligové bodovanie' => 'Nastavenie ligy, pozri kapitolu 8.', 'Import histórie PDHL' => 'Jednorazové nahratie starších ročníkov z Excelu.',
        'Druhy udalostí' => 'Verejnosť udalosti a sledovanie dochádzky, pozri kapitolu 2.', 'Verdikty, Kategórie, Pohlavie, Druhy časov' => 'Základné zoznamy pre súťaže. Bežne ich netreba meniť.',
        'Aktualizácia' => 'Stiahne novú verziu systému.', 'Záloha databázy' => 'Vytvorí a stiahne zálohu.', 'História zmien' => 'Kto, kedy a čo zmenil.',
        'Úplný reštart' => 'Vymaže všetky údaje a systém začne odznova.',
    ] as $k => $v) echo '<tr><td>' . h($k) . '</td><td>' . h($v) . '</td></tr>'; ?>
  </table>
  <h3>Používatelia</h3>
  <?php guide_fig('pouzivatel', 'Úprava používateľa', ['<b>Rola</b>: administrátor môže všetko, dávaj ju iba tomu, komu veríš.', '<b>Správa dochádzky</b>: smie zapisovať dochádzku všetkých udalostí, no nie je administrátor.', 'Vypnutím sa účet zablokuje, nič sa nezmaže.', 'Nové heslo, keď ho používateľ zabudol. Prázdne pole heslo nemení.'], 'side'); ?>
  <h3>Záloha</h3>
  <?php guide_fig('zaloha', 'Záloha databázy', ['Vytvorí zálohu, ktorú si potom stiahni do počítača. Na serveri sa uchováva posledných 20.']);
  guide_tip('Osobné údaje členov sú šifrované. Na ich obnovu treba aj súbor <code>var/person-key.php</code> zo servera. Skopíruj si ho a ulož mimo záloh databázy, inak sa údaje nedajú prečítať.', 'warn'); ?>
  <h3>Úplný reštart</h3>
  <p>Keď si systém iba skúšaš a chceš začať od začiatku, otvor <span class="path">Administrácia → Úplný reštart</span>, napíš potvrdzovacie slovo a svoje heslo. Vymažú sa všetky udalosti, družstvá, členovia, dochádzka, ligy aj ostatné účty. Ostane iba tvoj účet s rovnakým heslom.</p>
  <?php guide_tip('Tesne pred reštartom sa sama urobí záloha, ktorú nájdeš v <span class="path">Administrácia → Záloha databázy</span>. Obnoviť sa dá iba celá, importom cez phpMyAdmin, a prepíše všetko, čo medzitým pribudlo.', 'warn'); ?>
  <h3>Aktualizácia</h3>
  <ol>
    <li>Sprav zálohu databázy.</li>
    <li>Otvor <span class="path">Administrácia → Aktualizácia</span> a klikni na <b>Aktualizovať teraz</b>.</li>
    <li>Keď aplikácia ponúkne <b>Obnoviť</b>, potvrď to. Nastavenia ani údaje sa neprepíšu.</li>
  </ol>
  <h3>História zmien</h3>
  <?php guide_fig('historia', 'História zmien'); ?>
</section>

<section class="g-chapter" id="problemy">
  <?php $h2('problemy'); ?>
  <table class="g-table">
    <thead><tr><th>Problém</th><th>Riešenie</th></tr></thead>
    <?php foreach ([
        'Člen nevidí brigádu alebo tréning' => 'Skontroluj tri veci: účet je spárovaný s členom (Dochádzka → Účty), člen má na karte družstvo a je aktívny, udalosť má v poli Pre družstvo to isté družstvo.',
        'Pri udalosti nie je tlačidlo Dochádzka' => 'Druh udalosti nemá zapnuté Sledovať dochádzku (Administrácia → Druhy udalostí), alebo na zápis nemáš právo.',
        'V dochádzke chýba meno' => 'Pridaj ho cez Nové mená. Ak má prísť automaticky, doplň mu na karte člena družstvo.',
        'Ten istý člen je v zozname dvakrát' => 'Dochádzka → Členovia → Nájsť duplicity a zlúčiť.',
        'Neviem upraviť udalosť' => 'Upravuje ju iba autor a administrátor. Autor ťa môže pridať medzi zapisovateľov časov.',
        'Zabudnuté heslo' => 'Nové nastaví administrátor v Administrácia → Používatelia.',
        'Prihlásenie hlási priveľa pokusov' => 'Počkaj 15 minút a skús znova.',
        'Stránka po aktualizácii vyzerá zvláštne' => 'Zavri aplikáciu a otvor ju znova, alebo stránku obnov klávesmi Ctrl + F5.',
        'Tabuľka neukazuje všetky riadky' => 'Pravdepodobne je zapnutý filter. Vráť tabuľku do pôvodného stavu šípkou vedľa hľadania.',
    ] as $k => $v) echo '<tr><td>' . h($k) . '</td><td>' . h($v) . '</td></tr>'; ?>
  </table>
  <h3>Ako vytlačiť tento dokument</h3>
  <p>Klikni hore na <b>Vytlačiť alebo uložiť PDF</b>. V okne tlače zvoľ papier A4. Ak chceš farebné plochy presne ako na obrazovke, zapni <b>Grafika na pozadí</b>. Namiesto tlačiarne môžeš vybrať <b>Uložiť ako PDF</b>.</p>
</section>
<?php guide_end();
