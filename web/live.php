<?php
require __DIR__ . '/inc/init.php';
$id = (int)($_GET['id'] ?? 0);
$ev = q('SELECT id, name1 FROM ' . t('events') . ' WHERE id=?', [$id])->fetch();
if (!$ev) { http_response_code(404); exit('Udalosť neexistuje'); }
if (event_access($id) === 'none') deny_private_page();
$canEdit = can_edit_event($id);
page_header('Live – ' . $ev['name1'], '', ['bare' => true]);
?>
<link href="assets/live.css?v=<?= h(APP_VERSION) ?>" rel="stylesheet">
<div class="lv" id="lv">
  <header class="lv-head" id="lvHead">
    <div class="lv-logo"><i class="bi bi-fire"></i></div>
    <div class="lv-titles"><h1 id="lvTitle"></h1><div class="sub" id="lvSub"></div></div>
    <div class="lv-grp" id="lvGroup"></div>
    <div class="lv-clock" id="lvClock"></div>
  </header>
  <div class="lv-grid" id="grid"></div>
  <footer class="lv-ticker" id="lvTicker"></footer>
</div>
<div class="lv-page" id="lvPage"></div>
<div class="lv-tools">
  <a class="btn btn-sm btn-light" href="results.php?id=<?= $id ?>" title="Výsledková listina"><i class="bi bi-list-ol"></i></a>
  <button class="btn btn-sm btn-light" id="btnFull" title="Celá obrazovka"><i class="bi bi-arrows-fullscreen"></i></button>
  <button class="btn btn-sm btn-light" data-bs-toggle="offcanvas" data-bs-target="#cfg" title="Nastavenia"><i class="bi bi-sliders"></i></button>
</div>

