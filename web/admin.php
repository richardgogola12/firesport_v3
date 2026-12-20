<?php
require __DIR__ . '/inc/init.php';
require_admin_page();
$name = (string)($_GET['e'] ?? 'teams');
$e = entity($name);
if (!$e || $e['access'] !== 'admin') { http_response_code(404); exit('Neznámy číselník'); }
page_header($e['title'], 'admin');
?>
<div id="crud"></div>
<?php page_footer([], 'FS.crud("#crud", ' . json_encode($name) . ', {icon: ' . json_encode($e['icon']) . ', import: true' . ($name === 'users' ? ', rowButtons: (r) => String(r.id) !== FS.uid() ? `<button class="btn btn-sm btn-icon btn-light text-primary" title="Prepnúť na tohto používateľa" data-impersonate="${Number(r.id)}" data-name="${FS.esc(r.name || r.username)}" data-username="${FS.esc(r.username)}" data-role="${FS.esc(r.role)}"><i class="bi bi-person-bounding-box"></i></button> ` : ""' : '') . '});');
