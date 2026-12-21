<?php
/**
 * Aktualizácia z GitHubu.
 *  - v prehliadači: administrátor klikne na „Aktualizovať“
 *  - cron:  php /cesta/update.php        alebo  https://.../update.php?key=<update.cron_key>
 */
$cli = PHP_SAPI === 'cli';
if ($cli || isset($_GET['key'])) {
    require __DIR__ . '/inc/bootstrap.php';
    require __DIR__ . '/inc/updater.php';
    header('Content-Type: text/plain; charset=utf-8');
    $key = (string)cfg('update.cron_key', '');
    if (!$cli && ($key === '' || !hash_equals($key, (string)$_GET['key']))) { http_response_code(403); exit("forbidden\n"); }
    try {
        $c = updater_check();
        if (!$c['update_available']) { echo "Aktuálne: {$c['local_version']} ({$c['local_sha']})\n"; exit; }
        $r = updater_run();
        echo "Aktualizované na {$r['version']} ({$r['sha']}), súborov: {$r['files']}, migrácie: " . implode(',', $r['migrated']) . "\n";
    } catch (Throwable $e) {
        http_response_code(500);
        echo 'Chyba: ' . $e->getMessage() . "\n";
    }
    exit;
}
require __DIR__ . '/inc/init.php';
require_admin_page();
page_header('Aktualizácia', 'admin');
?>
<div style="max-width:760px">
  <?php page_hero('Aktualizácia aplikácie', 'Stiahne najnovšiu verziu z GitHubu a upraví databázu', 'cloud-arrow-down', 'Administrácia'); ?>
  <div class="card shadow-sm mb-3"><div class="card-body">
    <dl class="row mb-0">
      <dt class="col-sm-4">Nainštalovaná verzia</dt><dd class="col-sm-8"><?= h(APP_VERSION) ?> <small class="text-muted" id="locSha"></small></dd>
      <dt class="col-sm-4">Verzia DB schémy</dt><dd class="col-sm-8"><?= (int)schema_version() ?></dd>
      <dt class="col-sm-4">Na GitHube</dt><dd class="col-sm-8" id="remote"><span class="spinner-border spinner-border-sm"></span></dd>
    </dl>
    <div class="mt-3 d-flex gap-2">
      <button class="btn btn-fs" id="btnRun" disabled><i class="bi bi-arrow-repeat"></i> Aktualizovať teraz</button>
      <button class="btn btn-outline-secondary" id="btnCheck"><i class="bi bi-search"></i> Skontrolovať</button>
    </div>
    <pre class="mt-3 small bg-light p-2 d-none" id="log"></pre>
  </div></div>
  <div class="card shadow-sm"><div class="card-body small">
    <h6>Automatická aktualizácia (cron)</h6>
    <p class="mb-1">Na serveri pridaj do cronu napr. každú noc:</p>
    <code><?= h('0 3 * * * php ' . APP_ROOT . '/update.php') ?></code>
    <p class="mt-2 mb-1">alebo cez URL (nastav <code>update.cron_key</code> v <code>config.local.php</code>):</p>
    <code><?= h(base_url() . '/update.php?key=…') ?></code>
    <p class="mt-2 mb-0 text-muted">Súbor <code>config.local.php</code> a priečinok <code>var/</code> sa pri aktualizácii nikdy neprepisujú. Pred každou aktualizáciou sa vytvorí záloha do <code>var/backup/</code>.</p>
  </div></div>
</div>
<?php
page_footer([], <<<'JS'
async function check() {
  $('#remote').html('<span class="spinner-border spinner-border-sm"></span>');
  try {
    const r = await FS.api('update_check', {}, 'GET');
    $('#locSha').text(r.local_sha ? '(' + r.local_sha.substring(0, 7) + ')' : '');
    $('#remote').html(`${FS.esc(r.remote_version)} <small class="text-muted">(${FS.esc(r.remote_sha.substring(0, 7))}, ${new Date(r.remote_date).toLocaleString('sk-SK')})</small><br><small>${FS.esc(r.remote_message)}</small>` +
      (r.update_available ? '<br><span class="badge text-bg-warning">Dostupná aktualizácia</span>' : '<br><span class="badge text-bg-success">Aktuálne</span>'));
    $('#btnRun').prop('disabled', false).toggleClass('btn-fs', r.update_available).toggleClass('btn-outline-secondary', !r.update_available);
  } catch (e) { $('#remote').text(e.message); }
}
$('#btnCheck').on('click', check);
$('#btnRun').on('click', async () => {
  if (!await FS.confirm('Spustiť aktualizáciu z GitHubu?')) return;
  $('#btnRun').prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Aktualizujem…');
  try {
    const r = await FS.api('update_run');
    $('#log').removeClass('d-none').text(`Hotovo. Verzia ${r.version}, súborov: ${r.files}, migrácie: ${(r.migrated || []).join(', ') || 'žiadne'}`);
    FS.toast('Aktualizované');
    setTimeout(() => location.reload(), 2000);
  } catch (e) {
    // aj keď odpoveď zlyhala (napr. pri aktualizácii zo staršej verzie), over, či sa nová verzia nainštalovala
    try {
      const c = await FS.api('update_check', {}, 'GET');
      if (!c.update_available) {
        $('#log').removeClass('d-none').text('Hotovo. Nová verzia je nainštalovaná, databáza sa aktualizuje pri ďalšom načítaní.');
        FS.toast('Aktualizované');
        setTimeout(() => location.reload(), 2000);
        return;
      }
    } catch (e2) { }
    FS.err(e); $('#btnRun').prop('disabled', false).text('Aktualizovať teraz');
  }
});
check();
JS);
