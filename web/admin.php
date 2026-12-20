<?php
require __DIR__ . '/inc/init.php';
require_admin_page();
$name = (string)($_GET['e'] ?? 'teams');
$e = entity($name);
if (!$e || $e['access'] !== 'admin') { http_response_code(404); exit('Neznámy číselník'); }
page_header($e['title'], 'admin');
?>
<ul class="nav nav-pills mb-3 flex-nowrap overflow-auto pb-1">
  <?php foreach (entities() as $k => $en): if ($en['access'] !== 'admin') continue; ?>
    <li class="nav-item"><a class="nav-link text-nowrap <?= $k === $name ? 'active' : '' ?>" href="admin.php?e=<?= h($k) ?>"><i class="bi bi-<?= h($en['icon']) ?>"></i> <?= h($en['title']) ?></a></li>
  <?php endforeach; ?>
  <li class="nav-item"><a class="nav-link text-nowrap" href="update.php"><i class="bi bi-cloud-arrow-down"></i> Aktualizácia</a></li>
</ul>
<div id="crud"></div>
<?php page_footer([], 'FS.crud("#crud", ' . json_encode($name) . ', {icon: ' . json_encode($e['icon']) . '});');
