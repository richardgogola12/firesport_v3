<?php
require __DIR__ . '/inc/init.php';
page_header('Cookies', '');
$life = round((int)cfg('session_lifetime', 43200) / 3600);
?>
<div class="row justify-content-center"><div class="col-lg-9">
  <div class="page-head"><div><div class="kicker">Ochrana súkromia</div><h2 class="page-title mb-0"><i class="bi bi-cookie text-fs"></i> Informácie o cookies</h2></div></div>
  <div class="card"><div class="card-body p-4">
    <p>Stránka používa <b>iba nevyhnutné cookies</b> a lokálne úložisko prehliadača. Slúžia len na to, aby fungovalo prihlásenie a aby si stránka pamätala tvoje nastavenia. <b>Nepoužívame</b> reklamné, analytické ani sledovacie cookies a údaje neposielame tretím stranám.</p>
    <p class="mb-4">Na nevyhnutné cookies nepotrebujeme tvoj súhlas (§ 109 ods. 8 zákona o elektronických komunikáciách, čl. 5 ods. 3 smernice ePrivacy). Lišta s upozornením slúži iba na informáciu.</p>
    <h5>Cookies</h5>
    <div class="table-responsive mb-4"><table class="table table-sm table-results">
      <thead><tr><th>Názov</th><th>Účel</th><th>Platnosť</th><th>Typ</th></tr></thead>
      <tbody>
        <tr><td><code><?= h(cfg('session_name', 'FS3SESS')) ?></code></td><td>Prihlásenie používateľa a ochrana formulárov (CSRF). Vzniká až po prihlásení alebo registrácii.</td><td><?= (int)$life ?> hodín</td><td>nevyhnutná, HttpOnly</td></tr>
      </tbody>
    </table></div>
    <h5>Lokálne úložisko prehliadača (localStorage)</h5>
    <div class="table-responsive mb-4"><table class="table table-sm table-results">
      <thead><tr><th>Kľúč</th><th>Účel</th></tr></thead>
      <tbody>
        <tr><td><code>fs3_cookies_ok</code></td><td>Zapamätanie, že si zavrel lištu o cookies.</td></tr>
        <tr><td><code>fs3_autoref</code></td><td>Automatická obnova výsledkovej listiny (zapnuté / vypnuté).</td></tr>
        <tr><td><code>fs3_onlymine_*</code></td><td>Filter „Iba moje“ v tabuľke udalostí.</td></tr>
      </tbody>
    </table></div>
    <h5>Prihlásenie odtlačkom prsta</h5>
    <p>Ak si zapneš prihlásenie odtlačkom prsta, tvoj odtlačok <b>nikdy neopustí tvoje zariadenie</b>. Na server sa uloží iba verejný kľúč, ktorým sa overí prihlásenie.</p>
    <h5>Ako cookies vymazať</h5>
    <p class="mb-0">Cookies a lokálne úložisko vymažeš v nastaveniach prehliadača (Nastavenia → Súkromie → Vymazať údaje prehliadania). Po vymazaní budeš odhlásený.</p>
  </div></div>
</div></div>
<?php page_footer();
