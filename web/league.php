<?php
require __DIR__ . '/inc/init.php';
$seasons = q('SELECT ls.id, CONCAT(l.name, " ", ls.year) AS text FROM ' . t('league_seasons') . ' ls LEFT JOIN ' . t('leagues') . ' l ON l.id=ls.league_id ORDER BY ls.active DESC, ls.year DESC, ls.id DESC')->fetchAll();
$sid = (int)($_GET['season'] ?? ($seasons[0]['id'] ?? 0));
$st = $sid ? league_standings($sid) : ['season' => null, 'events' => [], 'groups' => []];
$fmtP = fn($p) => $p === null ? '' : rtrim(rtrim(number_format((float)$p, 2, ',', ''), '0'), ',');
page_header('Liga', 'league');
?>
<?php ob_start(); ?><form class="no-print" method="get"><select name="season" class="form-select" data-autosubmit>
    <?php foreach ($seasons as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $s['id'] == $sid ? 'selected' : '' ?>><?= h($s['text']) ?></option><?php endforeach; ?>
  </select></form><button class="btn btn-outline-dark no-print" data-print title="Tlačiť"><i class="bi bi-printer"></i></button><?php $act = ob_get_clean();
page_hero('Ligová tabuľka', 'Celkové poradie zvlášť v každej kategórii · pri rovnosti bodov rozhoduje viac 1., potom 2. miest…', 'trophy', 'Liga', '<div class="d-flex gap-2 align-items-center">' . $act . '</div>'); ?>
<?php if (!$st['season']): ?>
  <div class="alert alert-light">Zatiaľ nie je vytvorený žiadny ligový ročník.</div>
<?php else: ?>
  <?php foreach ($st['groups'] as $g): if (!$g['teams']) continue; ?>
  <div class="card shadow-sm mb-3 results-group"><div class="card-body p-2 p-sm-3">
    <div class="group-title"><span class="dot"></span><?= h($g['sex_name']) ?> · <?= h($g['categ_name']) ?></div>
    <div class="table-responsive">
    <table class="table table-sm table-striped table-results align-middle mb-0">
      <thead><tr>
        <th class="text-center">Por.</th><th>Družstvo</th>
        <?php foreach ($st['events'] as $i => $e): ?>
          <th class="text-center small" title="<?= h($e['name1'] . ' ' . $e['name2']) ?>"><a href="results.php?id=<?= (int)$e['id'] ?>" class="text-reset"><?= $i + 1 ?>. kolo<br><span class="text-muted fw-normal"><?= h(date('j.n.', strtotime($e['event_date']))) ?></span></a></th>
        <?php endforeach; ?>
        <th class="text-end">Najlepší čas</th>
        <th class="text-center">Body</th>
      </tr></thead>
      <tbody>
      <?php foreach ($g['teams'] as $tm): ?>
        <tr>
          <td class="text-center"><span class="place-badge place-<?= (int)$tm['rank'] ?>"><?= (int)$tm['rank'] ?></span></td>
          <td class="fw-semibold"><?= $tm['team_id'] ? '<a class="team-link" href="team.php?id=' . (int)$tm['team_id'] . '">' . h($tm['team']) . '</a>' : h($tm['team']) ?></td>
          <?php foreach ($st['events'] as $e): $pe = $tm['per_event'][$e['id']] ?? null; ?>
            <td class="text-center">
              <?php if ($pe): ?>
                <?php if ($pe['place']): ?><b><?= h($fmtP($pe['points'])) ?></b> <small class="text-muted">(<?= (int)$pe['place'] ?>.)</small>
                <?php else: ?><small class="text-muted"><?= h($pe['flag'] ?? '') ?></small><?php endif; ?>
              <?php endif; ?>
            </td>
          <?php endforeach; ?>
          <td class="text-end time-cell"><?= h(fmt_time($tm['best'])) ?></td>
          <td class="text-center"><span class="badge text-bg-warning fs-6"><?= h($fmtP($tm['total'])) ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </div></div>
  <?php endforeach; ?>
  <?php if (!array_filter($st['groups'], fn($g) => $g['teams'])): ?><div class="alert alert-light">V tomto ročníku zatiaľ nie sú ligové výsledky.</div><?php endif; ?>
  <div class="small text-muted">Pri rovnosti bodov rozhoduje väčší počet 1. miest, potom 2. miest, atď.</div>
<?php endif; ?>
<?php page_footer([], "$('[data-autosubmit]').on('change', function () { this.form.submit(); });");
