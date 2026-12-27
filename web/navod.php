<?php
/** Obrázkový návod pre nového používateľa (menu Pomoc). Obrázky: tools/guide/capture.js */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/guide.php';
$parts = ['clen' => 'Som člen a chcem vidieť, kde sme boli', 'zapis' => 'Zapisujem udalosti a dochádzku', 'sutaz' => 'Zapisujem súťaž'];
guide_start('navod', 'Krátky návod v obrázkoch, aj na vytlačenie', $parts);
?>
<section class="g-chapter" id="clen">
  <h2><?= h($parts['clen']) ?></h2>
  <p>Stačí mobil. Modré čísla v obrázku zodpovedajú číslam v texte.</p>
  <?php
  guide_step(1, 'Zaregistruj sa', '<p>Otvor stránku a ťukni na <b>Registrácia</b>. Vyplň údaje, heslo zadaj dvakrát.</p>', 'm-registracia', 'Formulár registrácie na mobile', [
      'Napíš celé meno, pod ktorým ťa v družstve poznajú. Administrátor ťa podľa neho priradí.', 'Prihlasovacie meno je bez diakritiky a medzier.', 'Ťukni na <b>Zaregistrovať</b>.'], 'phone');
  guide_step(2, 'Počkaj na priradenie', '<p>Administrátor priradí tvoj účet k členovi družstva. Dovtedy vidíš iba verejné udalosti. Potom sa ti ukážu aj brigády, tréningy a teambuildingy tvojho družstva.</p><p>Nabudúce sa iba prihlásiš.</p>', 'm-prihlasenie', 'Prihlásenie na mobile', [
      'Zadaj prihlasovacie meno a pod ním heslo.', 'Nechaj zaškrtnuté a 30 dní sa nemusíš prihlasovať.', 'Ťukni na <b>Prihlásiť</b>.'], 'phone');
  guide_step(3, 'Pozri si udalosti', '<p>Úvodná stránka ukazuje udalosti od najnovšej. Zámok <b>Neverejné</b> znamená, že udalosť vidí iba tvoje družstvo.</p>', 'm-udalosti', 'Zoznam udalostí na mobile', [
      'Tu otvoríš menu.', 'Prepínanie rokov, keď je ich viac.', '<b>Detail</b> ukáže informácie o akcii. Pri súťaži je tu tlačidlo <b>Výsledky</b>.'], 'phone');
  guide_step(4, 'Nájdi sa v menu', '<p>Tieto štyri položky budeš používať najčastejšie.</p>', 'm-menu', 'Otvorené menu na mobile', [
      '<b>Udalosti</b>: čo bolo a čo sa chystá.', '<b>Môj prehľad</b>: tvoja dochádzka a údaje.', '<b>Pomoc</b>: tento návod a príručka.', 'Pod menom je profil, zmena hesla a odhlásenie.'], 'phone');
  guide_step(5, 'Skontroluj si dochádzku', '<p>Otvor <b>Môj prehľad</b>. Nižšie na stránke je zoznam všetkých udalostí aj s tvojím stavom.</p>', 'm-prehlad', 'Môj prehľad na mobile', [
      'Ťuknutím na fotoaparát pridáš fotku.', 'Účasť v percentách. Neskorý príchod sa počíta ako účasť.', 'Farby v grafe: účasť, neskoro, ospravedlnené, neúčasť.'], 'phone');
  guide_step(6, 'Doplň si údaje', '<p>Formulár je v <b>Môj prehľad</b> pod grafom. Nič v ňom nie je povinné. Údaje vidíš iba ty a administrátor.</p>', 'm-udaje', 'Osobné údaje na mobile', [
      'Telefón, aby ťa vedeli zastihnúť.', 'Koho zavolať, keby sa ti niečo stalo.', 'Nezabudni na <b>Uložiť údaje</b>.'], 'phone');
  ?>
</section>