<div class="offcanvas offcanvas-end" tabindex="-1" id="cfg" style="--bs-offcanvas-width: 400px">
  <div class="offcanvas-header border-bottom"><h5 class="offcanvas-title"><i class="bi bi-sliders text-fs"></i> Nastavenia live tabuľky</h5><button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button></div>
  <div class="offcanvas-body">
    <form id="cfgForm">
      <ul class="nav nav-pills nav-fill mb-3" role="tablist">
        <li class="nav-item"><button type="button" class="nav-link active" data-bs-toggle="pill" data-bs-target="#tLayout">Rozloženie</button></li>
        <li class="nav-item"><button type="button" class="nav-link" data-bs-toggle="pill" data-bs-target="#tData">Údaje</button></li>
        <li class="nav-item"><button type="button" class="nav-link" data-bs-toggle="pill" data-bs-target="#tSize">Veľkosti</button></li>
        <li class="nav-item"><button type="button" class="nav-link" data-bs-toggle="pill" data-bs-target="#tLook">Vzhľad</button></li>
      </ul>
      <div class="tab-content">
        <div class="tab-pane fade show active" id="tLayout">
          <div class="row g-2">
            <div class="col-6"><label class="form-label">Stĺpce</label><input type="number" min="1" max="12" class="form-control" name="cols"></div>
            <div class="col-6"><label class="form-label">Riadky</label><input type="number" min="1" max="12" class="form-control" name="rows"></div>
            <div class="col-12"><label class="form-label">Zobraziť</label>
              <select class="form-select" name="mode"><option value="results">Výsledky po kategóriách</option><option value="start">Štartová listina</option></select></div>
            <div class="col-12"><label class="form-label">Zoradiť družstvá v kategórii</label>
              <select class="form-select" name="sort"><option value="start">Podľa štartového čísla</option><option value="time">Podľa výsledného času (poradie)</option><option value="flag">Podľa verdiktu</option></select></div>
            <div class="col-12"><label class="form-label">Kategória</label><select class="form-select" name="group"></select>
              <div class="form-text">„Striedať“ zobrazí postupne každú kategóriu.</div></div>
            <div class="col-6"><label class="form-label">Obnova dát (s)</label><input type="number" min="1" max="60" class="form-control" name="refresh"></div>
            <div class="col-6"><label class="form-label">Striedanie strán (s)</label><input type="number" min="3" max="300" class="form-control" name="rotate"></div>
            <div class="col-12"><div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" name="mobileAuto" id="mA"><label class="form-check-label" for="mA">Na mobile automaticky 1–2 stĺpce</label></div></div>
          </div>
        </div>
        <div class="tab-pane fade" id="tData">
          <div class="row g-1">
            <?php foreach ([
                'place' => 'Poradie', 'startno' => 'Štartové číslo', 'category' => 'Kategória (M · S)', 'times' => 'Časy LP / PP', 'time' => 'Výsledný čas',
                'flag' => 'Verdikt (D, NP…)', 'league' => 'Ligové body', 'medals' => 'Medaily pre 1.–3. miesto', 'icons' => 'Ikonky (verdikt, liga, základňa)',
                'header' => 'Hlavička s názvom', 'clock' => 'Hodiny v hlavičke',
                'ticker' => 'Spodný pás (celý)', 'tk_base' => '— Na základni', 'tk_next' => '— Nasleduje', 'tk_last' => '— Posledný pokus', 'best' => '— Najlepší zostrek kategórie',
            ] as $k => $lbl): ?>
              <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="show.<?= $k ?>" id="s_<?= $k ?>"><label class="form-check-label" for="s_<?= $k ?>"><?= h($lbl) ?></label></div></div>
            <?php endforeach; ?>
            <div class="col-12 mt-2"><label class="form-label">Vlastný nadpis</label><input class="form-control" name="title" maxlength="80" placeholder="(názov udalosti)"></div>
          </div>
        </div>
        <div class="tab-pane fade" id="tSize">
          <div class="form-text mb-2">Veľkosť každého údaja zvlášť (100 % = predvolené). Celkovú veľkosť písma nastavíš vo „Vzhľad“.</div>
          <?php foreach (['startno' => 'Štartové číslo', 'place' => 'Poradie', 'team' => 'Názov družstva', 'cat' => 'Kategória', 'times' => 'Časy LP / PP', 'final' => 'Výsledný čas', 'flag' => 'Verdikt', 'pts' => 'Ligové body', 'ticker' => 'Spodný pás'] as $k => $lbl): ?>
            <div class="mb-2"><label class="form-label d-flex justify-content-between mb-0"><span><?= h($lbl) ?></span><b class="sz-val" data-for="<?= $k ?>"></b></label>
              <input type="range" class="form-range" min="40" max="300" step="5" name="sizes.<?= $k ?>"></div>
          <?php endforeach; ?>
        </div>
        <div class="tab-pane fade" id="tLook">
          <label class="form-label">Téma</label>
          <div class="theme-picker mb-3" id="themePicker">
            <?php foreach (live_themes() as $k => [$lbl, $c]): ?>
              <label class="theme-opt" title="<?= h($lbl) ?>"><input type="radio" name="theme" value="<?= h($k) ?>"><span class="sw" style="background:linear-gradient(135deg, <?= h($c['bg']) ?> 0 45%, <?= h($c['cell']) ?> 45% 62%, <?= h($c['head2']) ?> 62% 82%, <?= h($c['place']) ?> 82%)"></span><small><?= h($lbl) ?></small></label>
            <?php endforeach; ?>
            <label class="theme-opt"><input type="radio" name="theme" value="custom"><span class="sw sw-custom"></span><small>Vlastná</small></label>
          </div>
          <div class="row g-2" id="customColors">
            <?php foreach (['bg' => 'Pozadie', 'cell' => 'Štvorec', 'text' => 'Text', 'muted' => 'Doplnkový text', 'accent' => 'Zvýraznenie', 'place' => 'Poradie', 'head1' => 'Hlavička 1', 'head2' => 'Hlavička 2'] as $k => $lbl): ?>
              <div class="col-6 d-flex align-items-center gap-2"><input type="color" class="form-control form-control-color" name="colors.<?= $k ?>"><small><?= h($lbl) ?></small></div>
            <?php endforeach; ?>
          </div>
          <div class="row g-2 mt-2">
            <div class="col-12"><label class="form-label">Veľkosť písma: <b id="fontVal"></b>%</label><input type="range" class="form-range" min="40" max="250" step="5" name="font"></div>
            <div class="col-6"><label class="form-label">Zaoblenie</label><input type="range" class="form-range" min="0" max="40" name="radius"></div>
            <div class="col-6"><label class="form-label">Medzery</label><input type="range" class="form-range" min="0" max="40" name="gap"></div>
          </div>
        </div>
      </div>
      <div class="d-grid gap-2 mt-4">
        <button type="button" class="btn btn-outline-dark" id="cfgLocal"><i class="bi bi-display"></i> Použiť len na tejto obrazovke</button>
        <?php if ($canEdit): ?><button type="submit" class="btn btn-fs"><i class="bi bi-cloud-check"></i> Uložiť pre všetkých</button><?php endif; ?>
        <button type="button" class="btn btn-link btn-sm text-muted" id="cfgReset">Obnoviť predvolené</button>
      </div>
      <div class="form-text mt-2">Nastavenie „len na tejto obrazovke“ sa uloží do adresy (URL) – môžeš mať viac obrazoviek s rôznymi kategóriami a farbami.</div>
    </form>
  </div>
</div>

<?php if ($canEdit): ?>
<div class="modal fade" id="mCell" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" id="fCell">
  <div class="modal-header"><h5 class="modal-title" id="mCellTitle"></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><div class="d-flex gap-2 mb-2" id="mCellTimes"></div><label class="form-label">Verdikt</label><select class="form-select" id="mCellFlag"></select></div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-warning me-auto" id="mCellBase"><i class="bi bi-geo-fill"></i> Na základňu</button><button type="button" class="btn btn-light" data-bs-dismiss="modal">Zrušiť</button><button class="btn btn-fs">Uložiť</button></div>
</form></div></div>
<?php endif; ?>
<?php page_footer(['live.js'], 'FSLive.init(' . json_encode(['id' => $id, 'canEdit' => $canEdit, 'themes' => array_map(fn($t) => $t[1], live_themes())]) . ');');
