/* Firesport v3 – spoločný JS */
(function () {
  'use strict';
  const FS = window.FS = {};

  FS.uid = () => document.querySelector('meta[name="fs-uid"]')?.content || '0';
  FS.csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

  /* Ochrana pred dvojitým odoslaním: rovnaká zmena (akcia + dáta), ktorá ešte beží, sa nepošle druhýkrát –
     dvojklik na „Uložiť“ / „Zapísať“ vráti ten istý výsledok. Počas zápisu je tlačidlo, ktoré ho spustilo, vypnuté. */
  const pending = new Map();
  FS.api = function (action, data = {}, method = 'POST') {
    if (method === 'GET') return apiCall(action, data, method);
    const key = action + '|' + JSON.stringify(data);
    if (pending.has(key)) return pending.get(key);
    const btn = document.activeElement && document.activeElement.matches && document.activeElement.matches('button:not([disabled]),input[type=submit]:not([disabled])') ? document.activeElement : null;
    if (btn) btn.disabled = true;
    const pr = apiCall(action, data, method).finally(() => { pending.delete(key); if (btn) btn.disabled = false; });
    pending.set(key, pr);
    return pr;
  };
  const apiCall = async function (action, data = {}, method = 'POST') {
    let url = 'api.php?action=' + encodeURIComponent(action);
    const opt = { method, headers: { 'X-CSRF-Token': FS.csrf() }, credentials: 'same-origin' };
    if (method === 'GET') {
      const qs = new URLSearchParams(data).toString();
      if (qs) url += '&' + qs;
    } else {
      opt.headers['Content-Type'] = 'application/json';
      opt.body = JSON.stringify(data);
    }
    let r = await fetch(url, opt);
    if (r.status === 419 && action !== 'me' && !data.__retry) {
      // session vypršala a obnovila sa cez „Zapamätať si ma“ → nový CSRF token a ešte jeden pokus
      try {
        const me = await (await fetch('api.php?action=me', { credentials: 'same-origin' })).json();
        if (me.csrf) {
          let m = document.querySelector('meta[name="csrf-token"]'); if (m) m.content = me.csrf;
          opt.headers['X-CSRF-Token'] = me.csrf;
          r = await fetch(url, opt);
        }
      } catch (e) { }
    }
    let j;
    try { j = await r.json(); } catch (e) { throw new Error('Neplatná odpoveď servera (' + r.status + ')'); }
    if (!r.ok || j.ok === false) {
      if (r.status === 401 && !['login', 'wa_login_verify', 'register'].includes(action)) {
        location.href = 'login.php?next=' + encodeURIComponent(location.pathname + location.search);
      }
      const err = new Error(j.error || ('Chyba ' + r.status));
      err.data = j;
      throw err;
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
    thousands: ' ', decimal: ',', emptyTable: 'Žiadne záznamy', info: '_START_–_END_ z _TOTAL_', infoEmpty: '0 záznamov', infoFiltered: '(z _MAX_)',
    lengthMenu: '_MENU_ na stránku', loadingRecords: 'Načítavam…', processing: 'Spracúvam…', search: '', searchPlaceholder: 'Hľadať…',
    zeroRecords: 'Nič sa nenašlo', paginate: { first: '«', last: '»', next: '›', previous: '‹' }
  };

  /* ---------- Pamätanie nastavení tabuliek (DataTables state) ----------
   * Hľadanie, filtre v stĺpcoch, zoradenie, počet riadkov, strana a šírky stĺpcov.
   * Prihlásený: uloží sa k účtu na serveri (aj kópia v prehliadači), neprihlásený: iba v prehliadači.
   */
  FS.dtKey = (settings) => {
    const qs = new URLSearchParams(location.search);
    const page = (location.pathname.split('/').pop() || 'index.php').replace(/\.php$/, '');
    const extra = ['e', 'id'].filter(k => qs.get(k)).map(k => k + '=' + qs.get(k).replace(/[^\w-]/g, '')).join('&');
    return (page + (extra ? '?' + extra : '') + '#' + (settings.sTableId || 't')).slice(0, 120);
  };
  const dtLocal = (k) => { try { return JSON.parse(localStorage.getItem('fs3_dt_' + FS.uid() + '_' + k) || 'null'); } catch (e) { return null; } };
  const dtSaveTimers = {};
  const dtServerSave = (k, data) => fetch('api.php?action=ui_state_save', {
    method: 'POST', credentials: 'same-origin', keepalive: true,
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': FS.csrf() }, body: JSON.stringify({ key: k, state: data }),
  }).catch(() => {});
  const dtPending = {};
  window.addEventListener('pagehide', () => Object.keys(dtPending).forEach(k => { clearTimeout(dtSaveTimers[k]); dtServerSave(k, dtPending[k]); delete dtPending[k]; }));
  // uloží stav tabuľky (pohľad) – do prehliadača aj k účtu
  FS.dtSaveState = function (settings, data) {
    const k = FS.dtKey(settings);
    try { localStorage.setItem('fs3_dt_' + FS.uid() + '_' + k, JSON.stringify(data)); } catch (e) { }
    delete dtPending[k]; clearTimeout(dtSaveTimers[k]);
    return FS.csrf() ? dtServerSave(k, data) : Promise.resolve();
  };
  FS.dtStateReset = function (api) {
    const s = api.settings()[0], k = FS.dtKey(s);
    localStorage.removeItem('fs3_dt_' + FS.uid() + '_' + k);
    delete dtPending[k]; clearTimeout(dtSaveTimers[k]);
    s._fsNoSave = true;
    const done = () => location.reload();
    if (FS.csrf()) dtServerSave(k, null).then(done); else done();
  };
  if (window.DataTable) {
    Object.assign(DataTable.defaults, {
      stateSave: true, stateDuration: 0, deferRender: true, // deferRender: pri tisícoch riadkov sa vykreslí iba zobrazená strana
      pageLength: 10, lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, 'Všetko']], processing: true, searchDelay: 400,
      stateSaveCallback: function (settings, data) {
        if (settings._fsNoSave) return;
        const k = FS.dtKey(settings);
        try { localStorage.setItem('fs3_dt_' + FS.uid() + '_' + k, JSON.stringify(data)); } catch (e) { /* plné úložisko */ }
        if (!FS.csrf()) return;
        dtPending[k] = data;
        clearTimeout(dtSaveTimers[k]);
        dtSaveTimers[k] = setTimeout(() => { dtServerSave(k, dtPending[k]); delete dtPending[k]; }, 1200);
      },
      stateLoadCallback: function (settings, callback) {
        const k = FS.dtKey(settings), local = dtLocal(k);
        if (!FS.csrf()) return local;
        FS.api('ui_state_get', { key: k }, 'GET').then(r => callback(r.state || local)).catch(() => callback(local));
      },
    });

    // šírky stĺpcov sú súčasťou uloženého stavu
    // (udalosti stateSaveParams/stateLoadParams nebublajú – preto ako predvolené voľby)
    // fsV = verzia rozloženia stĺpcov – starší uložený stav (iné poradie stĺpcov) sa nepoužije
    const DT_STATE_V = 3;
    DataTable.defaults.stateSaveParams = function (settings, data) { data.fsW = settings._fsW || {}; data.fsV = DT_STATE_V; data.fsRng = settings._fsRngText || {}; (settings._fsSaveHooks || []).forEach(f => f(data)); };
    DataTable.defaults.stateLoadParams = function (settings, data) {
      if (data.fsV !== DT_STATE_V) return false;
      settings._fsW = Object.assign({}, data.fsW || {});
      settings._fsRngText = Object.assign({}, data.fsRng || {});
      settings._fsLoaded = data;
    };

    /* ---------- Zmena šírky stĺpcov ťahaním (myš aj dotyk) ---------- */
    const applyWidths = (api) => {
      const s = api.settings()[0];
      const wid = (s.sTableId || 't') + '_wrapper';
      let st = document.getElementById('fsw-' + wid);
      if (!st) { st = document.createElement('style'); st.id = 'fsw-' + wid; document.head.appendChild(st); }
      const W = s._fsW || {};
      // kľúč = pôvodný index stĺpca (nemení sa ani po presune stĺpcov)
      st.textContent = Object.keys(W).map(k => {
        const i = s.aoColumns.findIndex((c, ci) => String(c._crOriginalIdx ?? ci) === String(k));
        if (i < 0) return '';
        const vi = api.column(i).index('visible');
        if (vi === null || vi === undefined) return '';
        const sel = `#${CSS.escape(wid)} table > * > tr > :nth-child(${vi + 1})`;
        return `${sel}{width:${W[i]}px!important;min-width:${W[i]}px!important;max-width:${W[i]}px!important;white-space:normal!important;overflow-wrap:anywhere}`;
      }).join('\n');
    };
    FS._applyWidths = applyWidths;
    let fsResizing = false;
    document.addEventListener('click', (e) => { if (fsResizing) { e.stopPropagation(); e.preventDefault(); fsResizing = false; } }, true);
    $(document).on('init.dt', (e, settings) => {
      if (e.namespace !== 'dt') return;
      const api = new DataTable.Api(settings);
      settings._fsW = settings._fsW || {};
      applyWidths(api);
      api.columns().every(function (i) {
        const th = this.header();
        if (!th || th.querySelector('.dt-rsz')) return;
        const key = settings.aoColumns[i]._crOriginalIdx ?? i;
        th.classList.add('dt-rsz-th');
        const h = document.createElement('span');
        h.className = 'dt-rsz'; h.title = 'Ťahaním zmeníš šírku, dvojklikom vrátiš pôvodnú';
        th.appendChild(h);
        let x0 = 0, w0 = 0, raf = 0, moved = false;
        const move = (ev) => {
          const w = Math.max(36, Math.round(w0 + ev.clientX - x0));
          if (Math.abs(ev.clientX - x0) > 2) moved = true;
          settings._fsW[key] = w;
          cancelAnimationFrame(raf);
          raf = requestAnimationFrame(() => { applyWidths(api); api.columns.adjust(); });
        };
        const up = () => {
          h.releasePointerCapture && h.releasePointerCapture(h._pid);
          h.removeEventListener('pointermove', move); h.removeEventListener('pointerup', up); h.removeEventListener('pointercancel', up);
          document.body.classList.remove('dt-resizing');
          if (moved) { fsResizing = true; setTimeout(() => { fsResizing = false; }, 300); api.state.save(); }
        };
        h.addEventListener('pointerdown', (ev) => {
          ev.preventDefault(); ev.stopPropagation();
          x0 = ev.clientX; w0 = th.getBoundingClientRect().width; moved = false;
          h._pid = ev.pointerId; h.setPointerCapture && h.setPointerCapture(ev.pointerId);
          document.body.classList.add('dt-resizing');
          h.addEventListener('pointermove', move); h.addEventListener('pointerup', up); h.addEventListener('pointercancel', up);
        });
        h.addEventListener('click', (ev) => ev.stopPropagation());
        // ťahanie úchytky nesmie spustiť presun stĺpca (ColReorder) ani zoradenie
        ['mousedown', 'touchstart'].forEach(t => h.addEventListener(t, (ev) => ev.stopPropagation(), { passive: true }));
        h.addEventListener('dblclick', (ev) => {
          ev.stopPropagation(); delete settings._fsW[key];
          applyWidths(api); api.columns.adjust(); api.state.save();
        });
      });
      // tlačidlo „pôvodné nastavenie tabuľky“
      const $search = $(api.table().container()).find('.dt-search').first();
      if ($search.length && !$search.find('.dt-reset').length) {
        $('<button type="button" class="btn btn-sm btn-light ms-2 dt-reset" title="Pôvodné nastavenie tabuľky (zruší uložené filtre, zoradenie a šírky)"><i class="bi bi-arrow-counterclockwise"></i></button>')
          .on('click', async () => { if (await FS.confirm('Vrátiť túto tabuľku do pôvodného stavu? Zrušia sa uložené filtre, zoradenie a šírky stĺpcov.')) FS.dtStateReset(api); })
          .appendTo($search);
      }
      setTimeout(() => api.columns.adjust(), 0);
    });
  }

  // Rozbaľovacie menu v tabuľke s vodorovným posunom by sa orezalo – Popper preto
  // umiestňuje menu "fixed" (vykreslí sa nad tabuľkou, nie vnútri posúvanej oblasti).
  if (window.bootstrap && bootstrap.Dropdown) bootstrap.Dropdown.Default.popperConfig = (c) => Object.assign({}, c, { strategy: 'fixed' });

  FS.select2 = function ($el, opts = {}) {
    return $el.select2(Object.assign({ theme: 'bootstrap-5', width: '100%', language: { noResults: () => 'Nič sa nenašlo' } }, opts));
  };

  // Hlavný výber v hlavičke stránky (družstvo, liga): plná šírka, dropdown aspoň 320 px,
  // dlhé názvy sa zalomia, doplnkový text (data-sub, napr. obec) sivo a aj podľa neho sa hľadá.
  FS.pickSelect = function (sel, placeholder) {
    const norm = (x) => String(x || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const tpl = (o) => {
      if (!o.id || !o.element) return o.text;
      const sub = o.element.dataset.sub;
      const $r = $('<span class="pick-opt"></span>').append($('<span class="po-name"></span>').text(o.text));
      if (sub) $r.append($('<span class="po-sub"></span>').text(sub));
      return $r;
    };
    return FS.select2($(sel), {
      placeholder, dropdownCssClass: 'pick-dd', templateResult: tpl,
      matcher: (params, o) => {
        const term = norm(params.term).trim();
        if (!term || !o.id) return term ? null : o;
        const hay = norm(o.text + ' ' + (o.element && o.element.dataset.sub || ''));
        return term.split(/\s+/).every(w => hay.includes(w)) ? o : null;
      },
    });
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

  /* ---------- Filtre nad stĺpcami ---------- */
  // specs: pole (rovnaké poradie ako stĺpce) – null = bez filtra, {type:'text'|'select'|'bool'|'date', options:[{id,text}]}
  const reEsc = (v) => String(v).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  /* ---------- Serverové tabuľky ---------- */
  FS.dtServer = (dt) => !!(dt.settings()[0].oFeatures || {}).bServerSide;
  // všetky riadky zodpovedajúce aktuálnemu hľadaniu a filtrom (zo servera, nie iba načítaná strana)
  FS.dtFetchAll = async function (dt) {
    if (!FS.dtServer(dt)) return dt.rows({ search: 'applied' }).data().toArray();
    const s = dt.settings()[0];
    const p = Object.assign({}, dt.ajax.params() || {}, { start: 0, length: -1, draw: 0 });
    const aj = s.ajax || {};
    if (typeof aj.data === 'function') { const r = aj.data(p); if (r && typeof r === 'object') Object.assign(p, r); }
    const url = typeof aj === 'string' ? aj : aj.url;
    const r = await fetch(url + (url.includes('?') ? '&' : '?') + $.param(p), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    const j = await r.json();
    if (!r.ok || j.error) throw new Error(j.error || 'Chyba servera');
    return j.data || [];
  };

  /* Rozsah vo filtri: „a..b“, „a - b“, „>a“, „<=b“ – čísla (15,30) aj dátumy (1. 6. 2026, rok 2025) */
  FS.parseNum = (v) => { const x = String(v ?? '').replace(/\s/g, '').replace(',', '.'); return x !== '' && isFinite(x) ? parseFloat(x) : null; };
  FS.parseDate = (v, isMax) => {
    v = String(v ?? '').trim(); let m;
    if ((m = v.match(/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})/))) return `${m[3]}-${m[2].padStart(2, '0')}-${m[1].padStart(2, '0')}`;
    if ((m = v.match(/^(\d{4})-(\d{2})-(\d{2})/))) return m[0];
    if (/^\d{4}$/.test(v)) return v + (isMax ? '-12-31' : '-01-01');
    return null;
  };
  FS.parseRange = (v, type) => {
    v = String(v || '').trim(); if (!v) return null;
    const conv = (x, isMax) => type === 'date' ? FS.parseDate(x, isMax) : FS.parseNum(x);
    let m = v.match(/^(>=|<=|>|<)\s*(.+)$/);
    if (m) { const x = conv(m[2], m[1][0] === '<'); if (x === null) return null; return m[1][0] === '>' ? [x, null, m[1] === '>=', true] : [null, x, true, m[1] === '<=']; }
    let p = v.split(/\s*(?:\.\.|–|—|\s-\s)\s*/);
    if (p.length !== 2 && type !== 'date') p = v.split(/\s*-\s*/);
    if (p.length !== 2) return null;
    const a = p[0] === '' ? null : conv(p[0], false), b = p[1] === '' ? null : conv(p[1], true);
    if ((p[0] !== '' && a === null) || (p[1] !== '' && b === null) || (a === null && b === null)) return null;
    return [a, b, true, true];
  };
  const inRange = (x, r) => x !== null && x !== '' && !(r[0] !== null && (r[2] ? x < r[0] : x <= r[0])) && !(r[1] !== null && (r[3] ? x > r[1] : x >= r[1]));
  // lokálne (neserverové) tabuľky: filter od–do cez vlastnú funkciu
  if (window.DataTable) DataTable.ext.search.push(function (settings, data, idx) {
    const R = settings._fsRanges; if (!R) return true;
    for (const [i, rg] of R) {
      const ci = settings.aoColumns.indexOf(i); if (ci < 0) continue;
      const raw = data[ci];
      const x = rg.type === 'date' ? FS.parseDate(raw) : FS.parseNum(String(raw).replace(/[^\d,.\-]/g, ''));
      if (!inRange(x, rg.r)) return false;
    }
    return true;
  });

  FS.columnFilters = function (dt, specs) {
    const S = dt.settings()[0];
    const srv = FS.dtServer(dt);
    const $thead = $(dt.table().header());
    const $tr = $('<tr class="dt-filters"></tr>');
    const cells = new Map(); // nastavenia stĺpca → bunka filtra (stabilné aj po presune stĺpcov)
    S._fsRanges = S._fsRanges || new Map();
    S._fsRngText = S._fsRngText || {};
    const idxOf = (co) => S.aoColumns.indexOf(co);
    const origOf = (co, i) => co._crOriginalIdx ?? i;
    const tip = 'Text, alebo rozsah: 15..16, 1. 6. 2026 - 31. 8. 2026, >16, <=15,5';
    S.aoColumns.forEach((co, i) => {
      const sp = specs[origOf(co, i)];
      const $th = $('<th></th>');
      cells.set(co, $th);
      co._fsFlt = sp || null;
      if (sp) {
        let $el;
        if (sp.type === 'select' || sp.type === 'bool') {
          // viacnásobný výber (zaškrtávacie políčka)
          const opts = (sp.type === 'bool' ? [{ id: '1', text: 'Áno' }, { id: '0', text: 'Nie' }] : (sp.options || []))
            .map(o => ({ v: String(sp.type === 'bool' ? o.id : (srv ? (o.id ?? o.text) : o.text)), text: o.text }));
          $el = $(`<div class="dropdown dt-msel"><button type="button" class="form-select form-select-sm text-start text-truncate" data-bs-toggle="dropdown" data-bs-auto-close="outside">Všetko</button>
            <div class="dropdown-menu p-2 shadow-sm dt-msel-menu"><div class="dt-msel-list"></div><div class="mt-2 border-top pt-2"><button type="button" class="btn btn-sm btn-light w-100" data-none><i class="bi bi-x-lg"></i> Zrušiť filter</button></div></div></div>`);
          const $list = $el.find('.dt-msel-list'), $menu = $el.find('.dt-msel-menu');
          // menu sa počas zobrazenia presunie do <body> – inak by ho prekrývala posúvaná časť tabuľky
          $el.on('show.bs.dropdown', () => $menu.appendTo(document.body)).on('hidden.bs.dropdown', () => $menu.appendTo($el));
          if (opts.length > 8) $list.before('<input type="search" class="form-control form-control-sm mb-2" placeholder="Hľadať…">');
          opts.forEach((o, k) => $list.append($('<label class="dropdown-item d-flex align-items-center gap-2 small"></label>')
            .append($('<input type="checkbox" class="form-check-input m-0">').val(o.v), $('<span></span>').text(o.text))));
          const apply = () => {
            const vals = $list.find('input:checked').map((k, x) => x.value).get();
            const txt = $list.find('input:checked').map((k, x) => $(x).next().text()).get();
            $el.find('[data-bs-toggle]').text(!vals.length ? 'Všetko' : (vals.length === 1 ? txt[0] : vals.length + ' vybrané')).toggleClass('dt-flt-on', !!vals.length);
            const col = dt.column(idxOf(co));
            if (srv) col.search(vals.join('|')).draw();
            else col.search(vals.length ? '^(' + vals.map(reEsc).join('|') + ')$' : '', true, false).draw();
          };
          $menu.on('change', 'input[type=checkbox]', apply);
          $menu.on('click', '[data-none]', () => { $list.find('input').prop('checked', false); apply(); bootstrap.Dropdown.getOrCreateInstance($el.find('[data-bs-toggle]')[0]).hide(); });
          $menu.on('click mousedown keydown', e => e.stopPropagation());
          $menu.on('input', 'input[type=search]', function () { const q = this.value.toLowerCase(); $list.children().each(function () { $(this).toggleClass('d-none', !$(this).text().toLowerCase().includes(q)); }); });
          $el.data('fsSet', (v) => {
            // obnova z uloženého stavu: serverová hodnota „a|b“, lokálna „^(a|b)$“
            let parts = String(v || '');
            if (!srv) parts = parts.replace(/^\^\(?/, '').replace(/\)?\$$/, '');
            const set = new Set(srv ? parts.split('|') : parts.split(/(?<!\\)\|/).map(x => x.replace(/\\(.)/g, '$1')));
            $list.find('input').each(function () { this.checked = !!v && this.value.split('|').every(x => set.has(x)); });
            const txt = $list.find('input:checked').map((k, x) => $(x).next().text()).get();
            $el.find('[data-bs-toggle]').text(!txt.length ? 'Všetko' : (txt.length === 1 ? txt[0] : txt.length + ' vybrané')).toggleClass('dt-flt-on', !!txt.length);
          });
        } else {
          const rtype = sp.type === 'date' ? 'date' : 'num';
          $el = $('<input class="form-control form-control-sm" placeholder="Filter…">').attr({ type: 'search', title: tip });
          let tmr;
          $el.on('input', function () {
            clearTimeout(tmr); const v = this.value;
            $(this).toggleClass('dt-flt-on', !!v);
            tmr = setTimeout(() => {
              const col = dt.column(idxOf(co));
              const rg = !srv && FS.parseRange(v, rtype);
              if (rg) { S._fsRanges.set(co, { r: rg, type: rtype }); S._fsRngText[origOf(co, idxOf(co))] = v; col.search(''); }
              else { S._fsRanges.delete(co); delete S._fsRngText[origOf(co, idxOf(co))]; col.search(v); }
              dt.draw();
            }, srv ? 400 : 200);
          });
          $el.data('fsSet', (v) => { $el.val(v || '').toggleClass('dt-flt-on', !!v); });
        }
        $el.on('click mousedown keydown', e => e.stopPropagation());
        $th.append($el);
      }
      $tr.append($th);
    });
    $thead.append($tr);
    // obnov hodnoty filtrov z uloženého stavu tabuľky
    const fill = () => {
      cells.forEach(($th, co) => {
        if (!co._fsFlt) return;
        const ci = idxOf(co), set = $th.children().first().data('fsSet');
        const rt = S._fsRngText[origOf(co, ci)];
        if (rt && !srv) { const rg = FS.parseRange(rt, co._fsFlt.type === 'date' ? 'date' : 'num'); if (rg) S._fsRanges.set(co, { r: rg, type: co._fsFlt.type === 'date' ? 'date' : 'num' }); set && set(rt); return; }
        set && set(dt.column(ci).search() || '');
      });
      const st = dt.state.loaded();
      if (st && st.fsFlt === false) { $tr.addClass('d-none'); $btn.removeClass('active'); }
      if (S._fsRanges.size) dt.draw(false);
    };
    dt.on('stateSaveParams', (e, s, data) => { data.fsFlt = !$tr.hasClass('d-none'); });
    const sync = () => cells.forEach(($th, co) => { const ci = idxOf(co); $th.toggle(ci >= 0 && dt.column(ci).visible()); });
    dt.on('column-visibility', () => setTimeout(sync, 0));
    // po presune stĺpcov preusporiadaj aj riadok filtrov
    dt.on('columns-reordered', () => { S.aoColumns.forEach(co => { const $c = cells.get(co); if ($c) $tr.append($c); }); sync(); });
    setTimeout(sync, 0);
    const $btn = $('<button type="button" class="btn btn-sm btn-light ms-2" title="Filtre stĺpcov"><i class="bi bi-funnel"></i></button>');
    $btn.on('click', () => { $tr.toggleClass('d-none'); $btn.toggleClass('active'); });
    $btn.on('click', () => dt.state.save());
    $(dt.table().container()).find('.dt-search').append($btn);
    fill(); dt.on('init', fill);
    return $tr;
  };

  /* ---------- Lazy načítanie skriptov ---------- */
  const loaded = {};
  FS.loadScript = (src) => loaded[src] || (loaded[src] = new Promise((res, rej) => {
    const s = document.createElement('script'); s.src = src; s.onload = res; s.onerror = () => { delete loaded[src]; rej(new Error('Nepodarilo sa načítať ' + src)); };
    document.head.appendChild(s);
  }));

  /* ---------- Exporty DataTables ---------- */
  const stripHtml = (v) => {
    if (v === null || v === undefined) return '';
    const s = String(v);
    if (s.indexOf('<') < 0) return s;
    // DOMParser vytvorí neaktívny dokument – nespustí skripty ani nenačíta obrázky (ochrana pred XSS v exporte)
    const d = new DOMParser().parseFromString('<div>' + s + '</div>', 'text/html').body;
    if (!d.textContent.trim()) {
      if (d.querySelector('.bi-check-circle-fill,.bi-check-square-fill,.bi-trophy-fill')) return 'áno';
      if (d.querySelector('.bi-circle,.bi-square,.bi-dash')) return 'nie';
    }
    return d.textContent.trim();
  };
  FS.exportButtons = function (title) {
    const fname = () => (title || 'export').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^\w-]+/g, '_') + '_' + new Date().toISOString().slice(0, 10);
    // exportujú sa iba zobrazené stĺpce (skryté v menu tabuľky sa vynechajú)
    // desatinné čísla: v zobrazení „13,50“ (čas), z DB „17.00“ – do Excelu ako skutočné číslo, inde so slovenskou čiarkou
    const numFix = (txt, dot) => {
      const t = String(txt ?? '').trim();
      const m = /^(-?)(\d+)(?:[.,](\d+))?$/.exec(t);
      if (!m || (m[2].length > 1 && m[2][0] === '0' && !m[3])) return t; // nie číslo alebo kód s nulou na začiatku (zachovať)
      const dec = m[3] && /[1-9]/.test(m[3]) ? m[3] : '';
      return m[1] + m[2] + (dec ? (dot ? '.' : ',') + dec : '');
    };
    const eo = { columns: ':visible:not(.no-export)', orthogonal: 'export', format: { body: (d) => numFix(stripHtml(d), false), header: (d) => stripHtml(d) } };
    // Excel: bodka → DataTables zapíše číslo (nie text „13,50“, ktorý by sa zmenil na 1350); 2 desatinné miesta → formát #,##0.00
    const eoXls = Object.assign({}, eo, { format: { body: (d) => { const v = numFix(stripHtml(d), true); return /^-?\d+\.\d$/.test(v) ? v + '0' : v; }, header: (d) => stripHtml(d) } });
    const base = { exportOptions: eo, title: title || '', filename: fname };
    // pri serverovej tabuľke sa pred exportom načíta celý filter (všetky strany), potom sa vráti pôvodné stránkovanie
    const srv = (inner) => function (e, dt, node, config, cb) {
      const self = this, done = cb || (() => {});
      // „iba vybrané riadky“ – vybrané políčkami v stĺpci akcií
      const S = dt.settings()[0], bulk = S._fsBulk;
      const onlySel = !!(S._fsExpSel && bulk && bulk.sel.size);
      config.exportOptions = Object.assign({}, config.exportOptions || eo, { rows: onlySel ? (idx, data) => bulk.sel.has(String(data.id)) : undefined });
      const run = () => inner.call(self, e, dt, node, config, done);
      if (!FS.dtServer(dt) || dt.page.len() === -1) return run();
      const len = dt.page.len(), page = dt.page();
      dt.one('draw', () => { Promise.resolve().then(run).catch(FS.err).finally(() => setTimeout(() => { dt.page.len(len); dt.page(page).draw('page'); }, 50)); });
      dt.page.len(-1).draw('page');
    };
    const ext = (name) => srv(function (e, dt, node, config, cb) { return DataTable.ext.buttons[name].action.call(this, e, dt, node, config, cb); });
    return [{
      extend: 'collection', text: '<i class="bi bi-download"></i> <span class="d-none d-sm-inline">Export</span>', className: 'btn-light btn-sm', autoClose: true,
      init: (dt, node) => $(node).removeClass('btn-secondary'),
      buttons: [
        {
          text: '<i class="bi bi-square me-2"></i>Iba vybrané riadky', className: 'buttons-onlysel',
          init: (dt, node) => { const S = dt.settings()[0]; if (!S._fsBulk && !dt.settings()[0].oInit.fsBulk) $(node).addClass('d-none'); },
          action: function (e, dt, node) {
            const S = dt.settings()[0]; S._fsExpSel = !S._fsExpSel;
            const n = S._fsBulk ? S._fsBulk.sel.size : 0;
            $(node).html(`<i class="bi bi-${S._fsExpSel ? 'check-square-fill text-fs' : 'square'} me-2"></i>Iba vybrané riadky` + (S._fsExpSel ? ` (${n})` : ''));
            FS.toast(S._fsExpSel ? (n ? `Exportujú sa iba vybrané riadky (${n})` : 'Najprv vyber riadky políčkami v stĺpci akcií') : 'Exportujú sa všetky riadky filtra');
          },
        },
        Object.assign({ extend: 'copyHtml5', text: '<i class="bi bi-clipboard me-2"></i>Kopírovať', action: ext('copyHtml5') }, base),
        Object.assign({ extend: 'csvHtml5', text: '<i class="bi bi-filetype-csv me-2"></i>CSV', bom: true, fieldSeparator: ';', action: ext('csvHtml5') }, base),
        Object.assign({ extend: 'excelHtml5', text: '<i class="bi bi-file-earmark-excel me-2"></i>Excel (xlsx)', action: ext('excelHtml5') }, base, { exportOptions: eoXls, title: '', sheetName: (title || 'Export').slice(0, 31) }),
        Object.assign({
          text: '<i class="bi bi-file-earmark-pdf me-2"></i>PDF', className: 'buttons-pdf',
          action: async function (e, dt, node, config, cb) {
            try {
              await FS.loadScript('assets/vendor/pdfmake.min.js');
              await FS.loadScript('assets/vendor/vfs_fonts.js');
              const pdf = DataTable.ext.buttons.pdfHtml5;
              const c = Object.assign({}, pdf, base, { orientation: 'landscape', pageSize: 'A4', extension: '.pdf', download: 'download', header: true, footer: false, customize: null, messageTop: '*', messageBottom: '*' });
              srv(function () { pdf.action.call(this, e, dt, node, c, cb || (() => {})); }).call(this, e, dt, node, config, cb);
            } catch (err) { FS.err(err); }
          }
        }, base),
        Object.assign({ extend: 'print', text: '<i class="bi bi-printer me-2"></i>Tlačiť', action: ext('print') }, base),
      ]
    }];
  };

  /* ---------- História zmien ---------- */
  FS.auditActions = { create: ['Pridanie', 'success', 'plus-circle'], update: ['Úprava', 'primary', 'pencil'], delete: ['Zmazanie', 'danger', 'trash'],
    reorder: ['Poradie', 'secondary', 'arrow-down-up'], base: ['Základňa', 'warning', 'geo-fill'], config: ['Nastavenie', 'info', 'sliders'],
    editor_add: ['Zapisovateľ +', 'success', 'person-plus'], editor_remove: ['Zapisovateľ −', 'danger', 'person-dash'], backup: ['Záloha', 'dark', 'database'], reset: ['Úplný reštart', 'danger', 'arrow-counterclockwise'], export: ['Export', 'info', 'download'] };
  FS.auditBadge = (a) => { const x = FS.auditActions[a] || [a, 'secondary', 'dot']; return `<span class="badge rounded-pill text-bg-${x[1]}"><i class="bi bi-${x[2]}"></i> ${FS.esc(x[0])}</span>`; };
  FS.auditChanges = (json) => {
    let c; try { c = typeof json === 'string' ? JSON.parse(json || 'null') : json; } catch (e) { c = null; }
    if (!c || !Object.keys(c).length) return '<span class="text-muted small">—</span>';
    const v = (x) => x === null || x === undefined || x === '' ? '<span class="text-muted">∅</span>' : FS.esc(x === 1 ? 'áno' : x === 0 ? 'nie' : x);
    return '<div class="audit-changes">' + Object.entries(c).filter(([k]) => !k.startsWith('_') && !['updated_at', 'created_at', 'last_login'].includes(k))
      .map(([k, [b, a]]) => `<div><span class="ac-k">${FS.esc(k)}</span> <span class="ac-b">${v(b)}</span> <i class="bi bi-arrow-right-short"></i> <span class="ac-a">${v(a)}</span></div>`).join('') + '</div>';
  };

  /* ---------- Obrázok -> zmenšená data URL (logo ligy) ---------- */
  FS.imageToDataUrl = (file, max = 600) => new Promise((resolve, reject) => {
    if (!/^image\/(png|jpeg|webp)$/.test(file.type)) { reject(new Error('Povolené sú iba obrázky PNG, JPG alebo WebP.')); return; }
    const fr = new FileReader();
    fr.onerror = () => reject(new Error('Súbor sa nepodarilo prečítať.'));
    fr.onload = () => { img.src = fr.result; };
    const img = new Image();
    img.onload = () => {
      const k = Math.min(1, max / Math.max(img.width, img.height));
      const c = document.createElement('canvas');
      c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
      c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
      let out = c.toDataURL('image/png');
      if (out.length > 700000) out = c.toDataURL('image/jpeg', 0.88);
      resolve(out);
    };
    img.onerror = () => reject(new Error('Obrázok sa nepodarilo načítať.'));
    fr.readAsDataURL(file);
  });

  /* ---------- PDF výsledková listina (pdfmake) ---------- */
  FS.resultsPdf = async function (d, btn) {
    const $b = $(btn).prop('disabled', true);
    try {
      await FS.loadScript('assets/vendor/pdfmake.min.js');
      await FS.loadScript('assets/vendor/vfs_fonts.js');
      const RED = '#b91c1c', INK = '#0f172a', MUTED = '#64748b', LINE = '#cbd5e1';
      let logo = d.logo;
      // pdfmake nevie WebP – prevedieme na PNG cez canvas
      if (logo && logo.startsWith('data:image/webp')) {
        logo = await new Promise((res) => { const i = new Image(); i.onload = () => { const c = document.createElement('canvas'); c.width = i.width; c.height = i.height; c.getContext('2d').drawImage(i, 0, 0); res(c.toDataURL('image/png')); }; i.onerror = () => res(null); i.src = d.logo; });
      }
      const hasLeague = !!d.league;
      const head = (nc) => {
        const h = [nc ? '' : 'Miesto', 'Št. č.', 'Družstvo'];
        if (nc) h.push('Kat.');
        d.tts.forEach(t => h.push(t));
        h.push('Výsledný čas', 'Verdikt');
        if (hasLeague && !nc) h.push('Liga', 'Body');
        return h.map((t, i) => ({ text: t, style: 'th', alignment: i === 2 ? 'left' : 'center' }));
      };
      const table = (rows, nc) => {
        const body = [head(nc)];
        rows.forEach(r => {
          const row = [
            { text: !nc && r.place ? r.place + '.' : '', alignment: 'center', bold: !nc && r.place && r.place <= 3 },
            { text: String(r.no), alignment: 'center', bold: true, fontSize: 11 },
            { text: [{ text: r.team, bold: true }, r.note ? { text: '  ' + r.note, color: MUTED, fontSize: 7.5 } : ''] },
          ];
          if (nc) row.push({ text: r.cat, alignment: 'center' });
          r.times.forEach((t, i) => row.push((r.best || []).includes(d.tts[i]) ? { text: t + ' *', alignment: 'center', bold: true, color: RED } : { text: t, alignment: 'center' }));
          row.push({ text: r.final, alignment: 'center', bold: true }, { text: r.flag, alignment: 'center' });
          if (hasLeague && !nc) row.push({ text: r.league ? (r.lplace ? r.lplace + '.' : '•') : '', alignment: 'center' }, { text: r.lpts, alignment: 'center', bold: true });
          body.push(row);
        });
        const widths = body[0].map((c, i) => (i === 2 ? '*' : 'auto'));
        return {
          table: { headerRows: 1, widths, body, dontBreakRows: true },
          layout: {
            fillColor: (ri) => (ri === 0 ? '#f1f5f9' : ri % 2 === 0 ? '#fafafa' : null),
            hLineWidth: (i, n) => (i === 0 || i === 1 || i === n.table.body.length ? 0.8 : 0.3),
            vLineWidth: () => 0, hLineColor: () => LINE,
            paddingTop: () => 3.5, paddingBottom: () => 3.5, paddingLeft: () => 5, paddingRight: () => 5,
          },
          margin: [0, 0, 0, 12],
        };
      };
      const content = [];
      content.push({
        columns: [
          logo ? { image: logo, fit: [78, 78], width: 86 } : { text: '', width: 0 },
          { stack: [
            d.league ? { text: d.league.toUpperCase(), color: RED, bold: true, fontSize: 9, characterSpacing: 1 } : '',
            { text: 'VÝSLEDKOVÁ LISTINA', fontSize: 20, bold: true, color: INK, margin: [0, 2, 0, 2] },
            { text: d.title + (d.title2 ? ' – ' + d.title2 : ''), fontSize: 13, bold: true },
            { text: d.meta, color: MUTED, margin: [0, 2, 0, 0] },
          ], width: '*' },
        ], columnGap: 12,
      });
      content.push({ canvas: [{ type: 'line', x1: 0, y1: 0, x2: 515, y2: 0, lineWidth: 2, lineColor: RED }], margin: [0, 10, 0, 12] });
      d.groups.forEach(g => {
        content.push({ text: [{ text: g.name, bold: true, fontSize: 12 }, { text: '   ' + g.rows.length + ' družstiev', color: MUTED, fontSize: 8.5 }], margin: [0, 0, 0, 5] });
        content.push(table(g.rows, false));
        if (g.best) content.push({ text: [{ text: '* Najlepší zostrek: ', bold: true, color: RED }, { text: g.best.time + ' s', bold: true }, { text: ' – ' + g.best.holders.join(', ') + (g.best.holders.length > 1 ? ' (zhoda)' : '') }], fontSize: 8.5, margin: [0, -6, 0, 12] });
      });
      if (d.nc.length) {
        content.push({ text: 'Mimo súťaž', bold: true, fontSize: 12, color: MUTED, margin: [0, 0, 0, 5] });
        content.push(table(d.nc, true));
      }
      if (!d.groups.length && !d.nc.length) content.push({ text: 'Zatiaľ žiadne pokusy.', color: MUTED });
      content.push({ text: 'Výsledný čas je väčší z časov ' + d.tts.join(' / ') + '. Pri rovnosti rozhoduje rýchlejší terč. Rovnaký výsledok = rovnaké miesto.', fontSize: 7.5, color: MUTED, margin: [0, 0, 0, 24] });
      const sig = (label) => ({ stack: [{ canvas: [{ type: 'line', x1: 0, y1: 0, x2: 150, y2: 0, lineWidth: 0.7, lineColor: INK }] }, { text: label, fontSize: 8.5, color: MUTED, margin: [0, 3, 0, 0] }], alignment: 'center' });
      content.push({
        unbreakable: true,
        stack: [
          { text: `V ${d.place || '........................'} dňa ${d.date}`, margin: [0, 0, 0, 36] },
          { columns: [sig('Hlavný rozhodca'), sig('Zapisovateľ'), sig('Za organizátora')], columnGap: 20 },
        ],
      });
      const printed = new Date().toLocaleString('sk-SK');
      const doc = {
        pageSize: 'A4', pageMargins: [40, 36, 40, 44],
        info: { title: 'Výsledková listina – ' + d.title },
        defaultStyle: { fontSize: 9, color: INK },
        styles: { th: { bold: true, fontSize: 8, color: '#334155' } },
        content,
        footer: (page, pages) => ({ columns: [{ text: 'Vytlačené ' + printed + ' · Firesport', color: MUTED, fontSize: 7.5 }, { text: 'Strana ' + page + ' / ' + pages, alignment: 'right', color: MUTED, fontSize: 7.5 }], margin: [40, 14, 40, 0] }),
      };
      pdfMake.createPdf(doc).download(d.file);
    } catch (err) { FS.err(err); }
    finally { $b.prop('disabled', false); }
  };

  /* ---------- Zdieľanie výsledkov – QR kód ---------- */
  FS.qrSvg = function (text, cell = 6) {
    const qr = qrcode(0, 'M');
    qr.addData(text); qr.make();
    return qr.createSvgTag({ cellSize: cell, margin: 2, scalable: true });
  };
  FS.shareQr = function (s) {
    const svg = FS.qrSvg(s.url);
    const $m = $(`<div class="modal fade" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
      <div class="modal-header"><h5 class="modal-title"><i class="bi bi-qr-code text-fs me-2"></i>Výsledky naživo</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body text-center">
        <div class="small text-muted mb-2">Diváci naskenujú kód mobilom a uvidia priebežné výsledky, ktoré sa samé obnovujú.</div>
        <div class="qr-box mx-auto">${svg}</div>
        <div class="fw-bold mt-2">${FS.esc(s.title)}</div><div class="small text-muted">${FS.esc(s.date)}</div>
        <div class="input-group mt-3"><input class="form-control form-control-sm" readonly value="${FS.esc(s.url)}"><button class="btn btn-outline-dark btn-sm" data-copy><i class="bi bi-clipboard"></i> Kopírovať</button></div>
      </div>
      <div class="modal-footer flex-wrap gap-2">
        ${navigator.share ? '<button class="btn btn-outline-dark" data-native><i class="bi bi-share"></i> Zdieľať</button>' : ''}
        <button class="btn btn-outline-dark" data-png><i class="bi bi-download"></i> Stiahnuť QR</button>
        <button class="btn btn-fs" data-poster><i class="bi bi-printer"></i> Tlačiť plagát</button>
      </div></div></div></div>`).appendTo('body');
    const modal = new bootstrap.Modal($m[0]);
    $m.on('hidden.bs.modal', () => $m.remove());
    $m.find('[data-copy]').on('click', async function () {
      try { await navigator.clipboard.writeText(s.url); } catch (e) { $m.find('input').trigger('select'); document.execCommand('copy'); }
      $(this).html('<i class="bi bi-check2"></i> Skopírované');
    });
    $m.find('[data-native]').on('click', () => navigator.share({ title: s.title, text: 'Výsledky naživo – ' + s.title, url: s.url }).catch(() => {}));
    $m.find('[data-png]').on('click', () => {
      const img = new Image();
      img.onload = () => {
        const c = document.createElement('canvas'); c.width = c.height = 1024;
        const x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, 1024, 1024); x.drawImage(img, 0, 0, 1024, 1024);
        const a = document.createElement('a'); a.href = c.toDataURL('image/png'); a.download = 'vysledky-qr.png'; a.click();
      };
      img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg.replace('<svg ', '<svg width="1024" height="1024" '));
    });
    $m.find('[data-poster]').on('click', () => {
      const w = window.open('', '_blank');
      if (!w) { FS.toast('Prehliadač zablokoval nové okno.', 'danger'); return; }
      w.document.write(`<!doctype html><html lang="sk"><head><meta charset="utf-8"><title>${FS.esc(s.title)} – QR</title><style>
        @page{size:A4;margin:14mm}body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;text-align:center;color:#0f172a;margin:0}
        .k{color:#c81e1e;font-weight:800;letter-spacing:.12em;text-transform:uppercase;font-size:20px;margin-top:10mm}
        h1{font-size:40px;margin:6mm 0 2mm}.d{font-size:20px;color:#475569}.q{width:120mm;height:120mm;margin:12mm auto 6mm}.q svg{width:100%;height:100%}
        .h{font-size:22px;font-weight:600}.u{font-size:14px;color:#64748b;word-break:break-all;margin-top:4mm}</style></head><body>
        <div class="k">🔥 Výsledky naživo</div><h1>${FS.esc(s.title)}</h1><div class="d">${FS.esc(s.date)}</div>
        <div class="q">${svg}</div><div class="h">Naskenuj mobilom a sleduj poradie priebežne</div><div class="u">${FS.esc(s.url)}</div>
        <script>setTimeout(function(){window.print()},300)<\/script></body></html>`);
      w.document.close();
    });
    modal.show();
  };

  /* ---------- Graf vývoja času (inline SVG) ---------- */
  // Kategoriálne farby v pevnom poradí – farba patrí kategórii, nie poradiu
  FS.seriesColors = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];
  FS.trendChart = function (el, legendEl, points) {
    const fmt = (v) => Number(v).toFixed(2).replace('.', ',');
    const dfmt = (d) => new Date(d + 'T00:00:00').toLocaleDateString('sk-SK');
    if (!points.length) { el.innerHTML = '<div class="text-muted small p-4 text-center">Zatiaľ žiadne platné pokusy.</div>'; return; }
    const sMap = {};
    points.forEach(p => { (sMap[p.k] = sMap[p.k] || { key: p.k, name: p.c, sort: p.s, pts: [] }).pts.push(p); });
    const series = Object.values(sMap).sort((a, b) => a.sort.localeCompare(b.sort));
    series.forEach((s, i) => { s.color = FS.seriesColors[i % FS.seriesColors.length]; s.pts.sort((a, b) => a.d.localeCompare(b.d)); });
    if (legendEl) legendEl.innerHTML = series.length > 1 ? series.map(s => `<span class="lg-item"><span class="lg-sw" style="background:${s.color}"></span>${FS.esc(s.name)}</span>`).join('') : '';
    const best = points.reduce((b, p) => (!b || p.v < b.v ? p : b), null);
    const tip = document.createElement('div');
    tip.className = 'chart-tip';
    const draw = () => {
      const W = Math.max(300, el.clientWidth), H = W < 520 ? 230 : 280;
      const m = { l: 44, r: 16, t: 22, b: 30 };
      const ts = points.map(p => new Date(p.d + 'T00:00:00').getTime());
      let x0 = Math.min(...ts), x1 = Math.max(...ts);
      if (x0 === x1) { x0 -= 864e5 * 15; x1 += 864e5 * 15; }
      const pad = (x1 - x0) * 0.04; x0 -= pad; x1 += pad;
      const vs = points.map(p => p.v);
      let y0 = Math.min(...vs), y1 = Math.max(...vs);
      const span = Math.max(1, y1 - y0);
      const step = [0.5, 1, 2, 5, 10, 20, 50].find(s => span / s <= 6) || 100;
      y0 = Math.floor((y0 - span * 0.08) / step) * step; y1 = Math.ceil((y1 + span * 0.08) / step) * step;
      if (y0 < 0) y0 = 0;
      const X = (t) => m.l + (t - x0) / (x1 - x0) * (W - m.l - m.r);
      const Y = (v) => m.t + (y1 - v) / (y1 - y0) * (H - m.t - m.b);
      let g = '';
      for (let v = y0; v <= y1 + 1e-9; v += step) {
        g += `<line x1="${m.l}" x2="${W - m.r}" y1="${Y(v)}" y2="${Y(v)}" class="ch-grid"/><text x="${m.l - 6}" y="${Y(v) + 4}" text-anchor="end" class="ch-ax">${String(+v.toFixed(1)).replace('.', ',')} s</text>`;
      }
      // osi X: maximálne ~6 dátumov z unikátnych dátumov pokusov
      const uniq = [...new Set(points.map(p => p.d))].sort();
      const every = Math.ceil(uniq.length / Math.max(2, Math.floor((W - m.l - m.r) / 90)));
      uniq.forEach((d, i) => {
        if (i % every) return;
        const x = X(new Date(d + 'T00:00:00').getTime());
        g += `<text x="${x}" y="${H - 8}" text-anchor="middle" class="ch-ax">${new Date(d + 'T00:00:00').toLocaleDateString('sk-SK', { day: 'numeric', month: 'numeric' })}</text>`;
      });
      g += `<line x1="${m.l}" x2="${W - m.r}" y1="${H - m.b}" y2="${H - m.b}" class="ch-base"/>`;
      let lines = '', dots = '', hits = '';
      const all = [];
      series.forEach(s => {
        const pts = s.pts.map(p => ({ p, x: X(new Date(p.d + 'T00:00:00').getTime()), y: Y(p.v), s }));
        if (pts.length > 1) lines += `<polyline points="${pts.map(q => q.x + ',' + q.y).join(' ')}" fill="none" stroke="${s.color}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>`;
        pts.forEach(q => {
          dots += `<circle cx="${q.x}" cy="${q.y}" r="5" fill="${q.p.comp ? s.color : '#fff'}" stroke="${q.p.comp ? '#fff' : s.color}" stroke-width="2"/>`;
          all.push(q);
        });
      });
      all.forEach((q, i) => { hits += `<circle cx="${q.x}" cy="${q.y}" r="14" fill="transparent" data-i="${i}"/>`; });
      const bq = all.find(q => q.p === best);
      let lab = '';
      if (bq) {
        const anchor = bq.x > W - 110 ? 'end' : bq.x < m.l + 60 ? 'start' : 'middle';
        lab = `<text x="${bq.x}" y="${bq.y + 20}" text-anchor="${anchor}" class="ch-lab">★ rekord ${fmt(best.v)}</text>`;
      }
      el.innerHTML = `<svg width="${W}" height="${H}" viewBox="0 0 ${W} ${H}" role="img" aria-label="Vývoj výsledného času">${g}${lines}${dots}${lab}<line class="ch-cross" y1="${m.t}" y2="${H - m.b}" x1="-10" x2="-10"/>${hits}</svg>`;
      el.appendChild(tip);
      const svg = el.querySelector('svg'), cross = svg.querySelector('.ch-cross');
      svg.querySelectorAll('[data-i]').forEach(c => {
        const q = all[+c.dataset.i];
        const show = () => {
          cross.setAttribute('x1', q.x); cross.setAttribute('x2', q.x);
          tip.innerHTML = `<div class="fw-bold"><span class="lg-sw" style="background:${q.s.color}"></span>${fmt(q.p.v)} s${q.p === best ? ' ★' : ''}</div><div>${FS.esc(q.p.e)}</div><div class="text-muted">${dfmt(q.p.d)} · ${FS.esc(q.p.q)} · ${FS.esc(q.p.c)}${q.p.p ? ' · ' + q.p.p + '. miesto' : ''}${q.p.comp ? '' : ' · mimo súťaž'}</div>`;
          tip.style.display = 'block';
          const tw = tip.offsetWidth;
          tip.style.left = Math.min(Math.max(0, q.x - tw / 2), W - tw) + 'px';
          tip.style.top = (q.y > 110 ? q.y - tip.offsetHeight - 12 : q.y + 14) + 'px';
        };
        c.addEventListener('mouseenter', show);
        c.addEventListener('click', show);
        c.addEventListener('mouseleave', () => { tip.style.display = 'none'; cross.setAttribute('x1', -10); cross.setAttribute('x2', -10); });
      });
    };
    draw();
    let rt; window.addEventListener('resize', () => { clearTimeout(rt); rt = setTimeout(draw, 150); });
  };

  /* ---------- Hromadné mazanie v tabuľkách ----------
   * Zaškrtávacie políčko v stĺpci akcií (FS.bulkCheck) + tlačidlo pri vyhľadávaní.
   * Zmaže buď zaškrtnuté riadky, alebo všetky riadky, ktoré práve prešli vyhľadávaním a filtrami v stĺpcoch.
   */
  FS.bulkCheck = (bulk, row) => bulk ? `<input type="checkbox" class="form-check-input bulk-sel align-middle me-1" title="Vybrať na hromadné zmazanie" ${bulk.sel.has(String(row.id)) ? 'checked' : ''}>` : '';
  FS.bulkDelete = function (dt, opts) {
    const bulk = { sel: new Set() };
    const can = opts.canRow || (() => true);
    const $tbl = $(dt.table().node());
    const $btn = $('<button type="button" class="btn btn-sm btn-outline-danger bulk-btn me-2" title="Hromadné mazanie"><i class="bi bi-trash3"></i> <span class="d-none d-sm-inline">Hromadne zmazať</span> <span class="badge text-bg-danger d-none"></span></button>');
    const place = () => {
      const $c = $(dt.table().container());
      if (!$c.find('.bulk-btn').length) $c.find('.dt-search').first().prepend($btn);
    };
    place(); dt.on('init draw', place);
    const upd = () => { const n = bulk.sel.size; $btn.find('.badge').text(n).toggleClass('d-none', !n); };
    bulk.rows = new Map(); // vybrané riadky aj z iných strán (serverová tabuľka má načítanú iba jednu stranu)
    dt.settings()[0]._fsBulk = bulk;
    $(dt.table().container()).find('.buttons-onlysel').removeClass('d-none');
    dt.on('init', () => $(dt.table().container()).find('.buttons-onlysel').removeClass('d-none'));
    $tbl.on('change', '.bulk-sel', function () {
      const r = dt.row($(this).closest('tr')).data(); if (!r) return;
      const id = String(r.id);
      if (this.checked) { bulk.sel.add(id); bulk.rows.set(id, r); } else { bulk.sel.delete(id); bulk.rows.delete(id); }
      upd();
    });
    dt.on('xhr', () => setTimeout(() => {
      if (FS.dtServer(dt)) return; // pri serverovej tabuľke ostáva výber aj po prepnutí strany
      const ids = new Set(dt.rows().data().toArray().map(r => String(r.id)));
      [...bulk.sel].forEach(id => ids.has(id) || (bulk.sel.delete(id), bulk.rows.delete(id))); upd();
    }, 0));
    $btn.on('click', async () => {
      let filtered;
      try { $btn.prop('disabled', true); filtered = (await FS.dtFetchAll(dt)).filter(can); } catch (e) { FS.err(e); return; } finally { $btn.prop('disabled', false); }
      const selected = [...bulk.rows.values()].filter(r => bulk.sel.has(String(r.id)) && can(r));
      const total = FS.dtServer(dt) ? dt.page.info().recordsTotal : dt.rows().count();
      const $m = $(`<div class="modal fade" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title"><i class="bi bi-trash3 text-danger me-2"></i>Hromadné mazanie – ${FS.esc(opts.title || '')}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <div class="vstack gap-2 mb-3">
            <label class="bulk-opt"><input class="form-check-input me-2" type="radio" name="bm" value="sel" ${selected.length ? 'checked' : 'disabled'}><span><b>Vybrané riadky</b> <span class="badge text-bg-secondary">${selected.length}</span><br><small class="text-muted">Zaškrtni riadky políčkom v stĺpci akcií.</small></span></label>
            <label class="bulk-opt"><input class="form-check-input me-2" type="radio" name="bm" value="flt" ${selected.length ? '' : 'checked'} ${filtered.length ? '' : 'disabled'}><span><b>Všetko, čo zobrazuje filter</b> <span class="badge text-bg-secondary">${filtered.length}</span> <small class="text-muted">z ${total}</small><br><small class="text-muted">Najprv vyfiltruj vyhľadávaním alebo filtrami v stĺpcoch (napr. ročník, dátum, družstvo, verdikt).${opts.canRow ? ' Započítajú sa iba záznamy, ktoré smieš upravovať.' : ''}</small></span></label>
          </div>
          <div class="small fw-semibold mb-1">Zmaže sa:</div>
          <ul class="small bulk-prev mb-2"></ul>
          <div class="alert alert-warning small py-2 mb-2"><i class="bi bi-exclamation-triangle me-1"></i>${FS.esc(opts.warn || 'Zmazanie sa nedá vrátiť späť.')} Každý zmazaný záznam sa zapíše do histórie zmien.</div>
          <label class="form-check small"><input class="form-check-input" type="checkbox" data-ok> <span class="form-check-label">Rozumiem, chcem tieto záznamy natrvalo zmazať.</span></label>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Zrušiť</button><button type="button" class="btn btn-danger" data-go disabled><i class="bi bi-trash3"></i> Zmazať <span></span></button></div>
      </div></div></div>`).appendTo(document.body);
      const modal = new bootstrap.Modal($m[0]);
      $m.on('hidden.bs.modal', () => { modal.dispose(); $m.remove(); });
      const cur = () => $m.find('[name=bm]:checked').val() === 'sel' ? selected : ($m.find('[name=bm]:checked').val() === 'flt' ? filtered : []);
      const refresh = () => {
        const list = cur();
        $m.find('.bulk-prev').html(list.slice(0, 8).map(r => `<li>${FS.esc(opts.label(r))}</li>`).join('') + (list.length > 8 ? `<li class="text-muted">… a ďalších ${list.length - 8}</li>` : '') || '<li class="text-muted">nič</li>');
        $m.find('[data-go] span').text(list.length ? `(${list.length})` : '');
        $m.find('[data-go]').prop('disabled', !list.length || !$m.find('[data-ok]').is(':checked'));
      };
      $m.on('change', 'input', refresh); refresh();
      $m.on('click', '[data-go]', async function () {
        const list = cur(); if (!list.length) return;
        const $b = $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Mažem…');
        try {
          const r = await opts.remove(list.map(x => x.id));
          modal.hide(); bulk.sel.clear(); bulk.rows.clear(); upd();
          FS.toast(`Zmazaných ${r.deleted}` + (r.skipped ? `, preskočených ${r.skipped}` : ''));
          dt.ajax.reload(null, false);
          opts.onDone && opts.onDone();
        } catch (e) { FS.err(e); $b.prop('disabled', false).html('<i class="bi bi-trash3"></i> Zmazať <span></span>'); refresh(); }
      });
      modal.show();
    });
    return bulk;
  };

  /* ---------- Členovia družstva (admin) – ten istý zoznam ako na karte člena ---------- */
  FS.teamMembers = function (team) {
    if (!team) return;
    const $m = $(`<div class="modal fade" tabindex="-1"><div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down"><div class="modal-content">
      <div class="modal-header"><h5 class="modal-title"><i class="bi bi-people text-fs me-2"></i>Členovia – <span></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="alert alert-light border small"><i class="bi bi-info-circle me-1"></i>Je to ten istý zoznam, aký je na karte člena. Aktívny člen so spárovaným účtom vidí aj neverejné udalosti tohto družstva. Nový účet spáruj s členom v <a href="attendance.php#ucty">Dochádzka → Účty</a>.</div>
        <label class="form-label small fw-semibold">Pridať člena</label>
        <select class="form-select" data-add></select>
        <div class="form-text">Napíš aspoň 2 znaky mena alebo prihlasovacieho mena.</div>
        <ul class="list-group mt-3 tm-list"></ul>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Zavrieť</button></div>
    </div></div></div>`).appendTo(document.body);
    $m.find('.modal-title span').text(team.name);
    const modal = new bootstrap.Modal($m[0]);
    $m.on('hidden.bs.modal', () => { $m.find('[data-add]').select2('destroy'); modal.dispose(); $m.remove(); });
    const load = async () => {
      const r = await FS.api('team_members', { team_id: team.id }, 'GET');
      const $l = $m.find('.tm-list').empty();
      if (!r.data.length) $l.append('<li class="list-group-item text-muted small">Zatiaľ žiadni členovia.</li>');
      r.data.forEach(p => {
        const [cls, txt] = !+p.active ? ['secondary', 'Neaktívny, nevidí'] : +p.account ? ['success', 'Vidí udalosti'] : ['warning', 'Bez účtu'];
        $l.append($('<li class="list-group-item d-flex align-items-center gap-2"></li>')
          .append($('<span class="flex-grow-1"></span>').append($('<a class="fw-semibold text-reset"></a>').attr('href', 'member.php?id=' + p.id).text(p.name), ' ', $('<small class="text-muted"></small>').text(p.username ? '@' + p.username : '')))
          .append($('<span class="badge"></span>').addClass('text-bg-' + cls).text(txt))
          .append($('<button type="button" class="btn btn-sm btn-light text-danger" title="Odobrať z družstva" aria-label="Odobrať z družstva"><i class="bi bi-x-lg"></i></button>').on('click', async () => {
            try { await FS.api('team_member_remove', { team_id: team.id, person_id: p.id }); FS.toast('Člen odobratý z družstva'); load(); } catch (e) { FS.err(e); }
          })));
      });
    };
    FS.select2($m.find('[data-add]'), {
      dropdownParent: $m, placeholder: 'Hľadať člena…', minimumInputLength: 2,
      language: { noResults: () => 'Nič sa nenašlo', inputTooShort: () => 'Napíš aspoň 2 znaky', searching: () => 'Hľadám…' },
      ajax: { delay: 300, transport: (p, ok, fail) => FS.api('team_member_candidates', { team_id: team.id, q: p.data.term || '' }, 'GET').then(ok, fail),
        processResults: (r) => ({ results: r.data.map(p => ({ id: p.id, text: p.name + (p.username ? ' (@' + p.username + ')' : '') + (p.teams ? ' · ' + p.teams : '') })) }) },
    }).on('select2:select', async function (e) {
      try { await FS.api('team_member_add', { team_id: team.id, person_id: e.params.data.id }); FS.toast('Člen pridaný'); $(this).val(null).trigger('change'); load(); } catch (err) { FS.err(err); }
    });
    load().catch(FS.err);
    modal.show();
  };

  /* ---------- Generický CRUD (číselníky, udalosti) ---------- */
  FS.crud = async function (wrap, entity, opts = {}) {
    const def = (await FS.api('entity_def', { entity }, 'GET')).def;
    const $wrap = $(wrap);
    const listFields = def.fields.filter(f => f.list);
    const $table = $('<table class="table table-sm table-hover align-middle w-100"></table>').attr('id', 'crud_' + String(entity).replace(/[^\w]/g, ''));
    const $head = $('<thead><tr></tr></thead>');
    // stĺpec akcií je vždy prvý
    $head.find('tr').append('<th class="no-sort">Akcie</th>');
    listFields.forEach(f => $head.find('tr').append($('<th>').text(f.label)));
    if (def.owned) $head.find('tr').append('<th>Autor</th>');
    $table.append($head);
    $wrap.html('').append(
      $('<div class="page-hero"></div>')
        .append($('<div class="ph-icon"></div>').append($('<i>').addClass('bi bi-' + (opts.icon || def.icon || 'table'))))
        .append($('<div class="ph-text"></div>')
          .append($('<div class="ph-kicker"></div>').text(opts.kicker || (def.owned ? 'Hasičský šport' : 'Administrácia')))
          .append($('<h1 class="ph-title"></h1>').text(opts.title || def.title))
          .append(def.desc || opts.subtitle ? $('<div class="ph-sub"></div>').text(opts.subtitle || def.desc) : ''))
        .append($('<div class="ph-actions"></div>')
        .append(def.owned ? '<div class="form-check form-switch mb-0 me-1"><input class="form-check-input" type="checkbox" id="onlyMine"><label class="form-check-label small" for="onlyMine">Iba moje</label></div>' : '')
        .append(opts.heroExtra || '')
        .append(opts.import ? '<button class="btn btn-light" data-act="import" title="Import z XLS/XLSX/CSV"><i class="bi bi-file-earmark-arrow-up"></i> <span class="d-none d-sm-inline">Import</span></button>' : '')
        .append('<button class="btn btn-fs" data-act="add"><i class="bi bi-plus-lg"></i> Pridať</button>'))
    ).append($('<div class="card fs-card"><div class="card-body p-2 p-md-3"></div></div>').find('.card-body').append($table).end())
      .append('<div class="small text-muted mt-2"><i class="bi bi-info-circle"></i> Kliknutím na bunku ju upravíš priamo v tabuľke' + (def.owned ? ' (iba vlastné záznamy)' : '') + '.</div>');

    const render = (f) => (data, type, row) => {
      if (type === 'export') {
        if (f.type === 'bool') return Number(data) ? 'áno' : 'nie';
        if (f.type === 'select') return row[f.name + '__label'] ?? '';
        if (f.type === 'date' && data) return new Date(data + 'T00:00:00').toLocaleDateString('sk-SK');
        if (f.type === 'image') return data ? '(obrázok)' : '';
        return data ?? '';
      }
      if (type === 'filter' && f.type === 'bool') return data ? '1' : '0';
      if (type === 'filter' && f.type === 'date' && data) return data + ' ' + new Date(data + 'T00:00:00').toLocaleDateString('sk-SK');
      if (f.type === 'image') return type === 'display' ? (data && /^data:image\/(png|jpeg|webp);base64,/.test(data) ? `<img src="${FS.esc(data)}" class="ent-thumb" alt="">` : '<span class="text-muted small">—</span>') : (data ? 'áno' : '');
      if (type !== 'display') return f.type === 'select' ? row[f.name + '__label'] : data;
      if (f.type === 'bool') return data ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<i class="bi bi-circle text-muted"></i>';
      if (f.type === 'select') {
        if (f.name === 'color') return data ? `<span class="badge text-bg-${FS.esc(data)}">${FS.esc(row[f.name + '__label'])}</span>` : '';
        return FS.esc(row[f.name + '__label']);
      }
      if (f.type === 'date' && data) return FS.esc(new Date(data + 'T00:00:00').toLocaleDateString('sk-SK'));
      return FS.esc(data);
    };
    const canRow = (row) => !def.owned || row._can_edit;
    const bulkRef = { sel: new Set() };
    const columns = listFields.map((f, i) => ({ data: f.name, title: f.label, render: render(f), className: f.readonly || f.type === 'image' ? '' : 'editable', orderable: f.type !== 'image', defaultContent: '', responsivePriority: i < 2 ? 1 : 10 + i, fsAgg: f.type === 'number' ? 'sum' : undefined }));
    if (def.owned) columns.push({ data: '_owner', title: 'Autor', defaultContent: '', className: 'text-muted small', render: (d) => FS.esc(d), responsivePriority: 50 });
    columns.unshift({
      data: null, orderable: false, className: 'text-nowrap no-export dt-actions', responsivePriority: 2, render: (d, t, row) =>
        (canRow(row) ? FS.bulkCheck(bulkRef, row) : '') + (opts.rowButtons ? opts.rowButtons(row) : '') + (canRow(row) ?
        `<button class="btn btn-sm btn-icon btn-light" data-act="edit" title="Upraviť"><i class="bi bi-pencil"></i></button> ` +
        `<button class="btn btn-sm btn-icon btn-light text-danger" data-act="del" title="Zmazať"><i class="bi bi-trash"></i></button>` : '')
    });
    const dt = new DataTable($table[0], {
      // hľadanie, filtre, zoradenie a stránkovanie robí server – nájde sa aj to, čo nie je načítané
      serverSide: true,
      ajax: { url: 'api.php?action=entity_list&entity=' + entity, data: (d) => { if (def.owned) d.mine = $('#onlyMine').is(':checked') ? 1 : 0; } },
      columns, language: FS.dtLang, responsive: false, scrollX: true, order: (opts.order || []).map(([i, dir]) => [i + 1, dir]),
      layout: { topStart: ['pageLength', { buttons: FS.exportButtons(opts.title || def.title) }], topEnd: 'search' },
      createdRow: (tr, row) => { if (!canRow(row)) tr.classList.add('row-readonly'); },
    });
    const labelField = listFields.find(f => f.type !== 'image' && f.type !== 'bool') || { name: 'id' };
    const bulkObj = FS.bulkDelete(dt, {
      title: opts.title || def.title, canRow,
      label: (r) => [labelField.type === 'select' ? r[labelField.name + '__label'] : r[labelField.name], ...listFields.slice(1, 3).filter(f => f.type !== 'image' && f.type !== 'bool').map(f => f.type === 'select' ? r[f.name + '__label'] : (f.type === 'date' && r[f.name] ? new Date(r[f.name] + 'T00:00:00').toLocaleDateString('sk-SK') : r[f.name]))].filter(x => x !== null && x !== undefined && x !== '').join(' · '),
      warn: entity === 'events' ? 'S udalosťami sa zmažú aj všetky ich pokusy a časy. Zmazanie sa nedá vrátiť späť.' : '',
      remove: (ids) => FS.api('entity_delete_bulk', { entity, ids }),
    });
    bulkRef.sel = bulkObj.sel;
    FS.bulkEdit && FS.bulkEdit(dt, bulkObj, {
      title: opts.title || def.title, canRow,
      fields: listFields.filter(f => !f.readonly && !['image', 'password'].includes(f.type)).map(f => ({ name: f.name, label: f.label, type: f.type, options: f.options, required: f.required })),
      save: (ids, field, value) => FS.api('entity_update_bulk', { entity, ids, field, value }),
    });
    FS.columnFilters(dt, columns.map((c, i) => {
      if (i === 0) return null;
      const f = listFields[i - 1];
      if (!f) return c.data === '_owner' ? { type: 'text' } : null;
      if (f.type === 'select') return { type: 'select', options: f.options };
      if (f.type === 'bool') return { type: 'bool' };
      if (f.type === 'image') return null;
      return { type: f.type === 'date' ? 'date' : 'text' };
    }));
    if (def.owned) {
      $wrap.on('change', '#onlyMine', () => { localStorage.setItem('fs3_onlymine_' + entity, $('#onlyMine').is(':checked') ? '1' : '0'); dt.ajax.reload(); });
      $('#onlyMine').prop('checked', localStorage.getItem('fs3_onlymine_' + entity) === '1');
    }

    // inline edit
    $table.on('click', 'td.editable', function (e) {
      if ($(e.target).closest('.inline-editor, .select2').length) return;
      const cellIdx = dt.cell(this).index();
      if (!cellIdx) return;
      const f = listFields[(dt.settings()[0].aoColumns[cellIdx.column]._crOriginalIdx ?? cellIdx.column) - 1];
      const row = dt.row(this).data();
      if (!f || !canRow(row)) return;
      FS.inlineEdit(this, f, row[f.name], async (val) => {
        await FS.api('entity_field', { entity, id: row.id, field: f.name, value: val });
        FS.toast('Uložené');
        dt.ajax.reload(null, false);
      });
    });

    // modal
    const $modal = $(`<div class="modal fade" tabindex="-1"><div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down"><form class="modal-content" novalidate>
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
          } else if (f.type === 'image') {
            $i = $('<input type="hidden">').attr({ id, name: f.name });
            const $pv = $('<div class="img-field"><div class="img-prev"></div><div class="d-flex gap-2 flex-wrap"><label class="btn btn-light btn-sm mb-0"><i class="bi bi-upload"></i> Vybrať obrázok<input type="file" accept="image/png,image/jpeg,image/webp" hidden></label><button type="button" class="btn btn-light btn-sm text-danger" data-clear><i class="bi bi-x-lg"></i> Odstrániť</button></div><div class="form-text">PNG, JPG alebo WebP. Obrázok sa automaticky zmenší.</div></div>');
            const show = (val) => { $i.val(val || ''); $pv.find('.img-prev').html(val ? `<img src="${FS.esc(val)}" alt="">` : '<span class="text-muted small">Bez obrázka</span>'); };
            $pv.find('[data-clear]').on('click', () => show(''));
            $pv.find('input[type=file]').on('change', async function () {
              const file = this.files[0]; if (!file) return;
              try { show(await FS.imageToDataUrl(file, 600)); } catch (err) { FS.err(err); }
              this.value = '';
            });
            setTimeout(() => show(v), 0);
            $g.append($i, $pv);
            $b.append($g);
            return;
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
          if (f.hint) $g.append($('<div class="form-text">').text(f.hint));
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
    if (opts.import) $wrap.on('click', '[data-act="import"]', () => FS.importDialog(def, () => dt.ajax.reload(null, false)));
    $table.on('click', '[data-act="edit"]', function () { openModal(dt.row($(this).closest('tr')).data()); });
    $table.on('click', '[data-act="del"]', async function () {
      const row = dt.row($(this).closest('tr')).data();
      if (!await FS.confirm('Naozaj zmazať tento záznam?')) return;
      try { await FS.api('entity_delete', { entity, id: row.id }); FS.toast('Zmazané'); dt.ajax.reload(null, false); } catch (err) { FS.err(err); }
    });
    return dt;
  };

  /* ---------- Import z XLS / XLSX / CSV ---------- */
  const norm = (s) => String(s ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '');
  const loadXlsx = () => FS.loadScript('assets/vendor/xlsx.full.min.js');
  const pad = (n) => String(n).padStart(2, '0');
  FS.importDialog = function (def, onDone) {
    const fields = def.fields.filter(f => !f.readonly || f.name === 'id');
    const $m = $(`<div class="modal fade" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable modal-fullscreen-md-down"><div class="modal-content">
      <div class="modal-header"><h5 class="modal-title"><i class="bi bi-file-earmark-arrow-up text-fs me-2"></i>Import – ${FS.esc(def.title)}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="alert alert-light border small mb-3"><i class="bi bi-info-circle me-1"></i>
          Prvý riadok hárku musí obsahovať názvy stĺpcov (rovnaké ako v tabuľke, napr. <b>${fields.filter(f => f.name !== 'id').map(f => FS.esc(f.label)).join('</b>, <b>')}</b>).
          Ak je vyplnený stĺpec <b>ID</b> existujúceho záznamu, záznam sa aktualizuje, inak sa pridá nový. Pri výberových poliach môžeš zadať text (napr. názov) alebo ID. Áno/nie: áno, 1, x.
          Ak je v súbore chyba, neuloží sa nič.</div>
        <div class="d-flex gap-2 flex-wrap align-items-center mb-3">
          <input type="file" class="form-control" style="max-width:420px" accept=".xlsx,.xls,.csv,.ods">
          <button type="button" class="btn btn-light" data-imp="tpl"><i class="bi bi-file-earmark-excel"></i> Stiahnuť vzor (xlsx)</button>
        </div>
        <div class="imp-info small mb-2"></div>
        <div class="imp-errors"></div>
        <div class="table-responsive imp-preview"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Zrušiť</button><button type="button" class="btn btn-fs" data-imp="go" disabled><i class="bi bi-upload"></i> Importovať</button></div>
    </div></div></div>`).appendTo(document.body);
    const modal = new bootstrap.Modal($m[0]);
    $m.on('hidden.bs.modal', () => { modal.dispose(); $m.remove(); });
    let rows = [];

    $m.on('click', '[data-imp="tpl"]', async () => {
      try {
        await loadXlsx();
        const head = fields.map(f => f.name === 'id' ? 'ID' : f.label);
        const ws = XLSX.utils.aoa_to_sheet([head]);
        const wb = XLSX.utils.book_new(); XLSX.utils.book_append_sheet(wb, ws, 'Import');
        XLSX.writeFile(wb, 'vzor_' + def.name + '.xlsx');
      } catch (e) { FS.err(e); }
    });

    $m.on('change', 'input[type=file]', async function () {
      const file = this.files[0];
      rows = []; $m.find('[data-imp="go"]').prop('disabled', true); $m.find('.imp-preview,.imp-errors,.imp-info').empty();
      if (!file) return;
      try {
        await loadXlsx();
        const wb = XLSX.read(await file.arrayBuffer(), { type: 'array', cellDates: true });
        const ws = wb.Sheets[wb.SheetNames[0]];
        const aoa = XLSX.utils.sheet_to_json(ws, { header: 1, defval: '', raw: true, blankrows: false });
        // hlavička nemusí byť v 1. riadku (napr. export s nadpisom) – nájdi prvý riadok so známymi stĺpcami
        const known = (h) => { const n = norm(h); return n && (n === 'id' || fields.some(f => norm(f.label) === n || norm(f.name) === n)); };
        const hi = aoa.slice(0, 10).findIndex(r => r.filter(known).length >= 1);
        if (hi > 0) aoa.splice(0, hi);
        if (aoa.length < 2) throw new Error('Súbor neobsahuje žiadne dáta (prvý riadok = hlavička).');
        const map = aoa[0].map(h => {
          const n = norm(h);
          if (!n) return null;
          const f = fields.find(f => norm(f.label) === n || norm(f.name) === n) || (n === 'id' ? { name: 'id', label: 'ID' } : null);
          return f ? f.name : null;
        });
        const used = map.filter(Boolean);
        if (!used.length) throw new Error('Nenašiel sa žiadny známy stĺpec. Skontroluj hlavičku (stiahni si vzor).');
        const missing = fields.filter(f => f.required && f.name !== 'id' && f.type !== 'password' && !used.includes(f.name)).map(f => f.label);
        rows = aoa.slice(1).map(r => {
          const o = {};
          map.forEach((name, i) => {
            if (!name) return;
            let v = r[i];
            if (v instanceof Date) v = v.getFullYear() + '-' + pad(v.getMonth() + 1) + '-' + pad(v.getDate());
            o[name] = v === null || v === undefined ? '' : (typeof v === 'number' ? String(v) : v);
          });
          return o;
        }).filter(o => Object.values(o).some(v => String(v).trim() !== ''));
        const ignored = aoa[0].filter((h, i) => String(h).trim() && !map[i]);
        $m.find('.imp-info').html(
          `<span class="badge text-bg-success me-1">${rows.length} riadkov</span> Rozpoznané stĺpce: <b>${used.map(n => FS.esc((fields.find(f => f.name === n) || { label: 'ID' }).label)).join(', ')}</b>` +
          (ignored.length ? `<br><span class="text-muted">Ignorované stĺpce: ${ignored.map(FS.esc).join(', ')}</span>` : '') +
          (missing.length ? `<br><span class="text-danger">Chýbajú povinné stĺpce: ${missing.map(FS.esc).join(', ')} (pri nových záznamoch)</span>` : ''));
        const cols = used;
        const $t = $('<table class="table table-sm table-bordered small mb-0"><thead><tr></tr></thead><tbody></tbody></table>');
        cols.forEach(n => $t.find('tr').append($('<th>').text((fields.find(f => f.name === n) || { label: 'ID' }).label)));
        rows.slice(0, 15).forEach(r => { const $tr = $('<tr>'); cols.forEach(n => $tr.append($('<td>').text(r[n] ?? ''))); $t.find('tbody').append($tr); });
        $m.find('.imp-preview').append($t).append(rows.length > 15 ? `<div class="small text-muted mt-1">… a ďalších ${rows.length - 15} riadkov</div>` : '');
        $m.find('[data-imp="go"]').prop('disabled', !rows.length);
      } catch (e) {
        $m.find('.imp-errors').html(`<div class="alert alert-danger">${FS.esc(e.message)}</div>`);
      }
    });

    $m.on('click', '[data-imp="go"]', async function () {
      const $b = $(this).prop('disabled', true);
      $m.find('.imp-errors').empty();
      try {
        const r = await FS.api('entity_import', { entity: def.name, rows });
        modal.hide();
        FS.toast(`Import hotový: pridaných ${r.inserted}, upravených ${r.updated}` + (r.skipped ? `, preskočených duplicít ${r.skipped}` : ''));
        onDone && onDone();
      } catch (e) {
        const list = (e.data && e.data.errors) || [];
        $m.find('.imp-errors').html(`<div class="alert alert-danger"><b>${FS.esc(e.message)}</b>${list.length ? '<ul class="mb-0 mt-1">' + list.map(x => `<li>${FS.esc(x)}</li>`).join('') + '</ul>' : ''}</div>`);
        $b.prop('disabled', false);
      }
    });
    modal.show();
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

  FS.webauthnLogin = async function (username, remember) {
    const { options } = await FS.api('wa_login_options', { username: username || '' });
    options.challenge = b64uToBuf(options.challenge);
    options.allowCredentials = (options.allowCredentials || []).map(c => ({ ...c, id: b64uToBuf(c.id) }));
    const a = await navigator.credentials.get({ publicKey: options });
    return FS.api('wa_login_verify', {
      ...(remember === undefined ? {} : { remember: !!remember }),
      credential: {
        id: a.id,
        clientDataJSON: bufToB64u(a.response.clientDataJSON),
        authenticatorData: bufToB64u(a.response.authenticatorData),
        signature: bufToB64u(a.response.signature),
      }
    });
  };

  $(document).on('click', '[data-print]', () => window.print());

  /* ---------- cookies lišta ---------- */
  $(function () {
    if (localStorage.getItem('fs3_cookies_ok') === '1') return;
    $('#cookieBar').removeClass('d-none');
    $('#cookieOk').on('click', () => { localStorage.setItem('fs3_cookies_ok', '1'); $('#cookieBar').addClass('d-none'); });
  });


  /* ---------- PWA: service worker, inštalácia, aktualizácia ---------- */
  (function () {
    const standalone = () => window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    let deferred = null;
    const showInstall = (on) => document.getElementById('pwaInstallItem')?.classList.toggle('d-none', !on);

    if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost')) {
      window.addEventListener('load', async () => {
        try {
          const reg = await navigator.serviceWorker.register('sw.php', { scope: './' });
          const offerUpdate = (w) => {
            if (!w || !navigator.serviceWorker.controller || document.getElementById('pwaUpdate')) return;
            const bar = document.createElement('div');
            bar.id = 'pwaUpdate'; bar.className = 'pwa-update shadow';
            bar.innerHTML = '<i class="bi bi-arrow-repeat"></i><span>Je dostupná nová verzia aplikácie.</span><button type="button" class="btn btn-sm btn-light fw-semibold">Obnoviť</button>';
            bar.querySelector('button').addEventListener('click', () => { w.postMessage('skipWaiting'); });
            document.body.appendChild(bar);
          };
          if (reg.waiting) offerUpdate(reg.waiting);
          reg.addEventListener('updatefound', () => {
            const w = reg.installing;
            w && w.addEventListener('statechange', () => { if (w.state === 'installed') offerUpdate(w); });
          });
          let reloading = false;
          navigator.serviceWorker.addEventListener('controllerchange', () => { if (document.getElementById('pwaUpdate') && !reloading) { reloading = true; location.reload(); } });
        } catch (e) { console.warn('SW', e); }
      });
    }

    window.addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); deferred = e; showInstall(true); });
    window.addEventListener('appinstalled', () => { deferred = null; showInstall(false); FS.toast('Aplikácia bola nainštalovaná'); });
    if (isIos && !standalone()) showInstall(true);

    $(document).on('click', '#btnInstall', async (e) => {
      e.preventDefault();
      if (deferred) {
        deferred.prompt();
        const r = await deferred.userChoice.catch(() => null);
        deferred = null;
        if (r && r.outcome === 'accepted') showInstall(false);
        return;
      }
      FS.confirm(isIos
        ? 'Na iPhone/iPad otvor stránku v Safari, ťukni na tlačidlo Zdieľať (štvorec so šípkou) a vyber „Pridať na plochu“.'
        : 'V menu prehliadača vyber „Inštalovať aplikáciu“ alebo „Pridať na plochu“.');
    });
    if (standalone()) document.documentElement.classList.add('pwa-standalone');
  })();

  /* ---------- Viac účtov na zariadení (ako na sociálnych sieťach) ----------
   * V localStorage je iba zoznam účtov (meno, prihlasovacie meno) – žiadne heslá ani tokeny.
   * Zapamätaný účet má na serveri overovaný tajný token v HttpOnly cookie (JavaScript ho nevidí) → prepnutie jedným klikom.
   * Účet bez platného tokenu (nezapamätaný, po zmene hesla, po 30 dňoch nečinnosti) pýta heslo alebo odtlačok. */
  const ACC_KEY = 'fs3_accounts';
  const avHue = (id) => (Number(id) * 47) % 360;
  const avIni = (u) => { const n = String(u.name || u.username || '?').trim().split(/\s+/); return ((n[0] || '?')[0] + (n.length > 1 ? n[n.length - 1][0] : '')).toUpperCase(); };
  const avatar = (u, size) => `<span class="avatar${size ? ' avatar-' + size : ''}" style="--av-h:${avHue(u.id)}">${FS.esc(avIni(u))}</span>`;
  FS.accounts = {
    list() { try { return (JSON.parse(localStorage.getItem(ACC_KEY) || '[]') || []).filter(a => a && a.username); } catch (e) { return []; } },
    save(u) {
      if (!u || !u.username) return;
      const l = this.list().filter(x => x.username !== u.username);
      l.unshift({ id: Number(u.id) || 0, name: u.name || '', username: u.username });
      localStorage.setItem(ACC_KEY, JSON.stringify(l.slice(0, 8)));
    },
    remove(username) { localStorage.setItem(ACC_KEY, JSON.stringify(this.list().filter(x => x.username !== username))); },
  };
  FS.accountAvatar = avatar;

  // aktuálny účet si zapamätaj a v menu ukáž ostatné účty z tohto zariadenia
  (function () {
    const menu = document.querySelector('.acct-menu');
    const box = document.getElementById('acctRecent');
    if (!menu || !box) return;
    const me = { id: menu.dataset.meId, name: menu.dataset.meName, username: menu.dataset.meUsername };
    const others = FS.accounts.list().filter(u => u.username !== me.username);
    // aktuálny účet daj na začiatok zoznamu, ale nemeň poradie ostatných
    const l = FS.accounts.list().filter(x => x.username !== me.username);
    localStorage.setItem(ACC_KEY, JSON.stringify([{ id: Number(me.id), name: me.name, username: me.username }, ...l].slice(0, 8)));
    box.outerHTML = others.map(u => `<li><a class="dropdown-item acct-item" href="#" data-switch="${FS.esc(u.username)}">${avatar(u)}<span class="lh-sm"><b class="d-block">${FS.esc(u.name || u.username)}</b><small class="text-muted">@${FS.esc(u.username)}</small></span><i class="bi bi-lock ms-auto text-muted small acct-lock" title="Vyžaduje heslo"></i></a></li>`).join('');
    // účty s platným tokenom v tomto zariadení – zámok preč (prepnutie bez hesla)
    if (others.length) FS.api('account_quick', {}, 'GET').then(r => {
      (r.ids || []).forEach(id => { const u = others.find(x => Number(x.id) === Number(id)); if (u) $(`.acct-menu [data-switch="${CSS.escape(u.username)}"] .acct-lock`).removeClass('bi-lock').addClass('bi-lightning-charge text-warning').attr('title', 'Prepnutie bez hesla'); });
    }).catch(() => { });
  })();

  /* rýchle prepnutie: server overí token účtu z cookie; keď ho zariadenie nemá, vráti false a otvorí sa prihlásenie */
  FS.quickSwitch = async function (u) {
    if (!u || !u.id) return false;
    try { const r = await FS.api('account_switch', { user_id: Number(u.id) }); FS.switchingTo(r.user); return true; } catch (e) { return false; }
  };
  FS.switchingTo = function (u) {
    const ov = document.createElement('div'); ov.className = 'acct-switching';
    ov.innerHTML = `<div class="text-center">${avatar(u, 'xl')}<div class="spinner-border text-light my-3"></div><div class="fs-5 fw-semibold">Prepínam na ${FS.esc(u.name || u.username)}…</div></div>`;
    document.body.appendChild(ov);
    FS.accounts.save(u);
    setTimeout(() => { location.href = 'index.php'; }, 400);
  };

  // okno prihlásenia do iného účtu
  FS.switchAccount = function (username) {
    const known = username ? FS.accounts.list().find(a => a.username === username) : null;
    $('#acctLogin').remove();
    const $m = $(`<div class="modal fade" id="acctLogin" tabindex="-1"><div class="modal-dialog modal-dialog-centered acct-modal"><form class="modal-content" novalidate autocomplete="on">
      <div class="modal-header border-0 pb-0"><h5 class="modal-title fw-bold">${known ? 'Prepnúť účet' : 'Pridať účet'}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body pt-2">
        <div class="text-center mb-3 acct-who"></div>
        <div class="mb-2 acct-user-field"><label class="form-label small text-muted mb-1">Prihlasovacie meno</label><input class="form-control form-control-lg" name="username" autocomplete="username" autocapitalize="none" required></div>
        <div class="mb-2"><label class="form-label small text-muted mb-1">Heslo</label><input class="form-control form-control-lg" type="password" name="password" autocomplete="current-password"></div>
        <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="remember" id="acctRemember" checked><label class="form-check-label small" for="acctRemember">Zapamätať – nabudúce prepnúť bez hesla</label></div>
        <div class="acct-err text-danger small mb-2"></div>
        <button type="submit" class="btn btn-fs btn-lg w-100 fw-semibold">Prihlásiť sa</button>
        <div class="acct-or text-center text-muted small my-2">alebo</div>
        <button type="button" class="btn btn-outline-secondary btn-lg w-100 acct-wa"><i class="bi bi-fingerprint"></i> Odtlačkom prsta</button>
        ${known ? '<div class="text-center mt-3"><a href="#" class="small text-muted acct-forget">Odstrániť tento účet z tohto zariadenia</a></div>' : ''}
      </div>
      <div class="modal-footer border-0 pt-0 small text-muted d-block text-center"><i class="bi bi-shield-lock me-1"></i>Heslo overí server. Zapamätaný účet sa potom prepína jedným klikom na 30 dní.</div>
    </form></div></div>`).appendTo(document.body);
    if (known) {
      $m.find('.acct-who').html(`${avatar(known, 'xl')}<div class="fw-bold fs-5 mt-2">${FS.esc(known.name || known.username)}</div><div class="text-muted small">@${FS.esc(known.username)}</div>`);
      $m.find('[name=username]').val(known.username);
      $m.find('.acct-user-field').addClass('d-none');
    }
    if (!FS.webauthnSupported()) $m.find('.acct-wa, .acct-or').addClass('d-none');
    const modal = new bootstrap.Modal($m[0]);
    $m.on('shown.bs.modal', () => $m.find(known ? '[name=password]' : '[name=username]').trigger('focus'));
    $m.on('hidden.bs.modal', () => { modal.dispose(); $m.remove(); });
    const done = (r) => {
      const u = (r && r.user) || { username: $m.find('[name=username]').val() };
      modal.hide();
      FS.switchingTo(u);
    };
    const rem = () => $m.find('[name=remember]').is(':checked');
    const err = (e) => $m.find('.acct-err').text(e.message || String(e));
    $m.find('form').on('submit', async (e) => {
      e.preventDefault();
      $m.find('.acct-err').text('');
      const username = $m.find('[name=username]').val().trim(), password = $m.find('[name=password]').val();
      if (!username || !password) { err('Zadaj prihlasovacie meno aj heslo.'); return; }
      const $b = $m.find('[type=submit]').prop('disabled', true);
      try { done(await FS.api('login', { username, password, remember: rem() })); } catch (ex) { err(ex); $b.prop('disabled', false); }
    });
    $m.on('click', '.acct-wa', async () => {
      $m.find('.acct-err').text('');
      try { done(await FS.webauthnLogin($m.find('[name=username]').val().trim(), rem())); }
      catch (ex) { err(ex.name === 'NotAllowedError' ? 'Prihlásenie odtlačkom bolo zrušené.' : ex); }
    });
    $m.on('click', '.acct-forget', (e) => {
      e.preventDefault();
      FS.accounts.remove(known.username);
      if (known.id) FS.api('account_forget', { user_id: Number(known.id) }).catch(() => { });
      modal.hide();
      $(`.acct-menu [data-switch="${CSS.escape(known.username)}"]`).closest('li').remove();
      FS.toast('Účet bol odstránený z tohto zariadenia');
    });
    modal.show();
  };
  $(document).on('click', '[data-switch]', async function (e) {
    e.preventDefault();
    const u = FS.accounts.list().find(a => a.username === this.dataset.switch);
    if (await FS.quickSwitch(u)) return;
    FS.switchAccount(this.dataset.switch);
  });
  $(document).on('click', '#btnAddAccount', (e) => { e.preventDefault(); FS.switchAccount(null); });

  /* ---------- odhlásenie ---------- */
  $(document).on('click', '#btnLogout', async (e) => {
    e.preventDefault();
    try { await FS.api('logout'); } catch (err) { }
    location.href = 'login.php';
  });
})();

/* „Všetko“ pri obrovských tabuľkách: server pošle na obrazovku najviac 5 000 riadkov – povedz to pri počte záznamov
   (export „všetko“ ide mimo obrazovky a dostane všetky riadky) */
(function () {
  if (!window.jQuery) return;
  $(document).on('xhr.dt', function (e, S, json) { if (S) S._fsCapped = json && json.capped ? json.capped : 0; });
  $(document).on('draw.dt', function (e, S) {
    if (!S || !S.nTableWrapper) return;
    const $i = $(S.nTableWrapper).find('.dt-info').first();
    $i.find('.dt-capped').remove();
    if (S._fsCapped) $i.append(` <span class="dt-capped text-warning-emphasis">· zobrazených prvých ${Number(S._fsCapped).toLocaleString('sk-SK')} – zúž filter alebo exportuj</span>`);
  });
})();
