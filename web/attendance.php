<?php
/** Dochádzka: bez ?id prehľad (udalosti, členovia, tabuľka), s ?id hárok udalosti */
require __DIR__ . '/inc/init.php';
require_login_page();
$J = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
$id = (int)($_GET['id'] ?? 0);

$deny = function (string $title, string $text): void {
    http_response_code(403);
    page_header('Dochádzka', 'attendance');
    echo '<div class="empty-state py-5"><i class="bi bi-lock"></i><h4>' . h($title) . '</h4><p class="text-muted">' . h($text) . '</p><a class="btn btn-fs" href="member.php">Moja dochádzka</a></div>';
    page_footer();
    exit;
};

if ($id) {
    $ev = q('SELECT e.*, et.name AS type_name, et.track_attendance FROM ' . t('events') . ' e LEFT JOIN ' . t('event_types') . ' et ON et.id=e.event_type_id WHERE e.id=?', [$id])->fetch();
    if (!can_manage_attendance($id)) {
        if ($ev && !$ev['track_attendance'] && is_event_owner($id)) $deny('Pri tomto druhu udalosti sa dochádzka nesleduje', 'Zapne ju administrátor v Administrácia → Druhy udalostí → Sledovať dochádzku.');
        $deny('Dochádzku tejto udalosti nemôžeš spravovať', 'Zapisuje ju autor udalosti alebo ten, komu na to dal právo.');
    }
    page_header('Dochádzka – ' . $ev['name1'], 'attendance');
    page_hero($ev['name1'], h($ev['name2']) . ($ev['place'] ? ($ev['name2'] ? ' · ' : '') . '<i class="bi bi-geo-alt"></i> ' . h($ev['place']) : ''), 'clipboard-check',
        'Dochádzka · ' . h(date('j. n. Y', strtotime($ev['event_date']))) . ' · ' . h($ev['type_name']),
        '<a class="btn btn-light" href="attendance.php"><i class="bi bi-arrow-left"></i> Prehľad</a>'
        . (can_edit_event($id) ? '<a class="btn btn-outline-dark" href="event.php?id=' . $id . '"><i class="bi bi-stopwatch"></i> Pokusy</a>' : '')
        . (is_event_owner($id) ? '<button class="btn btn-light" id="attManagers"><i class="bi bi-person-check"></i> Kto môže zapisovať</button>' : ''));
    ?>
<div class="att-sum mb-3" id="attSum"></div>
<div class="card fs-card mb-3"><div class="card-body p-2 p-md-3">
  <div class="att-bar">
    <div class="att-add"><select class="form-select" id="attAdd" aria-label="Pridať člena alebo družstvo"></select></div>
    <button class="btn btn-fs" id="attNew"><i class="bi bi-person-plus"></i> Nové mená</button>
  </div>
  <div class="att-bar mt-2">
    <button class="btn btn-light btn-sm" data-all="present"><i class="bi bi-check2-all text-success"></i> Neoznačení prišli</button>
    <button class="btn btn-light btn-sm" data-all="absent"><i class="bi bi-x-lg text-danger"></i> Neoznačení neprišli</button>
    <button class="btn btn-light btn-sm d-none" id="attLast"><i class="bi bi-arrow-repeat"></i> <span></span></button>
    <input type="search" class="form-control form-control-sm ms-md-auto att-find" id="attFind" placeholder="Hľadať v zozname…" aria-label="Hľadať v zozname">
    <select class="form-select form-select-sm w-auto" id="attTeam" aria-label="Družstvo"></select>
  </div>
</div></div>
<div class="card fs-card"><div class="card-body p-0"><div id="attList" class="att-list"></div></div></div>
<div class="small text-muted mt-2"><i class="bi bi-info-circle"></i> Ukladá sa hneď po kliknutí. Druhé kliknutie na ten istý stav záznam zruší. Poznámku pri mene uvidí aj samotný člen.</div>
<?php
    page_footer(['attendance.js'], 'FSAtt.sheet(' . json_encode(['id' => $id, 'admin' => is_admin(), 'teams' => person_assignable_teams()], $J) . ');');
    exit;
}

