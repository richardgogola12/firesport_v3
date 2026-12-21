<?php
require __DIR__ . '/inc/init.php';
$id = (int)($_GET['id'] ?? 0);
$res = event_results($id);
$ev = $res['event'];
if (!$ev) { http_response_code(404); exit('Udalosť neexistuje'); }
$tts = time_types();
$hasLeague = (bool)$ev['league_season_id'];
$filter = (string)($_GET['g'] ?? '');
page_header('Výsledky – ' . $ev['name1'], 'events');

function res_table(array $rows, array $tts, bool $hasLeague, bool $nonComp = false): void
{
    ?>
    <div class="table-responsive">
    <table class="table table-sm table-striped table-results align-middle mb-0">
      <thead><tr>
        <th class="text-center"><?= $nonComp ? '#' : 'Miesto' ?></th>
        <th>Družstvo</th>
        <?php if ($nonComp): ?><th>Kat.</th><?php endif; ?>
        <?php foreach ($tts as $tt): ?><th class="text-end d-none d-sm-table-cell"><?= h($tt['code']) ?></th><?php endforeach; ?>
        <th class="text-end"><span class="d-none d-sm-inline">Výsledný čas</span><span class="d-sm-none">Čas</span></th>
        <th class="text-center"><span class="d-none d-sm-inline">Verdikt</span></th>
        <?php if ($hasLeague && !$nonComp): ?><th class="text-center d-none d-sm-table-cell">Liga</th><th class="text-center"><span class="d-none d-sm-inline">Lig. body</span><span class="d-sm-none">Body</span></th><?php endif; ?>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="text-center"><?= $nonComp ? (int)$r['start_no'] : ($r['place'] ? '<span class="place-badge place-' . (int)$r['place'] . '">' . (int)$r['place'] . '</span>' : '') ?></td>
          <td class="fw-semibold"><?= h($r['team_display']) ?><?php if ($r['note']): ?> <small class="text-muted">(<?= h($r['note']) ?>)</small><?php endif; ?>
            <div class="d-sm-none small text-muted fw-normal tabular"><?= h(implode(' · ', array_map(fn($tt) => $tt['code'] . ' ' . fmt_time($r['times'][$tt['id']] ?? null), $tts))) ?></div></td>
          <?php if ($nonComp): ?><td><?= h(($r['sex_code'] ?? '') . ' ' . ($r['categ_code'] ?? '')) ?></td><?php endif; ?>
          <?php foreach ($tts as $tt): ?><td class="text-end time-cell d-none d-sm-table-cell"><?= h(fmt_time($r['times'][$tt['id']] ?? null)) ?></td><?php endforeach; ?>
          <td class="text-end final-time"><?= $r['ranked'] ? h(fmt_time($r['final_time'])) : '' ?></td>
          <td class="text-center"><?php if ($r['flag_code']): ?><span class="badge text-bg-<?= h($r['flag_color']) ?>" title="<?= h($r['flag_name']) ?>"><?= h($r['flag_code']) ?></span><?php endif; ?></td>
          <?php if ($hasLeague && !$nonComp): ?>
            <td class="text-center d-none d-sm-table-cell"><?= $r['is_league'] ? ($r['league_place'] ? (int)$r['league_place'] . '.' : '<i class="bi bi-trophy text-warning"></i>') : '' ?></td>
            <td class="text-center"><?= $r['league_place'] ? '<span class="badge text-bg-warning fs-6">' . h(rtrim(rtrim(number_format((float)$r['league_points'], 2, ',', ''), '0'), ',')) . '</span>' : '' ?></td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php
}
?>
<div class="d-flex flex-wrap align-items-start gap-2 mb-3">
  <div class="me-auto">
    <div class="small text-muted"><?= h(date('j. n. Y', strtotime($ev['event_date']))) ?> · <?= h($ev['event_type_name']) ?> <?= $ev['place'] ? '· ' . h($ev['place']) : '' ?></div>
    <h3 class="mb-0">Výsledková listina</h3>
    <div class="fs-5"><?= h($ev['name1']) ?> <span class="text-muted"><?= h($ev['name2']) ?></span></div>
    <?php if ($hasLeague): ?><div class="small"><i class="bi bi-trophy-fill text-warning"></i> <?= h($ev['league_name'] . ' ' . $ev['season_year']) ?></div><?php endif; ?>
  </div>
  <div class="no-print d-flex gap-2 flex-wrap">
    <?php if (can_edit_event($id)): ?><a class="btn btn-outline-dark" href="event.php?id=<?= $id ?>"><i class="bi bi-stopwatch"></i> Pokusy</a><?php endif; ?>
    <button class="btn btn-outline-dark" data-print><i class="bi bi-printer"></i> Tlačiť</button>
    <div class="form-check form-switch align-self-center ms-2"><input class="form-check-input" type="checkbox" id="autoRef"><label class="form-check-label" for="autoRef">Auto obnova</label></div>
  </div>
</div>

<ul class="nav nav-pills mb-3 no-print">
  <li class="nav-item"><a class="nav-link <?= $filter === '' ? 'active' : '' ?>" href="?id=<?= $id ?>">Všetko</a></li>
  <?php foreach ($res['groups'] as $g): ?>
    <li class="nav-item"><a class="nav-link <?= $filter === $g['key'] ? 'active' : '' ?>" href="?id=<?= $id ?>&g=<?= h($g['key']) ?>"><?= h($g['sex_name'] . ' – ' . $g['categ_name']) ?></a></li>
  <?php endforeach; ?>
</ul>

<?php foreach ($res['groups'] as $g): if ($filter !== '' && $filter !== $g['key']) continue; ?>
  <div class="card shadow-sm mb-3 results-group">
    <div class="card-body p-2 p-sm-3">
      <div class="group-title"><span class="dot"></span><?= h($g['sex_name']) ?> · <?= h($g['categ_name']) ?><span class="badge text-bg-light ms-auto"><?= count($g['rows']) ?> družstiev</span></div>
      <?php res_table($g['rows'], $tts, $hasLeague); ?>
    </div>
  </div>
<?php endforeach; ?>
<?php if (!$res['groups']): ?><div class="alert alert-light">Zatiaľ žiadne súťažné pokusy.</div><?php endif; ?>

<?php if ($res['non_competitive'] && $filter === ''): ?>
  <div class="card shadow-sm mb-3 results-group">
    <div class="card-body p-2 p-sm-3">
      <div class="group-title text-muted"><span class="dot" style="background:#94a3b8"></span>Mimo súťaž</div>
      <?php res_table($res['non_competitive'], $tts, $hasLeague, true); ?>
    </div>
  </div>
<?php endif; ?>
<div class="small text-muted">Výsledný čas je väčší z časov <?= h(implode(' / ', array_column($tts, 'code'))) ?>. Pri rovnosti rozhoduje rýchlejší terč.</div>
<?php
page_footer([], <<<'JS'
const k = 'fs3_autoref';
$('#autoRef').prop('checked', localStorage.getItem(k) === '1').on('change', function () { localStorage.setItem(k, this.checked ? '1' : '0'); });
setInterval(() => { if ($('#autoRef').is(':checked')) location.reload(); }, 15000);
JS);
