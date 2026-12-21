<?php
require __DIR__ . '/inc/init.php';
// ročníky so súhrnom (jeden dotaz – aj pri veľa ročníkoch rýchle)
$seasons = q('SELECT ls.id, ls.year, ls.active, ls.name AS season_name, l.id AS league_id, l.name AS league_name, l.short_name, (l.logo IS NOT NULL AND l.logo<>"") AS has_logo,
        CONCAT(l.name, " ", ls.year) AS text,
        (SELECT COUNT(*) FROM ' . t('events') . ' e WHERE e.league_season_id=ls.id AND ' . event_public_sql('e') . ') AS n_events,
        (SELECT COUNT(*) FROM ' . t('events') . ' e WHERE e.league_season_id=ls.id AND e.event_date<=CURDATE() AND ' . event_public_sql('e') . ') AS n_done,
        (SELECT MAX(e.event_date) FROM ' . t('events') . ' e WHERE e.league_season_id=ls.id AND e.event_date<=CURDATE() AND ' . event_public_sql('e') . ') AS last_date,
        (SELECT COUNT(DISTINCT a.team_id) FROM ' . t('attempts') . ' a JOIN ' . t('events') . ' e ON e.id=a.event_id WHERE e.league_season_id=ls.id AND a.is_league=1 AND ' . event_public_sql('e') . ') AS n_teams
    FROM ' . t('league_seasons') . ' ls LEFT JOIN ' . t('leagues') . ' l ON l.id=ls.league_id
    ORDER BY ls.active DESC, ls.year DESC, ls.id DESC')->fetchAll();
$sid = (int)($_GET['season'] ?? 0);
$st = $sid ? league_standings($sid) : ['season' => null, 'events' => [], 'groups' => []];
if ($sid && !$st['season']) { http_response_code(404); exit('Ročník neexistuje'); }
$cur = null;
foreach ($seasons as $s) if ((int)$s['id'] === $sid) $cur = $s;
$fmtP = fn($p) => $p === null ? '' : rtrim(rtrim(number_format((float)$p, 2, ',', ''), '0'), ',');
$logos = [];
foreach (q('SELECT id, logo FROM ' . t('leagues') . ' WHERE logo IS NOT NULL AND logo<>""')->fetchAll() as $l) {
    if (preg_match('#^data:image/(png|jpeg|webp);base64,[A-Za-z0-9+/=]+$#', $l['logo'])) $logos[(int)$l['id']] = $l['logo'];
}
$logo = fn($lid) => isset($logos[(int)$lid]) ? '<img class="league-logo" src="' . h($logos[(int)$lid]) . '" alt="">' : '<i class="bi bi-trophy text-fs fs-5"></i>';
page_header($st['season'] ? 'Liga – ' . ($cur['text'] ?? '') : 'Liga', 'league');

ob_start(); ?>
<form class="d-flex gap-2 flex-wrap no-print" method="get">
  <div class="hero-pick"><select name="season" class="form-select" id="seasonSel" data-placeholder="Vyber ligu a ročník…">
    <option value=""></option>
    <?php foreach ($seasons as $s): ?><option value="<?= (int)$s['id'] ?>" <?= (int)$s['id'] === $sid ? 'selected' : '' ?>><?= h($s['text']) ?></option><?php endforeach; ?>
  </select></div>
  <?php if ($st['season']): ?><button type="button" class="btn btn-outline-dark" data-print title="Tlačiť"><i class="bi bi-printer"></i></button><?php endif; ?>
</form>
<?php $act = ob_get_clean();
$selJs = "FS.pickSelect('#seasonSel', 'Vyber ligu a ročník…').on('change', function () { location.href = this.value ? 'league.php?season=' + this.value : 'league.php'; });";

if (!$st['season']) {
    page_hero('Liga', 'Vyber ligu a ročník a pozri si celkovú tabuľku, lídrov kategórií a body z jednotlivých kôl.', 'trophy', 'Ligové tabuľky', $act);
    $byLeague = [];
    foreach ($seasons as $s) $byLeague[(int)$s['league_id']][] = $s;
    if (!$seasons): ?><div class="alert alert-light">Zatiaľ nie je vytvorený žiadny ligový ročník.</div><?php endif;
    foreach ($byLeague as $lid => $list): usort($list, fn($a, $b) => $b['year'] <=> $a['year']); ?>
      <div class="d-flex align-items-center gap-2 mb-2 mt-1">
        <?= $logo($lid) ?>
        <h2 class="h5 fw-bold mb-0"><?= h($list[0]['league_name'] ?: 'Liga') ?></h2>
        <span class="badge text-bg-light"><?= count($list) ?> ročníkov</span>
      </div>
      <div class="row g-2 g-md-3 mb-4">
      <?php foreach ($list as $s): ?>
        <div class="col-12 col-sm-6 col-lg-4">
          <a class="card shadow-sm h-100 text-decoration-none text-reset team-card" href="league.php?season=<?= (int)$s['id'] ?>">
            <div class="card-body d-flex align-items-center gap-3">
              <span class="season-year"><?= (int)$s['year'] ?></span>
              <div class="flex-grow-1 min-w-0">
                <div class="fw-semibold text-truncate"><?= h($s['season_name'] ?: $s['text']) ?></div>
                <div class="small text-muted"><?= (int)$s['n_done'] ?> / <?= (int)$s['n_events'] ?> kôl · <?= (int)$s['n_teams'] ?> družstiev<?= $s['last_date'] ? ' · ' . h(date('j. n. Y', strtotime($s['last_date']))) : '' ?></div>
              </div>
              <?= (int)$s['active'] ? '<span class="badge text-bg-success">aktívny</span>' : '' ?>
            </div>
          </a>
        </div>
      <?php endforeach; ?>
      </div>
    <?php endforeach;
    page_footer([], $selJs);
    exit;
}

// súhrn ročníka
$attempts = (int)q('SELECT COUNT(*) FROM ' . t('attempts') . ' a JOIN ' . t('events') . ' e ON e.id=a.event_id WHERE e.league_season_id=? AND a.is_league=1 AND ' . event_public_sql('e'), [$sid])->fetchColumn();
$best = null;
foreach ($st['groups'] as $g) foreach ($g['teams'] as $tm) {
    if ($tm['best'] !== null && ($best === null || $tm['best'] < $best['t'])) $best = ['t' => $tm['best'], 'team' => $tm['team'], 'cat' => $g['sex_name'] . ' · ' . $g['categ_name']];
}
page_hero($cur['text'] ?? 'Liga', (int)$cur['n_done'] . ' / ' . (int)$cur['n_events'] . ' kôl · celkové poradie zvlášť v každej kategórii · pri rovnosti bodov rozhoduje viac 1., potom 2. miest…', 'trophy', '<a href="league.php" class="text-reset text-decoration-none no-print"><i class="bi bi-arrow-left"></i> Všetky ligy</a>', $act);
?>
<div class="row g-2 g-md-3 mb-3">
  <div class="col-6 col-lg-3"><div class="stat-tile h-100"><div class="st-label">Kolá</div><div class="st-value"><?= (int)$cur['n_done'] ?><small> / <?= (int)$cur['n_events'] ?></small></div><div class="st-sub"><?= $cur['last_date'] ? 'posledné ' . h(date('j. n. Y', strtotime($cur['last_date']))) : 'zatiaľ žiadne' ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="stat-tile h-100"><div class="st-label">Družstvá</div><div class="st-value"><?= (int)$cur['n_teams'] ?></div><div class="st-sub"><?= $attempts ?> ligových pokusov</div></div></div>
  <div class="col-12 col-lg-6"><div class="stat-tile stat-hero h-100"><div class="st-label"><i class="bi bi-star-fill"></i> Najlepší čas ročníka</div><div class="st-value"><?= $best ? h(fmt_time($best['t'])) . '<small> s</small>' : '—' ?></div><?php if ($best): ?><div class="st-sub"><?= h($best['team']) ?> · <?= h($best['cat']) ?></div><?php endif; ?></div></div>
  <?php foreach ($st['groups'] as $g): if (!$g['teams']) continue; $lead = $g['teams'][0]; ?>
  <div class="col-12 col-sm-6 col-lg-3"><div class="stat-tile h-100"><div class="st-label">Líder · <?= h($g['sex_name']) ?> <?= h($g['categ_name']) ?></div><div class="st-value sm text-wrap"><?= h($lead['team']) ?></div><div class="st-sub"><?= h($fmtP($lead['total'])) ?> b.<?php if (isset($g['teams'][1])): ?> · náskok <?= h($fmtP($lead['total'] - $g['teams'][1]['total'])) ?> b.<?php endif; ?></div></div></div>
  <?php endforeach; ?>
</div>
<?php if (true): $rounds = count($st['events']) <= 30 ? $st['events'] : []; /* priveľa kôl – stĺpce po kolách by stránku zahltili */ ?>
  <?php if (!$rounds && $st['events']): ?><div class="alert alert-light small"><i class="bi bi-info-circle"></i> Ročník má <?= count($st['events']) ?> kôl – body po jednotlivých kolách nájdeš vo výsledkoch každej súťaže, tu je iba súčet.</div><?php endif; ?>
  <?php foreach ($st['groups'] as $g): if (!$g['teams']) continue; ?>
  <div class="card shadow-sm mb-3 results-group"><div class="card-body p-2 p-sm-3">
    <div class="group-title"><span class="dot"></span><?= h($g['sex_name']) ?> · <?= h($g['categ_name']) ?></div>
    <div class="table-responsive">
    <table class="table table-sm table-striped table-results align-middle mb-0">
      <thead><tr>
        <th class="text-center">Por.</th><th>Družstvo</th>
        <?php foreach ($rounds as $i => $e): ?>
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
          <?php foreach ($rounds as $e): $pe = $tm['per_event'][$e['id']] ?? null;
            echo '<td class="text-center">', $pe ? ($pe['place'] ? '<b>' . h($fmtP($pe['points'])) . '</b> <small class="text-muted">(' . (int)$pe['place'] . '.)</small>' : '<small class="text-muted">' . h($pe['flag'] ?? '') . '</small>') : '', '</td>';
          endforeach; ?>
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
<?php page_footer([], $selJs);
