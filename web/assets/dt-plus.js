/* Vylepšenia všetkých tabuliek (DataTables):
 *  stĺpce – skryť / presunúť, uložené pohľady, súhrn (za celý filter), hromadná úprava,
 *  zoskupenie, klávesové skratky, hustota riadkov, ukotvenie stĺpcov a hlavičky,
 *  export iba vybraných riadkov, zvýraznenie hľadaného textu.
 * Nastavenia sa ukladajú do stavu tabuľky (k účtu na serveri), hustota platí pre všetky tabuľky.
 */
(function () {
  'use strict';
  if (!window.DataTable || !window.FS) return;
  const D = DataTable;
  const esc = FS.esc;

  // presun stĺpcov iba cez menu (ťahanie hlavičky by sa bilo so zoradením a so zmenou šírky)
  D.defaults.colReorder = { enable: false };

  /* ---------- Hustota riadkov (pre všetky tabuľky) ---------- */
  const DENS = { compact: 'Kompaktné', normal: 'Normálne', large: 'Veľké' };
  const setDensity = (d) => {
    if (!DENS[d]) d = 'normal';
    document.documentElement.setAttribute('data-dt-density', d);
    try { localStorage.setItem('fs3_density', d); } catch (e) { }
    $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
  };
  document.documentElement.setAttribute('data-dt-density', localStorage.getItem('fs3_density') || 'normal');
  // výška lepiacej navigácie – pod ňou sa drží hlavička tabuľky
  const navH = () => { const n = document.querySelector('.fs-navbar.sticky-top'); document.documentElement.style.setProperty('--fs-nav-h', (n ? n.offsetHeight : 0) + 'px'); };
  navH(); window.addEventListener('resize', navH); document.addEventListener('DOMContentLoaded', navH);

  const plain = (html) => { const d = document.createElement('div'); d.innerHTML = String(html ?? ''); return (d.textContent || '').trim(); };
  const colInfo = (dt) => dt.settings()[0].aoColumns.map((co, i) => ({
    co, i, orig: co._crOriginalIdx ?? i,
    title: plain(co.sTitle) || plain($(dt.column(i).header()).text()),
    fixed: /\bdt-actions\b/.test(co.sClass || '') || /\bno-export\b/.test(co.sClass || '') && !plain(co.sTitle),
    visible: dt.column(i).visible(), orderable: co.bSortable !== false,
  }));
  const curIdx = (S, orig) => S.aoColumns.findIndex((c, i) => (c._crOriginalIdx ?? i) === orig);
  const fmtNum = (v, type) => v === null || v === undefined ? '–' : (type === 'time' ? FS.fmtTime(v) : (Math.round(v * 100) / 100).toLocaleString('sk-SK'));

  /* ---------- Ukotvenie prvých stĺpcov a hlavičky ---------- */
  function applyFix(dt, S) {
    const $c = $(dt.table().container());
    const id = 'fsfix-' + (S.sTableId || 'x');
    let st = document.getElementById(id);
    if (!st) { st = document.createElement('style'); st.id = id; document.head.appendChild(st); }
    const n = Math.max(0, Math.min(2, +S._fsFix || 0));
    $c.toggleClass('dt-fixed-cols', n > 0);
    if (!n) { st.textContent = ''; return; }
    const sel = '#' + CSS.escape(S.sTableId + '_wrapper');
    const $ths = $c.find('.dt-scroll-head thead tr:first-child > th:visible, .dt-scroll-head thead tr:first-child > td:visible');
    let left = 0, css = '';
    for (let k = 1; k <= n && k <= $ths.length; k++) {
      css += `${sel} .dt-scroll-head thead > tr > :nth-child(${k}), ${sel} .dt-scroll-body tbody > tr:not(.dt-group) > :nth-child(${k}), ${sel} .dt-scroll-foot tfoot > tr > :nth-child(${k})`
        + `{position:sticky;left:${left}px;z-index:3;background-color:var(--bs-body-bg);}`
        + (k === n ? `${sel} .dt-scroll-body tbody > tr:not(.dt-group) > :nth-child(${k}), ${sel} .dt-scroll-head thead > tr > :nth-child(${k}){box-shadow:inset -1px 0 0 var(--bs-border-color), 6px 0 8px -6px rgba(15,23,42,.18);}` : '');
      left += $ths.eq(k - 1).outerWidth();
    }
    st.textContent = css;
  }

  /* ---------- Zvýraznenie hľadaného textu ---------- */
  const fold = (c) => c.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  function highlight(dt, S) {
    const body = dt.table().body();
    $(body).find('mark.dt-hl').each(function () { const p = this.parentNode; p.replaceChild(document.createTextNode(this.textContent), this); p.normalize(); });
    const terms = [];
    String(dt.search() || '').split(/\s+/).forEach(w => w && terms.push(w));
    dt.columns().every(function () {
      const co = S.aoColumns[this.index()];
      const v = this.search();
      if (v && co._fsFlt && co._fsFlt.type !== 'select' && co._fsFlt.type !== 'bool' && !FS.parseRange(v, co._fsFlt.type === 'date' ? 'date' : 'num')) terms.push(v);
    });
    const T = [...new Set(terms.map(t => [...t].map(fold).join('')).filter(t => t.length >= 2))];
    if (!T.length) return;
    const walker = document.createTreeWalker(body, NodeFilter.SHOW_TEXT, {
      acceptNode: (n) => n.nodeValue.trim() && !$(n.parentNode).closest('button,select,input,textarea,.dt-group,.badge-nohl').length ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT,
    });
    const nodes = []; while (walker.nextNode()) nodes.push(walker.currentNode);
    nodes.forEach(node => {
      const txt = node.nodeValue;
      const f = [...txt].map(fold).join('');
      if (f.length !== txt.length) return; // nezvyčajné znaky – radšej bez zvýraznenia
      const marks = [];
      T.forEach(t => { let p = f.indexOf(t); while (p >= 0) { marks.push([p, p + t.length]); p = f.indexOf(t, p + t.length); } });
      if (!marks.length) return;
      marks.sort((a, b) => a[0] - b[0]);
      const merged = [];
      marks.forEach(m => { const l = merged[merged.length - 1]; if (l && m[0] <= l[1]) l[1] = Math.max(l[1], m[1]); else merged.push(m.slice()); });
      const frag = document.createDocumentFragment(); let pos = 0;
      merged.forEach(([a, b]) => {
        if (a > pos) frag.appendChild(document.createTextNode(txt.slice(pos, a)));
        const mk = document.createElement('mark'); mk.className = 'dt-hl'; mk.textContent = txt.slice(a, b); frag.appendChild(mk); pos = b;
      });
      if (pos < txt.length) frag.appendChild(document.createTextNode(txt.slice(pos)));
      node.parentNode.replaceChild(frag, node);
    });
  }

  /* ---------- Zoskupenie riadkov ---------- */
  function setGroup(dt, S, orig) {
    S._fsGrp = orig === null || orig === undefined || orig === '' ? null : +orig;
    S._fsGrpClosed = new Set();
    if (S.oFeatures.bSort !== false) {
      const gi = S._fsGrp === null ? -1 : curIdx(S, S._fsGrp);
      dt.order.fixed(gi >= 0 ? { pre: [[gi, 'asc']] } : {});
    }
    dt.draw(false);
  }
  function drawGroups(dt, S) {
    const $body = $(dt.table().body());
    $body.find('tr.dt-group').remove();
    if (S._fsGrp === null || S._fsGrp === undefined) return;
    const gi = curIdx(S, S._fsGrp);
    if (gi < 0) return;
    const title = plain(S.aoColumns[gi].sTitle);
    const nVis = dt.columns(':visible').count();
    const rows = dt.rows({ page: 'current' });
    const groups = [];
    rows.every(function () {
      const node = this.node(); if (!node) return;
      const val = plain(dt.cell(this.index(), gi).render('display')) || '(prázdne)';
      let g = groups[groups.length - 1];
      if (!g || g.val !== val) { g = { val, nodes: [] }; groups.push(g); }
      g.nodes.push(node);
    });
    S._fsGrpClosed = S._fsGrpClosed || new Set();
    groups.forEach(g => {
      const closed = S._fsGrpClosed.has(g.val);
      const $g = $(`<tr class="dt-group${closed ? ' closed' : ''}"><td colspan="${nVis}"><i class="bi bi-chevron-down"></i> <span class="text-muted small">${esc(title)}:</span> <b></b> <span class="badge rounded-pill text-bg-light ms-1">${g.nodes.length}</span></td></tr>`);
      $g.find('b').text(g.val);
      $g.on('click', () => {
        S._fsGrpClosed.has(g.val) ? S._fsGrpClosed.delete(g.val) : S._fsGrpClosed.add(g.val);
        $g.toggleClass('closed'); $(g.nodes).toggleClass('d-none', S._fsGrpClosed.has(g.val));
      });
      $(g.nodes[0]).before($g);
      $(g.nodes).toggleClass('d-none', closed);
    });
  }

  /* ---------- Súhrn za celý filter ---------- */
  function renderSum(dt, S) {
    const $c = $(dt.table().container());
    let $sum = $c.children('.dt-sum');
    if (!$sum.length) { $sum = $('<div class="dt-sum"></div>'); const $t = $c.find('.dt-layout-table').first(); $t.length ? $t.after($sum) : $c.append($sum); }
    const items = [];
    const json = FS.dtServer(dt) ? (dt.ajax.json() || {}) : null;
    S.aoColumns.forEach((co, i) => {
      if (!dt.column(i).visible()) return;
      let a = null;
      const type = co.fsAgg || (json && json.agg && json.agg[co.mData] ? 'num' : null);
      if (!type) return;
      if (json) a = json.agg && json.agg[co.mData];
      else {
        const vals = dt.rows({ search: 'applied' }).data().toArray().map(r => co.fsVal ? co.fsVal(r) : FS.parseNum(r[co.mData])).filter(v => v !== null && v !== undefined && !isNaN(v));
        a = vals.length ? { n: vals.length, sum: vals.reduce((x, y) => x + y, 0), min: Math.min(...vals), max: Math.max(...vals) } : { n: 0 };
        if (a.n) a.avg = a.sum / a.n;
      }
      if (!a || !a.n) return;
      const t = plain(co.sTitle);
      const sumFirst = type === 'sum';
      items.push(`<span class="dt-sum-item"><b>${esc(t)}</b> ${sumFirst ? `Σ ${fmtNum(a.sum)} · ` : ''}Ø ${fmtNum(a.avg, type)} <span class="text-muted">· min ${fmtNum(a.min, type)} · max ${fmtNum(a.max, type)} · ${a.n}×</span></span>`);
    });
    $sum.toggleClass('d-none', !items.length || S._fsSum === false)
      .html(items.length ? '<span class="dt-sum-lbl"><i class="bi bi-calculator"></i> Súhrn filtra</span>' + items.join('') : '');
  }

  /* ---------- Uložené pohľady ---------- */
  const viewsKey = (S) => ('views:' + FS.dtKey(S)).slice(0, 120);
  async function viewsLoad(S) {
    const k = viewsKey(S);
    if (FS.csrf()) { try { const r = await FS.api('ui_state_get', { key: k }, 'GET'); return (r.state && r.state.list) || []; } catch (e) { } }
    try { return JSON.parse(localStorage.getItem('fs3_' + k) || '{}').list || []; } catch (e) { return []; }
  }
  async function viewsSave(S, list) {
    const k = viewsKey(S), data = { list: list.slice(0, 15) };
    try { localStorage.setItem('fs3_' + k, JSON.stringify(data)); } catch (e) { }
    if (FS.csrf()) await FS.api('ui_state_save', { key: k, state: data });
  }

  /* ---------- Menu „Tabuľka“ ---------- */
  function buildMenu(dt, S) {
    const $search = $(dt.table().container()).find('.dt-search').first();
    if (!$search.length || $search.find('.dt-plus').length) return;
    const $w = $(`<div class="dropdown dt-plus d-inline-block ms-2">
      <button type="button" class="btn btn-sm btn-light" data-bs-toggle="dropdown" data-bs-auto-close="outside" title="Nastavenie tabuľky – stĺpce, pohľady, zoskupenie, hustota"><i class="bi bi-sliders"></i></button>
      <div class="dropdown-menu dropdown-menu-end shadow p-0 dt-plus-menu"></div></div>`);
    $search.append($w);
    const $m = $w.find('.dt-plus-menu');
    // menu sa zobrazí v <body> (mimo štýlov poľa hľadania a mimo posúvanej tabuľky)
    $w.on('show.bs.dropdown', () => { $m.appendTo(document.body); render(); }).on('hidden.bs.dropdown', () => $m.appendTo($w));
    $m.on('click keydown', e => e.stopPropagation());

    function render() {
      const cols = colInfo(dt);
      const movable = cols.filter(c => !c.fixed && c.title);
      const canMove = !!dt.colReorder;
      const hasAgg = S.aoColumns.some(co => co.fsAgg) || FS.dtServer(dt) && Object.keys((dt.ajax.json() || {}).agg || {}).length;
      $m.html(`
        <div class="dt-plus-sec"><div class="dt-plus-h"><i class="bi bi-layout-three-columns"></i> Stĺpce <small class="text-muted fw-normal">${canMove ? '– ťahaním zmeníš poradie' : ''}</small></div>
          <ul class="dt-cols list-unstyled mb-1"></ul>
          ${canMove ? '<button type="button" class="btn btn-sm btn-link p-0 small" data-reset-order>Pôvodné poradie a všetky stĺpce</button>' : ''}</div>
        <div class="dt-plus-sec"><div class="dt-plus-h"><i class="bi bi-pin-angle"></i> Ukotviť stĺpce vľavo</div>
          <div class="btn-group btn-group-sm w-100" data-fix>${[0, 1, 2].map(n => `<button type="button" class="btn btn-outline-secondary${(+S._fsFix || 0) === n ? ' active' : ''}" data-v="${n}">${n ? n : 'Nie'}</button>`).join('')}</div></div>
        <div class="dt-plus-sec"><div class="dt-plus-h"><i class="bi bi-collection"></i> Zoskupiť podľa</div>
          <select class="form-select form-select-sm" data-grp><option value="">— bez zoskupenia —</option>${cols.filter(c => c.title && !c.fixed).map(c => `<option value="${c.orig}"${S._fsGrp === c.orig ? ' selected' : ''}>${esc(c.title)}</option>`).join('')}</select></div>
        ${hasAgg ? `<div class="dt-plus-sec"><label class="form-check form-switch mb-0 small"><input class="form-check-input" type="checkbox" data-sum ${S._fsSum !== false ? 'checked' : ''}> <span class="form-check-label"><i class="bi bi-calculator"></i> Súhrn (priemer, min, max) za celý filter</span></label></div>` : ''}
        <div class="dt-plus-sec"><div class="dt-plus-h"><i class="bi bi-arrows-vertical"></i> Hustota riadkov <small class="text-muted fw-normal">(všetky tabuľky)</small></div>
          <div class="btn-group btn-group-sm w-100" data-dens>${Object.entries(DENS).map(([k, v]) => `<button type="button" class="btn btn-outline-secondary${document.documentElement.getAttribute('data-dt-density') === k ? ' active' : ''}" data-v="${k}">${v}</button>`).join('')}</div></div>
        <div class="dt-plus-sec"><div class="dt-plus-h"><i class="bi bi-bookmark-star"></i> Uložené pohľady</div>
          <div class="dt-views small text-muted">Načítavam…</div>
          <div class="input-group input-group-sm mt-2"><input class="form-control" maxlength="40" placeholder="Názov, napr. Ženy 2026" data-vname><button type="button" class="btn btn-fs" data-vsave><i class="bi bi-plus-lg"></i> Uložiť</button></div>
          <div class="form-text">Pohľad si pamätá filtre, hľadanie, zoradenie, stĺpce a zoskupenie.</div></div>
        <div class="dt-plus-sec dt-plus-keys small text-muted"><i class="bi bi-keyboard"></i> <kbd>/</kbd> hľadať · <kbd>↑</kbd><kbd>↓</kbd> riadok · <kbd>Enter</kbd> upraviť · <kbd>Del</kbd> zmazať · <kbd>Medzerník</kbd> vybrať · <kbd>PgUp</kbd><kbd>PgDn</kbd> strana</div>`);
      // stĺpce
      const $ul = $m.find('.dt-cols');
      movable.forEach(c => $ul.append(`<li data-orig="${c.orig}"><span class="dt-col-h${canMove ? '' : ' invisible'}"><i class="bi bi-grip-vertical"></i></span><label class="form-check mb-0 flex-grow-1"><input type="checkbox" class="form-check-input" ${c.visible ? 'checked' : ''}> <span class="form-check-label">${esc(c.title)}</span></label></li>`));
      $ul.on('change', 'input', function () {
        const orig = +$(this).closest('li').data('orig');
        if (!this.checked && $ul.find('input:checked').length === 0) { this.checked = true; return; }
        dt.column(curIdx(S, orig)).visible(this.checked);
        dt.columns.adjust(); dt.state.save();
      });
      if (canMove && window.Sortable) Sortable.create($ul[0], {
        handle: '.dt-col-h', animation: 120, onEnd: () => {
          const cur = dt.colReorder.order();
          const want = $ul.children().map((k, li) => +$(li).data('orig')).get();
          const slots = cur.map((o, pos) => want.includes(o) ? pos : -1).filter(p => p >= 0);
          const next = cur.slice(); slots.forEach((p, k) => { next[p] = want[k]; });
          dt.colReorder.order(next, true); dt.state.save();
        },
      });
      $m.find('[data-reset-order]').on('click', () => { dt.colReorder.reset(); dt.columns().visible(true); dt.columns.adjust(); dt.state.save(); render(); });
      $m.find('[data-fix] button').on('click', function () { S._fsFix = +$(this).data('v'); applyFix(dt, S); dt.state.save(); $(this).addClass('active').siblings().removeClass('active'); });
      $m.find('[data-grp]').on('change', function () { setGroup(dt, S, this.value); dt.state.save(); });
      $m.find('[data-sum]').on('change', function () { S._fsSum = this.checked; renderSum(dt, S); dt.state.save(); });
      $m.find('[data-dens] button').on('click', function () { setDensity($(this).data('v')); $(this).addClass('active').siblings().removeClass('active'); setTimeout(() => applyFix(dt, S), 50); });
      // pohľady
      const drawViews = async () => {
        const list = await viewsLoad(S);
        const $v = $m.find('.dt-views').empty().removeClass('text-muted');
        if (!list.length) { $v.addClass('text-muted').text('Zatiaľ žiadne. Nastav filtre a ulož pohľad.'); return; }
        list.forEach((v, k) => $v.append($('<div class="dt-view"></div>')
          .append($('<button type="button" class="btn btn-sm btn-light flex-grow-1 text-start text-truncate"></button>').text(v.n).prepend('<i class="bi bi-bookmark me-1"></i>').on('click', async () => {
            const st = Object.assign({}, v.s, { time: Date.now() });
            await FS.dtSaveState(S, st); location.reload();
          }))
          .append($('<button type="button" class="btn btn-sm btn-light text-danger" title="Zmazať pohľad"><i class="bi bi-x-lg"></i></button>').on('click', async () => {
            list.splice(k, 1); await viewsSave(S, list); drawViews();
          }))));
      };
      drawViews();
      $m.find('[data-vsave]').on('click', async () => {
        const n = String($m.find('[data-vname]').val() || '').trim();
        if (!n) { $m.find('[data-vname]').trigger('focus'); return; }
        const list = await viewsLoad(S);
        const st = JSON.parse(JSON.stringify(dt.state()));
        const i = list.findIndex(v => v.n === n);
        if (i >= 0) list[i].s = st; else list.push({ n, s: st });
        try { await viewsSave(S, list); FS.toast('Pohľad „' + n + '“ uložený'); $m.find('[data-vname]').val(''); drawViews(); } catch (e) { FS.err(e); }
      });
      $m.find('[data-vname]').on('keydown', e => { if (e.key === 'Enter') $m.find('[data-vsave]').trigger('click'); });
    }
  }

  /* ---------- Klávesové skratky ---------- */
  document.addEventListener('keydown', (e) => {
    if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
    if ($(e.target).closest('input,textarea,select,[contenteditable]').length || $('.modal.show').length) return;
    const $s = $('.dt-search input[type=search]:visible').first();
    if ($s.length) { e.preventDefault(); $s.trigger('focus').select(); }
  });
  function keyboard(dt, S) {
    const $c = $(dt.table().container());
    const $body = $(dt.table().body());
    $c.attr('tabindex', '-1').addClass('dt-kb-wrap');
    const rows = () => $body.children('tr:not(.dt-group):not(.d-none)').filter((k, tr) => !!dt.row(tr).data());
    const setActive = ($tr) => {
      if (!$tr || !$tr.length) return;
      $body.find('tr.dt-kb').removeClass('dt-kb'); $tr.addClass('dt-kb');
      const el = $tr[0], sc = $c.find('.dt-scroll-body')[0];
      el.scrollIntoView({ block: 'nearest' });
      if (sc) sc.scrollLeft = sc.scrollLeft; // len vertikálne
    };
    $body.on('click', 'tr', function (e) { if (!$(e.target).closest('a,button,input,select,label,.inline-editor').length) { setActive($(this)); $c.trigger('focus', { preventScroll: true }); } });
    $c.on('keydown', function (e) {
      if ($(e.target).closest('input,textarea,select,.dropdown-menu').length) return;
      const $r = rows(); if (!$r.length && !['PageDown', 'PageUp'].includes(e.key)) return;
      let $a = $r.filter('.dt-kb'); const i = $r.index($a);
      const go = (k) => { e.preventDefault(); setActive($r.eq(Math.max(0, Math.min($r.length - 1, k)))); };
      switch (e.key) {
        case 'ArrowDown':
          if (i === $r.length - 1 && dt.page.info().page < dt.page.info().pages - 1) { e.preventDefault(); dt.one('draw', () => setActive(rows().first())); dt.page('next').draw('page'); } else go(i + 1);
          break;
        case 'ArrowUp':
          if (i === 0 && dt.page.info().page > 0) { e.preventDefault(); dt.one('draw', () => setActive(rows().last())); dt.page('previous').draw('page'); } else go(i < 0 ? 0 : i - 1);
          break;
        case 'Home': go(0); break;
        case 'End': go($r.length - 1); break;
        case 'PageDown': e.preventDefault(); dt.page('next').draw('page'); break;
        case 'PageUp': e.preventDefault(); dt.page('previous').draw('page'); break;
        case 'Enter': {
          if (!$a.length) return; e.preventDefault();
          const $ed = $a.find('[data-act="edit"]').first();
          if ($ed.length) $ed.trigger('click'); else if ($a.find('a[href]').length) $a.find('a[href]')[0].click(); else $a.trigger('dblclick');
          break;
        }
        case 'Delete': { if (!$a.length) return; const $d = $a.find('[data-act="del"]').first(); if ($d.length) { e.preventDefault(); $d.trigger('click'); } break; }
        case ' ': { if (!$a.length) return; const $cb = $a.find('.bulk-sel').first(); if ($cb.length) { e.preventDefault(); $cb.prop('checked', !$cb.prop('checked')).trigger('change'); } break; }
      }
    });
    dt.on('draw', () => { /* aktívny riadok po prekreslení zanikne */ });
  }

  /* ---------- Napojenie na každú tabuľku ---------- */
  $(document).on('init.dt', function (e, S) {
    if (e.namespace !== 'dt') return;
    if (S.oInit.fsPlus === false || S._fsPlusOn) return;
    S._fsPlusOn = true;
    const dt = new D.Api(S);
    const L = S._fsLoaded || {};
    S._fsFix = L.fsFix ?? (window.innerWidth < 576 ? 0 : 1);
    S._fsSum = L.fsSum ?? true;
    (S._fsSaveHooks = S._fsSaveHooks || []).push(d => { d.fsFix = S._fsFix; d.fsGrp = S._fsGrp ?? null; d.fsSum = S._fsSum; });
    buildMenu(dt, S);
    keyboard(dt, S);
    const after = () => { drawGroups(dt, S); highlight(dt, S); renderSum(dt, S); applyFix(dt, S); };
    dt.on('draw', after);
    dt.on('columns-reordered column-visibility', () => { FS._applyWidths && FS._applyWidths(dt); setTimeout(() => { applyFix(dt, S); renderSum(dt, S); }, 0); });
    $(window).on('resize', () => applyFix(dt, S));
    if (L.fsGrp !== null && L.fsGrp !== undefined) setGroup(dt, S, L.fsGrp); else after();
  });

  /* ---------- Hromadná úprava ----------
   * opts: { title, fields: [{name, label, type: select|bool|text|number|int|date, options}], canRow, save(ids, field, value) → {changed, skipped} }
   */
  FS.bulkEdit = function (dt, bulk, opts) {
    if (!opts.fields || !opts.fields.length) return;
    const can = opts.canRow || (() => true);
    const $btn = $('<button type="button" class="btn btn-sm btn-outline-secondary bulk-edit-btn me-2" title="Hromadná úprava – nastaví jedno pole vybraným riadkom"><i class="bi bi-pencil-square"></i> <span class="d-none d-sm-inline">Hromadne upraviť</span></button>');
    const place = () => { const $b = $(dt.table().container()).find('.bulk-btn').first(); if ($b.length && !$b.prev('.bulk-edit-btn').length) $b.before($btn); };
    place(); dt.on('init draw', place);
    $btn.on('click', async () => {
      let filtered;
      try { $btn.prop('disabled', true); filtered = (await FS.dtFetchAll(dt)).filter(can); } catch (e) { FS.err(e); return; } finally { $btn.prop('disabled', false); }
      const selected = [...(bulk.rows || new Map()).values()].filter(r => bulk.sel.has(String(r.id)) && can(r));
      const $m = $(`<div class="modal fade" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down"><form class="modal-content" novalidate>
        <div class="modal-header"><h5 class="modal-title"><i class="bi bi-pencil-square text-fs me-2"></i>Hromadná úprava – ${esc(opts.title || '')}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <div class="vstack gap-2 mb-3">
            <label class="bulk-opt"><input class="form-check-input me-2" type="radio" name="bm" value="sel" ${selected.length ? 'checked' : 'disabled'}><span><b>Vybrané riadky</b> <span class="badge text-bg-secondary">${selected.length}</span></span></label>
            <label class="bulk-opt"><input class="form-check-input me-2" type="radio" name="bm" value="flt" ${selected.length ? '' : 'checked'} ${filtered.length ? '' : 'disabled'}><span><b>Všetko, čo zobrazuje filter</b> <span class="badge text-bg-secondary">${filtered.length}</span></span></label>
          </div>
          <label class="form-label small fw-semibold">Pole</label>
          <select class="form-select mb-3" data-f>${opts.fields.map((f, k) => `<option value="${k}">${esc(f.label)}</option>`).join('')}</select>
          <label class="form-label small fw-semibold">Nová hodnota</label>
          <div data-v></div>
          <div class="alert alert-light border small mt-3 mb-0"><i class="bi bi-info-circle me-1"></i>Zmena sa uloží naraz – ak by niektorý záznam nešiel uložiť, nezmení sa nič. Každá zmena sa zapíše do histórie zmien.</div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Zrušiť</button><button type="submit" class="btn btn-fs"><i class="bi bi-check-lg"></i> Uložiť <span></span></button></div>
      </form></div></div>`).appendTo(document.body);
      const modal = new bootstrap.Modal($m[0]);
      $m.on('hidden.bs.modal', () => { modal.dispose(); $m.remove(); });
      const field = () => opts.fields[+$m.find('[data-f]').val()];
      const list = () => $m.find('[name=bm]:checked').val() === 'sel' ? selected : filtered;
      const drawInput = () => {
        const f = field(), $v = $m.find('[data-v]').empty();
        let $i;
        if (f.type === 'bool') $i = $('<select class="form-select"><option value="1">Áno</option><option value="0">Nie</option></select>');
        else if (f.type === 'select') { $i = $('<select class="form-select"></select>'); if (!f.required) $i.append('<option value="">— prázdne —</option>'); (f.options || []).forEach(o => $i.append($('<option>').val(o.id).text(o.text))); }
        else $i = $('<input class="form-control">').attr({ type: f.type === 'date' ? 'date' : (f.type === 'int' ? 'number' : 'text'), inputmode: f.type === 'number' ? 'decimal' : null, maxlength: 255 });
        $i.attr('data-val', '');
        $v.append($i);
        if (f.type === 'select' && (f.options || []).length > 8) FS.select2($i, { dropdownParent: $m });
      };
      const upd = () => $m.find('[type=submit] span').text(list().length ? `(${list().length})` : '');
      $m.on('change', '[data-f]', drawInput).on('change', '[name=bm]', upd);
      drawInput(); upd();
      $m.find('form').on('submit', async (e) => {
        e.preventDefault();
        const rows = list(); if (!rows.length) return;
        const f = field(), val = $m.find('[data-val]').val();
        if (rows.length > 20 && !await FS.confirm(`Naozaj nastaviť „${f.label}“ pre ${rows.length} záznamov?`)) return;
        const $b = $m.find('[type=submit]').prop('disabled', true);
        try {
          const r = await opts.save(rows.map(x => x.id), f.name, val);
          modal.hide();
          FS.toast(`Upravených ${r.changed}` + (r.skipped ? `, preskočených ${r.skipped}` : ''));
          dt.ajax.reload(null, false);
        } catch (err) { FS.err(err); $b.prop('disabled', false); }
      });
      modal.show();
    });
  };
})();