if (!is_attendance_manager()) $deny('Zatiaľ nespravuješ žiadnu dochádzku', 'Dochádzku zapisuje autor udalosti alebo ten, komu na to dal právo.');
page_header('Dochádzka', 'attendance');
$years = array_map('intval', q('SELECT DISTINCT YEAR(e.event_date) FROM ' . t('events') . ' e WHERE ' . attendance_tracked_sql() . ' AND ' . attendance_manage_sql() . ' ORDER BY 1 DESC')->fetchAll(PDO::FETCH_COLUMN));
$types = q('SELECT id, name FROM ' . t('event_types') . ' WHERE track_attendance=1 ORDER BY sort_order, name')->fetchAll();
$cy = in_array((int)date('Y'), $years, true) ? (int)date('Y') : ($years[0] ?? 0);
ob_start(); ?>
<select class="form-select w-auto" id="hYear" aria-label="Rok"><option value="0">Všetky roky</option><?php foreach ($years as $y): ?><option value="<?= $y ?>" <?= $y === $cy ? 'selected' : '' ?>><?= $y ?></option><?php endforeach; ?></select>
<select class="form-select w-auto" id="hType" aria-label="Druh udalosti"><option value="0">Všetky druhy</option><?php foreach ($types as $ty): ?><option value="<?= (int)$ty['id'] ?>"><?= h($ty['name']) ?></option><?php endforeach; ?></select>
<?php if (is_admin()): ?><button class="btn btn-fs" id="hImport"><i class="bi bi-file-earmark-arrow-up"></i> Import</button><?php endif; ?>
<?php page_hero('Dochádzka', 'Udalosti, členovia a účasť na jednom mieste', 'clipboard-check', 'Správa dochádzky', ob_get_clean());
if (!$types): ?>
<div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-1"></i>Dochádzka zatiaľ nie je zapnutá pri žiadnom druhu udalosti.<?php if (is_admin()): ?> Zapneš ju v <a href="admin.php?e=event_types">Administrácia → Druhy udalostí</a>, stĺpec „Sledovať dochádzku“.<?php endif; ?></div>
<?php endif; ?>
<ul class="nav nav-pills mb-2" role="tablist">
  <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tEvents"><i class="bi bi-calendar-check"></i> Udalosti</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tPeople"><i class="bi bi-people"></i> Členovia</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tMatrix"><i class="bi bi-grid-3x3-gap"></i> Kto kedy bol</button></li>
  <?php if (is_admin()): $wait = accounts_waiting_count(); ?><li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tAccounts"><i class="bi bi-link-45deg"></i> Účty <span class="badge rounded-pill text-bg-warning<?= $wait ? '' : ' d-none' ?>" id="acWait"><?= $wait ?></span></button></li><?php endif; ?>
</ul>
<div class="card fs-card"><div class="card-body p-2 p-md-3 tab-content">
  <div class="tab-pane show active" id="tEvents"><table id="attEvents" class="table table-sm table-hover align-middle w-100"></table></div>
  <div class="tab-pane" id="tPeople"><?php if (is_admin()): ?><div class="d-flex flex-wrap gap-2 align-items-center mb-2"><button class="btn btn-light btn-sm" id="hDupes"><i class="bi bi-intersect"></i> Nájsť duplicity</button><span class="small text-muted">Ten istý človek dvakrát? Zlúč ho, dochádzka sa spojí. Zmazaním sa dochádzka stratí.</span></div><?php endif; ?><table id="attPeople" class="table table-sm table-hover align-middle w-100"></table></div>
  <div class="tab-pane" id="tMatrix"><div class="d-flex flex-wrap gap-2 align-items-center mb-2"><div class="att-legend" id="mxLegend"></div><button class="btn btn-light btn-sm ms-auto" id="mxExport"><i class="bi bi-file-earmark-excel"></i> Excel</button></div><div id="attMatrix" class="att-matrix"></div></div>
  <?php if (is_admin()): ?><div class="tab-pane" id="tAccounts">
    <div class="d-flex flex-wrap gap-2 align-items-center mb-2"><select class="form-select w-auto" id="acState" aria-label="Stav účtov"><option value="wait">Čakajú na spárovanie</option><option value="paired">Spárované</option><option value="none">Nie sú členovia</option><option value="">Všetky účty</option></select>
      <span class="small text-muted">Keď sa niekto zaregistruje, tu ho priradíš k členovi. Uvidí potom svoju dochádzku.</span></div>
    <table id="attAccounts" class="table table-sm table-hover align-middle w-100"></table></div><?php endif; ?>
</div></div>
<div class="small text-muted mt-2"><i class="bi bi-info-circle"></i> Percento účasti = účasť a neskorý príchod zo všetkých zapísaných udalostí člena.</div>
<?php page_footer(['attendance.js'], 'FSAtt.hub(' . json_encode(['admin' => is_admin(), 'teams' => is_admin() ? person_assignable_teams() : [], 'fields' => array_map(fn($f) => $f[0], PERSON_FIELDS)], $J) . ');');
