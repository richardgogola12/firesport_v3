<?php
require __DIR__ . '/inc/init.php';
$u = current_user();
page_header('Udalosti', 'events');
if ($u):
?>
<div id="crud"></div>
<?php
    page_footer([], <<<'JS'
FS.crud('#crud', 'events', {
  title: 'Udalosti', icon: 'calendar-week',
  rowButtons: (r) =>
    (r._can_edit ? `<a class="btn btn-sm btn-fs" href="event.php?id=${r.id}" title="Pokusy"><i class="bi bi-stopwatch"></i> <span class="d-none d-md-inline">Pokusy</span></a> `
                 : `<a class="btn btn-sm btn-outline-secondary" href="results.php?id=${r.id}" title="Výsledky"><i class="bi bi-eye"></i></a> `) +
    `<div class="btn-group"><button class="btn btn-sm btn-icon btn-light dropdown-toggle" data-bs-toggle="dropdown" title="Výstupy"><i class="bi bi-display"></i></button>` +
    `<ul class="dropdown-menu dropdown-menu-end">` +
    `<li><a class="dropdown-item" href="results.php?id=${r.id}"><i class="bi bi-list-ol"></i> Výsledková listina</a></li>` +
    `<li><a class="dropdown-item" href="live.php?id=${r.id}" target="_blank"><i class="bi bi-grid-3x3"></i> Live tabuľka</a></li>` +
    `<li><a class="dropdown-item" href="overlay.php?id=${r.id}" target="_blank"><i class="bi bi-broadcast"></i> Stream overlay</a></li>` +
    `</ul></div> `
});
JS);
else:
    $events = q('SELECT e.*, et.name AS type_name FROM ' . t('events') . ' e LEFT JOIN ' . t('event_types') . ' et ON et.id=e.event_type_id ORDER BY e.event_date DESC, e.id DESC LIMIT 100')->fetchAll();
?>
<div class="page-head">
  <div class="me-auto"><div class="kicker">Hasičský šport</div><h2 class="page-title mb-0">Udalosti a výsledky</h2></div>
  <a class="btn btn-outline-dark" href="league.php"><i class="bi bi-trophy"></i> Liga</a>
</div>
<?php $months = ['', 'jan', 'feb', 'mar', 'apr', 'máj', 'jún', 'júl', 'aug', 'sep', 'okt', 'nov', 'dec']; ?>
<div class="row g-3">
<?php foreach ($events as $ev): $ts = strtotime($ev['event_date']); ?>
  <div class="col-sm-6 col-lg-4">
    <div class="card h-100 event-card">
      <div class="card-body d-flex gap-3">
        <div class="event-date"><div class="d"><?= date('j', $ts) ?></div><div class="m"><?= $months[(int)date('n', $ts)] ?></div><div class="m opacity-75"><?= date('Y', $ts) ?></div></div>
        <div class="flex-grow-1 min-w-0">
          <div class="small text-muted"><?= h($ev['type_name']) ?></div>
          <h5 class="mb-0 text-truncate"><a class="stretched-link text-reset" href="results.php?id=<?= (int)$ev['id'] ?>"><?= h($ev['name1']) ?></a></h5>
          <div class="text-muted small text-truncate"><?= h($ev['name2']) ?></div>
          <?php if ($ev['place']): ?><div class="small mt-1 text-truncate"><i class="bi bi-geo-alt text-fs"></i> <?= h($ev['place']) ?></div><?php endif; ?>
        </div>
      </div>
      <div class="card-footer bg-transparent border-0 pt-0 d-flex gap-2 position-relative" style="z-index:2">
        <a class="btn btn-sm btn-fs" href="results.php?id=<?= (int)$ev['id'] ?>"><i class="bi bi-list-ol"></i> Výsledky</a>
        <a class="btn btn-sm btn-light" href="live.php?id=<?= (int)$ev['id'] ?>"><i class="bi bi-grid-3x3"></i> Live</a>
      </div>
    </div>
  </div>
<?php endforeach; ?>
<?php if (!$events): ?><div class="col-12"><div class="empty-state"><i class="bi bi-calendar-x"></i>Zatiaľ žiadne udalosti.</div></div><?php endif; ?>
</div>
<?php
    page_footer();
endif;
