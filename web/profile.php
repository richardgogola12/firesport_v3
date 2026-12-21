<?php
require __DIR__ . '/inc/init.php';
$u = require_login_page();
page_header('Profil', '');
$me = current_user();
page_hero($me['name'] ?: $me['username'], '@' . h($me['username']) . ' · ' . ($me['role'] === 'admin' ? 'administrátor' : 'používateľ'), 'person-circle', 'Môj profil');
?>
<div class="row g-3" style="max-width:1000px">
  <div class="col-md-6">
    <div class="card shadow-sm h-100"><div class="card-body">
      <h5><i class="bi bi-fingerprint text-fs"></i> Prihlásenie odtlačkom prsta</h5>
      <p class="text-muted small">Na tomto zariadení si zaregistruj odtlačok prsta (alebo Windows Hello / Face ID). Potom sa prihlásiš jedným dotykom.</p>
      <div id="waUnsupported" class="alert alert-warning small d-none">Tento prehliadač alebo pripojenie (vyžaduje HTTPS) nepodporuje prihlásenie odtlačkom.</div>
      <div class="input-group mb-3 input-group-stack-xs" id="waReg">
        <input class="form-control" id="waName" placeholder="Názov zariadenia (napr. Môj mobil)">
        <button class="btn btn-fs" id="btnWaReg"><i class="bi bi-plus-lg"></i> Pridať odtlačok</button>
      </div>
      <ul class="list-group" id="waList"></ul>
    </div></div>
  </div>
  <div class="col-md-6">
    <div class="card shadow-sm"><div class="card-body">
      <h5><i class="bi bi-key"></i> Zmena hesla</h5>
      <form id="pwForm">
        <div class="mb-2"><label class="form-label">Staré heslo</label><input type="password" class="form-control" name="old" autocomplete="current-password" required></div>
        <div class="mb-3"><label class="form-label">Nové heslo</label><input type="password" class="form-control" name="new" autocomplete="new-password" minlength="8" required></div>
        <button class="btn btn-fs">Zmeniť heslo</button>
      </form>
    </div></div>
    <div class="card shadow-sm mt-3"><div class="card-body">
      <h5><i class="bi bi-pc-display"></i> Zapamätané zariadenia</h5>
      <p class="text-muted small mb-2">Zariadenia, kde si pri prihlásení zaškrtol „Zapamätať si ma“. Odstránením sa tam účet odhlási. Zmena hesla odhlási všetky ostatné.</p>
      <ul class="list-group" id="remList"></ul>
    </div></div>
  </div>
</div>
<?php
page_footer([], <<<'JS'
async function loadCreds() {
  const r = await FS.api('my_credentials', {}, 'GET');
  const fmt = d => d ? new Date(d.replace(' ', 'T')).toLocaleString('sk-SK') : 'nikdy';
  const li = (x, kind) => `<li class="list-group-item d-flex align-items-center gap-2"><i class="bi bi-${kind === 'remember' ? 'pc-display' : kind === 'device' ? 'phone' : 'fingerprint'}"></i>
    <div class="me-auto"><div>${FS.esc(x.name || 'bez názvu')}</div><div class="small text-muted">pridané ${fmt(x.created_at)} · použité ${fmt(x.last_used)}</div></div>
    <button class="btn btn-sm btn-outline-danger" data-del="${x.id}" data-kind="${kind}"><i class="bi bi-trash"></i></button></li>`;
  $('#waList').html(r.webauthn.map(x => li(x, 'wa')).join('') || '<li class="list-group-item text-muted small">Žiadny odtlačok.</li>');
  const ua = s => { s = s || ''; const b = /Edg\//.test(s) ? 'Edge' : /OPR\//.test(s) ? 'Opera' : /Firefox\//.test(s) ? 'Firefox' : /Chrome\//.test(s) ? 'Chrome' : /Safari\//.test(s) ? 'Safari' : 'Prehliadač';
    const o = /Android/.test(s) ? 'Android' : /iPhone|iPad/.test(s) ? 'iPhone/iPad' : /Windows/.test(s) ? 'Windows' : /Mac OS/.test(s) ? 'Mac' : /Linux/.test(s) ? 'Linux' : ''; return b + (o ? ' · ' + o : ''); };
  $('#remList').html((r.remembered || []).map(x => li({ ...x, name: ua(x.name) + (x.current ? ' (toto zariadenie)' : '') }, 'remember')).join('') || '<li class="list-group-item text-muted small">Žiadne zapamätané zariadenie.</li>');
}
if (!(FS.webauthnSupported() && window.isSecureContext)) {
  $('#waReg').addClass('d-none');
  $('#waUnsupported').removeClass('d-none');
}
$('#btnWaReg').on('click', async () => {
  try { await FS.webauthnRegister($('#waName').val() || navigator.platform || 'Zariadenie'); FS.toast('Odtlačok pridaný'); $('#waName').val(''); loadCreds(); }
  catch (e) { if (e.name === 'NotAllowedError') FS.toast('Zrušené', 'secondary'); else if (e.name === 'InvalidStateError') FS.toast('Toto zariadenie už je zaregistrované', 'warning'); else FS.err(e); }
});
$(document).on('click', '[data-del]', async function () {
  if (!await FS.confirm('Odstrániť?')) return;
  try { await FS.api('my_credential_delete', { id: this.dataset.del, kind: ['device', 'remember'].includes(this.dataset.kind) ? this.dataset.kind : 'wa' }); loadCreds(); } catch (e) { FS.err(e); }
});
$('#pwForm').on('submit', async function (e) {
  e.preventDefault();
  try { await FS.api('change_password', { old: this.old.value, new: this.new.value }); FS.toast('Heslo zmenené'); this.reset(); } catch (err) { FS.err(err); }
});
loadCreds();
JS);
