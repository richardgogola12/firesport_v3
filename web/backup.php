<?php
/**
 * Záloha databázy.
 *  - v prehliadači: administrátor
 *  - cron:  php /cesta/backup.php   alebo  https://.../backup.php?key=<update.cron_key>
 */
$cli = PHP_SAPI === 'cli';
if ($cli || isset($_GET['key'])) {
    require __DIR__ . '/inc/bootstrap.php';
    require __DIR__ . '/inc/backup.php';
    header('Content-Type: text/plain; charset=utf-8');
    $key = (string)cfg('update.cron_key', '');
    if (!$cli && ($key === '' || !hash_equals($key, (string)$_GET['key']))) { http_response_code(403); exit("forbidden\n"); }
    try { echo 'Záloha: ' . basename(db_backup_create()) . "\n"; }
    catch (Throwable $e) { http_response_code(500); echo 'Chyba: ' . $e->getMessage() . "\n"; }
    exit;
}
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/backup.php';
require_admin_page();

// stiahnutie zálohy (iba názov podľa vzoru, žiadne cesty)
if (isset($_GET['download'])) {
    $name = (string)$_GET['download'];
    $file = db_backup_dir() . '/' . $name;
    if (!preg_match('/^db-\d{8}-\d{6}(-restart)?\.sql\.gz$/', $name) || !is_file($file)) { http_response_code(404); exit('Záloha neexistuje'); }
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="firesport-' . $name . '"');
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: no-store');
    readfile($file);
    exit;
}

page_header('Záloha databázy', 'admin');
page_hero('Záloha databázy', 'Kompletná záloha všetkých tabuliek aplikácie (SQL, gzip). Uchováva sa posledných 20 záloh a všetky zálohy pred úplným reštartom.', 'database-down', 'Administrácia',
    '<button class="btn btn-fs" id="btnBackup"><i class="bi bi-database-add"></i> Zálohovať teraz</button>');
?>
<div class="card fs-card mb-3"><div class="card-body">
  <h5><i class="bi bi-archive text-fs"></i> Uložené zálohy</h5>
  <p class="text-muted small">Zálohy sú v priečinku <code>var/backup</code> mimo dosahu verejnosti. Obnova: súbor rozbaľ a importuj cez phpMyAdmin (záložka Import).<br><b>Osobné údaje a fotky členov sú šifrované.</b> Na ich obnovu treba aj kľúč <code>var/person-key.php</code>. Skopíruj si ho z FTP a ulož oddelene od záloh.</p>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Súbor</th><th>Dátum</th><th class="text-end">Veľkosť</th><th></th></tr></thead><tbody id="bkList"></tbody></table></div>
</div></div>
<div class="card fs-card"><div class="card-body">
  <h5><i class="bi bi-clock-history text-fs"></i> Automatická záloha</h5>
  <p class="text-muted small mb-1">Nastav na serveri cron (napr. denne o 3:00):</p>
  <code class="d-block mb-1">php <?= h(APP_ROOT) ?>/backup.php</code>
  <p class="text-muted small mb-1">alebo cez URL (kľúč <code>update.cron_key</code> v <code>config.local.php</code>):</p>
  <code><?= h(base_url() . '/backup.php?key=…') ?></code>
</div></div>
<?php page_footer([], <<<'JS'
const kb = (n) => n > 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' kB';
const render = (list) => {
  const $t = $('#bkList').empty();
  if (!list.length) { $t.append('<tr><td colspan="4" class="text-muted">Zatiaľ žiadne zálohy</td></tr>'); return; }
  list.forEach(b => {
    const $r = $('<tr>');
    $r.append($('<td class="fw-semibold">').text(b.name), $('<td>').text(new Date(b.date.replace(' ', 'T')).toLocaleString('sk-SK')), $('<td class="text-end">').text(kb(b.size)));
    $r.append($('<td class="text-end">').append($('<a class="btn btn-sm btn-light"><i class="bi bi-download"></i> Stiahnuť</a>').attr('href', 'backup.php?download=' + encodeURIComponent(b.name))));
    $t.append($r);
  });
};
FS.api('db_backup_list', {}, 'GET').then(r => render(r.list)).catch(FS.err);
$('#btnBackup').on('click', async function () {
  const $b = $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Zálohujem…');
  try { const r = await FS.api('db_backup'); render(r.list); FS.toast('Záloha vytvorená: ' + r.file); }
  catch (e) { FS.err(e); }
  $b.prop('disabled', false).html('<i class="bi bi-database-add"></i> Zálohovať teraz');
});
JS);
