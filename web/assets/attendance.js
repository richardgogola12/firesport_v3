/* Dochádzka (hárok, prehľad) a dashboard člena */
window.FSAtt = (function () {
  'use strict';
  const ST = {
    present: { t: 'Účasť', i: 'check-lg', c: '#008a17' },
    late: { t: 'Neskoro', i: 'clock', c: '#f2a600' },
    excused: { t: 'Ospravedlnené', i: 'envelope-check', c: '#257de0' },
    absent: { t: 'Neúčasť', i: 'x-lg', c: '#d93436' },
  };
  const KEYS = Object.keys(ST);
  const esc = FS.esc;
  const norm = (s) => String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  const dfmt = (d) => d ? new Date(d + 'T00:00:00').toLocaleDateString('sk-SK') : '';
  const legend = () => KEYS.map(k => `<span class="lg-item"><span class="att-dot st-${k}"><i class="bi bi-${ST[k].i}"></i></span>${ST[k].t}</span>`).join('');
  const avatar = (p) => p.thumb && /^data:image\/jpeg;base64,/.test(p.thumb) ? `<img class="att-ava" src="${esc(p.thumb)}" alt="">` : FS.accountAvatar({ id: p.id, name: p.name }, 'md');
  // modálne okno, ktoré po zatvorení zmizne
  const modal = (title, body, footer = '') => {
    const $m = $(`<div class="modal fade" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down"><form class="modal-content">
      <div class="modal-header"><h5 class="modal-title"></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zavrieť"></button></div><div class="modal-body">${body}</div>${footer ? `<div class="modal-footer">${footer}</div>` : ''}</form></div></div>`).appendTo(document.body);
    $m.find('.modal-title').text(title);
    const m = new bootstrap.Modal($m[0]);
    $m.on('hidden.bs.modal', () => { $m.find('select').each(function () { if ($(this).data('select2')) $(this).select2('destroy'); }); m.dispose(); $m.remove(); });
    return { $m, m };
  };
  const ajaxSel = ($s, parent, placeholder, load, extra = {}) => FS.select2($s, Object.assign({
    dropdownParent: parent, placeholder, language: { noResults: () => 'Nič sa nenašlo – napíš aspoň 2 znaky', searching: () => 'Hľadám…' },
    ajax: { delay: 250, transport: (p, ok, fail) => { load(p.data.term || p.data.q || '').then(ok, fail); return { abort() { } }; }, processResults: (r) => ({ results: r }) },
  }, extra));

  /* ---------- hárok udalosti ---------- */
  function sheet(cfg) {
    let people = new Map(), prev = null, more = false, busy = 0, seq = 0;
    const $l = $('#attList');

    const merge = (rows, keepMore) => rows.forEach(r => people.set(r.id, Object.assign({ more: false }, r, keepMore ? {} : { more: false })));
    const load = async (first) => {
      const s = ++seq;
      const r = await FS.api('att_roster', { event_id: cfg.id }, 'GET');
      if (s !== seq || busy) return; // medzitým sa niečo zapisovalo
      // ručne pridané celé družstvá (neoznačení) ostanú v zozname
      const extra = [...people.values()].filter(p => !p.more && !p.status);
      people = new Map(); merge(r.data, true);
      if (!first) extra.forEach(p => { const x = people.get(p.id); if (x) x.more = false; else people.set(p.id, p); });
      prev = r.prev;
      $('#attLast').toggleClass('d-none', !prev).find('span').text(prev ? 'Ako naposledy (' + dfmt(prev.date) + ')' : '');
      render();
    };
    const visible = () => {
      const w = norm($('#attFind').val()).split(/\s+/).filter(Boolean), tm = +$('#attTeam').val();
      return [...people.values()].filter(p => (w.length ? w.every(x => norm(p.name).includes(x)) : (!p.more || p.status || more)) && (!tm || p.teams.some(t => t.id === tm)));
    };
    const sum = () => {
      const c = {}; KEYS.forEach(k => { c[k] = 0; });
      let none = 0;
      people.forEach(p => { if (p.status) c[p.status]++; else if (!p.more) none++; });
      $('#attSum').html(KEYS.map(k => `<div class="att-cnt"><span class="att-dot st-${k}"><i class="bi bi-${ST[k].i}"></i></span><b>${c[k]}</b><span>${ST[k].t}</span></div>`).join('') + `<div class="att-cnt"><span class="att-dot"><i class="bi bi-question-lg"></i></span><b>${none}</b><span>Neoznačení</span></div>`);
    };
    const row = (p) => `<div class="att-row${p.status ? ' is-' + p.status : ''}" data-id="${p.id}">
        <a href="member.php?id=${p.id}" class="att-who">${avatar(p)}<span class="min-w-0"><b>${esc(p.name)}</b><small>${esc([p.teams.map(t => t.name).join(', '), prev && p.freq ? `účasť ${p.freq} z ${prev.count} posledných` : ''].filter(Boolean).join(' · '))}</small>${p.note ? `<small class="att-note"><i class="bi bi-chat-left-text"></i> ${esc(p.note)}</small>` : ''}</span></a>
        <div class="att-btns" role="group" aria-label="${esc(p.name)}">${KEYS.map(k => `<button type="button" class="st-${k}" data-st="${k}" aria-pressed="${p.status === k}" title="${ST[k].t}"><i class="bi bi-${ST[k].i}"></i><span>${ST[k].t}</span></button>`).join('')}<button type="button" class="att-nbtn" data-note title="${p.status ? 'Poznámka' : 'Poznámku pridáš po označení'}" aria-label="Poznámka" ${p.status ? '' : 'disabled'}><i class="bi bi-chat-left-text"></i></button></div></div>`;
    const render = () => {
      sum();
      const ts = new Map(); people.forEach(p => p.teams.forEach(t => ts.set(t.id, t.name)));
      const cur = $('#attTeam').val() || '0';
      $('#attTeam').html('<option value="0">Všetky družstvá</option>' + [...ts].sort((a, b) => a[1].localeCompare(b[1], 'sk')).map(([i, n]) => `<option value="${i}">${esc(n)}</option>`).join('')).val(ts.has(+cur) ? cur : '0').toggleClass('d-none', ts.size < 2);
      const v = visible().sort((a, b) => a.name.localeCompare(b.name, 'sk'));
      const hidden = [...people.values()].filter(p => p.more && !p.status).length;
      $l.html(v.map(row).join('') || `<div class="empty-state"><i class="bi bi-person-plus"></i>${people.size ? 'Nikto nevyhovuje hľadaniu.' : 'Zatiaľ tu nikto nie je. Pridaj družstvo alebo napíš mená jedenkrát, nabudúce sa ponúknu samé.'}</div>`);
      if (hidden && !$('#attFind').val()) $l.append(`<button type="button" class="btn btn-light att-more">${more ? 'Skryť ostatných' : 'Ukázať ostatných členov (' + hidden + ')'}</button>`);
    };
    const save = async (items) => {
      if (!items.length) return;
      const old = items.map(i => Object.assign({}, people.get(i.id)));
      items.forEach(i => { const p = people.get(i.id); p.status = i.status; if (i.note !== undefined) p.note = i.note; if (!i.status) p.note = ''; p.more = false; });
      busy++; seq++; render();
      try { await FS.api('att_set', { event_id: cfg.id, items }); }
      catch (e) { old.forEach(p => people.set(p.id, p)); render(); FS.err(e); }
      finally { busy--; }
    };

    $l.on('click', '[data-st]', function () { const p = people.get(+$(this).closest('.att-row').data('id')); save([{ id: p.id, status: p.status === this.dataset.st ? null : this.dataset.st }]); });
    $l.on('click', '.att-more', () => { more = !more; render(); });
    $l.on('click', '[data-note]', function () {
      const p = people.get(+$(this).closest('.att-row').data('id'));
      const { $m, m } = modal('Poznámka – ' + p.name, '<input class="form-control" maxlength="160" name="n" placeholder="napr. príde o 18:00" aria-label="Poznámka"><div class="form-text">Poznámku uvidí aj člen. Nepíš sem zdravotné údaje.</div>', '<button type="button" class="btn btn-light" data-bs-dismiss="modal">Zrušiť</button><button class="btn btn-fs">Uložiť</button>');
      const $i = $m.find('[name=n]').val(p.note);
      $m.find('form').on('submit', (e) => { e.preventDefault(); save([{ id: p.id, status: p.status, note: $i.val().trim() }]); m.hide(); });
      $m.on('shown.bs.modal', () => $i.trigger('focus')); m.show();
    });
    // hromadné tlačidlá pracujú iba s tým, čo je práve vidieť
    $('[data-all]').on('click', async function () {
      const st = this.dataset.all, v = visible().filter(p => !p.status);
      if (!v.length) { FS.toast('Všetci sú už označení', 'secondary'); return; }
      if (v.length > 1 && !await FS.confirm(`Označiť neoznačených (${v.length}) ako „${ST[st].t}“?`)) return;
      save(v.map(p => ({ id: p.id, status: st })));
    });
    $('#attLast').on('click', () => {
      const v = [...people.values()].filter(p => !p.status && (p.last === 'present' || p.last === 'late'));
      if (!v.length) { FS.toast('Všetci z minula sú už označení', 'secondary'); return; }
      save(v.map(p => ({ id: p.id, status: 'present' })));
      FS.toast('Označení podľa minula: ' + v.length);
    });
    $('#attFind').on('input', render); $('#attTeam').on('change', render);

    // jedno pole: člen, celé družstvo alebo nové meno
    const $add = $('#attAdd').append('<option></option>');
    ajaxSel($add, $(document.body), 'Pridať člena alebo celé družstvo…', async (term) => {
      const r = await FS.api('att_candidates', { event_id: cfg.id, q: term }, 'GET');
      const out = [];
      if (r.people.length) out.push({ text: 'Členovia', children: r.people.map(p => ({ id: 'p' + p.id, text: p.name + (p.teams ? ' · ' + p.teams : ''), name: p.name })) });
      if (r.users.length) out.push({ text: 'Účty bez karty člena', children: r.users.map(u => ({ id: 'u' + u.id, text: (u.name || u.username) + ' @' + u.username })) });
      if (r.teams.length) out.push({ text: 'Celé družstvo', children: r.teams.map(t => ({ id: 't' + t.id, text: `${t.name} (${t.n})` })) });
      if (term.trim().length >= 2) out.push({ text: 'Nový člen', children: [{ id: 'n', text: 'Založiť „' + term.trim() + '“', name: term.trim() }] });
      return out;
    });
    $add.on('select2:select', async (e) => {
      const o = e.params.data, id = +String(o.id).slice(1);
      $add.val(null).trigger('change');
      try {
        if (o.id === 'n') { openNew(o.name); return; }
        if (o.id[0] === 't') {
          const r = await FS.api('att_team', { event_id: cfg.id, team_id: id }, 'GET');
          merge(r.data); render(); FS.toast('V zozname je celé družstvo: ' + r.data.length);
        } else if (o.id[0] === 'u') { await FS.api('att_add_people', { event_id: cfg.id, user_ids: [id] }); await load(); }
        else if (people.has(id)) { if (!people.get(id).status) await save([{ id, status: 'present' }]); }
        else { await FS.api('att_set', { event_id: cfg.id, items: [{ id, status: 'present' }] }); await load(); }
      } catch (err) { FS.err(err); }
    });

    function openNew(name = '') {
      const last = localStorage.getItem('fs3_att_team') || '';
      const { $m, m } = modal('Noví členovia', `<label class="form-label" for="nwN">Mená, každé na nový riadok</label><textarea class="form-control" id="nwN" rows="6" placeholder="Jana Vzorová&#10;Peter Príklad" required></textarea>
        <div class="form-text mb-3">Píšeš ich iba raz, nabudúce sa ponúknu samé. Známe meno sa nezaloží druhýkrát.</div>
        ${cfg.teams.length ? `<label class="form-label" for="nwT">Zaradiť do družstva</label><select class="form-select" id="nwT"><option value=""></option>${cfg.teams.map(t => `<option value="${t.id}">${esc(t.text)}</option>`).join('')}</select>` : ''}`,
        '<button type="button" class="btn btn-light" data-bs-dismiss="modal">Zrušiť</button><button class="btn btn-fs">Pridať s účasťou</button>');
      const $n = $m.find('#nwN').val(name ? name + '\n' : '');
      if (cfg.teams.length) FS.select2($m.find('#nwT').val(cfg.teams.some(t => String(t.id) === last) ? last : ''), { dropdownParent: $m, allowClear: true, placeholder: 'Bez družstva' });
      $m.find('form').on('submit', async (e) => {
        e.preventDefault();
        const team = $m.find('#nwT').val() || '';
        try {
          const r = await FS.api('att_add_people', { event_id: cfg.id, names: $n.val().split('\n').map(x => x.trim()).filter(Boolean), team_id: team || 0 });
          localStorage.setItem('fs3_att_team', team);
          m.hide(); await load();
          FS.toast('Noví členovia: ' + r.created + (r.reused.length ? ' · už známi: ' + r.reused.join(', ') : ''));
        } catch (err) { FS.err(err); }
      });
      $m.on('shown.bs.modal', () => $n.trigger('focus')); m.show();
    }
    $('#attNew').on('click', () => openNew());

    $('#attManagers').on('click', async () => {
      const { $m, m } = modal('Kto môže zapisovať dochádzku', `<p class="small text-muted">Ty a administrátor môžete vždy. Pridaný človek uvidí mená v dochádzke tejto udalosti, nie osobné údaje.</p><select class="form-select" id="mgS"></select><ul class="list-group mt-3" id="mgL"></ul>`);
      const list = async () => {
        const r = await FS.api('att_managers', { event_id: cfg.id }, 'GET');
        $m.find('#mgL').html(r.data.map(u => `<li class="list-group-item d-flex align-items-center gap-2">${FS.accountAvatar(u)}<span class="flex-grow-1"><b>${esc(u.name || u.username)}</b> <small class="text-muted">@${esc(u.username)}</small></span><button type="button" class="btn btn-sm btn-light text-danger" data-rm="${+u.id}" title="Odobrať" aria-label="Odobrať"><i class="bi bi-x-lg"></i></button></li>`).join('') || '<li class="list-group-item text-muted small">Zatiaľ nikto ďalší.</li>');
      };
      ajaxSel($m.find('#mgS').append('<option></option>'), $m, 'Pridať používateľa…', async (term) => (await FS.api('att_manager_candidates', { event_id: cfg.id, q: term }, 'GET')).data.map(u => ({ id: u.id, text: (u.name || u.username) + ' @' + u.username })))
        .on('select2:select', async function (e) { try { await FS.api('att_manager_add', { event_id: cfg.id, user_id: e.params.data.id }); $(this).val(null).trigger('change'); await list(); } catch (err) { FS.err(err); } });
      $m.on('click', '[data-rm]', async function () { try { await FS.api('att_manager_remove', { event_id: cfg.id, user_id: this.dataset.rm }); await list(); } catch (err) { FS.err(err); } });
      try { await list(); m.show(); } catch (err) { m.dispose(); $m.remove(); FS.err(err); }
    });

    load(true).catch(FS.err);
    // zapisovať môžu viacerí naraz – zoznam sa priebežne obnovuje
    setInterval(() => { if (!document.hidden && !busy && !$('.modal.show').length && !$('.select2-container--open').length) load().catch(() => { }); }, 20000);
  }

  /* ---------- prehľad ---------- */
  const table = (sel, url, data, cols, title, order) => new DataTable(sel, {
    serverSide: true, ajax: { url: 'api.php?action=' + url, data: (d) => { Object.assign(d, data()); } },
    columns: cols.map(({ flt, ...c }) => Object.assign({ defaultContent: '' }, c)), order, scrollX: true, language: FS.dtLang,
    layout: { topStart: ['pageLength', { buttons: FS.exportButtons(title) }], topEnd: 'search' },
    initComplete: function () { FS.columnFilters(this.api(), cols.map(c => c.flt || null)); },
  });
  const txt = (d, t) => t === 'display' ? esc(d) : (d ?? '');
  const date = (d, t) => t === 'display' || t === 'export' ? dfmt(d) : d;
  const pct = (d, t) => d === null || d === undefined ? '' : (t === 'display' ? `<b>${+d}</b> %` : +d);

  /* ---------- import členov a dochádzky (iba admin) ---------- */
  function importDialog(cfg, done) {
    const key = (s) => norm(s).replace(/[^a-z0-9]+/g, '');
    const cols = { name: 'Meno a priezvisko', teams: 'Družstvo', ...cfg.fields, username: 'Prihlasovacie meno' };
    const alias = { meno: 'name', menoapriezvisko: 'name', menopriezvisko: 'name', priezviskoameno: 'name', clen: 'name', krstnemeno: 'first', priezvisko: 'last', druzstva: 'teams', dhz: 'teams', zbor: 'teams', narodeny: 'birth_date', datumnar: 'birth_date', mobil: 'phone', telefonnecislo: 'phone', mail: 'email', bydlisko: 'address', ucet: 'username', login: 'username', velkost: 'shirt', velkosttricka: 'shirt' };
    Object.entries(cols).forEach(([k, l]) => { alias[key(l)] = k; });
    const { $m, m } = modal('Import členov a dochádzky', `<p class="mb-2">Nahraj zoznam členov z Excelu alebo CSV. Povinné je iba meno. Súbor môže mať aj hárok s dochádzkou, kde je každá udalosť v riadku a každý člen v stĺpci. Najprv uvidíš náhľad, zapíše sa až po potvrdení.</p>
      <div class="d-flex flex-wrap gap-2 mb-3"><input type="file" class="form-control att-file" accept=".xlsx,.xls,.csv,.ods" aria-label="Súbor so zoznamom členov"><button type="button" class="btn btn-light" id="imT"><i class="bi bi-file-earmark-excel"></i> Stiahnuť vzor</button></div>
      <div class="row g-2 align-items-end mb-2"><div class="col-md-6"><label class="form-label" for="imTeam">Družstvo pre riadky, kde nie je vyplnené</label><select class="form-select" id="imTeam"><option value=""></option>${cfg.teams.map(t => `<option value="${+t.id}">${esc(t.text)}</option>`).join('')}</select></div>
      <div class="col-md-6"><div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="imNew"><label class="form-check-label" for="imNew">Založiť družstvá, ktoré v systéme nie sú</label></div></div></div>
      <div class="form-check form-switch mb-2 d-none" id="imTrackW"><input class="form-check-input" type="checkbox" id="imTrack" checked><label class="form-check-label" for="imTrack"></label></div><div id="imOut"></div>`,
      '<button type="button" class="btn btn-light" data-bs-dismiss="modal">Zrušiť</button><button class="btn btn-fs" id="imGo" disabled>Importovať</button>');
    $m.find('.modal-dialog').addClass('modal-xl modal-dialog-scrollable');
    FS.select2($m.find('#imTeam'), { dropdownParent: $m, allowClear: true, placeholder: 'Bez družstva' });
    let rows = [], att = null, warn = '', ignored = [], seq = 0;
    const $o = $m.find('#imOut'), $go = $m.find('#imGo');
    const args = (commit) => ({ rows, team_id: +$m.find('#imTeam').val() || 0, create_teams: $m.find('#imNew').is(':checked'), attendance: att, track: $m.find('#imTrack').is(':checked'), commit });
    const more = (list) => list.length > 300 ? `<div class="small text-muted mt-1">Zobrazených je prvých 300 z ${list.length} riadkov, importujú sa všetky.</div>` : '';
    const attHtml = (a) => {
      const A = { new: ['success', 'Nová'], known: ['primary', 'Už existuje'], skip: ['warning', 'Preskočí sa'] }, c = a.counts;
      const list = [...a.rows].sort((x, y) => (y.notes.length > 0) - (x.notes.length > 0) || x.line - y.line);
      const box = (cls, s) => `<div class="alert alert-${cls} small py-2 mb-2">${s}</div>`, names = (l) => '<b>' + l.map(esc).join(', ') + '</b>';
      return `<h6 class="mt-4">Dochádzka</h6><div class="d-flex flex-wrap gap-2 mb-2"><span class="badge text-bg-success">Nové udalosti: ${+c.new}</span><span class="badge text-bg-primary">Známe udalosti: ${+c.known}</span><span class="badge text-bg-warning">Preskočí sa: ${+c.skip}</span><span class="badge text-bg-dark">Nové záznamy účasti: ${+c.records}</span>${c.kept ? `<span class="badge text-bg-secondary">Už zapísané, nemenia sa: ${+c.kept}</span>` : ''}</div>`
        + (c.public ? box('warning', `Druhy ${names(a.public_types)} sú verejné, preto ${+c.public} nových udalostí uvidí v kalendári aj verejnosť (iba udalosť, nie dochádzku). Ak to nechceš, najprv ich v Administrácii označ ako neverejné.`) : '')
        + (a.new_types.length ? box('info', `Založia sa nové neverejné druhy udalostí: ${names(a.new_types)}`) : '')
        + (a.bad_people.length ? box('warning', `Dochádzka sa vynechá pre nejednoznačné mená: ${names(a.bad_people)}`) : '')
        + `<div class="table-responsive"><table class="table table-sm align-middle small mb-0"><thead><tr><th>Riadok</th><th>Dátum</th><th>Udalosť</th><th>Druh</th><th>Čo sa stane</th><th>Záznamy</th><th>Poznámka</th></tr></thead><tbody>${list.slice(0, 300).map(x => `<tr><td>${+x.line}</td><td class="text-nowrap">${esc(/^\d{4}-\d\d-\d\d$/.test(x.date) ? dfmt(x.date) : x.date)}</td><td class="fw-semibold">${esc(x.name)}</td><td>${esc(x.type)}</td><td><span class="badge text-bg-${A[x.action][0]}">${A[x.action][1]}</span></td><td>${+x.records}</td><td>${esc(x.notes.join(' '))}</td></tr>`).join('')}</tbody></table></div>` + more(list);
    };
    const preview = async () => {
      $go.prop('disabled', true); if (!rows.length && !att) return;
      const s = ++seq; let r;
      try { r = await FS.api('person_import', args(false)); } catch (e) { if (s === seq) $o.html($('<div class="alert alert-danger"></div>').text(e.message)); return; }
      if (s !== seq) return;
      const A = { new: ['success', 'Nový'], update: ['primary', 'Doplní sa'], same: ['secondary', 'Bez zmeny'], skip: ['warning', 'Preskočí sa'] };
      // riadky s upozornením navrchu, aby sa v dlhom zozname nestratili
      const list = [...r.rows].sort((a, b) => (b.notes.length > 0) - (a.notes.length > 0) || a.line - b.line);
      $o.html(`<div class="d-flex flex-wrap gap-2 mb-2">${Object.keys(A).map(k => `<span class="badge text-bg-${A[k][0]}">${A[k][1]}: ${+r.counts[k]}</span>`).join('')}</div>`
        + (r.unknown_teams.length ? `<div class="alert alert-warning small py-2">${$m.find('#imNew').is(':checked') ? 'Založia sa družstvá' : 'Tieto družstvá v systéme nie sú, členovia sa pridajú bez nich'}: <b>${r.unknown_teams.map(esc).join(', ')}</b></div>` : '')
        + (ignored.length ? `<div class="small text-muted mb-2">Nepoužité stĺpce: ${ignored.map(esc).join(', ')}</div>` : '')
        + `<div class="table-responsive"><table class="table table-sm align-middle small mb-0"><thead><tr><th>Riadok</th><th>Meno</th><th>Družstvo</th><th>Čo sa stane</th><th>Poznámka</th></tr></thead><tbody>${list.slice(0, 300).map(x => `<tr><td>${+x.line}</td><td class="fw-semibold">${esc(x.name)}</td><td>${esc(x.teams.join(', '))}</td><td><span class="badge text-bg-${A[x.action][0]}">${A[x.action][1]}</span></td><td>${esc(x.notes.join(' '))}</td></tr>`).join('')}</tbody></table></div>`
        + more(list) + (r.att ? attHtml(r.att) : ''));
      if (warn) $o.prepend($('<div class="alert alert-warning small py-2"></div>').text(warn));
      $m.find('#imTrackW').toggleClass('d-none', !(r.att && r.att.untracked.length)).find('label').text(r.att ? 'Zapnúť sledovanie dochádzky pri druhoch: ' + r.att.untracked.join(', ') : '');
      const n = r.counts.new + r.counts.update + (r.att ? r.att.counts.new + r.att.counts.records : 0);
      $go.prop('disabled', !n).text(n && !r.att ? 'Importovať (' + n + ')' : 'Importovať');
    };
    const ymd = (v) => { if (typeof v !== 'number') return String(v ?? '').trim(); const d = XLSX.SSF.parse_date_code(v); return d ? `${d.y}-${String(d.m).padStart(2, '0')}-${String(d.d).padStart(2, '0')}` : String(v); };
    // prezývka v úvodzovkách za menom do mena nepatrí
    const nick = (s) => String(s).replace(/\s*[„“”"][^„“”"]*[“”"]\s*$/, '').trim();
    const evCols = { datum: 'date', udalost: 'name', nazovudalosti: 'name', druh: 'type', druhudalosti: 'type', typ: 'type', miesto: 'place' };
    // stĺpce so súčtami a kontrolou nie sú mená
    const sums = /^(kontrola.*|pritomni|meskali|ospravedlneni|nepritomni|zapisani|spolu|ucast|poznamka|cas|id)$/;
    const readAtt = (s, h) => {
      const map = s[h].map(x => evCols[key(x)] || null);
      const who = s[h].map((x, i) => ({ i, n: nick(x) })).filter(x => x.n && !map[x.i] && !sums.test(key(x.n)));
      if (!who.length) return null;
      const events = s.slice(h + 1).map((r, i) => {
        const o = { line: h + i + 2 };
        map.forEach((k, j) => { if (k && !o[k]) o[k] = k === 'date' ? ymd(r[j]) : String(r[j] ?? '').trim(); });
        return o.date || o.name ? Object.assign(o, { st: who.map(x => String(r[x.i] ?? '').trim()) }) : null;
      }).filter(Boolean);
      return events.length ? { people: who.map(x => x.n), events } : null;
    };
    const read = async (file) => {
      await FS.loadScript('assets/vendor/xlsx.full.min.js');
      const buf = await file.arrayBuffer();
      let wb;
      if (/\.csv$/i.test(file.name)) {
        // slovenský Excel ukladá CSV vo windows-1250; hodnoty ostanú textom (0 na začiatku telefónu)
        let t; try { t = new TextDecoder('utf-8', { fatal: true }).decode(buf); } catch (e) { t = new TextDecoder('windows-1250').decode(buf); }
        wb = XLSX.read(t.replace(/^\uFEFF/, ''), { type: 'string', raw: true });
      } else wb = XLSX.read(buf, { type: 'array' });
      const sheets = wb.SheetNames.map(n => XLSX.utils.sheet_to_json(wb.Sheets[n], { header: 1, defval: '', raw: true, blankrows: true }));
      att = null; warn = '';
      for (const s of sheets) {
        const h = s.slice(0, 10).findIndex(r => { const k = r.map(x => evCols[key(x)]); return k.includes('date') && k.includes('name'); });
        if (h < 0) continue;
        att = readAtt(s, h);
        if (att) { warn = ''; break; }
        warn = 'Hárok s udalosťami obsahuje iba súčty, nie mená, preto sa dochádzka nedá zapísať. Pre každého člena treba stĺpec s P, M, O alebo N.';
      }
      const head = (s) => s.slice(0, 10).findIndex(r => r.some(h => ['name', 'last'].includes(alias[key(h)])) && !r.some(h => evCols[key(h)] === 'date'));
      const aoa = sheets.find(s => head(s) >= 0) || [], hi = head(aoa);
      if (hi < 0 && att) return [];
      if (hi < 0) throw new Error('V súbore chýba stĺpec „Meno a priezvisko“ (alebo „Meno“ a „Priezvisko“). Skús vzorový súbor.');
      const map = aoa[hi].map(h => alias[key(h)] || null);
      ignored = aoa[hi].filter((h, i) => String(h).trim() && !map[i]);
      const cell = (k, v) => {
        if (typeof v !== 'number') return String(v ?? '').trim();
        if (k === 'birth_date' && v > 2100) return ymd(v);
        const s = String(v);
        // číslo uložené ako číslo príde o nulu alebo plus na začiatku
        if (k === 'phone' || k === 'emergency_phone') return /^[1-9]\d{8}$/.test(s) ? '0' + s : /^42[01]\d{9}$/.test(s) ? '+' + s : s;
        return s;
      };
      return aoa.slice(hi + 1).map((r, i) => {
        const o = {}; map.forEach((k, j) => { if (k && !o[k]) o[k] = cell(k, r[j]); });
        if (o.last !== undefined || o.first !== undefined) { o.name = [o.first || o.name, o.last].filter(Boolean).join(' '); delete o.first; delete o.last; }
        if (o.name) o.name = nick(o.name);
        return Object.values(o).some(Boolean) ? Object.assign(o, { line: hi + i + 2 }) : null;
      }).filter(Boolean);
    };
    $m.on('change', 'input[type=file]', async function () {
      rows = []; att = null; warn = ''; ignored = []; seq++; $m.find('#imTrackW').addClass('d-none'); $go.prop('disabled', true); $o.empty();
      if (!this.files[0]) return;
      try { rows = await read(this.files[0]); if (!rows.length && !att) throw new Error('V súbore nie sú žiadne mená.'); await preview(); }
      catch (e) { rows = []; att = null; $o.html($('<div class="alert alert-danger"></div>').text(e.message)); }
    });
    $m.on('change', '#imTeam,#imNew', preview);
    $m.on('click', '#imT', async () => {
      try {
        await FS.loadScript('assets/vendor/xlsx.full.min.js');
        const ws = XLSX.utils.aoa_to_sheet([Object.values(cols)]); ws['!cols'] = Object.values(cols).map(c => ({ wch: Math.max(16, c.length + 2) }));
        const help = XLSX.utils.aoa_to_sheet([['Stĺpec', 'Ako ho vyplniť'], [cols.name, 'Povinné. Napr. Jana Vzorová'], [cols.teams, 'Názov družstva. Viac družstiev oddeľ bodkočiarkou.'], [cols.birth_date, 'Napr. 12. 4. 2008'], [cols.phone, 'Napr. 0900 123 456'],
          [cols.username, 'Iba ak už má účet. Účet uvidí túto kartu aj osobné údaje, preto ho skontroluj.'], ['Ostatné', 'Nepovinné.'], ['Hárok Dochádzka', 'Nepovinný. Každá udalosť je riadok. Za stĺpec Miesto napíš do hlavičky mená členov, každé do vlastného stĺpca.'],
          ['Stav účasti', 'P = prítomný, M = meškal, O = ospravedlnený, N = neprítomný. Prázdna bunka = bez záznamu.']]); help['!cols'] = [{ wch: 28 }, { wch: 80 }];
        const wb = XLSX.utils.book_new(); XLSX.utils.book_append_sheet(wb, ws, 'Členovia'); XLSX.utils.book_append_sheet(wb, XLSX.utils.aoa_to_sheet([['Dátum', 'Udalosť', 'Druh', 'Miesto']]), 'Dochádzka'); XLSX.utils.book_append_sheet(wb, help, 'Pomoc'); XLSX.writeFile(wb, 'vzor_import.xlsx');
      } catch (e) { FS.err(e); }
    });
    $m.find('form').on('submit', async (e) => {
      e.preventDefault(); if ($go.prop('disabled')) return;
      $go.prop('disabled', true);
      try { const r = await FS.api('person_import', args(true)); m.hide(); FS.toast(`Import hotový: noví ${r.counts.new}, doplnení ${r.counts.update}` + (r.att ? ` · udalosti ${r.att.counts.new}, záznamy ${r.att.counts.records}` : '')); done(r); }
      catch (err) { FS.err(err); $go.prop('disabled', false); }
    });
    m.show();
  }

  /* ---------- párovanie účtov s členmi (iba admin) ---------- */
  function unlinkDialog(id, name, account, done) {
    const { $m, m } = modal('Odpojiť účet od člena', `<p>Člen <b>${esc(name)}</b> si ponechá celú dochádzku, účet <b>@${esc(account)}</b> k nej stratí prístup.</p>
      <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="ulW"><label class="form-check-label" for="ulW">Vymazať aj osobné údaje a foto</label></div><div class="form-text">Zapni, ak ich vyplnil nesprávny človek. Nedá sa to vrátiť. Inak ich po odpojení uvidí iba administrátor.</div>`,
      '<button type="button" class="btn btn-light" data-bs-dismiss="modal">Zrušiť</button><button class="btn btn-fs">Odpojiť</button>');
    $m.find('form').on('submit', async (e) => {
      e.preventDefault();
      try { await FS.api('person_unlink', { id, wipe: $m.find('#ulW').is(':checked') }); m.hide(); FS.toast('Účet je odpojený'); done(); } catch (err) { FS.err(err); }
    });
    m.show();
  }

  async function pairDialog(u, done) {
    let list, team;
    try { ({ data: list, team } = await FS.api('account_suggest', { user_id: u.id }, 'GET')); } catch (e) { FS.err(e); return; }
    const { $m, m } = modal('Kto je tento účet?', `<div class="d-flex align-items-center gap-3 mb-3">${FS.accountAvatar(u)}<div class="lh-sm"><b>${esc(u.name)}</b><div class="small text-muted">@${esc(u.username)}${u.email ? ' · ' + esc(u.email) : ''}</div><div class="small text-muted">Registrácia ${dfmt(u.created)}</div></div></div>
      ${list.length ? `<div class="form-label">Podobní členovia</div><div class="list-group mb-3">${list.map((p, i) => `<label class="list-group-item d-flex align-items-center gap-2"><input class="form-check-input m-0" type="radio" name="pp" value="${+p.id}" data-name="${esc(p.name)}" data-team="${p.teams ? 1 : ''}"${i === 0 && p.score >= 60 && (!list[1] || list[1].score < p.score) ? ' checked' : ''}><span class="flex-grow-1"><b>${esc(p.name)}</b> <small class="text-muted">${esc(p.teams)}</small></span></label>`).join('')}</div>` : ''}
      <label class="form-label" for="ppS">${list.length ? 'Alebo vyhľadaj iného člena' : 'Vyhľadaj člena'}</label><select class="form-select" id="ppS"><option></option></select>
      <div class="form-check form-switch mt-3 d-none" id="ppRW"><input class="form-check-input" type="checkbox" id="ppR" checked><label class="form-check-label" for="ppR"></label></div>
      <div class="mt-3" id="ppTW"><label class="form-label" for="ppT">Družstvo člena</label><select class="form-select" id="ppT"><option></option>${team ? `<option value="${+team.id}" selected>${esc(team.name)}</option>` : ''}</select><div class="form-text">Podľa družstva člen uvidí neverejné tréningy, brigády a iné akcie.</div></div>
      <div class="alert alert-warning small py-2 mt-3 mb-0">Majiteľ účtu uvidí dochádzku aj osobné údaje člena. Meno si pri registrácii volí každý sám, preto si over, že je to naozaj ten človek.</div>`,
      `<button type="button" class="btn btn-light" data-st="1">Je to nový člen</button>${u.state === 'none' ? '' : '<button type="button" class="btn btn-light" data-st="2">Nie je člen</button>'}<button class="btn btn-fs ms-auto" id="ppGo">Spárovať</button>`);
    const $s = $m.find('#ppS'), $r = $m.find('[name=pp]');
    let pick = null;
    const upd = () => {
      const c = $r.filter(':checked')[0], d = $s.val() ? $s.select2('data')[0] : null;
      pick = d ? { id: +d.id, name: d.name, team: d.team } : c ? { id: +c.value, name: c.dataset.name, team: !!c.dataset.team } : null;
      $m.find('#ppTW').toggleClass('d-none', !!pick && pick.team); // kto už družstvo má, tomu sa nemení
      $m.find('#ppGo').prop('disabled', !pick);
      $m.find('#ppRW').toggleClass('d-none', !pick || pick.name === u.name).find('label').text(pick ? `Premenovať účet „${u.name}“ na „${pick.name}“, aby bolo v dochádzke správne meno` : '');
    };
    ajaxSel($s, $m, 'Hľadať meno…', async (term) => (await FS.api('person_pick', { kind: 'free', q: term }, 'GET')).data.map(x => ({ id: x.id, name: x.name, team: x.sub !== 'bez družstva', text: `${x.name} (${x.sub})` })), { allowClear: true });
    ajaxSel($m.find('#ppT'), $m, 'Hľadať družstvo…', async (term) => (await FS.api('person_pick', { kind: 'team', q: term }, 'GET')).data.map(x => ({ id: x.id, text: x.name })), { allowClear: true });
    $s.on('select2:select select2:clear', (e) => { if (e.type === 'select2:select') $r.prop('checked', false); setTimeout(upd); });
    $r.on('change', () => { $s.val(null).trigger('change'); upd(); });
    $m.on('click', '[data-st]', async function () {
      try { await FS.api('account_state', { user_id: u.id, state: +this.dataset.st, team_id: +$m.find('#ppT').val() || 0 }); m.hide(); FS.toast(this.dataset.st === '1' ? 'Účet má vlastnú kartu člena' : 'Účet je označený, že nie je člen'); done(); } catch (err) { FS.err(err); }
    });
    $m.find('form').on('submit', async (e) => {
      e.preventDefault(); if (!pick) return;
      $m.find('#ppGo').prop('disabled', true);
      try { await FS.api('person_link', { id: pick.id, target: u.id, rename: pick.name !== u.name && $m.find('#ppR').is(':checked'), team_id: pick.team ? 0 : +$m.find('#ppT').val() || 0 }); m.hide(); FS.toast('Spárované: ' + pick.name); done(); }
      catch (err) { FS.err(err); $m.find('#ppGo').prop('disabled', false); }
    });
    upd(); m.show();
  }

  async function dupesDialog(done) {
    let r;
    try { r = await FS.api('persons_dupes', {}, 'GET'); } catch (e) { FS.err(e); return; }
    const card = (p, i, k, both) => `<label class="list-group-item d-flex align-items-center gap-2"><input class="form-check-input m-0" type="radio" name="dk${i}" value="${k}"${k === 'keep' ? ' checked' : ''}${both ? '' : ' disabled'}><span class="flex-grow-1"><b>${esc(p.name)}</b> <small class="text-muted">${esc([p.teams, p.username ? 'účet @' + p.username : 'bez účtu', p.active ? '' : 'neaktívny'].filter(Boolean).join(' · '))}</small></span><span class="badge text-bg-light">záznamy: ${+p.n}</span></label>`;
    const { $m, m } = modal('Duplicitní členovia', r.data.length ? `<p class="small text-muted">Označ kartu, ktorá má ostať. Druhá sa do nej zlúči aj s dochádzkou, družstvami a chýbajúcimi údajmi. Karta s účtom ostáva vždy. Zlúčenie sa nedá vrátiť.</p>
      ${r.data.map((d, i) => `<div class="border rounded-3 p-2 mb-3" data-pair="${i}"><div class="d-flex flex-wrap align-items-center gap-2 mb-2"><span class="badge text-bg-${d.same ? 'warning' : 'secondary'}">${d.same ? 'Rovnaké meno' : 'Podobné meno'}</span>${d.birth ? '<span class="badge text-bg-danger">Iný dátum narodenia, asi iný človek</span>' : ''}<button type="button" class="btn btn-sm btn-fs ms-auto" data-merge>Zlúčiť</button></div>
        <div class="list-group">${card(d.keep, i, 'keep', !d.keep.username)}${card(d.drop, i, 'drop', !d.keep.username)}</div>${d.both ? `<div class="small text-muted mt-1">Spoločné udalosti: ${+d.both}. Platí tam záznam karty, ktorá ostane.</div>` : ''}</div>`).join('')}
      ${r.total > r.data.length ? `<div class="small text-muted">Zobrazených je prvých ${r.data.length} z ${+r.total}.</div>` : ''}`
      : '<div class="empty-state"><i class="bi bi-check2-circle"></i>Žiadne rovnaké ani podobné mená. Ak sa mená líšia úplne, zlúč ich na karte člena cez Ďalšie.</div>');
    $m.find('.modal-dialog').addClass('modal-lg modal-dialog-scrollable');
    // druhé kliknutie potvrdí, zmena výberu potvrdenie zruší
    const reset = ($b) => $b.removeData('sure').text('Zlúčiť').removeClass('btn-danger').addClass('btn-fs');
    $m.on('change', '[data-pair] input', function () { reset($(this).closest('[data-pair]').find('[data-merge]')); });
    let changed = false;
    $m.on('click', '[data-merge]', async function () {
      const $b = $(this), $p = $b.closest('[data-pair]'), d = r.data[+$p.data('pair')];
      if (!$b.data('sure')) { $b.data('sure', 1).text('Naozaj zlúčiť?').removeClass('btn-fs').addClass('btn-danger'); return; }
      const [keep, drop] = $p.find('input:checked').val() === 'drop' ? [d.drop, d.keep] : [d.keep, d.drop];
      $b.prop('disabled', true);
      try { await FS.api('person_merge', { id: drop.id, target: keep.id }); changed = true; m.hide(); FS.toast('Zlúčené: ' + keep.name); dupesDialog(done); }
      catch (err) { FS.err(err); $b.prop('disabled', false); reset($b); }
    });
    $m.on('hidden.bs.modal', () => { if (changed) done(); });
    m.show();
  }

  function accountsTable() {
    const S = { wait: ['warning', 'Čaká'], paired: ['success', 'Spárovaný'], none: ['secondary', 'Nie je člen'] };
    const T = table('#attAccounts', 'accounts_list', () => ({ state: $('#acState').val() }), [
      { title: 'Akcie', data: null, orderable: false, className: 'text-nowrap no-export dt-actions', render: (d, t, r) => r.state !== 'paired' ? '<button class="btn btn-sm btn-fs" data-pair><i class="bi bi-link-45deg"></i> Spárovať</button>'
        : (r.person_id ? `<a class="btn btn-sm btn-light" href="member.php?id=${+r.person_id}"><i class="bi bi-person-lines-fill"></i> Karta</a> <button class="btn btn-sm btn-light text-danger" data-unpair title="Odpojiť" aria-label="Odpojiť"><i class="bi bi-x-lg"></i></button>` : '') },
      { title: 'Meno účtu', data: 'name', render: txt, className: 'fw-semibold', flt: { type: 'text' } },
      { title: 'Prihlasovacie meno', data: 'username', render: txt, flt: { type: 'text' } },
      { title: 'E-mail', data: 'email', render: txt, flt: { type: 'text' } },
      { title: 'Registrácia', data: 'created', render: date, flt: { type: 'date' } },
      { title: 'Stav', data: 'state', orderable: false, render: (d, t) => t === 'display' ? `<span class="badge text-bg-${S[d][0]}">${S[d][1]}</span>` : S[d]?.[1] || '' },
      { title: 'Člen', data: 'person', render: (d, t, r) => t === 'display' && r.suggest ? `<span class="text-muted">Možno</span> ${esc(r.suggest)}` : txt(d, t), flt: { type: 'text' } },
    ], 'Účty a členovia', [[4, 'desc']]);
    T.on('xhr.dt', (e, s, j) => { if (j) $('#acWait').text(+j.waiting).toggleClass('d-none', !j.waiting); });
    const done = () => T.ajax.reload(null, false);
    $('#attAccounts').on('click', '[data-pair]', function () { pairDialog(T.row($(this).closest('tr')).data(), done); });
    $('#attAccounts').on('click', '[data-unpair]', function () { const r = T.row($(this).closest('tr')).data(); unlinkDialog(r.person_id, r.person, r.username, done); });
    $('#acState').on('change', () => T.ajax.reload());
    return T;
  }

  function hub(cfg = {}) {
    const per = () => ({ year: $('#hYear').val(), type_id: $('#hType').val() });
    $('#mxLegend').html(legend());
    const E = table('#attEvents', 'att_events', per, [
      { title: 'Akcie', data: null, orderable: false, className: 'text-nowrap no-export dt-actions', render: (d, t, r) => `<a class="btn btn-sm btn-fs" href="attendance.php?id=${r.id}"><i class="bi bi-clipboard-check"></i> ${r.total ? 'Otvoriť' : 'Zapísať'}</a>` },
      { title: 'Dátum', data: 'date', render: date, flt: { type: 'date' } },
      { title: 'Udalosť', data: 'event', render: txt, className: 'fw-semibold', flt: { type: 'text' } },
      { title: 'Druh', data: 'type', render: txt, flt: { type: 'text' } },
      { title: 'Miesto', data: 'place', render: txt, flt: { type: 'text' } },
      ...KEYS.map(k => ({ title: ST[k].t, data: k, className: 'text-center', flt: { type: 'number' }, fsAgg: 'sum' })),
      { title: 'Účasť %', data: 'pct', className: 'text-center', render: pct, flt: { type: 'number' }, fsAgg: 'num' },
    ], 'Dochádzka – udalosti', [[1, 'desc']]);
    let P = null, mx = null;
    const bulkRef = { sel: new Set() };
    const people = () => {
      P = table('#attPeople', 'persons_list', per, [
        { title: 'Akcie', data: null, orderable: false, className: 'text-nowrap no-export dt-actions', render: (d, t, r) => (cfg.admin ? FS.bulkCheck(bulkRef, r) : '') + `<a class="btn btn-sm btn-fs" href="member.php?id=${r.id}"><i class="bi bi-person-lines-fill"></i> Karta</a>` + (cfg.admin ? ' <button class="btn btn-sm btn-light text-danger" data-del title="Zmazať člena" aria-label="Zmazať člena"><i class="bi bi-trash"></i></button>' : '') },
        { title: 'Meno', data: 'name', render: txt, className: 'fw-semibold', flt: { type: 'text' } },
        { title: 'Družstvá', data: 'teams', render: txt, flt: { type: 'text' } },
        { title: 'Bol(a)', data: 'inn', className: 'text-center', flt: { type: 'number' }, fsAgg: 'sum' },
        { title: 'Zapísané udalosti', data: 'total', className: 'text-center', flt: { type: 'number' }, fsAgg: 'sum' },
        { title: 'Účasť %', data: 'pct', className: 'text-center', render: pct, flt: { type: 'number' }, fsAgg: 'num' },
        { title: 'Naposledy', data: 'last', render: date, flt: { type: 'date' } },
        { title: 'Má účet', data: 'account', className: 'text-center', render: (d, t) => t === 'export' ? (d ? 'áno' : 'nie') : t === 'display' ? (d ? '<i class="bi bi-check-circle-fill text-success"></i>' : '') : d, flt: { type: 'bool' } },
        { title: 'Aktívny', data: 'active', className: 'text-center', render: (d, t) => t === 'export' ? (d ? 'áno' : 'nie') : t === 'display' ? (d ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<i class="bi bi-circle text-muted"></i>') : d, flt: { type: 'bool' } },
      ], 'Dochádzka – členovia', [[1, 'asc']]);
      if (!cfg.admin) return;
      const info = (r) => r.name + (r.teams ? ' · ' + r.teams : '') + (r.total ? ` · zapísané udalosti: ${r.total}` : '');
      bulkRef.sel = FS.bulkDelete(P, { title: 'členovia', label: info, warn: 'S členom sa zmaže aj celá jeho dochádzka, osobné údaje a foto. Účet na prihlásenie ostane. Nedá sa to vrátiť.', remove: (ids) => FS.api('person_delete_bulk', { ids }), onDone: () => { mx = null; } }).sel;
      $('#attPeople').on('click', '[data-del]', async function () {
        const r = P.row($(this).closest('tr')).data();
        if (!await FS.confirm(`Zmazať člena ${r.name} aj s celou jeho dochádzkou, osobnými údajmi a fotkou? Nedá sa to vrátiť. Ak je v zozname dvakrát, radšej ho zlúč.`)) return;
        try { await FS.api('person_delete', { id: r.id }); bulkRef.sel.delete(String(r.id)); FS.toast('Člen je zmazaný'); mx = null; P.ajax.reload(null, false); } catch (err) { FS.err(err); }
      });
    };
    const matrix = async () => {
      try { mx = await FS.api('att_matrix', per(), 'GET'); } catch (e) { FS.err(e); return; }
      if (!mx.people.length) { $('#attMatrix').html('<div class="empty-state"><i class="bi bi-grid-3x3-gap"></i>V tomto období ešte nie je zapísaná dochádzka.</div>'); return; }
      const inn = (p) => Object.values(p.s).filter(s => s === 'present' || s === 'late').length;
      $('#attMatrix').html(`<table><thead><tr><th>Člen</th>${mx.events.map(e => `<th title="${esc(e.name1)}"><a href="attendance.php?id=${+e.id}">${new Date(e.event_date + 'T00:00:00').toLocaleDateString('sk-SK', { day: 'numeric', month: 'numeric' })}</a></th>`).join('')}<th>Spolu</th></tr></thead><tbody>`
        + mx.people.map(p => `<tr><th><a href="member.php?id=${p.id}">${esc(p.name)}</a></th>${mx.events.map(e => { const s = ST[p.s[e.id]] ? p.s[e.id] : null; return `<td>${s ? `<span class="att-dot st-${s}" title="${esc(p.name)} · ${esc(e.name1)} ${dfmt(e.event_date)}: ${ST[s].t}"><i class="bi bi-${ST[s].i}"></i><span class="visually-hidden">${ST[s].t}</span></span>` : ''}</td>`; }).join('')}<td><b>${inn(p)}</b>/${Object.keys(p.s).length}</td></tr>`).join('') + '</tbody></table>'
        + (mx.capped ? '<div class="small text-muted mt-2">Zobrazených je posledných 40 udalostí. Staršie ukáže výber roka.</div>' : ''));
      const box = $('#attMatrix')[0]; box.scrollLeft = box.scrollWidth;
    };
    $('#mxExport').on('click', async () => {
      if (!mx || !mx.people.length) { FS.toast('Nie je čo exportovať', 'secondary'); return; }
      try {
        await FS.loadScript('assets/vendor/xlsx.full.min.js');
        const ws = XLSX.utils.aoa_to_sheet([['Člen', 'Družstvá', ...mx.events.map(e => dfmt(e.event_date) + ' ' + e.name1)], ...mx.people.map(p => [p.name, p.teams, ...mx.events.map(e => ST[p.s[e.id]]?.t || '')])]);
        ws['!cols'] = [{ wch: 26 }, { wch: 26 }, ...mx.events.map(() => ({ wch: 16 }))];
        const wb = XLSX.utils.book_new(); XLSX.utils.book_append_sheet(wb, ws, 'Dochádzka'); XLSX.writeFile(wb, 'dochadzka.xlsx');
      } catch (e) { FS.err(e); }
    });
    $('[data-bs-target="#tPeople"]').on('shown.bs.tab', () => { if (!P) people(); else P.columns.adjust(); });
    $('#hDupes').on('click', () => dupesDialog(() => { mx = null; if (P) P.ajax.reload(null, false); }));
    let A = null;
    $('[data-bs-target="#tAccounts"]').on('shown.bs.tab', () => { if (!A) A = accountsTable(); else A.columns.adjust(); });
    if (location.hash === '#ucty') $('[data-bs-target="#tAccounts"]').each((i, b) => bootstrap.Tab.getOrCreateInstance(b).show());
    $('[data-bs-target="#tMatrix"]').on('shown.bs.tab', () => { if (!mx) matrix(); });
    // po importe rovno ukáž členov
    $('#hImport').on('click', () => importDialog(cfg, (r) => { if (r.att) { location.href = 'attendance.php'; return; } if (P) P.ajax.reload(); bootstrap.Tab.getOrCreateInstance($('[data-bs-target="#tPeople"]')[0]).show(); }));
    $('#hYear,#hType').on('change', () => { E.ajax.reload(); if (P) P.ajax.reload(); mx = null; if ($('#tMatrix').hasClass('active')) matrix(); });
  }

  /* ---------- dashboard člena ---------- */
  function monthChart(el, months) {
    const keys = Object.keys(months).sort();
    if (!keys.length) { el.innerHTML = '<div class="text-muted small p-4 text-center">Zatiaľ žiadna zapísaná dochádzka.</div>'; return; }
    // súvislý rad mesiacov (najviac posledných 12), aby bolo vidieť aj prázdne
    const list = []; let [y, m] = keys[keys.length - 1].split('-').map(Number);
    const first = keys[0];
    for (let i = 0; i < 12; i++) { const k = y + '-' + String(m).padStart(2, '0'); list.unshift(k); if (k <= first) break; if (!--m) { m = 12; y--; } }
    const tot = (k) => months[k] ? KEYS.reduce((s, x) => s + months[k][x], 0) : 0;
    const max = Math.max(...list.map(tot), 1), step = Math.max(1, Math.ceil(max / 4)), top = Math.ceil(max / step) * step;
    const tip = document.createElement('div'); tip.className = 'chart-tip';
    const draw = () => {
      const W = Math.max(280, el.clientWidth), H = 210, L = 28, B = 26, T = 10, slot = (W - L - 6) / list.length, bw = Math.min(24, slot * 0.6);
      const Y = (v) => T + (top - v) / top * (H - T - B);
      let g = '';
      for (let v = 0; v <= top; v += step) g += `<line x1="${L}" x2="${W - 6}" y1="${Y(v)}" y2="${Y(v)}" class="${v ? 'ch-grid' : 'ch-base'}"/><text x="${L - 6}" y="${Y(v) + 4}" text-anchor="end" class="ch-ax">${v}</text>`;
      list.forEach((k, i) => {
        const x = L + slot * i + (slot - bw) / 2, mo = +k.slice(5);
        let acc = 0;
        const used = KEYS.filter(s => months[k] && months[k][s]);
        used.forEach((s, j) => {
          const y1 = Y(acc), y2 = Y(acc += months[k][s]), hh = Math.max(1, y1 - y2 - (j < used.length - 1 ? 2 : 0)), yy = y1 - hh, r = j === used.length - 1 ? Math.min(4, hh) : 0;
          g += `<path d="M${x},${yy + hh}V${yy + r}q0,${-r} ${r},${-r}H${x + bw - r}q${r},0 ${r},${r}V${yy + hh}Z" fill="${ST[s].c}"/>`;
        });
        if (W > 420 || list.length < 8 || i % 2 === (list.length - 1) % 2) g += `<text x="${x + bw / 2}" y="${H - 8}" text-anchor="middle" class="ch-ax">${mo}/${k.slice(2, 4)}</text>`;
        g += `<rect x="${L + slot * i}" y="${T}" width="${slot}" height="${H - T - B}" fill="transparent" data-k="${k}"/>`;
      });
      el.innerHTML = `<svg width="${W}" height="${H}" viewBox="0 0 ${W} ${H}" role="img" aria-label="Počet udalostí po mesiacoch podľa účasti; podrobnosti sú v tabuľke nižšie">${g}</svg>`;
      el.appendChild(tip); tip.style.display = 'none';
      el.querySelectorAll('[data-k]').forEach(r => {
        const show = () => {
          const k = r.dataset.k;
          tip.innerHTML = `<div class="fw-bold">${new Date(k + '-01T00:00:00').toLocaleDateString('sk-SK', { month: 'long', year: 'numeric' })}</div>` + (tot(k) ? KEYS.filter(s => months[k][s]).map(s => `<div><span class="lg-sw" style="background:${ST[s].c}"></span><b>${+months[k][s]}</b> ${ST[s].t}</div>`).join('') : '<div class="text-muted">bez záznamu</div>');
          tip.style.display = 'block';
          tip.style.left = Math.min(Math.max(0, +r.getAttribute('x') + slot / 2 - tip.offsetWidth / 2), W - tip.offsetWidth) + 'px'; tip.style.top = '0px';
        };
        r.addEventListener('mouseenter', show); r.addEventListener('click', show); r.addEventListener('mouseleave', () => { tip.style.display = 'none'; });
      });
    };
    draw();
    let rt; window.addEventListener('resize', () => { clearTimeout(rt); rt = setTimeout(draw, 150); });
  }
  // orez na štvorec a zmenšenie už v prehliadači; server foto ešte raz prekreslí
  const photoJpeg = (file) => new Promise((res, rej) => {
    if (!/^image\/(png|jpeg|webp)$/.test(file.type)) { rej(new Error('Povolené sú iba obrázky PNG, JPG alebo WebP.')); return; }
    const fr = new FileReader(), img = new Image();
    fr.onerror = () => rej(new Error('Súbor sa nepodarilo prečítať.')); fr.onload = () => { img.src = fr.result; };
    img.onerror = () => rej(new Error('Obrázok sa nepodarilo načítať.'));
    img.onload = () => {
      const s = Math.min(img.width, img.height), n = Math.min(800, s), c = document.createElement('canvas'); c.width = c.height = n;
      const x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, n, n);
      x.drawImage(img, (img.width - s) / 2, (img.height - s) / 2, s, s, 0, 0, n, n); res(c.toDataURL('image/jpeg', 0.9));
    };
    fr.readAsDataURL(file);
  });

  function member(cfg) {
    $('#mLegend').html(legend());
    monthChart(document.getElementById('mChart'), cfg.months);
    $('#mYear').on('change', function () { this.form.submit(); });
    table('#mTable', 'person_attendance', () => ({ id: cfg.id, year: cfg.year }), [
      { title: 'Dátum', data: 'date', render: date, flt: { type: 'date' } },
      { title: 'Udalosť', data: 'event', render: (d, t, r) => t === 'display' && r.vis ? `<a href="results.php?id=${r.event_id}">${esc(d)}</a>` : txt(d, t), flt: { type: 'text' } },
      { title: 'Druh', data: 'type', render: txt, flt: { type: 'text' } },
      { title: 'Miesto', data: 'place', render: txt, flt: { type: 'text' } },
      { title: 'Stav', data: 'status', render: (d, t, r) => t === 'display' && ST[d] ? `<span class="text-nowrap"><span class="att-dot st-${d}"><i class="bi bi-${ST[d].i}"></i></span> ${ST[d].t}</span>` : (r.status_label || ''), flt: { type: 'select', options: KEYS.map(k => ({ id: ST[k].t, text: ST[k].t })) } },
      { title: 'Poznámka', data: 'note', render: txt, flt: { type: 'text' } },
      { title: 'Čas družstva', data: 'best', className: 'text-end time-cell', render: (d) => FS.fmtTime(d), flt: { type: 'number' }, fsAgg: 'time' },
    ], 'Dochádzka – ' + cfg.name, [[0, 'desc']]);
    if (!cfg.full) return;

    if ($('#p_teams').length) FS.select2($('#p_teams'), { placeholder: 'Bez družstva', closeOnSelect: false });
    $('#mForm').on('submit', async function (e) {
      e.preventDefault();
      const data = {};
      $(this).find('[name]').each(function () { data[this.name] = this.type === 'checkbox' ? (this.checked ? 1 : 0) : $(this).val(); });
      try { await FS.api('person_save', { id: cfg.id, data }); FS.toast('Údaje uložené'); } catch (err) { FS.err(err); }
    });
    $('#mFile').on('change', async function () {
      const f = this.files[0]; this.value = ''; if (!f) return;
      try { await FS.api('person_photo_save', { id: cfg.id, photo: await photoJpeg(f) }); location.reload(); } catch (err) { FS.err(err); }
    });
    const ask = { photo_delete: 'Odstrániť foto?', wipe: 'Vymazať všetky osobné údaje a foto? Dochádzka ostane. Nedá sa to vrátiť.', delete: 'Zmazať člena aj s celou jeho dochádzkou? Nedá sa to vrátiť.' };
    $('[data-do]').on('click', async function () {
      const a = this.dataset.do; if (!await FS.confirm(ask[a])) return;
      try { await FS.api('person_' + a, { id: cfg.id }); if (a === 'delete') location.href = 'attendance.php'; else location.reload(); } catch (err) { FS.err(err); }
    });
    $('#mUnlink').on('click', () => unlinkDialog(cfg.id, cfg.name, cfg.account, () => location.reload()));
    $('[data-pick]').on('click', function () {
      const link = this.dataset.pick === 'link';
      const { $m, m } = modal(link ? 'Prepojiť s účtom' : 'Zlúčiť s iným členom', `<p class="small text-muted">${link ? 'Majiteľ účtu uvidí túto dochádzku aj osobné údaje. Skontroluj, že je to naozaj ten istý človek.' : 'Dochádzka oboch kariet sa spojí a jedna karta zanikne. Nedá sa to vrátiť.'}</p><select class="form-select" name="t"><option></option></select>`, '<button type="button" class="btn btn-light" data-bs-dismiss="modal">Zrušiť</button><button class="btn btn-fs">' + (link ? 'Prepojiť' : 'Zlúčiť') + '</button>');
      const $s = $m.find('[name=t]');
      ajaxSel($s, $m, 'Hľadať meno…', async (term) => (await FS.api('person_pick', { id: cfg.id, kind: link ? 'user' : 'person', q: term }, 'GET')).data.map(x => ({ id: x.id, text: `${x.name} (${x.sub})` })));
      $m.find('form').on('submit', async (e) => {
        e.preventDefault(); if (!$s.val()) { $s.select2('open'); return; }
        try { const r = await FS.api(link ? 'person_link' : 'person_merge', { id: cfg.id, target: $s.val() }); location.href = 'member.php?id=' + r.id; } catch (err) { FS.err(err); }
      });
      m.show();
    });
    $('[data-export]').on('click', async function () {
      try { await exportMember(cfg, this.dataset.export); } catch (err) { FS.err(err); }
    });
  }

  async function exportMember(cfg, kind) {
    const d = await FS.api('person_export', { id: cfg.id });
    const file = 'clen_' + norm(d.name).replace(/[^\w-]+/g, '_') + '_' + new Date().toISOString().slice(0, 10);
    const val = (k) => k === 'birth_date' ? dfmt(d.private[k]) : d.private[k];
    const info = [['Meno', d.name], ['Družstvá', d.teams.join(', ')], ...(d.username ? [['Prihlasovacie meno', d.username]] : []), ...Object.keys(d.fields).map(k => [d.fields[k], val(k)])];
    const sum = [['Účasť v %', d.summary.pct === null ? '' : d.summary.pct + ' %'], ...KEYS.map(k => [ST[k].t, d.summary.counts[k]]), ['Zapísané udalosti', d.summary.total]];
    if (kind === 'pdf') {
      await FS.loadScript('assets/vendor/pdfmake.min.js'); await FS.loadScript('assets/vendor/vfs_fonts.js');
      const lines = (r) => ({ layout: 'noBorders', table: { body: r.map(([a, b]) => [{ text: a, color: '#64748b' }, String(b ?? '') || '—']) } });
      pdfMake.createPdf({
        info: { title: 'Karta člena – ' + d.name }, pageMargins: [36, 36, 36, 40], defaultStyle: { fontSize: 9.5 },
        footer: (p, n) => ({ text: `Firesport · ${new Date().toLocaleDateString('sk-SK')} · ${p}/${n}`, alignment: 'center', fontSize: 8, color: '#64748b' }),
        content: [
          { columns: [...(d.photo ? [{ image: d.photo, width: 90 }] : []), { stack: [{ text: d.name, fontSize: 20, bold: true }, { text: d.teams.join(', '), color: '#64748b' }], margin: [d.photo ? 12 : 0, 4, 0, 0] }], margin: [0, 0, 0, 14] },
          { columns: [{ stack: [{ text: 'Osobné údaje', bold: true, fontSize: 12, margin: [0, 0, 0, 4] }, lines(info.slice(2))] }, { stack: [{ text: 'Súhrn dochádzky', bold: true, fontSize: 12, margin: [0, 0, 0, 4] }, lines(sum)] }], margin: [0, 0, 0, 14] },
          { text: 'Dochádzka', bold: true, fontSize: 12, margin: [0, 0, 0, 4] },
          { layout: 'lightHorizontalLines', table: { headerRows: 1, widths: [55, '*', 60, 75, '*'], body: [['Dátum', 'Udalosť', 'Druh', 'Stav', 'Poznámka'].map(t => ({ text: t, bold: true })), ...d.attendance.map(r => [dfmt(r.date), r.event, r.type, r.status_label, r.note])] } },
        ],
      }).download(file + '.pdf');
      return;
    }
    await FS.loadScript('assets/vendor/xlsx.full.min.js');
    const wb = XLSX.utils.book_new();
    const add = (rows, name, w) => { const ws = XLSX.utils.aoa_to_sheet(rows); ws['!cols'] = w.map(wch => ({ wch })); XLSX.utils.book_append_sheet(wb, ws, name); };
    add([...info, [], ...sum], 'Osobné údaje', [28, 44]);
    add([['Dátum', 'Udalosť', 'Druh', 'Miesto', 'Stav', 'Poznámka', 'Čas družstva (s)'], ...d.attendance.map(r => [dfmt(r.date), r.event, r.type, r.place, r.status_label, r.note, r.best])], 'Dochádzka', [12, 40, 16, 22, 16, 34, 16]);
    if (kind === 'xlsx') { XLSX.writeFile(wb, file + '.xlsx'); return; }
    const zip = new JSZip();
    zip.file(file + '.xlsx', XLSX.write(wb, { type: 'array', bookType: 'xlsx' }));
    if (d.photo) zip.file('foto.jpg', d.photo.split(',')[1], { base64: true });
    const { ok, photo, fields, statuses, ...json } = d;
    zip.file('udaje.json', JSON.stringify(json, null, 2));
    const a = document.createElement('a'); a.href = URL.createObjectURL(await zip.generateAsync({ type: 'blob' })); a.download = file + '.zip';
    document.body.appendChild(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(a.href), 10000);
  }

  return { sheet, hub, member };
})();