<section class="g-chapter" id="zapis">
  <h2><?= h($parts['zapis']) ?></h2>
  <p>Udalosť môže založiť každý prihlásený. Dochádzku potom zapisuje ten, kto udalosť založil, administrátor a ľudia, ktorým to dovolí. Pohodlnejšie je to na počítači, ide to aj na mobile.</p>
  <?php
  guide_step(7, 'Otvor správu udalostí', '<p>Na stránke <b>Udalosti</b> klikni na <b>Správa udalostí</b>.</p>', 'sprava', 'Správa udalostí', [
      '<b>Pridať</b> založí novú udalosť.', '<b>Pokusy</b>: časy na súťaži.', '<b>Dochádzka</b>: kto prišiel.', 'Výsledky, live tabuľka a stream.', 'Ceruzkou udalosť upravíš.']);
  guide_step(8, 'Založ udalosť', '<p>Rovnako zapíšeš súťaž, brigádu, tréning aj teambuilding. Pokusy pri brigáde nevypĺňaš.</p>', 'nova-udalost', 'Formulár novej udalosti', [
      'Dátum.', 'Názov, napríklad Jarná brigáda.', 'Druh rozhoduje, či je udalosť verejná a či sa pri nej sleduje dochádzka.', '<b>Pre družstvo</b> sa predvyplní. Členovia tohto družstva udalosť uvidia.', '<b>Uložiť</b>.'], 'phone form');
  guide_step(9, 'Zapíš, kto prišiel', '<p>Klikni pri udalosti na <b>Dochádzka</b>. Mená členov družstva sa ponúknu samé. Ukladá sa hneď po kliknutí.</p>', 'harok', 'Hárok dochádzky', [
      'Pridaj člena alebo celé družstvo.', 'Nové meno napíšeš iba raz.', 'Zostávajúcich označíš naraz.', 'Stav člena. Druhé kliknutie ho zruší.', 'Pridaj ďalšieho človeka, ktorý môže zapisovať.']);
  ?>
</section>

<section class="g-chapter" id="sutaz">
  <h2><?= h($parts['sutaz']) ?></h2>
  <p>Na súťaži najprv pridáš družstvá v poradí, v akom pôjdu na štart. Potom už iba zapisuješ časy.</p>
  <?php
  guide_step(10, 'Pridaj družstvá', '<p>Pri udalosti klikni na <b>Pokusy</b> a potom na <b>Hromadne pridať družstvá</b>. Poradie neskôr zmeníš potiahnutím riadka.</p>', 'hromadne', 'Hromadné pridanie družstiev', [
      'Vyberaj družstvá v poradí, v akom pôjdu.', 'Muži alebo ženy, šport alebo klasika.', '<b>Pridať</b>.'], 'phone form');
  guide_step(11, 'Zapisuj časy', '<p>Žltý panel hore ukazuje družstvo na základni.</p>', 'zakladna', 'Panel družstva na základni', [
      'Ľavý (LP) a pravý (PP) prúd.', 'Verdikt: OK, nedokončený, diskvalifikácia.', '<b>Zapísať</b> čas uloží.', '<b>Ďalší na základňu</b> posunie poradie.', 'Tu pridáš ďalšie družstvá.']);
  guide_step(12, 'Ukáž výsledky', '<p>Poradie sa vypočíta samo. Výsledný čas je ten horší z dvoch prúdov.</p>', 'vysledky', 'Výsledková listina', [
      '<b>Zdieľať / QR</b>: diváci si naskenujú kód a sledujú výsledky v mobile.', '<b>PDF</b> s miestom na podpisy.', 'Zoradenie podľa času, verdiktu alebo štartového čísla.']);
  guide_tip('Podrobnosti o každej časti systému, aj o práci administrátora, sú v <a href="prirucka.php">Príručke</a>. V menu ju nájdeš pod <b>Pomoc</b>.');
  ?>
</section>
<?php guide_end();
