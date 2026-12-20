<?php
require __DIR__ . '/inc/init.php';
require_admin_page();
$name = (string)($_GET['e'] ?? 'teams');
$e = entity($name);
if (!$e || $e['access'] !== 'admin') { http_response_code(404); exit('Neznámy číselník'); }
page_header($e['title'], 'admin');
?>
<div id="crud"></div>
<?php page_footer([], 'FS.crud("#crud", ' . json_encode($name) . ', {icon: ' . json_encode($e['icon']) . ', import: true' . '});');
