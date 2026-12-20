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
  title: 'Udalosti',
  rowButtons: (r) =>
    `<a class="btn btn-sm btn-fs" href="event.php?id=${r.id}" title="Pokusy"><i class="bi bi-stopwatch"></i> Pokusy</a> ` +
    `<div class="btn-group"><button class="btn btn-sm btn-outline-dark dropdown-toggle" data-bs-toggle="dropdown" title="Výstupy"><i class="bi bi-display"></i></button>` +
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
<h4 class="mb-3">Udalosti</h4>
<div class="row g-3">
<?php foreach ($events as $ev): ?>
  <div class="col-sm-6 col-lg-4 col-xl-3">
    <div class="card h-100 shadow-sm card-event">
      <div class="card-body">
        <div class="small text-muted"><?= h(date('j. n. Y', strtotime($ev['event_date']))) ?> · <?= h($ev['type_name']) ?></div>
        <h5 class="card-title mb-0"><?= h($ev['name1']) ?></h5>
        <div class="text-muted"><?= h($ev['name2']) ?></div>
        <div class="small mt-1"><i class="bi bi-geo-alt"></i> <?= h($ev['place']) ?></div>
      </div>
      <div class="card-footer bg-white border-0 d-flex gap-2">
        <a class="btn btn-sm btn-fs" href="results.php?id=<?= (int)$ev['id'] ?>"><i class="bi bi-list-ol"></i> Výsledky</a>
        <a class="btn btn-sm btn-outline-dark" href="live.php?id=<?= (int)$ev['id'] ?>"><i class="bi bi-grid-3x3"></i> Live</a>
      </div>
    </div>
  </div>
<?php endforeach; ?>
<?php if (!$events): ?><div class="text-muted">Zatiaľ žiadne udalosti.</div><?php endif; ?>
</div>
<?php
    page_footer();
endif;
