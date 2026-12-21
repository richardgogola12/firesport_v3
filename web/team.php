<?php
require __DIR__ . '/inc/init.php';
$id = (int)($_GET['id'] ?? 0);
$year = (int)($_GET['y'] ?? 0);
$teams = q('SELECT tm.id, tm.name, tm.city, COUNT(a.id) AS n FROM ' . t('teams') . ' tm
    LEFT JOIN ' . t('attempts') . ' a ON a.team_id=tm.id
    GROUP BY tm.id, tm.name, tm.city ORDER BY tm.name')->fetchAll();
$st = $id ? team_stats_cached($id, $year) : ['team' => null];
if ($id && !$st['team']) { http_response_code(404); exit('Družstvo neexistuje'); }
$tts = time_types();
$fmtP = fn($p) => rtrim(rtrim(number_format((float)$p, 2, ',', ''), '0'), ',');
page_header($st['team'] ? 'Štatistiky – ' . $st['team']['name'] : 'Družstvá', 'teams');

ob_start(); ?>
<form class="d-flex gap-2 flex-wrap no-print" method="get" id="teamForm">
  <div class="hero-pick"><select name="id" class="form-select" id="teamSel" data-placeholder="Vyber družstvo…">
    <option value=""></option>
    <?php foreach ($teams as $tm): ?><option value="<?= (int)$tm['id'] ?>" <?= $tm['id'] == $id ? 'selected' : '' ?><?= $tm['city'] && mb_stripos($tm['name'], $tm['city']) === false ? ' data-sub="' . h($tm['city']) . '"' : '' ?>><?= h($tm['name']) ?></option><?php endforeach; ?>
  </select></div>
  <?php if ($st['team'] && $st['years']): ?>
  <select name="y" class="form-select w-auto" data-autosubmit>
    <option value="0">Všetky sezóny</option>
    <?php foreach ($st['years'] as $yy): ?><option value="<?= $yy ?>" <?= $yy === $year ? 'selected' : '' ?>>Sezóna <?= $yy ?></option><?php endforeach; ?>
  </select>
  <?php endif; ?>
</form>
<?php $act = ob_get_clean();

if (!$st['team']) {
    page_hero('Družstvá', 'Vyber družstvo a pozri si jeho osobné rekordy, priemerné časy a vývoj počas sezóny.', 'people', 'Štatistiky', $act);
    ?>
    <div class="row g-2 g-md-3">
      <?php foreach ($teams as $tm): ?>
        <div class="col-12 col-sm-6 col-lg-4">
          <a class="card shadow-sm h-100 text-decoration-none text-reset team-card" href="team.php?id=<?= (int)$tm['id'] ?>">
            <div class="card-body d-flex align-items-center gap-3">
              <?= avatar_html(['id' => $tm['id'], 'name' => $tm['name']]) ?>
              <div class="flex-grow-1 min-w-0"><div class="fw-semibold text-truncate"><?= h($tm['name']) ?></div><div class="small text-muted"><?= h($tm['city'] ?: '') ?></div></div>
              <span class="badge text-bg-light"><?= (int)$tm['n'] ?> pokusov</span>
            </div>
          </a>
        </div>
      <?php endforeach; ?>
      <?php if (!$teams): ?><div class="col-12"><div class="alert alert-light">Zatiaľ nie sú zadané žiadne družstvá.</div></div><?php endif; ?>
    </div>
    <?php
    page_footer([], "FS.pickSelect('#teamSel', 'Vyber družstvo…').on('change', function () { if (this.value) location.href = 'team.php?id=' + this.value; });");
    exit;
}

$T = $st['team'];
$S = $st['summary'];
page_hero($T['name'], ($T['city'] ? '<i class="bi bi-geo-alt"></i> ' . h($T['city']) . ' · ' : '') . ($year ? 'sezóna ' . $year : 'všetky sezóny') . ' · ' . (int)$S['events'] . ' udalostí', 'bar-chart-line', 'Štatistiky družstva', $act);

if (!$st['rows']): ?>
  <div class="alert alert-light">Družstvo v tomto období nemá žiadne pokusy.</div>
<?php else: ?>

<div class="row g-2 g-md-3 mb-3">
  <div class="col-12 col-lg-4">
    <div class="stat-tile stat-hero h-100">
      <div class="st-label"><i class="bi bi-star-fill"></i> Osobný rekord</div>
      <div class="st-value"><?= $S['best'] ? h(fmt_time($S['best']['final'])) . '<small> s</small>' : '—' ?></div>
      <?php if ($S['best']): ?><div class="st-sub"><?= h($S['best']['cat']) ?> · <a href="results.php?id=<?= (int)$S['best']['event_id'] ?>"><?= h($S['best']['event']) ?></a>, <?= h(date('j. n. Y', strtotime($S['best']['date']))) ?></div><?php endif; ?>
    </div>
  </div>
  <div class="col-6 col-lg-2"><div class="stat-tile h-100"><div class="st-label">Priemerný čas</div><div class="st-value"><?= $S['avg'] !== null ? h(fmt_time($S['avg'])) . '<small> s</small>' : '—' ?></div><div class="st-sub">z platných pokusov</div></div></div>
  <div class="col-6 col-lg-2"><div class="stat-tile h-100"><div class="st-label">Úspešnosť</div><div class="st-value"><?= $S['success'] !== null ? (int)$S['success'] . '<small> %</small>' : '—' ?></div><div class="st-sub"><?= (int)$S['valid'] ?> platných z <?= (int)$S['attempts'] ?></div></div></div>
  <div class="col-6 col-lg-2"><div class="stat-tile h-100"><div class="st-label">Medaily</div><div class="st-value medals"><span class="place-badge place-1">1</span><b><?= (int)$S['medals'][1] ?></b><span class="place-badge place-2">2</span><b><?= (int)$S['medals'][2] ?></b><span class="place-badge place-3">3</span><b><?= (int)$S['medals'][3] ?></b></div><div class="st-sub">umiestnenia v kategórii</div></div></div>
  <div class="col-6 col-lg-2"><div class="stat-tile h-100"><div class="st-label">Ligové body</div><div class="st-value"><?= h($fmtP($S['league_points'])) ?></div><div class="st-sub"><?= $year ? 'v sezóne ' . $year : 'spolu' ?></div></div></div>
</div>

<div class="row g-2 g-md-3 mb-3">
  <?php foreach ($S['best_tt'] as $bt): ?>
  <div class="col-6 col-md-3"><div class="stat-tile h-100"><div class="st-label">Najlepší <?= h($bt['code']) ?></div><div class="st-value sm"><?= $bt['best'] ? h(fmt_time($bt['best']['v'])) . '<small> s</small>' : '—' ?></div><?php if ($bt['best']): ?><div class="st-sub text-truncate"><?= h($bt['best']['event']) ?></div><?php endif; ?></div></div>
  <?php endforeach; ?>
  <?php foreach ($S['cats'] as $c): ?>
  <div class="col-6 col-md-3"><div class="stat-tile h-100"><div class="st-label"><?= h($c['name']) ?></div><div class="st-value sm"><?= h(fmt_time($c['best']['final'])) ?><small> s</small></div><div class="st-sub">rekord · priemer <?= h(fmt_time($c['sum'] / $c['n'])) ?> s (<?= (int)$c['n'] ?>×)</div></div></div>
  <?php endforeach; ?>
</div>

<div class="card shadow-sm mb-3">
  <div class="card-body p-2 p-sm-3">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
      <h2 class="h6 fw-bold mb-0"><i class="bi bi-graph-down text-fs"></i> Vývoj výsledného času</h2>
      <div class="chart-legend ms-auto" id="chartLegend"></div>
    </div>
    <div id="trendChart" class="trend-chart"></div>
    <div class="small text-muted mt-1">Iba platné pokusy. Nižší čas je lepší. Prázdny krúžok = tréning alebo pokus mimo súťaž.</div>
  </div>
</div>

<div class="card shadow-sm mb-3">
  <div class="card-body p-2 p-sm-3">
    <h2 class="h6 fw-bold mb-2"><i class="bi bi-list-ul text-fs"></i> Všetky pokusy</h2>
    <table class="table table-sm table-striped align-middle nowrap w-100" id="teamAttempts"></table>
  </div>
</div>
<?php endif;

$chart = [];
foreach ($st['rows'] as $r) {
    if ($r['final'] === null) continue;
    $chart[] = ['d' => $r['date'], 'v' => $r['final'], 'k' => $r['cat_key'], 'c' => $r['cat'], 's' => $r['cat_sort'], 'e' => $r['event'], 'q' => $r['squad'], 'p' => $r['place'], 'comp' => $r['competitive']];
}
$js = 'const CHART = ' . json_encode($chart, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ";\n"
    . 'const TITLE = ' . json_encode('Štatistiky – ' . $T['name'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ";\n"
    . 'const TEAM = ' . json_encode(['id' => (int)$T['id'], 'year' => $year, 'tts' => array_map(fn($tt) => ['id' => (int)$tt['id'], 'code' => $tt['code']], $tts),
        'cats' => array_values(array_unique(array_column($st['rows'], 'cat'))), 'flags' => array_values(array_filter(array_unique(array_column($st['rows'], 'flag'))))], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ";\n";
page_footer([], $js . <<<'JS'
FS.pickSelect('#teamSel', 'Vyber družstvo…').on('change', function () { if (this.value) location.href = 'team.php?id=' + this.value; });
$('[data-autosubmit]').on('change', function () { this.form.submit(); });
if (document.getElementById('teamAttempts')) {
  const ft = (v) => FS.fmtTime(v);
  const cols = [
    { title: 'Dátum', data: 'date', render: (d, t) => t === 'display' || t === 'export' ? new Date(d + 'T00:00:00').toLocaleDateString('sk-SK') : d, flt: { type: 'date' } },
    { title: 'Udalosť', data: 'event', render: (d, t, r) => t === 'display' ? `<a href="results.php?id=${r.event_id}">${FS.esc(d)}</a>` : d, flt: { type: 'text' } },
    { title: 'Druh', data: 'type', render: (d, t, r) => (t === 'display' ? FS.esc(d || '') : (d || '')) + (r.competitive ? '' : (t === 'display' ? ' <span class="badge text-bg-light">mimo súťaž</span>' : ' (mimo súťaž)')), flt: { type: 'text' } },
    { title: 'Družstvo', data: 'squad', render: (d, t) => t === 'display' ? FS.esc(d) : d, flt: { type: 'text' } },
    { title: 'Kategória', data: 'cat', render: (d, t) => t === 'display' ? FS.esc(d) : d, flt: { type: 'select', options: TEAM.cats.map(c => ({ id: c, text: c })) } },
    ...TEAM.tts.map(tt => ({ title: tt.code, data: 't' + tt.id, className: 'text-end time-cell', render: (d) => ft(d), flt: { type: 'number' }, fsAgg: 'time' })),
    { title: 'Výsledný čas', data: 'final', className: 'text-end final-time', render: (d) => ft(d), flt: { type: 'number' }, fsAgg: 'time' },
    { title: 'Verdikt', data: 'flag', className: 'text-center', render: (d, t, r) => t === 'display' ? (d ? `<span class="badge text-bg-${FS.esc(r.flag_color)}" title="${FS.esc(r.flag_name)}">${FS.esc(d)}</span>` : '') : (d || ''), flt: { type: 'select', options: TEAM.flags.map(f => ({ id: f, text: f })) } },
    { title: 'Miesto', data: 'place', className: 'text-center', render: (d, t, r) => t === 'display' ? (d ? `<span class="place-badge place-${+d}">${+d}</span> <small class="text-muted">/ ${+r.of}</small>` : '') : (d || ''), flt: { type: 'number' }, fsAgg: 'num' },
    { title: 'Lig. body', data: 'league_points', className: 'text-center', render: (d) => d === null || d === undefined ? '' : String(+d).replace('.', ','), flt: { type: 'number' }, fsAgg: 'sum' },
  ];
  new DataTable('#teamAttempts', {
    serverSide: true,
    ajax: { url: 'api.php?action=team_attempts', data: (d) => { d.team_id = TEAM.id; d.year = TEAM.year; } },
    columns: cols.map(({ flt, ...c }) => c), order: [[0, 'desc']], scrollX: true, language: FS.dtLang,
    layout: { topStart: ['pageLength', { buttons: FS.exportButtons(TITLE) }], topEnd: 'search' },
    initComplete: function () { FS.columnFilters(this.api(), cols.map(c => c.flt || null)); },
  });
}
if (document.getElementById('trendChart')) FS.trendChart(document.getElementById('trendChart'), document.getElementById('chartLegend'), CHART);
JS);
