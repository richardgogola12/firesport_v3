<?php
require __DIR__ . '/inc/init.php';
$id = (int)($_GET['id'] ?? 0);
$ev = q('SELECT id, name1 FROM ' . t('events') . ' WHERE id=?', [$id])->fetch();
if (!$ev) { http_response_code(404); exit('Udalosť neexistuje'); }
$u = current_user();
page_header('Live – ' . $ev['name1'], '', ['bare' => true]);
?>
<style>
  body.bare { background: #0f172a; color: #e2e8f0; overflow: hidden; }
  .lv-head { display: flex; align-items: center; gap: 1rem; padding: .6vh 1vw; background: linear-gradient(90deg, #7f1d1d, #b91c1c); color: #fff; height: 8vh; }
  .lv-head h1 { font-size: 3.2vh; margin: 0; font-weight: 800; }
  .lv-head .sub { font-size: 2vh; opacity: .85; }
  .lv-head .grp { margin-left: auto; font-size: 3vh; font-weight: 700; background: rgba(0,0,0,.25); padding: .3vh 1.2vw; border-radius: .6vh; }
  .lv-grid { display: grid; gap: .8vh; padding: .8vh; height: 92vh; }
  .lv-cell { background: #1e293b; border-radius: 1vh; padding: .8vh 1vh; position: relative; overflow: hidden; display: flex; flex-direction: column; justify-content: space-between; border: 2px solid transparent; transition: background .3s; }
  .lv-cell.empty { background: #172033; }
  .lv-cell.base { border-color: #f59e0b; animation: pulse 1.6s infinite; }
  .lv-cell.last { border-color: #22c55e; }
  .lv-cell.st-D { background: #3b1a1a; }
  .lv-cell.st-NP { background: #3a2f12; }
  .lv-cell.pending { opacity: .75; }
  @keyframes pulse { 0%,100% { box-shadow: 0 0 0 0 rgba(245,158,11,.6);} 50% { box-shadow: 0 0 1.5vh .4vh rgba(245,158,11,.5);} }
  .lv-top { display: flex; align-items: flex-start; gap: .6vw; padding-right: calc(4.5vh * var(--fs)); }
  .lv-team { overflow-wrap: anywhere; }
  .lv-place { font-size: calc(4.2vh * var(--fs)); font-weight: 900; line-height: 1; color: #fbbf24; min-width: 2.2em; }
  .lv-team { font-size: calc(2.3vh * var(--fs)); font-weight: 700; line-height: 1.15; color: #fff; }
  .lv-cat { font-size: calc(1.5vh * var(--fs)); color: #94a3b8; }
  .lv-times { display: flex; justify-content: space-between; align-items: flex-end; gap: .4vw; font-variant-numeric: tabular-nums; }
  .lv-tt { font-size: calc(1.6vh * var(--fs)); color: #cbd5e1; }
  .lv-final { font-size: calc(3.6vh * var(--fs)); font-weight: 800; color: #fff; }
  .lv-flag { font-size: calc(2.6vh * var(--fs)); font-weight: 800; }
  .lv-pts { position: absolute; top: .6vh; right: .8vh; background: #f59e0b; color: #111; font-weight: 800; border-radius: .6vh; padding: 0 .6vh; font-size: calc(1.8vh * var(--fs)); }
  .lv-tools { position: fixed; right: 1vw; bottom: 1vh; opacity: .15; transition: opacity .2s; z-index: 10; }
  .lv-tools:hover { opacity: 1; }
  .lv-cell.clickable { cursor: pointer; }
  .lv-page { position: fixed; left: 1vw; bottom: .4vh; font-size: 1.4vh; color: #64748b; }
</style>
<div class="lv-head">
  <i class="bi bi-fire" style="font-size:4vh"></i>
  <div><h1 id="lvTitle"></h1><div class="sub" id="lvSub"></div></div>
  <div class="grp" id="lvGroup"></div>
</div>
<div class="lv-grid" id="grid"></div>
<div class="lv-page" id="lvPage"></div>
<div class="lv-tools">
  <button class="btn btn-sm btn-light" id="btnFull" title="Celá obrazovka"><i class="bi bi-arrows-fullscreen"></i></button>
  <button class="btn btn-sm btn-light" data-bs-toggle="offcanvas" data-bs-target="#cfg" title="Nastavenia"><i class="bi bi-sliders"></i></button>
</div>

<div class="offcanvas offcanvas-end text-bg-light" tabindex="-1" id="cfg">
  <div class="offcanvas-header"><h5 class="offcanvas-title">Nastavenia live tabuľky</h5><button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button></div>
  <div class="offcanvas-body">
    <form id="cfgForm">
      <div class="row g-2">
        <div class="col-6"><label class="form-label">Stĺpce</label><input type="number" min="1" max="12" class="form-control" name="cols"></div>
        <div class="col-6"><label class="form-label">Riadky</label><input type="number" min="1" max="12" class="form-control" name="rows"></div>
        <div class="col-12"><label class="form-label">Zobraziť</label>
          <select class="form-select" name="mode"><option value="results">Poradie (výsledky)</option><option value="start">Štartová listina</option></select></div>
        <div class="col-12"><label class="form-label">Kategória</label><select class="form-select" name="group"></select>
          <div class="form-text">„Striedať“ zobrazí postupne každú kategóriu.</div></div>
        <div class="col-6"><label class="form-label">Obnova (s)</label><input type="number" min="1" class="form-control" name="refresh"></div>
        <div class="col-6"><label class="form-label">Striedanie strán (s)</label><input type="number" min="3" class="form-control" name="rotate"></div>
        <div class="col-6"><label class="form-label">Veľkosť písma %</label><input type="number" min="50" max="200" step="10" class="form-control" name="font"></div>
        <div class="col-6"><label class="form-label">Vlastný nadpis</label><input class="form-control" name="title"></div>
        <div class="col-12"><label class="form-label">Údaje v štvorci</label>
          <div class="form-check"><input class="form-check-input" type="checkbox" name="show.place" id="s1"><label class="form-check-label" for="s1">Poradie</label></div>
          <div class="form-check"><input class="form-check-input" type="checkbox" name="show.times" id="s2"><label class="form-check-label" for="s2">Časy LP / PP</label></div>
          <div class="form-check"><input class="form-check-input" type="checkbox" name="show.time" id="s3"><label class="form-check-label" for="s3">Výsledný čas</label></div>
          <div class="form-check"><input class="form-check-input" type="checkbox" name="show.flag" id="s4"><label class="form-check-label" for="s4">Verdikt</label></div>
          <div class="form-check"><input class="form-check-input" type="checkbox" name="show.league" id="s5"><label class="form-check-label" for="s5">Ligové body</label></div>
        </div>
      </div>
      <div class="d-grid gap-2 mt-3">
        <button type="button" class="btn btn-outline-dark" id="cfgLocal">Použiť len na tejto obrazovke</button>
        <?php if ($u): ?><button type="submit" class="btn btn-fs">Uložiť pre všetkých</button><?php endif; ?>
      </div>
      <div class="form-text mt-2">Nastavenie len pre túto obrazovku sa uloží do adresy (URL) – môžeš mať viac obrazoviek s rôznymi kategóriami.</div>
    </form>
  </div>
</div>

<?php if ($u): ?>
<div class="modal fade" id="mCell" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form class="modal-content text-dark" id="fCell">
  <div class="modal-header"><h5 class="modal-title" id="mCellTitle"></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><div class="d-flex gap-2 mb-2" id="mCellTimes"></div><label class="form-label">Verdikt</label><select class="form-select" id="mCellFlag"></select></div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-warning me-auto" id="mCellBase"><i class="bi bi-geo-fill"></i> Na základňu</button><button type="button" class="btn btn-light" data-bs-dismiss="modal">Zrušiť</button><button class="btn btn-fs">Uložiť</button></div>
</form></div></div>
<?php endif; ?>
<?php page_footer(['live.js'], 'FSLive.init(' . json_encode(['id' => $id, 'canEdit' => (bool)$u]) . ');');
