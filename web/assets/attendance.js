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

  function hub() {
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
    const people = () => {
      P = table('#attPeople', 'persons_list', per, [
        { title: 'Akcie', data: null, orderable: false, className: 'text-nowrap no-export dt-actions', render: (d, t, r) => `<a class="btn btn-sm btn-fs" href="member.php?id=${r.id}"><i class="bi bi-person-lines-fill"></i> Karta</a>` },
        { title: 'Meno', data: 'name', render: txt, className: 'fw-semibold', flt: { type: 'text' } },
        { title: 'Družstvá', data: 'teams', render: txt, flt: { type: 'text' } },
        { title: 'Bol(a)', data: 'inn', className: 'text-center', flt: { type: 'number' }, fsAgg: 'sum' },
        { title: 'Zapísané udalosti', data: 'total', className: 'text-center', flt: { type: 'number' }, fsAgg: 'sum' },
        { title: 'Účasť %', data: 'pct', className: 'text-center', render: pct, flt: { type: 'number' }, fsAgg: 'num' },
        { title: 'Naposledy', data: 'last', render: date, flt: { type: 'date' } },
        { title: 'Má účet', data: 'account', className: 'text-center', render: (d, t) => t === 'export' ? (d ? 'áno' : 'nie') : t === 'display' ? (d ? '<i class="bi bi-check-circle-fill text-success"></i>' : '') : d, flt: { type: 'bool' } },
        { title: 'Aktívny', data: 'active', className: 'text-center', render: (d, t) => t === 'export' ? (d ? 'áno' : 'nie') : t === 'display' ? (d ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<i class="bi bi-circle text-muted"></i>') : d, flt: { type: 'bool' } },
      ], 'Dochádzka – členovia', [[1, 'asc']]);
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
    $('[data-bs-target="#tMatrix"]').on('shown.bs.tab', () => { if (!mx) matrix(); });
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
