<?php
require __DIR__ . '/inc/init.php';
$id = (int)($_GET['id'] ?? 0);
$year = (int)($_GET['y'] ?? 0);
$teams = q('SELECT tm.id, tm.name, tm.city, COUNT(a.id) AS n FROM ' . t('teams') . ' tm
    LEFT JOIN ' . t('attempts') . ' a ON a.team_id=tm.id
    GROUP BY tm.id, tm.name, tm.city ORDER BY tm.name')->fetchAll();
$st = $id ? team_stats($id, $year) : ['team' => null];
if ($id && !$st['team']) { http_response_code(404); exit('Družstvo neexistuje'); }
$tts = time_types();
$fmtP = fn($p) => rtrim(rtrim(number_format((float)$p, 2, ',', ''), '0'), ',');
page_header($st['team'] ? 'Štatistiky – ' . $st['team']['name'] : 'Družstvá', 'teams');

ob_start(); ?>
<form class="d-flex gap-2 flex-wrap no-print" method="get" id="teamForm">
  <select name="id" class="form-select" id="teamSel" style="min-width:220px" data-placeholder="Vyber družstvo…">
    <option value=""></option>
    <?php foreach ($teams as $tm): ?><option value="<?= (int)$tm['id'] ?>" <?= $tm['id'] == $id ? 'selected' : '' ?>><?= h($tm['name'] . ($tm['city'] && $tm['city'] !== $tm['name'] ? ' (' . $tm['city'] . ')' : '')) ?></option><?php endforeach; ?>
  </select>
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
    page_footer([], "$('#teamSel').select2({ theme: 'bootstrap-5', placeholder: 'Vyber družstvo…', width: 'style' }).on('change', function () { if (this.value) location.href = 'team.php?id=' + this.value; });");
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
    <table class="table table-sm table-striped align-middle nowrap w-100" id="teamAttempts">
      <thead><tr>
        <th>Dátum</th><th>Udalosť</th><th>Druh</th><th>Družstvo</th><th>Kategória</th>
        <?php foreach ($tts as $tt): ?><th class="text-end"><?= h($tt['code']) ?></th><?php endforeach; ?>
        <th class="text-end">Výsledný čas</th><th class="text-center">Verdikt</th><th class="text-center">Miesto</th><th class="text-center">Lig. body</th>
      </tr></thead>
      <tbody>
      <?php foreach (array_reverse($st['rows']) as $r): ?>
        <tr>
          <td data-order="<?= h($r['date']) ?>"><?= h(date('j. n. Y', strtotime($r['date']))) ?></td>
          <td><a href="results.php?id=<?= (int)$r['event_id'] ?>"><?= h($r['event']) ?></a></td>
          <td><?= h($r['type'] ?? '') ?><?= $r['competitive'] ? '' : ' <span class="badge text-bg-light">mimo súťaž</span>' ?></td>
          <td><?= h($r['squad']) ?></td>
          <td><?= h($r['cat']) ?></td>
          <?php foreach ($tts as $tt): $v = $r['times'][$tt['id']] ?? null; ?><td class="text-end time-cell" data-order="<?= $v === null ? 9999 : h($v) ?>"><?= h(fmt_time($v)) ?></td><?php endforeach; ?>
          <td class="text-end final-time" data-order="<?= $r['final'] === null ? 9999 : h($r['final']) ?>"><?= h(fmt_time($r['final'])) ?></td>
          <td class="text-center"><?php if ($r['flag']): ?><span class="badge text-bg-<?= h($r['flag_color']) ?>" title="<?= h($r['flag_name']) ?>"><?= h($r['flag']) ?></span><?php endif; ?></td>
          <td class="text-center" data-order="<?= $r['place'] ?: 999 ?>"><?= $r['place'] ? '<span class="place-badge place-' . (int)$r['place'] . '">' . (int)$r['place'] . '</span> <small class="text-muted">/ ' . (int)$r['of'] . '</small>' : '' ?></td>
          <td class="text-center"><?= $r['league_points'] !== null ? h($fmtP($r['league_points'])) : '' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif;

$chart = [];
foreach ($st['rows'] as $r) {
    if ($r['final'] === null) continue;
    $chart[] = ['d' => $r['date'], 'v' => $r['final'], 'k' => $r['cat_key'], 'c' => $r['cat'], 's' => $r['cat_sort'], 'e' => $r['event'], 'q' => $r['squad'], 'p' => $r['place'], 'comp' => $r['competitive']];
}
$js = 'const CHART = ' . json_encode($chart, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ";\n"
    . 'const TITLE = ' . json_encode('Štatistiky – ' . $T['name'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ";\n";
page_footer([], $js . <<<'JS'
$('#teamSel').select2({ theme: 'bootstrap-5', placeholder: 'Vyber družstvo…', width: 'style' }).on('change', function () { if (this.value) location.href = 'team.php?id=' + this.value; });
$('[data-autosubmit]').on('change', function () { this.form.submit(); });
if (document.getElementById('teamAttempts')) {
  new DataTable('#teamAttempts', {
    order: [[0, 'desc']], pageLength: 25, scrollX: true, language: FS.dtLang,
    layout: { topStart: ['pageLength', { buttons: FS.exportButtons(TITLE) }], topEnd: 'search' },
  });
}
if (document.getElementById('trendChart')) FS.trendChart(document.getElementById('trendChart'), document.getElementById('chartLegend'), CHART);
JS);
