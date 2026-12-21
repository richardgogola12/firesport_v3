<?php
require __DIR__ . '/inc/init.php';
require_admin_page();
page_header('Import histórie PDHL', 'admin');
page_hero('Import histórie PDHL', 'Udalosti a výsledky kôl z XLSX súborov – spolu alebo každý zvlášť. Najprv sa urobí náhľad s porovnaním s webom PDHL, nič sa neuloží, kým nestlačíš Importovať.', 'file-earmark-arrow-up', 'Administrácia');
?>
<div class="card fs-card mb-3"><div class="card-body">
  <div class="row g-3 align-items-end">
    <div class="col-md-5">
      <label class="form-label fw-semibold"><i class="bi bi-calendar-event text-fs"></i> Udalosti (XLSX) <span class="text-muted fw-normal small">nepovinné</span></label>
      <input type="file" class="form-control" id="fUdalosti" accept=".xlsx,.xls,.ods">
      <div class="form-text">Hárok s Názvom udalosti, Dátumom a Miestom (napr. PDHL_udalosti_2018-2026.xlsx).</div>
    </div>
    <div class="col-md-5">
      <label class="form-label fw-semibold"><i class="bi bi-trophy text-fs"></i> Výsledky (XLSX) <span class="text-muted fw-normal small">nepovinné</span></label>
      <input type="file" class="form-control" id="fVysledky" accept=".xlsx,.xls,.ods">
      <div class="form-text">Hárky „Výsledky kôl“ a „Konečné tabuľky“ (napr. PDHL_vysledky_2018-2026.xlsx). Bez súboru udalostí sa výsledky doplnia do už importovaných udalostí (rovnaký deň a miesto), chýbajúce udalosti sa vytvoria z výsledkov.</div>
    </div>
    <div class="col-md-2 d-grid">
      <button class="btn btn-fs" id="btnPreview" disabled><i class="bi bi-search"></i> Skontrolovať</button>
    </div>
  </div>
</div></div>

<div id="impOut" class="d-none">
  <div class="row g-2 mb-3" id="impTiles"></div>

  <div class="card fs-card mb-3"><div class="card-body">
    <h5 class="mb-2"><i class="bi bi-calendar3 text-fs"></i> Ročníky</h5>
    <div id="impYears" class="d-flex flex-wrap gap-3 mb-2"></div>
    <div class="small text-muted">Udalosť sa preskočí, ak už v aplikácii existuje udalosť v ten istý deň s rovnakým názvom, miestom alebo v tom istom ročníku ligy – import môžeš kedykoľvek spustiť znova.</div>
    <div id="impSkipped" class="mt-2"></div>
    <div id="impErrors" class="mt-2"></div>
  </div></div>

  <div class="card fs-card mb-3"><div class="card-body">
    <h5 class="mb-2"><i class="bi bi-check2-square text-fs"></i> Porovnanie s webom PDHL</h5>
    <div id="impCompare"></div>
  </div></div>

  <div class="card fs-card mb-3"><div class="card-body">
    <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
      <h5 class="mb-0 me-auto"><i class="bi bi-people text-fs"></i> Priradenie družstiev</h5>
      <input type="search" class="form-control form-control-sm" id="impTeamFilter" placeholder="Hľadať…" style="max-width:220px">
    </div>
    <div class="small text-muted mb-2">Názvy v súbore sú písané rôzne (skratky, úvodzovky, bez diakritiky). Návrh ich zlúčil do družstiev obcí a označenia (A, B, Dorast…). Názov aj označenie môžeš prepísať, potom stlač <b>Prepočítať náhľad</b>. Existujúce družstvá sa použijú (rozpoznajú sa aj bez „DHZ“ a diakritiky).</div>
    <div class="table-responsive" style="max-height:60vh"><table class="table table-sm align-middle mb-0 imp-teams">
      <thead class="sticky-top bg-white"><tr><th>V súbore</th><th class="text-end">Počet</th><th style="min-width:220px">Družstvo</th><th style="min-width:110px">Označenie</th><th></th></tr></thead>
      <tbody id="impTeams"></tbody>
    </table></div>
  </div></div>

  <div class="d-flex flex-wrap gap-2 justify-content-end mb-4">
    <button class="btn btn-light" id="btnRecalc"><i class="bi bi-arrow-repeat"></i> Prepočítať náhľad</button>
    <button class="btn btn-fs" id="btnImport"><i class="bi bi-cloud-upload"></i> Importovať</button>
  </div>
