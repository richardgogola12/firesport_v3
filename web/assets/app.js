/* Firesport v3 – spoločný JS */
(function () {
  'use strict';
  const FS = window.FS = {};

  FS.csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
  FS.isApp = () => typeof window.FSAndroid !== 'undefined';

  FS.api = async function (action, data = {}, method = 'POST') {
    let url = 'api.php?action=' + encodeURIComponent(action);
    const opt = { method, headers: { 'X-CSRF-Token': FS.csrf() }, credentials: 'same-origin' };
    if (method === 'GET') {
      const qs = new URLSearchParams(data).toString();
      if (qs) url += '&' + qs;
    } else {
      opt.headers['Content-Type'] = 'application/json';
      opt.body = JSON.stringify(data);
    }
    const r = await fetch(url, opt);
    let j;
    try { j = await r.json(); } catch (e) { throw new Error('Neplatná odpoveď servera (' + r.status + ')'); }
    if (!r.ok || j.ok === false) {
      if (r.status === 401 && !['login', 'wa_login_verify', 'device_login'].includes(action)) {
        location.href = 'login.php?next=' + encodeURIComponent(location.pathname + location.search);
      }
      throw new Error(j.error || ('Chyba ' + r.status));
    }
    return j;
  };

  FS.esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  FS.toast = function (msg, type = 'success') {
    const el = document.createElement('div');
    el.className = 'toast align-items-center text-bg-' + type + ' border-0';
    el.setAttribute('role', 'alert');
    el.innerHTML = '<div class="d-flex"><div class="toast-body"></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>';
    el.querySelector('.toast-body').textContent = msg;
    document.getElementById('toasts').appendChild(el);
    const t = new bootstrap.Toast(el, { delay: type === 'danger' ? 6000 : 2500 });
    el.addEventListener('hidden.bs.toast', () => el.remove());
    t.show();
  };
  FS.err = (e) => FS.toast(e.message || String(e), 'danger');

  FS.confirm = function (text) {
    return new Promise(resolve => {
      const m = document.getElementById('confirmModal');
      document.getElementById('confirmText').textContent = text;
      const modal = bootstrap.Modal.getOrCreateInstance(m);
      let res = false;
      const ok = document.getElementById('confirmOk');
      const onOk = () => { res = true; modal.hide(); };
      ok.addEventListener('click', onOk, { once: true });
      m.addEventListener('hidden.bs.modal', () => { ok.removeEventListener('click', onOk); resolve(res); }, { once: true });
      modal.show();
    });
  };

  FS.fmtTime = (v) => (v === null || v === undefined || v === '') ? '' : Number(v).toFixed(2).replace('.', ',');

  FS.dtLang = {
    emptyTable: 'Žiadne záznamy', info: '_START_–_END_ z _TOTAL_', infoEmpty: '0 záznamov', infoFiltered: '(z _MAX_)',
    lengthMenu: '_MENU_ na stránku', loadingRecords: 'Načítavam…', processing: 'Spracúvam…', search: '', searchPlaceholder: 'Hľadať…',
    zeroRecords: 'Nič sa nenašlo', paginate: { first: '«', last: '»', next: '›', previous: '‹' }
  };

  FS.select2 = function ($el, opts = {}) {
    return $el.select2(Object.assign({ theme: 'bootstrap-5', width: '100%', language: { noResults: () => 'Nič sa nenašlo' } }, opts));
  };

  /* ---------- Inline edit ---------- */
  // field: {type: text|int|number|time|select|bool|date, options:[{id,text}]}
  FS.inlineEdit = function (cell, field, value, onSave) {
    const $cell = $(cell);
    if ($cell.find('.inline-editor').length) return;
    const orig = $cell.html();
    let $inp;
    if (field.type === 'select') {
      $inp = $('<select class="form-select form-select-sm inline-editor"></select>');
      if (!field.required) $inp.append('<option value=""></option>');
      (field.options || []).forEach(o => $inp.append($('<option>').val(o.id).text(o.text)));
      $inp.val(value ?? '');
    } else if (field.type === 'bool') {
      onSave(value ? 0 : 1);
      return;
    } else {
      const type = field.type === 'date' ? 'date' : (field.type === 'time_of_day' ? 'time' : 'text');
      $inp = $('<input class="form-control form-control-sm inline-editor">').attr('type', type).val(value ?? '');
      if (['int', 'number', 'time'].includes(field.type)) $inp.attr('inputmode', 'decimal');
    }
    $cell.html('').append($inp);
    let done = false;
    const finish = (save) => {
      if (done) return; done = true;
      const nv = $inp.val();
      if (field.type === 'select' && $inp.data('select2')) $inp.select2('destroy');
      if (!save || String(nv) === String(value ?? '')) { $cell.html(orig); return; }
      $cell.html('<span class="spinner-border spinner-border-sm"></span>');
      Promise.resolve(onSave(nv)).catch(e => { FS.err(e); $cell.html(orig); });
    };
    if (field.type === 'select') {
      FS.select2($inp, { dropdownParent: $cell.closest('.modal').length ? $cell.closest('.modal') : $(document.body) });
      $inp.on('select2:select select2:clear', () => finish(true));
      $inp.on('select2:close', () => setTimeout(() => finish(false), 150));
      $inp.select2('open');
    } else {
      $inp.trigger('focus').trigger('select');
      $inp.on('keydown', e => {
        if (e.key === 'Enter') { e.preventDefault(); finish(true); }
        if (e.key === 'Escape') { e.preventDefault(); finish(false); }
        if (e.key === 'Tab') { finish(true); }
      });
      $inp.on('blur', () => finish(true));
    }
  };

  /* ---------- Generický CRUD (číselníky, udalosti) ---------- */
  FS.crud = async function (wrap, entity, opts = {}) {
    const def = (await FS.api('entity_def', { entity }, 'GET')).def;
    const $wrap = $(wrap);
    const listFields = def.fields.filter(f => f.list);
    const $table = $('<table class="table table-sm table-hover align-middle w-100"></table>');
    const $head = $('<thead><tr></tr></thead>');
    listFields.forEach(f => $head.find('tr').append($('<th>').text(f.label)));
    $head.find('tr').append('<th class="text-end no-sort">Akcie</th>');
    $table.append($head);
    $wrap.html('').append(
      $('<div class="d-flex gap-2 mb-2 flex-wrap align-items-center"></div>')
        .append($('<h4 class="me-auto mb-0"></h4>').text(opts.title || def.title))
        .append('<button class="btn btn-fs btn-sm" data-act="add"><i class="bi bi-plus-lg"></i> Pridať</button>')
    ).append($('<div class="card card-body p-2 shadow-sm"></div>').append($table))
      .append('<div class="small text-muted mt-1"><i class="bi bi-info-circle"></i> Kliknutím na bunku ju upravíš priamo v tabuľke.</div>');

    const render = (f) => (data, type, row) => {
      if (type !== 'display') return f.type === 'select' ? row[f.name + '__label'] : data;
      if (f.type === 'bool') return data ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<i class="bi bi-circle text-muted"></i>';
      if (f.type === 'select') {
        if (f.name === 'color') return data ? `<span class="badge text-bg-${FS.esc(data)}">${FS.esc(row[f.name + '__label'])}</span>` : '';
        return FS.esc(row[f.name + '__label']);
      }
      if (f.type === 'date' && data) return FS.esc(new Date(data + 'T00:00:00').toLocaleDateString('sk-SK'));
      return FS.esc(data);
    };
    const columns = listFields.map(f => ({ data: f.name, render: render(f), className: f.readonly ? '' : 'editable', defaultContent: '' }));
    columns.push({
      data: null, orderable: false, className: 'text-end text-nowrap', render: (d, t, row) =>
        (opts.rowButtons ? opts.rowButtons(row) : '') +
        `<button class="btn btn-sm btn-outline-secondary" data-act="edit" title="Upraviť"><i class="bi bi-pencil"></i></button> ` +
        `<button class="btn btn-sm btn-outline-danger" data-act="del" title="Zmazať"><i class="bi bi-trash"></i></button>`
    });
    const dt = new DataTable($table[0], {
      ajax: { url: 'api.php?action=entity_list&entity=' + entity, dataSrc: 'data' },
      columns, language: FS.dtLang, pageLength: 25, responsive: true, order: opts.order || [],
      layout: { topStart: 'pageLength', topEnd: 'search' },
    });

    // inline edit
    $table.on('click', 'td.editable', function (e) {
      if ($(e.target).closest('.inline-editor, .select2').length) return;
      const cellIdx = dt.cell(this).index();
      if (!cellIdx) return;
      const f = listFields[cellIdx.column];
      const row = dt.row(this).data();
      FS.inlineEdit(this, f, row[f.name], async (val) => {
        await FS.api('entity_field', { entity, id: row.id, field: f.name, value: val });
        FS.toast('Uložené');
        dt.ajax.reload(null, false);
      });
    });

    // modal
    const $modal = $(`<div class="modal fade" tabindex="-1"><div class="modal-dialog modal-dialog-scrollable"><form class="modal-content" novalidate>
      <div class="modal-header"><h5 class="modal-title"></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body"></div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Zrušiť</button><button type="submit" class="btn btn-fs">Uložiť</button></div>
    </form></div></div>`).appendTo(document.body);
    const modal = new bootstrap.Modal($modal[0]);
    let editId = null;
    const openModal = (row) => {
      editId = row ? row.id : null;
      $modal.find('.modal-title').text((row ? 'Upraviť' : 'Nový záznam') + ' – ' + def.title);
      const $b = $modal.find('.modal-body').empty();
      def.fields.forEach(f => {
        if (f.readonly) return;
        const id = 'f_' + entity + '_' + f.name;
        const v = row ? row[f.name] : f.default;
        const $g = $('<div class="mb-3"></div>');
        if (f.type === 'bool') {
          $g.addClass('form-check form-switch').append(
            $('<input type="checkbox" class="form-check-input">').attr({ id, name: f.name }).prop('checked', !!Number(v)),
            $('<label class="form-check-label">').attr('for', id).text(f.label));
        } else {
          $g.append($('<label class="form-label">').attr('for', id).text(f.label + (f.required ? ' *' : '')));
          let $i;
          if (f.type === 'select') {
            $i = $('<select class="form-select">').attr({ id, name: f.name });
            $i.append('<option value=""></option>');
            f.options.forEach(o => $i.append($('<option>').val(o.id).text(o.text)));
          } else if (f.type === 'textarea') {
            $i = $('<textarea class="form-control" rows="3">').attr({ id, name: f.name });
          } else {
            const t = { date: 'date', time: 'time', password: 'password', int: 'number', number: 'text' }[f.type] || 'text';
            $i = $('<input class="form-control">').attr({ id, name: f.name, type: t, autocomplete: f.type === 'password' ? 'new-password' : 'off' });
            if (f.type === 'number') $i.attr('inputmode', 'decimal');
          }
          if (f.type !== 'password') $i.val(v ?? '');
          if (f.required) $i.prop('required', true);
          $g.append($i);
        }
        $b.append($g);
      });
      $b.find('select').each(function () { FS.select2($(this), { dropdownParent: $modal, allowClear: !this.required, placeholder: '' }); });
      modal.show();
      setTimeout(() => $b.find('input,select,textarea').first().trigger('focus'), 300);
    };
    $modal.find('form').on('submit', async (e) => {
      e.preventDefault();
      const data = {};
      def.fields.forEach(f => {
        if (f.readonly) return;
        const $i = $modal.find('[name="' + f.name + '"]');
        data[f.name] = f.type === 'bool' ? ($i.is(':checked') ? 1 : 0) : $i.val();
      });
      try {
        await FS.api('entity_save', { entity, id: editId, data });
        modal.hide();
        FS.toast('Uložené');
        dt.ajax.reload(null, false);
      } catch (err) { FS.err(err); }
    });

    $wrap.on('click', '[data-act="add"]', () => openModal(null));
    $table.on('click', '[data-act="edit"]', function () { openModal(dt.row($(this).closest('tr')).data()); });
    $table.on('click', '[data-act="del"]', async function () {
      const row = dt.row($(this).closest('tr')).data();
      if (!await FS.confirm('Naozaj zmazať tento záznam?')) return;
      try { await FS.api('entity_delete', { entity, id: row.id }); FS.toast('Zmazané'); dt.ajax.reload(null, false); } catch (err) { FS.err(err); }
    });
    return dt;
  };

  /* ---------- WebAuthn (odtlačok prsta) ---------- */
  const b64uToBuf = (s) => { s = s.replace(/-/g, '+').replace(/_/g, '/'); while (s.length % 4) s += '='; return Uint8Array.from(atob(s), c => c.charCodeAt(0)).buffer; };
  const bufToB64u = (b) => btoa(String.fromCharCode(...new Uint8Array(b))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  FS.webauthnSupported = () => !!(window.PublicKeyCredential && navigator.credentials);

  FS.webauthnRegister = async function (name) {
    const { options } = await FS.api('wa_reg_options');
    options.challenge = b64uToBuf(options.challenge);
    options.user.id = b64uToBuf(options.user.id);
    options.excludeCredentials = (options.excludeCredentials || []).map(c => ({ ...c, id: b64uToBuf(c.id) }));
    const cred = await navigator.credentials.create({ publicKey: options });
    await FS.api('wa_reg_verify', {
      name,
      credential: {
        id: cred.id,
        clientDataJSON: bufToB64u(cred.response.clientDataJSON),
        attestationObject: bufToB64u(cred.response.attestationObject),
      }
    });
  };

  FS.webauthnLogin = async function (username) {
    const { options } = await FS.api('wa_login_options', { username: username || '' });
    options.challenge = b64uToBuf(options.challenge);
    options.allowCredentials = (options.allowCredentials || []).map(c => ({ ...c, id: b64uToBuf(c.id) }));
    const a = await navigator.credentials.get({ publicKey: options });
    return FS.api('wa_login_verify', {
      credential: {
        id: a.id,
        clientDataJSON: bufToB64u(a.response.clientDataJSON),
        authenticatorData: bufToB64u(a.response.authenticatorData),
        signature: bufToB64u(a.response.signature),
      }
    });
  };

  /* ---------- Android aplikácia: položka Nastavenia aplikácie ---------- */
  $(function () {
    if (!FS.isApp() || !window.FSAndroid.openSettings) return;
    const $li = $('<li class="nav-item"><a class="nav-link" href="#"><i class="bi bi-phone"></i> Nastavenia aplikácie</a></li>');
    $li.find('a').on('click', (e) => { e.preventDefault(); window.FSAndroid.openSettings(); });
    $('#nav .navbar-nav').last().append($li);
    if (!$('#nav').length) $('.login-wrap').append($('<div class="text-center mt-2"></div>').append($li.find('a').addClass('small text-muted')));
  });

  /* ---------- odhlásenie ---------- */
  $(document).on('click', '#btnLogout', async (e) => {
    e.preventDefault();
    try { await FS.api('logout'); } catch (err) { }
    if (FS.isApp() && window.FSAndroid.onLogout) window.FSAndroid.onLogout();
    location.href = 'login.php';
  });
})();
