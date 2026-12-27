<?php
require __DIR__ . '/inc/init.php';
$u = current_user();
page_header('Udalosti', 'events');
// domovská stránka je vždy timeline; správa udalostí (tabuľka) je pre prihlásených na ?view=manage
$timeline = !$u || ($_GET['view'] ?? '') !== 'manage';
if (!$timeline):
?>
<div id="crud"></div>
<?php
    page_footer([], <<<'JS'
FS.crud('#crud', 'events', {
  title: 'Udalosti', icon: 'calendar-week',
  heroExtra: '<a class="btn btn-light" href="index.php" title="Timeline podľa rokov a mesiacov"><i class="bi bi-calendar3-range"></i> <span class="d-none d-sm-inline">Timeline</span></a>',
  rowButtons: (r) =>
    (r._can_attempts ? `<a class="btn btn-sm btn-fs" href="event.php?id=${r.id}" title="Pokusy"><i class="bi bi-stopwatch"></i> <span class="d-none d-md-inline">Pokusy</span></a> `
                 : `<a class="btn btn-sm btn-outline-secondary" href="results.php?id=${r.id}" title="Výsledky"><i class="bi bi-eye"></i></a> `) +
    (r._can_attendance ? `<a class="btn btn-sm btn-light" href="attendance.php?id=${r.id}" title="Dochádzka"><i class="bi bi-clipboard-check"></i> <span class="d-none d-md-inline">Dochádzka</span></a> ` : '') +
    `<div class="btn-group"><button class="btn btn-sm btn-icon btn-light dropdown-toggle" data-bs-toggle="dropdown" title="Výstupy"><i class="bi bi-display"></i></button>` +
    `<ul class="dropdown-menu">` +
    `<li><a class="dropdown-item" href="results.php?id=${r.id}"><i class="bi bi-list-ol"></i> Výsledková listina</a></li>` +
    `<li><a class="dropdown-item" href="live.php?id=${r.id}" target="_blank"><i class="bi bi-grid-3x3"></i> Live tabuľka</a></li>` +
    `<li><a class="dropdown-item" href="overlay.php?id=${r.id}" target="_blank"><i class="bi bi-broadcast"></i> Stream overlay</a></li>` +
    `</ul></div> `
});
JS);
else:
    // Timeline: roky (prepínač) → mesiace → udalosti pod sebou
    [$vis] = event_visible_sql('e');
    $years = array_map('intval', q('SELECT DISTINCT YEAR(e.event_date) FROM ' . t('events') . ' e WHERE ' . $vis . ' ORDER BY 1 DESC')->fetchAll(PDO::FETCH_COLUMN));
    $yearCnt = [];
    foreach (q('SELECT YEAR(e.event_date) y, COUNT(*) n FROM ' . t('events') . ' e WHERE ' . $vis . ' GROUP BY YEAR(e.event_date)')->fetchAll() as $r) $yearCnt[(int)$r['y']] = (int)$r['n'];
    $y = (int)($_GET['y'] ?? 0);
    if (!in_array($y, $years, true)) $y = in_array((int)date('Y'), $years, true) ? (int)date('Y') : ($years[0] ?? (int)date('Y'));
    $events = q('SELECT e.id, e.name1, e.name2, e.place, e.event_date, et.name AS type_name, et.is_private, l.short_name AS league_short, l.name AS league_name,
            (SELECT COUNT(DISTINCT a.team_id) FROM ' . t('attempts') . ' a WHERE a.event_id=e.id) AS teams
        FROM ' . t('events') . ' e
        LEFT JOIN ' . t('event_types') . ' et ON et.id=e.event_type_id
        LEFT JOIN ' . t('league_seasons') . ' ls ON ls.id=e.league_season_id
        LEFT JOIN ' . t('leagues') . ' l ON l.id=ls.league_id
        WHERE e.event_date >= ? AND e.event_date < ? AND ' . $vis . '
        ORDER BY e.event_date DESC, e.id DESC', [$y . '-01-01', ($y + 1) . '-01-01'])->fetchAll();
    // pri ktorých udalostiach smie prihlásený zapisovať dochádzku
    $attOk = $u && $events ? array_flip(q('SELECT e.id FROM ' . t('events') . ' e WHERE e.event_date >= ? AND e.event_date < ? AND ' . attendance_tracked_sql() . ' AND ' . attendance_manage_sql(), [$y . '-01-01', ($y + 1) . '-01-01'])->fetchAll(PDO::FETCH_COLUMN)) : [];
    $byMonth = [];
    foreach ($events as $ev) $byMonth[(int)date('n', strtotime($ev['event_date']))][] = $ev;
    $monthNames = ['', 'Január', 'Február', 'Marec', 'Apríl', 'Máj', 'Jún', 'Júl', 'August', 'September', 'Október', 'November', 'December'];
    $dayNames = ['ne', 'po', 'ut', 'st', 'št', 'pi', 'so'];
    $today = date('Y-m-d');
?>
<?php page_hero('Udalosti a výsledky', 'Súťaže, výsledkové listiny a live tabuľky požiarneho útoku', 'fire', 'Hasičský šport', ($u ? '<a class="btn btn-fs" href="index.php?view=manage"><i class="bi bi-pencil-square"></i> Správa udalostí</a>' : '') . '<a class="btn btn-outline-dark" href="league.php"><i class="bi bi-trophy"></i> Liga</a>'); ?>
<div class="tl-wrap">
<?php if ($years): ?>
<div class="tl-yearbar mb-4" id="tlYears">
  <button type="button" class="tl-ynav" data-dir="-1" aria-label="Novšie roky"><i class="bi bi-chevron-left"></i></button>
  <nav class="tl-years" aria-label="Roky">
  <?php foreach ($years as $yy): $n = $yearCnt[$yy] ?? 0; ?>
    <a class="tl-year <?= $yy === $y ? 'active' : '' ?>" href="?y=<?= $yy ?>"<?= $yy === $y ? ' aria-current="page"' : '' ?>>
      <span class="ty-y"><?= $yy ?></span><span class="ty-n"><?= $n ?> <?= $n === 1 ? 'udalosť' : ($n > 1 && $n < 5 ? 'udalosti' : 'udalostí') ?></span>
    </a>
  <?php endforeach; ?>
  </nav>
  <button type="button" class="tl-ynav" data-dir="1" aria-label="Staršie roky"><i class="bi bi-chevron-right"></i></button>
</div>
<?php endif; ?>
<?php if (!$events): ?><div class="empty-state"><i class="bi bi-calendar-x"></i>Zatiaľ žiadne udalosti.</div><?php endif; ?>
<div class="timeline">
<?php foreach ($byMonth as $m => $list): ?>
  <section class="tl-month">
    <h2 class="tl-month-title"><span class="tl-mname"><?= $monthNames[$m] ?></span> <span class="tl-myear"><?= $y ?></span><span class="tl-mcount"><?= count($list) ?> <?= count($list) === 1 ? 'udalosť' : (count($list) < 5 ? 'udalosti' : 'udalostí') ?></span></h2>
    <?php foreach ($list as $ev): $ts = strtotime($ev['event_date']); $future = $ev['event_date'] > $today; $isToday = $ev['event_date'] === $today; ?>
    <article class="tl-item<?= $isToday ? ' is-today' : ($future ? ' is-future' : '') ?>">
      <div class="tl-dot"></div>
      <div class="tl-card">
        <div class="tl-date"><div class="d"><?= date('j', $ts) ?></div><div class="w"><?= $dayNames[(int)date('w', $ts)] ?></div></div>
        <div class="tl-body">
          <div class="tl-meta">
            <?php if ($isToday): ?><span class="tl-badge tl-today"><span class="live-dot"></span> Dnes</span><?php elseif ($future): ?><span class="tl-badge tl-soon">Pripravuje sa</span><?php endif; ?>
            <?php if ($ev['type_name']): ?><span class="tl-badge"><?= h($ev['type_name']) ?></span><?php endif; ?>
            <?php if ($ev['is_private']): ?><span class="tl-badge tl-private" title="Vidia iba členovia družstiev"><i class="bi bi-lock-fill"></i> Neverejné</span><?php endif; ?>
            <?php if ($ev['league_name']): ?><span class="tl-badge tl-league"><i class="bi bi-trophy-fill"></i> <?= h($ev['league_short'] ?: $ev['league_name']) ?></span><?php endif; ?>
          </div>
          <h3 class="tl-title"><a class="stretched-link" href="results.php?id=<?= (int)$ev['id'] ?>"><?= h($ev['name1']) ?></a></h3>
          <?php if ($ev['name2']): ?><div class="tl-sub"><?= h($ev['name2']) ?></div><?php endif; ?>
          <div class="tl-info">
            <?php if ($ev['place']): ?><span><i class="bi bi-geo-alt"></i> <?= h($ev['place']) ?></span><?php endif; ?>
            <?php if ((int)$ev['teams']): ?><span><i class="bi bi-people"></i> <?php $nt = (int)$ev['teams']; echo $nt . ($nt === 1 ? ' družstvo' : ($nt < 5 ? ' družstvá' : ' družstiev')); ?></span><?php endif; ?>
          </div>
        </div>
        <div class="tl-actions">
          <?php if ($ev['is_private'] && !(int)$ev['teams']): // brigáda, schôdza, plánovaný tréning – výsledky nemá ?>
          <a class="btn btn-sm btn-fs" href="results.php?id=<?= (int)$ev['id'] ?>"><i class="bi bi-info-circle"></i> Detail</a>
          <?php else: ?>
          <a class="btn btn-sm btn-fs" href="results.php?id=<?= (int)$ev['id'] ?>"><i class="bi bi-list-ol"></i> Výsledky</a>
          <a class="btn btn-sm btn-light" href="live.php?id=<?= (int)$ev['id'] ?>"><i class="bi bi-grid-3x3"></i> Live</a>
          <?php endif; ?>
          <?php if (isset($attOk[$ev['id']])): ?><a class="btn btn-sm btn-light" href="attendance.php?id=<?= (int)$ev['id'] ?>"><i class="bi bi-clipboard-check"></i> Dochádzka</a><?php endif; ?>
        </div>
      </div>
    </article>
    <?php endforeach; ?>
  </section>
<?php endforeach; ?>
</div>
</div>
<?php
    page_footer([], <<<'JS'
(() => {
  const bar = document.getElementById('tlYears'); if (!bar) return;
  const list = bar.querySelector('.tl-years');
  const act = list.querySelector('.active');
  if (act) list.scrollLeft = act.offsetLeft - (list.clientWidth - act.offsetWidth) / 2;
  const upd = () => {
    bar.classList.toggle('can-l', list.scrollLeft > 2);
    bar.classList.toggle('can-r', list.scrollLeft + list.clientWidth < list.scrollWidth - 2);
  };
  bar.querySelectorAll('.tl-ynav').forEach(b => b.addEventListener('click', () => list.scrollBy({ left: +b.dataset.dir * list.clientWidth * 0.7, behavior: 'smooth' })));
  list.addEventListener('scroll', upd, { passive: true }); window.addEventListener('resize', upd); upd();
})();
JS);
endif;