</div>
<?php page_footer([], <<<'JS'
const norm = (s) => String(s ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '');
const pad = (n) => String(n).padStart(2, '0');
let data = null, mapping = {}, lastRep = null;

const sheetAoa = (ws) => XLSX.utils.sheet_to_json(ws, { header: 1, defval: null, raw: true, blankrows: false })
  .map(r => r.map(v => v instanceof Date ? v.getFullYear() + '-' + pad(v.getMonth() + 1) + '-' + pad(v.getDate()) : v));
const hasHead = (aoa, ...keys) => aoa.slice(0, 10).some(r => keys.every(k => r.some(c => norm(c).startsWith(k))));
async function readBook(input) {
  const f = input.files[0];
  if (!f) return null;
  return XLSX.read(await f.arrayBuffer(), { type: 'array', cellDates: true });
}
async function load() {
  await FS.loadScript('assets/vendor/xlsx.full.min.js');
  const wu = await readBook($('#fUdalosti')[0]), wv = await readBook($('#fVysledky')[0]);
  const books = [wu, wv].filter(Boolean);
  const pick = (wb, ...keys) => { if (!wb) return null; for (const n of wb.SheetNames) { const a = sheetAoa(wb.Sheets[n]); if (hasHead(a, ...keys)) return a; } return null; };
  const udalosti = pick(wu, 'nazov', 'datum') || pick(wv, 'nazovudalosti', 'datum');
  const vysledky = pick(wv, 'druzstvo', 'datum') || pick(wu, 'druzstvo', 'datum');
  const tabulky = pick(wv, 'druzstvo', 'spolu') || pick(wu, 'druzstvo', 'spolu');
  if (!books.length) throw new Error('Vyber aspoň jeden súbor.');
  if (wu && !udalosti) throw new Error('V súbore udalostí sa nenašiel hárok s Názvom udalosti a Dátumom.');
  if (wv && !vysledky) throw new Error('V súbore výsledkov sa nenašiel hárok s Družstvom a Dátumom.');
  return { udalosti, vysledky, tabulky };
}
const years = () => $('#impYears input:checked').map((i, e) => +e.value).get();

function tile(label, value, sub) {
  return `<div class="col-6 col-lg-3"><div class="stat-tile h-100"><div class="st-label">${label}</div><div class="st-value">${value}</div><div class="st-sub">${sub || ''}</div></div></div>`;
}
function render(r, keepYears) {
  lastRep = r;
  $('#impOut').removeClass('d-none');
  const newTeams = r.teams_new.length;
  $('#impTiles').html(
    tile('Udalosti', r.events_new, `nových z ${r.events_total}` + (r.events_filled.length ? `, ${r.events_filled.length} doplnených` : '') + (r.events_skipped.length ? `, ${r.events_skipped.length} preskočených` : '')) +
    tile('Výsledky', r.attempts, `pokusov z ${r.results_total} riadkov`) +
    tile('Družstvá', newTeams, `nových, ${r.teams.filter(t => t.existing).length} názvov už existuje`) +
    tile('Ročníky', r.seasons.length, r.seasons.filter(s => s.new).length + ' nových ročníkov ligy'));
  if (!keepYears) {
    $('#impYears').html(r.years_all.map(y => `<label class="form-check"><input class="form-check-input" type="checkbox" value="${y}" checked> <span class="form-check-label">${y}</span></label>`).join(''));
  }
  const seasons = r.seasons.map(s => `<li><b>${s.year}</b>: ${s.new ? 'nový ročník' : 'ročník už existuje'}, bodovanie ${FS.esc(s.points)}</li>`).join('');
  $('#impSkipped').html(
    (seasons ? `<ul class="small mb-1">${seasons}</ul>` : '') +
    (r.events_skipped.length ? `<div class="alert alert-warning small py-2 mb-0"><b>Preskočené udalosti (už existujú):</b><ul class="mb-0">${r.events_skipped.map(x => `<li>${FS.esc(x)}</li>`).join('')}</ul></div>` : ''));
  $('#impErrors').html(r.errors.length ? `<div class="alert alert-danger small py-2 mb-0"><b>Riadky, ktoré sa nenačítali:</b><ul class="mb-0">${r.errors.map(x => `<li>${FS.esc(x)}</li>`).join('')}</ul></div>` : '');

  const c = r.compare;
  const pct = (a, b) => b ? Math.round(a / b * 100) : 100;
  let h = `<div class="row g-2 mb-2">
    <div class="col-md-6"><div class="stat-tile h-100"><div class="st-label">Poradie v kolách</div><div class="st-value sm">${c.rank_total - c.rank_diff} / ${c.rank_total} <small>sedí (${pct(c.rank_total - c.rank_diff, c.rank_total)} %)</small></div><div class="st-sub">Aplikácia počíta poradie z časov (väčší z LP/PP). Rozdiely sú tam, kde čas v súbore nesedí s poradím na webe.</div></div></div>
    <div class="col-md-6"><div class="stat-tile h-100"><div class="st-label">Body v konečných tabuľkách</div><div class="st-value sm">${c.table_ok} / ${c.table_total} <small>sedí (${pct(c.table_ok, c.table_total)} %)</small></div><div class="st-sub">Hostia (družstvá, ktoré nie sú v konečnej tabuľke ročníka) sa importujú ako neligové.</div></div></div></div>`;
  if (c.rank_examples.length) {
    h += `<details class="mb-2"><summary class="fw-semibold">Rozdiely v poradí (${c.rank_diff})</summary><div class="table-responsive"><table class="table table-sm small mb-0"><thead><tr><th>Udalosť</th><th>Kat.</th><th>Družstvo</th><th class="text-end">Čas</th><th class="text-end">Web</th><th class="text-end">Aplikácia</th></tr></thead><tbody>` +
      c.rank_examples.map(x => `<tr><td>${FS.esc(x.event)}</td><td>${FS.esc(x.sex)}</td><td>${FS.esc(x.team)}</td><td class="text-end">${FS.fmtTime(x.time)}</td><td class="text-end">${x.web}.</td><td class="text-end">${x.app}.</td></tr>`).join('') +
      `</tbody></table></div></details>`;
  }
  if (c.table_diff.length) {
    h += `<details><summary class="fw-semibold">Rozdiely v bodoch (${c.table_diff.length})</summary><div class="table-responsive"><table class="table table-sm small mb-0"><thead><tr><th>Ročník</th><th>Kat.</th><th>Družstvo</th><th class="text-end">Web</th><th class="text-end">Aplikácia</th></tr></thead><tbody>` +
      c.table_diff.map(x => `<tr><td>${x.year}</td><td>${FS.esc(x.sex)}</td><td>${FS.esc(x.team)}</td><td class="text-end">${x.web_rank}. / ${x.web} b.</td><td class="text-end">${x.app === null ? '<span class="text-muted">nenájdené</span>' : x.app_rank + '. / ' + x.app + ' b.'}</td></tr>`).join('') +
      `</tbody></table></div></details>`;
  }
  $('#impCompare').html(h);
  $('#impCompare').closest('.card').toggleClass('d-none', !(c.rank_total + c.table_total));
  $('#impTeams').closest('.card').toggleClass('d-none', !r.teams.length);

  const $tb = $('#impTeams').empty();
  r.teams.forEach(t => {
    const $tr = $('<tr>').attr('data-raw', t.raw).attr('data-s', norm(t.raw + ' ' + t.name + ' ' + t.label));
    $tr.append($('<td class="fw-semibold text-nowrap">').text(t.raw), $('<td class="text-end">').text(t.count));
    $tr.append($('<td>').append($('<input class="form-control form-control-sm" data-f="name" maxlength="128">').val(t.name)));
    $tr.append($('<td>').append($('<input class="form-control form-control-sm" data-f="label" maxlength="32">').val(t.label)));
    $tr.append($('<td>').html(t.existing ? '<span class="badge text-bg-success">existuje</span>' : '<span class="badge text-bg-primary">nové</span>'));
    $tb.append($tr);
  });
  $('#impTeamFilter').trigger('input');
}

async function run(commit, keepYears) {
  const r = await FS.api('pdhl_import', Object.assign({}, data, { mapping, years: keepYears ? years() : [], commit: commit ? 1 : 0 }));
  return r;
}
const busy = ($b, on, html) => { $b.prop('disabled', on); if (on) { $b.data('h', $b.html()).html('<span class="spinner-border spinner-border-sm"></span> ' + html); } else { $b.html($b.data('h')); } };

$('#fUdalosti,#fVysledky').on('change', () => $('#btnPreview').prop('disabled', !($('#fUdalosti')[0].files.length || $('#fVysledky')[0].files.length)));
$('#btnPreview').on('click', async function () {
  const $b = $(this); busy($b, true, 'Kontrolujem…');
  try { data = await load(); mapping = {}; render(await run(false, false), false); }
  catch (e) { FS.err(e); }
  busy($b, false);
});
$('#impTeams').on('change', 'input', function () {
  const $tr = $(this).closest('tr'), raw = $tr.attr('data-raw');
  mapping[raw] = { name: $tr.find('[data-f=name]').val(), label: $tr.find('[data-f=label]').val() };
});
$('#impTeamFilter').on('input', function () {
  const q = norm(this.value);
  $('#impTeams tr').each((i, tr) => { tr.style.display = !q || tr.dataset.s.includes(q) ? '' : 'none'; });
});
$('#impYears').on('change', 'input', () => $('#btnRecalc').addClass('btn-warning'));
$('#impTeams').on('change', 'input', () => $('#btnRecalc').addClass('btn-warning'));
$('#btnRecalc').on('click', async function () {
  const $b = $(this); busy($b, true, 'Počítam…');
  try { render(await run(false, true), true); $b.removeClass('btn-warning'); }
  catch (e) { FS.err(e); }
  busy($b, false);
});
$('#btnImport').on('click', async function () {
  if (!data || !lastRep) return;
  const ys = years();
  if (!ys.length) { FS.toast('Vyber aspoň jeden ročník.', 'warning'); return; }
  if (!await FS.confirm(`Naimportovať ročníky ${ys.join(', ')}? Pred importom sa automaticky vytvorí záloha databázy. Všetko sa uloží naraz, pri chybe sa neuloží nič.`)) return;
  const $b = $(this); busy($b, true, 'Importujem…');
  try {
    const r = await run(true, true);
    render(r, true);
    busy($b, false);
    $('#btnImport,#btnRecalc').prop('disabled', true);
    $('#impTiles').before(`<div class="alert alert-success"><i class="bi bi-check-circle me-1"></i><b>Import hotový.</b> Pridaných ${r.events_new} udalostí` + (r.events_filled.length ? ` (a ${r.events_filled.length} doplnených)` : '') + `, ${r.attempts} pokusov a ${r.teams_new.length} družstiev. Záloha pred importom: <code>${FS.esc(r.backup || '')}</code>. <a href="league.php">Pozrieť ligové tabuľky</a></div>`);
    return;
  } catch (e) { FS.err(e); }
  busy($b, false);
});
JS);
