<?php
require __DIR__ . '/inc/init.php';
require_login_page();
$id = (int)($_GET['id'] ?? 0);
$ev = q('SELECT e.*, et.name AS type_name, CONCAT(l.name, " ", ls.year) AS season_name FROM ' . t('events') . ' e
    LEFT JOIN ' . t('event_types') . ' et ON et.id=e.event_type_id
    LEFT JOIN ' . t('league_seasons') . ' ls ON ls.id=e.league_season_id
    LEFT JOIN ' . t('leagues') . ' l ON l.id=ls.league_id WHERE e.id=?', [$id])->fetch();
if (!$ev) { http_response_code(404); exit('Udalosť neexistuje'); }
if (!can_edit_event($id)) {
    page_header($ev['name1'], 'events');
    echo '<div class="container py-5"><div class="empty-state"><i class="bi bi-lock"></i><h4>Túto udalosť môže upravovať iba jej autor</h4>'
        . '<p class="text-muted">Výsledky si však môžeš pozrieť.</p><a class="btn btn-fs" href="results.php?id=' . $id . '"><i class="bi bi-list-ol"></i> Výsledková listina</a></div></div>';
    page_footer();
    exit;
}
page_header($ev['name1'], 'events');
?>
<?php
page_hero($ev['name1'],
    h($ev['name2']) . ($ev['place'] ? ($ev['name2'] ? ' · ' : '') . '<i class="bi bi-geo-alt"></i> ' . h($ev['place']) : ''),
    'stopwatch',
    h(date('j. n. Y', strtotime($ev['event_date']))) . ' · ' . h($ev['type_name']) . ($ev['season_name'] ? ' · <i class="bi bi-trophy"></i> ' . h($ev['season_name']) : ''),
    '<div class="btn-group">'
    . '<a class="btn btn-outline-dark" href="results.php?id=' . $id . '"><i class="bi bi-list-ol"></i> <span class="hide-xs">Výsledky</span></a>'
    . '<a class="btn btn-outline-dark" href="live.php?id=' . $id . '" target="_blank"><i class="bi bi-grid-3x3"></i> <span class="hide-xs">Live</span></a>'
    . '<a class="btn btn-outline-dark" href="overlay.php?id=' . $id . '" target="_blank"><i class="bi bi-broadcast"></i> <span class="hide-xs">Overlay</span></a></div>'
    . (can_manage_attendance($id) ? '<a class="btn btn-outline-dark" href="attendance.php?id=' . $id . '"><i class="bi bi-clipboard-check"></i> <span class="hide-xs">Dochádzka</span></a>' : '')
    . '<div class="btn-group">'
    . (is_event_owner($id) ? '<button class="btn btn-light" id="btnEditors" title="Zapisovatelia"><i class="bi bi-people"></i> <span class="hide-xs">Zapisovatelia</span></button>' : '')
    . '<button class="btn btn-light" id="btnHistory" title="História zmien"><i class="bi bi-clock-history"></i> <span class="hide-xs">História</span></button></div>');
?>

<!-- Základňa – rýchle zapisovanie času -->
<div class="card base-panel mb-3">
  <div class="card-body py-2">
    <div class="row g-2 align-items-center">
      <div class="col-lg-4">
        <div class="base-label"><i class="bi bi-geo-fill"></i> Na základni</div>
        <div class="fs-5 fw-bold" id="baseName">—</div>
        <div class="small text-muted" id="baseInfo"></div>
      </div>
      <div class="col-lg-5">
        <form id="baseForm" class="row g-2 align-items-end">
          <div id="baseTimes" class="col-12 col-sm-auto d-flex gap-2 base-times"></div>
          <div class="col-12 col-sm"><label class="form-label small mb-0">Verdikt</label><select class="form-select" id="baseFlag"></select></div>
          <div class="col-12 col-sm-auto"><button class="btn btn-fs w-100" type="submit" id="baseSave" disabled><i class="bi bi-check2"></i> Zapísať</button></div>
        </form>
      </div>
      <div class="col-lg-3 text-lg-end next-box">
        <div class="small text-muted">Nasleduje: <b id="nextName">—</b></div>
        <button class="btn btn-warning btn-sm mt-1" id="btnNext"><i class="bi bi-skip-forward-fill"></i> Ďalší na základňu</button>
      </div>
    </div>
  </div>
</div>

<div class="d-flex flex-wrap gap-2 mb-2 att-actions">
  <button class="btn btn-fs" id="btnAdd"><i class="bi bi-plus-lg"></i> Pridať pokus</button>
  <button class="btn btn-outline-secondary" id="btnBulk"><i class="bi bi-people"></i> <span class="d-none d-sm-inline">Hromadne pridať družstvá</span><span class="d-sm-none">Hromadne</span></button>
  <div class="ms-auto small text-muted align-self-center d-none d-md-block"><i class="bi bi-grip-vertical"></i> poradie zmeníš potiahnutím · dvojklik na riadok alebo ceruzka = úprava</div>
</div>
<div class="card fs-card"><div class="card-body p-2 p-md-3">
  <table id="att" class="table table-sm table-hover align-middle w-100">
    <thead><tr id="attHead"></tr></thead>
    <tbody></tbody>
  </table>
</div></div>

<!-- Modal: pokus -->
<div class="modal fade" id="mAttempt" tabindex="-1">
  <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down"><form class="modal-content" id="fAttempt">
    <div class="modal-header"><h5 class="modal-title">Pokus</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <div class="row g-2">
        <div class="col-9"><label class="form-label">Družstvo *</label><select class="form-select" name="team_id" required></select></div>
        <div class="col-3"><label class="form-label">Označenie</label><input class="form-control" name="team_label" placeholder="A / B"></div>
        <div class="col-6"><label class="form-label">Pohlavie</label><select class="form-select" name="sex_type_id"></select></div>
        <div class="col-6"><label class="form-label">Kategória</label><select class="form-select" name="categ_type_id"></select></div>
        <div class="col-6"><div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" name="is_competitive" id="ac1"><label class="form-check-label" for="ac1">Súťažný pokus</label></div></div>
        <div class="col-6"><div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" name="is_league" id="ac2"><label class="form-check-label" for="ac2">Ligový pokus</label></div></div>
        <div class="col-6"><div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" name="is_paid" id="ac3"><label class="form-check-label" for="ac3">Štartovné zaplatené</label></div></div>
        <div class="col-12"><hr class="my-1"></div>
        <div class="col-12 d-flex gap-2" id="mTimes"></div>
        <div class="col-12"><label class="form-label">Verdikt</label><select class="form-select" name="flag_type_id"></select></div>
        <div class="col-12"><label class="form-label">Poznámka</label><input class="form-control" name="note"></div>
      </div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Zrušiť</button><button class="btn btn-fs" type="submit">Uložiť</button></div>
  </form></div>
</div>

<!-- Modal: hromadné pridanie -->
<div class="modal fade" id="mBulk" tabindex="-1">
  <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down"><form class="modal-content" id="fBulk">
    <div class="modal-header"><h5 class="modal-title">Hromadne pridať družstvá</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <label class="form-label">Družstvá (v poradí výberu)</label>
      <select class="form-select" name="team_ids" multiple required></select>
      <div class="row g-2 mt-2">
        <div class="col-6"><label class="form-label">Pohlavie</label><select class="form-select" name="sex_type_id"></select></div>
        <div class="col-6"><label class="form-label">Kategória</label><select class="form-select" name="categ_type_id"></select></div>
        <div class="col-6"><div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" name="is_competitive" id="bc1" checked><label class="form-check-label" for="bc1">Súťažné</label></div></div>
        <div class="col-6"><div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" name="is_league" id="bc2"><label class="form-check-label" for="bc2">Ligové</label></div></div>
      </div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Zrušiť</button><button class="btn btn-fs" type="submit">Pridať</button></div>
  </form></div>
</div>
<?php
page_footer(['event.js'], 'FSEvent.init(' . json_encode(['id' => $id, 'league' => (bool)$ev['league_season_id'], 'name' => trim($ev['name1'] . ' ' . ($ev['name2'] ?? '')), 'owner' => is_event_owner($id)], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . ');');
