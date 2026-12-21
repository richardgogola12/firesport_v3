/* Editor pokusov udalosti */
window.FSEvent = (function () {
  'use strict';
  let EV, L, dt, baseId = null, rows = [];
  const bulkRef = { sel: new Set() };
  const opt = (list, withEmpty = true) => (withEmpty ? '<option value=""></option>' : '') + list.map(o => `<option value="${o.id}">${FS.esc(o.text)}</option>`).join('');
  const flagById = (id) => L.flags.find(f => String(f.id) === String(id));
  const flagBadge = (r) => r.flag_code ? `<span class="badge text-bg-${FS.esc(r.flag_color || 'secondary')}" title="${FS.esc(r.flag_name)}">${FS.esc(r.flag_code)}</span>` : '';
  const editing = () => $('#att .inline-editor').length > 0 || $('.modal.show').length > 0;

  async function init(cfg) {
    EV = cfg;
    L = await FS.api('lookups', {}, 'GET');
    buildTable();
    buildForms();
    setInterval(() => { if (!editing() && !document.hidden) dt.ajax.reload(null, false); }, 15000);
  }

  function buildTable() {
    const cols = [
      { title: '', data: null, className: 'text-center no-export', render: () => '<i class="bi bi-grip-vertical drag-handle"></i>', width: '20px' },
      { title: '#', data: 'start_no', className: 'text-muted' },
      { title: 'Družstvo', data: 'team_id', className: 'fw-semibold', f: { type: 'select', options: L.teams, required: true }, flt: { type: 'text' }, render: (d, t, r) => t === 'filter' || t === 'sort' ? r.team_display : FS.esc(r.team_display) + (r.note ? ` <i class="bi bi-chat-left-text text-muted" title="${FS.esc(r.note)}"></i>` : '') },
      { title: 'Pohl.', data: 'sex_type_id', className: '', f: { type: 'select', options: L.sex }, render: (d, t, r) => FS.esc(r.sex_code || ''), flt: { type: 'select', options: L.sex.map(x => ({ text: x.code })) } },
      { title: 'Kat.', data: 'categ_type_id', className: '', f: { type: 'select', options: L.categ }, render: (d, t, r) => FS.esc(r.categ_code || ''), flt: { type: 'select', options: L.categ.map(x => ({ text: x.code })) } },
      { title: 'Súť.', data: 'is_competitive', className: 'text-center', f: { type: 'bool' }, flt: { type: 'bool' }, render: (d, t) => t === 'filter' ? (d ? '1' : '0') : (d ? '<i class="bi bi-check-square-fill text-success"></i>' : '<i class="bi bi-square text-muted"></i>') },
    ];
    cols.push({ title: 'Štart.', data: 'is_paid', className: 'text-center', f: { type: 'bool' }, flt: { type: 'bool' }, render: (d, t) => t === 'export' ? (Number(d) ? 'zaplatené' : 'nezaplatené') : t === 'filter' ? (Number(d) ? '1' : '0') : (Number(d) ? '<i class="bi bi-cash-coin text-success" title="Štartovné zaplatené"></i>' : '<i class="bi bi-cash text-danger opacity-50" title="Nezaplatené"></i>') });
    if (EV.league) cols.push({ title: 'Liga', data: 'is_league', className: 'text-center', f: { type: 'bool' }, flt: { type: 'bool' }, render: (d, t) => t === 'filter' ? (d ? '1' : '0') : (d ? '<i class="bi bi-trophy-fill text-warning"></i>' : '<i class="bi bi-dash text-muted"></i>') });
    const num = (v) => v === null || v === undefined || v === '' || !(+v > 0) ? null : +v;
    L.time_types.forEach(tt => cols.push({ title: tt.code, data: 'time_' + tt.id, className: 'time-cell text-end', f: { type: 'time' }, render: d => FS.fmtTime(d), flt: { type: 'number' }, fsAgg: 'time', fsVal: (r) => num(r['time_' + tt.id]) }));
    cols.push({ title: 'Výsl.', data: 'final_time', className: 'final-time text-end', render: (d, t, r) => r.is_valid ? FS.fmtTime(d) : '', flt: { type: 'number' }, fsAgg: 'time', fsVal: (r) => r.is_valid ? num(r.final_time) : null });
    cols.push({ title: 'Verdikt', data: 'flag_type_id', className: 'text-center', f: { type: 'select', options: L.flags.map(f => ({ id: f.id, text: f.code + ' – ' + f.text })) }, render: (d, t, r) => t === 'filter' ? (r.flag_code || '') : flagBadge(r), flt: { type: 'select', options: L.flags.map(x => ({ text: x.code })) } });
    cols.push({ title: 'Miesto', data: 'place', className: 'text-center', render: d => d ? `<span class="place-badge place-${d}">${d}</span>` : '' });
    if (EV.league) cols.push({ title: 'Body', data: 'league_points', className: 'text-center', render: (d, t, r) => r.league_place ? `<span class="badge text-bg-warning">${Number(d)}</span>` : '' });

    // stĺpec akcií je vždy prvý
    cols.unshift({
      title: 'Akcie', data: null, className: 'text-nowrap no-export dt-actions', render: (d, t, r) =>
        FS.bulkCheck(bulkRef, r) + `<button class="btn btn-sm btn-icon ${String(r.id) === String(baseId) ? 'btn-warning' : 'btn-light text-warning'}" data-act="base" title="Na základňu"><i class="bi bi-geo-fill"></i></button> ` +
        `<button class="btn btn-sm btn-icon btn-light" data-act="edit" title="Upraviť"><i class="bi bi-pencil"></i></button> ` +
        `<button class="btn btn-sm btn-icon btn-light text-danger" data-act="del" title="Zmazať"><i class="bi bi-trash"></i></button>`
    });

    dt = new DataTable('#att', {
      ajax: { url: 'api.php?action=attempts&event_id=' + EV.id, dataSrc: (j) => { baseId = j.base_attempt_id; rows = j.data; updateBase(); return j.data; } },
      columns: cols.map(c => Object.assign({ defaultContent: '', orderable: false }, c)),
      ordering: false, paging: false, info: false, language: FS.dtLang, scrollX: true,
      layout: { topStart: { buttons: FS.exportButtons('Pokusy ' + (EV.name || '')) }, topEnd: 'search' },
      initComplete: function () { FS.columnFilters(this.api(), cols.map(c => c.flt || null)); },
      rowCallback: (tr, r) => { tr.dataset.id = r.id; tr.classList.toggle('on-base', String(r.id) === String(baseId)); tr.classList.toggle('opacity-50', !r.is_competitive); },
    });

    const bulkObj = FS.bulkDelete(dt, {
      title: 'pokusy',
      label: (r) => [r.team_display, r.sex_name, r.categ_name, r.flag_code, r.final_time ? FS.fmtTime(r.final_time) : ''].filter(Boolean).join(' · '),
      remove: (ids) => FS.api('attempts_delete_bulk', { event_id: EV.id, ids }),
    });
    bulkRef.sel = bulkObj.sel;
    FS.bulkEdit(dt, bulkObj, {
      title: 'pokusy',
      fields: [
        { name: 'flag_type_id', label: 'Verdikt', type: 'select', required: true, options: L.flags.map(f => ({ id: f.id, text: f.code + ' – ' + f.text })) },
        { name: 'is_paid', label: 'Štartovné zaplatené', type: 'bool' },
        { name: 'is_competitive', label: 'Súťažný pokus', type: 'bool' },
        ...(EV.league ? [{ name: 'is_league', label: 'Ligový pokus', type: 'bool' }] : []),
        { name: 'sex_type_id', label: 'Pohlavie', type: 'select', options: L.sex },
        { name: 'categ_type_id', label: 'Kategória', type: 'select', options: L.categ },
        { name: 'note', label: 'Poznámka', type: 'text' },
      ],
      save: (ids, field, value) => FS.api('attempts_update_bulk', { event_id: EV.id, ids, field, value }),
    });

    // drag & drop poradia
    Sortable.create(document.querySelector('#att tbody'), {
      handle: '.drag-handle', animation: 150,
      onEnd: async () => {
        const ids = [...document.querySelectorAll('#att tbody tr')].map(tr => tr.dataset.id).filter(Boolean);
        try { await FS.api('attempts_reorder', { event_id: EV.id, ids }); FS.toast('Poradie uložené'); } catch (e) { FS.err(e); }
        dt.ajax.reload(null, false);
      }
    });

    // inline úprava je v tabuľke pokusov vypnutá – dvojklik na riadok otvorí okno úpravy
    $('#att').on('dblclick', 'tbody tr', function (e) {
      if ($(e.target).closest('button, .drag-handle').length) return;
      const r = dt.row(this).data(); if (r) openAttempt(r);
    });
    $('#att').on('click', '[data-act]', async function () {
      const r = dt.row($(this).closest('tr')).data();
      const act = this.dataset.act;
      if (act === 'edit') openAttempt(r);
      if (act === 'base') { await setBase(String(r.id) === String(baseId) ? null : r.id); }
      if (act === 'del') {
        if (!await FS.confirm('Zmazať pokus družstva ' + r.team_display + '?')) return;
        try { await FS.api('attempt_delete', { id: r.id }); FS.toast('Zmazané'); dt.ajax.reload(null, false); } catch (e) { FS.err(e); }
      }
    });
  }

  /* ---------- zapisovatelia ---------- */
  async function openEditors() {
    $('#mEditors').remove();
    const $m = $(`<div class="modal fade" id="mEditors" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down"><div class="modal-content">
      <div class="modal-header"><h5 class="modal-title"><i class="bi bi-people text-fs me-2"></i>Zapisovatelia udalosti</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <p class="small text-muted">Zapisovateľ môže v tejto udalosti zapisovať časy, upravovať pokusy, poradie a základňu. Udalosť samotnú (názov, dátum, zmazanie) a zapisovateľov spravuješ iba ty.</p>
        <form class="d-flex gap-2 mb-3 align-items-start" id="edAdd"><div class="flex-grow-1 min-w-0"><select class="form-select" name="user_id"></select></div><button class="btn btn-fs text-nowrap" type="submit"><i class="bi bi-person-plus"></i> Pridať</button></form>
        <div id="edList"></div>
      </div></div></div></div>`).appendTo(document.body);
    const $sel = $m.find('[name=user_id]');
    const fmtUser = (o) => {
      if (!o.id || !o.u) return o.text;
      return $(`<span class="d-flex align-items-center gap-2">${FS.accountAvatar(o.u)}<span class="lh-sm"><b class="d-block"></b><small class="text-muted"></small></span></span>`)
        .find('b').text(o.u.name || o.u.username).end().find('small').text('@' + o.u.username).end();
    };
    // ponuka zapisovateľov: bez písania ľudia, ktorí už u teba zapisovali; po 2 znakoch hľadanie medzi používateľmi
    const loadCandidates = async () => {
      if ($sel.data('select2')) $sel.select2('destroy');
      $sel.empty().append('<option value=""></option>');
      FS.select2($sel, {
        dropdownParent: $m, placeholder: 'Vyber alebo napíš meno používateľa…',
        language: { noResults: () => 'Nič sa nenašlo – napíš aspoň 2 znaky mena', searching: () => 'Hľadám…' },
        ajax: {
          delay: 250,
          transport: (params, ok, fail) => { FS.api('event_editor_candidates', { event_id: EV.id, q: params.data.q || '' }, 'GET').then(ok).catch(fail); return { abort() {} }; },
          processResults: (r) => ({ results: r.data.map(u => ({ id: u.id, text: (u.name || u.username) + ' @' + u.username, u })) }),
        },
        templateResult: fmtUser, templateSelection: fmtUser,
      });
    };
    const load = async () => {
      loadCandidates();
      const r = await FS.api('event_editors', { event_id: EV.id }, 'GET');
      const $l = $m.find('#edList').empty();
      if (!r.data.length) $l.html('<div class="text-muted small text-center py-3">Zatiaľ žiadni zapisovatelia</div>');
      r.data.forEach(u => {
        const $row = $(`<div class="acct-row">${FS.accountAvatar(u, 'md')}<span class="flex-grow-1 text-start lh-sm"><b class="d-block"></b><small class="text-muted"></small></span><button class="btn btn-icon btn-light text-danger" title="Odobrať"><i class="bi bi-person-dash"></i></button></div>`);
        $row.find('b').text(u.name || u.username); $row.find('small').text('@' + u.username);
        $row.find('button').on('click', async () => { try { await FS.api('event_editor_remove', { event_id: EV.id, user_id: u.id }); FS.toast('Zapisovateľ odobratý'); load(); } catch (e) { FS.err(e); } });
        $l.append($row);
      });
    };
    $m.find('#edAdd').on('submit', async (e) => {
      e.preventDefault();
      if (!$sel.val()) { $sel.select2('open'); return; }
      try { await FS.api('event_editor_add', { event_id: EV.id, user_id: $sel.val() }); FS.toast('Zapisovateľ pridaný'); load(); } catch (er) { FS.err(er); }
    });
    try { await load(); } catch (e) { FS.err(e); return; }
    const m = new bootstrap.Modal($m[0]); $m.on('hidden.bs.modal', () => { m.dispose(); $m.remove(); }); m.show();
  }

  /* ---------- história zmien ---------- */
  async function openHistory() {
    let r; try { r = await FS.api('event_history', { event_id: EV.id }, 'GET'); } catch (e) { FS.err(e); return; }
    $('#mHistory').remove();
    const $m = $(`<div class="modal fade" id="mHistory" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down"><div class="modal-content">
      <div class="modal-header"><h5 class="modal-title"><i class="bi bi-clock-history text-fs me-2"></i>História zmien</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body"><input type="search" class="form-control mb-2" placeholder="Hľadať (družstvo, používateľ…)"><div class="hist"></div></div></div></div></div>`).appendTo(document.body);
    const $h = $m.find('.hist');
    if (!r.data.length) $h.html('<div class="text-muted text-center py-4">Zatiaľ žiadne zmeny</div>');
    r.data.forEach(x => {
      const a = FS.auditActions[x.action] || [x.action, 'secondary', 'dot'];
      $h.append(`<div class="hist-item" data-q="${FS.esc((x.user_name + ' ' + x.summary).toLowerCase())}"><span class="hist-dot text-${a[1]}"><i class="bi bi-${a[2]}"></i></span><div class="flex-grow-1 min-w-0">
        <div class="d-flex flex-wrap gap-2 align-items-center"><b>${FS.esc(x.summary || a[0])}</b> ${FS.auditBadge(x.action)}</div>
        <div class="small text-muted mb-1"><i class="bi bi-person"></i> ${FS.esc(x.user_name || '—')} · ${new Date(x.created_at.replace(' ', 'T')).toLocaleString('sk-SK')}</div>
        ${x.changes ? FS.auditChanges(x.changes) : ''}</div></div>`);
    });
    $m.find('input[type=search]').on('input', function () { const q = this.value.toLowerCase(); $h.children('.hist-item').each(function () { $(this).toggle(!q || this.dataset.q.includes(q)); }); });
    const m = new bootstrap.Modal($m[0]); $m.on('hidden.bs.modal', () => { m.dispose(); $m.remove(); }); m.show();
  }
  $(document).on('click', '#btnEditors', openEditors);
  $(document).on('click', '#btnHistory', openHistory);

  async function setBase(id) {
    try { await FS.api('set_base', { event_id: EV.id, attempt_id: id }); dt.ajax.reload(null, false); } catch (e) { FS.err(e); }
  }

  function updateBase() {
    const b = rows.find(r => String(r.id) === String(baseId));
    $('#baseName').text(b ? b.team_display : '—');
    $('#baseInfo').text(b ? [b.sex_name, b.categ_name, b.is_league ? 'ligový' : '', b.is_competitive ? '' : 'nesúťažný', Number(b.is_paid) ? '' : 'štartovné nezaplatené'].filter(Boolean).join(' · ') : 'Vyber pokus tlačidlom so špendlíkom');
    $('#baseSave').prop('disabled', !b);
    const $t = $('#baseTimes');
    if (!$t.children().length) {
      L.time_types.forEach(tt => $t.append(`<div><label class="form-label small mb-0">${FS.esc(tt.code)}</label><input class="form-control time-cell" style="width:90px" inputmode="decimal" data-tt="${tt.id}"></div>`));
      $('#baseFlag').html(opt(L.flags.map(f => ({ id: f.id, text: f.code + ' – ' + f.text })), true));
    }
    if (!$t.find('input:focus').length && !$('#baseFlag:focus').length) {
      L.time_types.forEach(tt => $t.find(`[data-tt="${tt.id}"]`).val(b && b['time_' + tt.id] !== null ? FS.fmtTime(b['time_' + tt.id]) : ''));
      $('#baseFlag').val(b && !flagById(b.flag_type_id)?.is_pending ? b.flag_type_id : '');
    }
    // ďalší
    let after = !b, nx = null;
    for (const r of rows) {
      if (!after) { if (String(r.id) === String(baseId)) after = true; continue; }
      if (r.is_pending) { nx = r; break; }
    }
    $('#nextName').text(nx ? nx.team_display : '—');
  }

  function buildForms() {
    const $f = $('#fAttempt');
    $f.find('[name=team_id]').html(opt(L.teams));
    $f.find('[name=sex_type_id]').html(opt(L.sex));
    $f.find('[name=categ_type_id]').html(opt(L.categ));
    $f.find('[name=flag_type_id]').html(opt(L.flags.map(f => ({ id: f.id, text: f.code + ' – ' + f.text }))));
    L.time_types.forEach(tt => $('#mTimes').append(`<div class="flex-fill"><label class="form-label">${FS.esc(tt.code)} <small class="text-muted">${FS.esc(tt.name)}</small></label><input class="form-control time-cell" inputmode="decimal" name="time_${tt.id}" placeholder="0,00"></div>`));
    $f.find('select').each(function () { FS.select2($(this), { dropdownParent: $('#mAttempt'), allowClear: !this.required, placeholder: '' }); });

    const $b = $('#fBulk');
    $b.find('[name=team_ids]').html(opt(L.teams, false));
    $b.find('[name=sex_type_id]').html(opt(L.sex));
    $b.find('[name=categ_type_id]').html(opt(L.categ));
    $b.find('select').each(function () { FS.select2($(this), { dropdownParent: $('#mBulk'), allowClear: !this.multiple, placeholder: '', closeOnSelect: !this.multiple }); });
    // zachovaj poradie výberu
    $b.find('[name=team_ids]').on('select2:select', function (e) {
      const $o = $(this).find(`option[value="${e.params.data.id}"]`); $o.detach(); $(this).append($o).trigger('change');
    });

    let editId = null;
    const mA = new bootstrap.Modal('#mAttempt');
    window.openAttempt = openAttempt;
    function openAttempt(r) {
      editId = r ? r.id : null;
      const last = rows[rows.length - 1];
      $f.find('[name=team_id]').val(r ? r.team_id : '').trigger('change');
      $f.find('[name=team_label]').val(r ? r.team_label : '');
      $f.find('[name=sex_type_id]').val(r ? r.sex_type_id : (last ? last.sex_type_id : '')).trigger('change');
      $f.find('[name=categ_type_id]').val(r ? r.categ_type_id : (last ? last.categ_type_id : '')).trigger('change');
      $f.find('[name=is_competitive]').prop('checked', r ? !!r.is_competitive : true);
      $f.find('[name=is_paid]').prop('checked', r ? !!Number(r.is_paid) : false);
      $f.find('[name=is_league]').prop('checked', r ? !!r.is_league : (EV.league && last ? !!last.is_league : false));
      $f.find('[name=is_league]').closest('.col-6').toggle(EV.league);
      L.time_types.forEach(tt => $f.find(`[name=time_${tt.id}]`).val(r && r['time_' + tt.id] !== null ? FS.fmtTime(r['time_' + tt.id]) : ''));
      $f.find('[name=flag_type_id]').val(r ? r.flag_type_id : '').trigger('change');
      $f.find('[name=note]').val(r ? r.note : '');
      $('#mAttempt .modal-title').text(r ? 'Upraviť pokus' : 'Nový pokus');
      mA.show();
    }
    $f.on('submit', async (e) => {
      e.preventDefault();
      const data = {};
      $f.serializeArray().forEach(x => data[x.name] = x.value);
      data.is_competitive = $f.find('[name=is_competitive]').is(':checked') ? 1 : 0;
      data.is_league = $f.find('[name=is_league]').is(':checked') ? 1 : 0;
      data.is_paid = $f.find('[name=is_paid]').is(':checked') ? 1 : 0;
      try { await FS.api('attempt_save', { id: editId, event_id: EV.id, data }); mA.hide(); FS.toast('Uložené'); dt.ajax.reload(null, false); } catch (err) { FS.err(err); }
    });
    $('#btnAdd').on('click', () => openAttempt(null));

    const mB = new bootstrap.Modal('#mBulk');
    $('#btnBulk').on('click', () => { $b.find('[name=team_ids]').val(null).trigger('change'); mB.show(); });
    $b.on('submit', async (e) => {
      e.preventDefault();
      try {
        const r = await FS.api('attempts_bulk_add', {
          event_id: EV.id, team_ids: $b.find('[name=team_ids]').val(),
          sex_type_id: $b.find('[name=sex_type_id]').val(), categ_type_id: $b.find('[name=categ_type_id]').val(),
          is_competitive: $b.find('[name=is_competitive]').is(':checked') ? 1 : 0, is_league: $b.find('[name=is_league]').is(':checked') ? 1 : 0,
        });
        mB.hide(); FS.toast('Pridané: ' + r.count); dt.ajax.reload(null, false);
      } catch (err) { FS.err(err); }
    });

    // základňa
    $('#baseForm').on('submit', async (e) => {
      e.preventDefault();
      if (!baseId) return;
      const b = rows.find(r => String(r.id) === String(baseId));
      const data = { team_id: b.team_id, team_label: b.team_label, sex_type_id: b.sex_type_id, categ_type_id: b.categ_type_id, is_competitive: b.is_competitive, is_paid: b.is_paid, is_league: b.is_league, note: b.note, flag_type_id: $('#baseFlag').val() };
      $('#baseTimes input').each(function () { data['time_' + this.dataset.tt] = this.value; });
      try {
        await FS.api('attempt_save', { id: baseId, event_id: EV.id, data });
        // družstvo ostáva na základni – ďalšie sa posunie až tlačidlom „Ďalší na základňu“
        FS.toast('Čas zapísaný');
        if (document.activeElement) document.activeElement.blur();
        dt.ajax.reload(null, false);
      } catch (err) { FS.err(err); }
    });
    $('#btnNext').on('click', async () => { try { await FS.api('base_next', { event_id: EV.id }); dt.ajax.reload(null, false); } catch (e) { FS.err(e); } });
  }

  function openAttempt(r) { window.openAttempt(r); }
  return { init };
})();
