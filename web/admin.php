<?php
require __DIR__ . '/inc/init.php';
require_admin_page();
$name = (string)($_GET['e'] ?? 'teams');
$e = entity($name);
if (!$e || $e['access'] !== 'admin') { http_response_code(404); exit('Neznámy číselník'); }
page_header($e['title'], 'admin');
?>
<div id="crud"></div>
<?php
// pri družstvách tlačidlo „Členovia“ – ten istý zoznam ako na karte člena
$extra = $name === 'teams' ? ", rowButtons: (r) => `<button class=\"btn btn-sm btn-icon btn-light\" data-members title=\"Členovia družstva\"><i class=\"bi bi-people\"></i></button> `" : '';
page_footer([], 'FS.crud("#crud", ' . json_encode($name) . ', {icon: ' . json_encode($e['icon']) . ', import: true' . $extra . '}).then(dt => { $(dt.table().node()).on("click", "[data-members]", function () { FS.teamMembers(dt.row($(this).closest("tr")).data()); }); });');
