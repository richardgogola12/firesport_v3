<?php
require __DIR__ . '/inc/init.php';
require_admin_page();
page_header('Duplicity družstiev', 'admin');
page_hero('Duplicity družstiev', 'Ten istý zbor zapísaný pod rôznymi názvami (IMEĽ A, Imel, DHZ Imeľ…). Zlúčením sa pokusy presunú na jedno družstvo a označenie (A, B, Dorast…) sa zapíše k pokusu.', 'intersect', 'Administrácia',
    '<button class="btn btn-fs" id="btnMerge" disabled><i class="bi bi-intersect"></i> Zlúčiť vybrané</button>');
?>
<div id="dupInfo" class="mb-3"></div>
<div class="d-flex gap-2 align-items-center mb-2 flex-wrap">
  <label class="form-check mb-0"><input class="form-check-input" type="checkbox" id="dupAll" checked> <span class="form-check-label">Vybrať všetko</span></label>
  <input type="search" class="form-control form-control-sm ms-auto" id="dupFilter" placeholder="Hľadať…" style="max-width:240px">
</div>
<div id="dupList" class="vstack gap-2"></div>
<?php page_footer([], <<<'JS'
const norm = (s) => String(s ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
let groups = [];
function render() {
  const $l = $('#dupList').empty();
  $('#dupInfo').html(groups.length
    ? `<div class="alert alert-warning mb-0"><i class="bi bi-exclamation-triangle me-1"></i>Našlo sa <b>${groups.length}</b> zborov zapísaných viackrát (spolu ${groups.reduce((s, g) => s + g.members.length, 0)} názvov). Skontroluj návrh, prípadne uprav výsledný názov, a stlač <b>Zlúčiť vybrané</b>. Pred zlúčením sa vytvorí záloha databázy.</div>`
    : '<div class="alert alert-success mb-0"><i class="bi bi-check-circle me-1"></i>V databáze nie sú žiadne duplicitné družstvá.</div>');
  groups.forEach(g => {
    const $c = $(`<div class="card fs-card dup-card"><div class="card-body py-2">
      <div class="d-flex gap-2 align-items-center flex-wrap">
        <input class="form-check-input mt-0" type="checkbox" checked>
        <input class="form-control form-control-sm fw-semibold" style="max-width:320px" maxlength="128">
        <span class="badge text-bg-light">${g.attempts} pokusov</span>
      </div>
      <div class="small mt-1 dup-members"></div></div></div>`);
    $c.attr('data-key', g.key).attr('data-s', norm(g.name + ' ' + g.members.map(m => m.name).join(' ')));
    $c.find('input.form-control').val(g.name);
    g.members.forEach(m => {
      const $m = $('<span class="dup-m"></span>');
      $m.append($('<span>').text(m.name)).append(` <span class="text-muted">(${m.attempts})</span>`);
      if (m.label) $m.append(' <i class="bi bi-arrow-right text-muted"></i> ').append($('<span class="badge text-bg-secondary">').text(m.label));
      if (m.id === g.target_id) $m.addClass('fw-semibold').attr('title', 'Toto družstvo zostane');
      $c.find('.dup-members').append($m);
    });
    $l.append($c);
  });
  $('#dupFilter').trigger('input');
  upd();
}
const upd = () => { const n = $('.dup-card input[type=checkbox]:checked').length; $('#btnMerge').prop('disabled', !n).html(`<i class="bi bi-intersect"></i> Zlúčiť vybrané (${n})`); };
async function load() { groups = (await FS.api('teams_dupes', {}, 'GET')).groups; render(); }
$('#dupList').on('change', 'input[type=checkbox]', upd);
$('#dupAll').on('change', function () { $('.dup-card:visible input[type=checkbox]').prop('checked', this.checked); upd(); });
$('#dupFilter').on('input', function () { const q = norm(this.value); $('.dup-card').each((i, c) => { c.style.display = !q || c.dataset.s.includes(q) ? '' : 'none'; }); });
$('#btnMerge').on('click', async function () {
  const sel = $('.dup-card').filter((i, c) => $(c).find('input[type=checkbox]').is(':checked')).map((i, c) => ({ key: c.dataset.key, name: $(c).find('input.form-control').val() })).get();
  if (!sel.length) return;
  if (!await FS.confirm(`Zlúčiť ${sel.length} skupín družstiev? Pokusy sa presunú na jedno družstvo, ostatné názvy sa zmažú. Pred zlúčením sa vytvorí záloha databázy.`)) return;
  const $b = $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Zlučujem…');
  try {
    await FS.api('db_backup');
    const r = await FS.api('teams_merge', { groups: sel });
    FS.toast(`Zlúčených ${r.merged} zborov, zmazaných ${r.deleted} duplicít, presunutých ${r.moved} pokusov.`);
    groups = r.groups; render();
  } catch (e) { FS.err(e); upd(); }
});
load().catch(FS.err);
JS);
