/* Live tabuľka (mriežka štvorcov, predvolene 6×5) */
window.FSLive = (function () {
  'use strict';
  let THEMES = {
    dark: { bg: '#0f172a', cell: '#1e293b', text: '#ffffff', muted: '#94a3b8', accent: '#f59e0b', head1: '#7f1d1d', head2: '#b91c1c', place: '#fbbf24' },
    light: { bg: '#eef2f7', cell: '#ffffff', text: '#0f172a', muted: '#64748b', accent: '#f59e0b', head1: '#1e293b', head2: '#334155', place: '#c81e1e' },
    fire: { bg: '#1a0505', cell: '#3a0d0d', text: '#ffffff', muted: '#fca5a5', accent: '#fbbf24', head1: '#7f1d1d', head2: '#ea580c', place: '#fde047' },
    blue: { bg: '#06122b', cell: '#0f2557', text: '#ffffff', muted: '#93c5fd', accent: '#38bdf8', head1: '#1e3a8a', head2: '#2563eb', place: '#7dd3fc' },
    green: { bg: '#052e16', cell: '#14532d', text: '#ffffff', muted: '#86efac', accent: '#facc15', head1: '#14532d', head2: '#16a34a', place: '#fde047' },
  };
  const FLAG_ICON = { OK: 'check-circle-fill', D: 'x-octagon-fill', NP: 'exclamation-triangle-fill', 'N/A': 'hourglass-split' };
  let curPage = null, P, data = null, serverCfg = null, cfg = null, page = 0, pages = [], lastStamp = '', rotTimer = null, refTimer = null, flags = [], pageStart = Date.now();
  const qs = new URLSearchParams(location.search);
  const esc = FS.esc, ft = FS.fmtTime;

  function localOverride() {
    if (!qs.has('cfg')) return null;
    try { return JSON.parse(decodeURIComponent(escape(atob(qs.get('cfg').replace(/-/g, '+').replace(/_/g, '/'))))); } catch (e) { return null; }
  }
  const merge = (a, b) => { const o = JSON.parse(JSON.stringify(a)); if (b) Object.keys(b).forEach(k => { o[k] = (b[k] && typeof b[k] === 'object' && !Array.isArray(b[k])) ? Object.assign({}, o[k], b[k]) : b[k]; }); return o; };
  const isMobile = () => cfg.mobileAuto && window.innerWidth < 768;

  async function load() {
    try {
      const j = await FS.api('live', cfg && lastStamp ? { event_id: P.id, stamp: lastStamp } : { event_id: P.id }, 'GET');
      if (j.same || (j.stamp === lastStamp && cfg)) return;
      lastStamp = j.stamp;
      data = j;
      const prev = JSON.stringify(cfg);
      serverCfg = j.config;
      // počas úprav nastavení neprepisuj rozpracovaný náhľad
      if (!cfg || !document.getElementById('cfg').classList.contains('show')) cfg = merge(serverCfg, localOverride());
      if (JSON.stringify(cfg) !== prev) { applyLook(); fillCfgForm(); restartTimers(); }
      buildPages();
      render();
    } catch (e) { console.error(e); }
  }

  function colors() { return cfg.theme === 'custom' ? cfg.colors : (THEMES[cfg.theme] || THEMES.dark); }

  function applyLook() {
    const c = colors(), root = document.documentElement.style;
    root.setProperty('--lv-bg', c.bg); root.setProperty('--lv-cell', c.cell); root.setProperty('--lv-text', c.text);
    root.setProperty('--lv-muted', c.muted); root.setProperty('--lv-accent', c.accent); root.setProperty('--lv-h1', c.head1);
    root.setProperty('--lv-h2', c.head2); root.setProperty('--lv-place', c.place);
    root.setProperty('--lv-radius', cfg.radius + 'px'); root.setProperty('--lv-gap', cfg.gap + 'px');
    const lvEl = document.getElementById('lv');
    lvEl.style.setProperty('--fs', (cfg.font || 100) / 100);
    const sz = cfg.sizes || {};
    ['startno', 'place', 'team', 'cat', 'times', 'final', 'flag', 'pts', 'ticker'].forEach(k => lvEl.style.setProperty('--sz-' + k, (sz[k] || 100) / 100));
    document.getElementById('lvHead').style.display = cfg.show.header ? '' : 'none';
    document.getElementById('lvClock').style.display = cfg.show.clock ? '' : 'none';
    document.getElementById('lvTicker').style.display = cfg.show.ticker ? '' : 'none';
  }

  const gkey = (r) => (r.sex_type_id || 0) + '-' + (r.categ_type_id || 0);

  // zoradenie v kategórii: štartové číslo (predvolené) / výsledný čas / verdikt
  function sortRows(rows) {
    const by = cfg.sort || 'start';
    const r = rows.slice();
    if (by === 'start') r.sort((a, b) => a.start_no - b.start_no);
    else if (by === 'flag') {
      const k = (x) => x.is_pending ? 999 : (Number(x.is_valid) ? 0 : 1 + Number(x.flag_sort || 0));
      const t = (x) => (Number(x.is_valid) && x.final_time !== null ? Number(x.final_time) : 99999);
      r.sort((a, b) => (k(a) - k(b)) || (t(a) - t(b)) || (a.start_no - b.start_no));
    }
    return r; // 'time' = poradie zo servera
  }

  function buildPages() {
    const mobile = isMobile();
    const per = mobile ? 9999 : cfg.cols * cfg.rows;
    pages = [];
    const groups = data.groups;
    const push = (title, items, grps) => {
      grps = grps || [];
      if (!items.length) { pages.push({ title, items: [], grps }); return; }
      for (let i = 0; i < items.length; i += per) pages.push({ title, items: items.slice(i, i + per), grps });
    };
    if (cfg.mode === 'start') {
      if (cfg.group === 'rotate') groups.forEach(g => push(g.sex_name + ' – ' + g.categ_name, data.start_list.filter(r => r.is_competitive && gkey(r) === g.key), [g]));
      else if (cfg.group === 'all') push('Štartová listina', data.start_list, groups);
      else { const g = groups.find(x => x.key === cfg.group); push(g ? g.sex_name + ' – ' + g.categ_name : '', data.start_list.filter(r => gkey(r) === cfg.group), g ? [g] : []); }
    } else if (cfg.group === 'rotate' || cfg.group === 'all') {
      groups.forEach(g => push(g.sex_name + ' – ' + g.categ_name, sortRows(g.rows), [g]));
      if (mobile) { const all = pages.flatMap(p => p.items.map(it => Object.assign({ _grp: p.title }, it))); pages = [{ title: 'Všetky kategórie', items: all, grps: groups }]; }
    } else {
      const g = groups.find(x => x.key === cfg.group);
      push(g ? g.sex_name + ' – ' + g.categ_name : '', g ? sortRows(g.rows) : [], g ? [g] : []);
    }
    if (!pages.length) pages.push({ title: '', items: [], grps: [] });
    if (page >= pages.length) page = 0;
  }

  function cellHtml(r) {
    const s = cfg.show, ic = s.icons;
    const isBase = String(r.id) === String(data.base?.id);
    const cls = ['lv-cell'];
    if (isBase) cls.push('base');
    if (String(r.id) === String(data.last?.id)) cls.push('last');
    if (r.is_pending) cls.push('pending');
    if (r.flag_code === 'D' || r.flag_code === 'NP') cls.push('st-' + r.flag_code);
    if (P.canEdit) cls.push('clickable');
    const pl = cfg.mode === 'start' ? r.start_no : r.place;
    if (s.medals && cfg.mode !== 'start' && pl && pl <= 3) cls.push('medal-' + pl);
    let place = '';
    if (s.place || cfg.mode === 'start') {
      const medal = s.medals && cfg.mode !== 'start' && pl && pl <= 3 && ic ? `<i class="bi bi-award-fill medal m${pl}"></i>` : '';
      place = `<div class="lv-place">${pl ? pl + '.' : ''}${medal}</div>`;
    }
    const sno = s.startno && cfg.mode !== 'start' ? `<div class="lv-sno" title="Štartové číslo">${Number(r.start_no)}</div>` : '';
    const cat = [s.category ? [r.sex_code, r.categ_code].filter(Boolean).join(' · ') : '', r._grp && !s.category ? r._grp : ''].filter(Boolean).join(' · ');
    const bt = s.best ? (r.best_targets || []) : [];
    if (bt.length) cls.push('has-best');
    const times = s.times ? data.time_types.map(tt => bt.includes(tt.code)
      ? `<span class="lv-tt best" title="Najlepší zostrek">${ic ? '<i class="bi bi-lightning-charge-fill"></i>' : ''}${esc(tt.code)} ${ft(r['time_' + tt.id])}</span>`
      : `<span class="lv-tt">${esc(tt.code)} ${ft(r['time_' + tt.id]) || '–'}</span>`).join('<br>') : '';
    let right = '';
    if (r.is_valid && s.time) right = `<span class="lv-final">${ft(r.final_time)}</span>`;
    else if (isBase) right = `<span class="lv-flag f-base">${ic ? '<i class="bi bi-geo-fill"></i>' : ''}${ic ? '' : 'základňa'}</span>`;
    else if (!r.is_pending && s.flag) right = `<span class="lv-flag f-${esc(r.flag_code)}">${ic && FLAG_ICON[r.flag_code] ? `<i class="bi bi-${FLAG_ICON[r.flag_code]}"></i>` : ''}${esc(r.flag_code || '')}</span>`;
    else if (r.is_pending && ic) right = `<span class="lv-flag" style="opacity:.4"><i class="bi bi-hourglass-split"></i></span>`;
    let pts = '';
    if (s.league && r.league_place) pts = `<span class="lv-pts">${ic ? '<i class="bi bi-trophy-fill"></i> ' : ''}${Number(r.league_points)} b</span>`;
    else if (s.league && r.is_league && ic) pts = '<span class="lv-pts muted"><i class="bi bi-trophy"></i></span>';
    return `<div class="${cls.join(' ')}" data-id="${r.id}">${pts}
      <div class="lv-top">${sno}${place}</div>
      <div class="lv-name"><div class="lv-team">${esc(r.team_display)}</div>${cat ? `<div class="lv-cat">${esc(cat)}</div>` : ''}</div>
      <div class="lv-times"><div>${times}</div><div>${right}</div></div></div>`;
  }

  // dlhý názov (2 riadky) sa nesmie skracovať ani prekrývať – štvorček, ktorý sa nezmestí, zmenší písmo (najviac na 65 %)
  function fitCells(grid) {
    const base = (cfg.font || 100) / 100, cells = [...grid.querySelectorAll('.lv-cell:not(.empty)')];
    let min = 1;
    cells.forEach(c => {
      let f = 1;
      c.style.removeProperty('--fs');
      while (c.scrollHeight > c.clientHeight + 1 && f > 0.66) { f -= 0.05; c.style.setProperty('--fs', (base * f).toFixed(3)); }
      min = Math.min(min, f);
    });
    // všetky štvorčeky rovnako veľkým písmom (vyzerá to jednotne)
    cells.forEach(c => { if (min < 1) c.style.setProperty('--fs', (base * min).toFixed(3)); else c.style.removeProperty('--fs'); });
  }

  function render() {
    const mobile = isMobile();
    const lv = document.getElementById('lv');
    lv.classList.toggle('mobile', mobile);
    const pg = pages[page] || { items: [], title: '' };
    const grid = document.getElementById('grid');
    let html = pg.items.map(cellHtml).join('');
    if (mobile) {
      const cols = window.innerWidth < 520 ? 1 : 2;
      grid.style.gridTemplateColumns = `repeat(${cols}, 1fr)`;
      grid.style.gridTemplateRows = '';
      if (!pg.items.length) html = '<div class="lv-cell empty">Zatiaľ žiadne pokusy</div>';
    } else {
      const per = cfg.cols * cfg.rows;
      grid.style.gridTemplateColumns = `repeat(${cfg.cols}, minmax(0, 1fr))`;
      grid.style.gridTemplateRows = `repeat(${cfg.rows}, minmax(0, 1fr))`;
      for (let i = pg.items.length; i < per; i++) html += '<div class="lv-cell empty"></div>';
    }
    grid.innerHTML = html;
    // až po vykreslení spodného pásu (mení výšku mriežky) a po načítaní písma
    if (!mobile) { requestAnimationFrame(() => fitCells(grid)); if (document.fonts && document.fonts.status !== 'loaded') document.fonts.ready.then(() => fitCells(grid)); }
    document.getElementById('lvTitle').textContent = cfg.title || data.event.name1;
    document.getElementById('lvSub').textContent = [data.event.name2, data.event.league].filter(Boolean).join(' · ');
    document.getElementById('lvGroup').textContent = pg.title;
    curPage = pg;
    // indikátor strán: segment za každú stranu, aktívny sa plní do ďalšieho prepnutia (pri obnove dát nezačína odznova)
    let pageTxt = '';
    if (pages.length > 1) {
      const dur = Math.max(3, cfg.rotate || 10), el = Math.min(dur, (Date.now() - pageStart) / 1000);
      const auto = !isMobile();
      pageTxt = `<span class="lv-pager" title="Strana ${page + 1} z ${pages.length}">` + pages.map((pp, i) =>
        `<span class="seg${i < page ? ' done' : ''}${i === page ? ' on' : ''}">${i === page && auto ? `<i style="animation-duration:${dur}s;animation-delay:-${el.toFixed(2)}s"></i>` : ''}</span>`).join('') +
        `<span class="num">${page + 1}<small>/${pages.length}</small></span></span>`;
    }
    document.getElementById('lvPage').innerHTML = cfg.show.ticker ? '' : pageTxt;
    renderTicker(pageTxt);
  }

  function renderTicker(pageTxt) {
    if (!cfg.show.ticker) return;
    const parts = [];
    const s = cfg.show;
    if (s.tk_base !== false && data.base) parts.push(`<span class="tk"><span class="lbl">Na základni</span><b>${esc(data.base.team_display)}</b></span>`);
    const nx = (data.next || []).filter(Boolean)[0];
    if (s.tk_next !== false && nx) parts.push(`<span class="tk"><span class="lbl next">Nasleduje</span><b>${esc(nx.team_display)}</b></span>`);
    const L = data.last;
    if (s.tk_last !== false && L && !L.is_pending) {
      const res = L.is_valid ? `${ft(L.final_time)}${L.place ? ` · ${L.place}. miesto` : ''}` : esc(L.flag_name || L.flag_code);
      parts.push(`<span class="tk"><span class="lbl last">Posledný</span><b>${esc(L.team_display)}</b> ${res}</span>`);
    }
    // najlepší zostrek kategórie (kategórie na aktuálnej strane; pri zhode všetci držitelia)
    if (s.best) {
      const grps = ((curPage && curPage.grps) || []).filter(g => g.best_shot);
      const multi = ((curPage && curPage.grps) || []).length > 1;
      grps.forEach(g => {
        const b = g.best_shot;
        const who = b.holders.map(h => `<span class="tk-h"><b>${esc(h.team)}</b> <span class="tk-tt">${esc(h.targets.join(' = '))}</span></span>`).join('');
        parts.push(`<span class="tk tk-best"><span class="lbl best"><i class="bi bi-lightning-charge-fill"></i> Najlepší zostrek${multi ? ' ' + esc(g.sex_name + ' ' + g.categ_name) : ''}</span><span class="tk-time">${ft(b.time)}</span> ${who}${b.holders.length > 1 ? ' <span class="tk-tie">zhoda</span>' : ''}</span>`);
      });
    }
    if (!parts.length) parts.push('<span class="tk" style="opacity:.5">Čakáme na štart…</span>');
    if (pageTxt) parts.push(`<span class="tk tk-page">${pageTxt}</span>`);
    document.getElementById('lvTicker').innerHTML = parts.join('');
  }

  function restartTimers() {
    clearInterval(rotTimer); clearInterval(refTimer);
    refTimer = setInterval(load, Math.max(1, cfg.refresh || 3) * 1000);
    pageStart = Date.now();
    rotTimer = setInterval(() => { if (pages.length > 1 && !isMobile()) { page = (page + 1) % pages.length; pageStart = Date.now(); render(); } }, Math.max(3, cfg.rotate || 10) * 1000);
  }

  /* ---------- formulár nastavení ---------- */
  function fillCfgForm() {
    const $f = $('#cfgForm');
    const $g = $f.find('[name=group]').empty();
    $g.append('<option value="rotate">Striedať kategórie</option><option value="all">Všetky</option>');
    data.groups.forEach(g => $g.append($('<option>').val(g.key).text(g.sex_name + ' – ' + g.categ_name)));
    ['cols', 'rows', 'mode', 'sort', 'group', 'refresh', 'rotate', 'font', 'title', 'radius', 'gap'].forEach(k => $f.find(`[name=${k}]`).val(cfg[k]));
    Object.keys(cfg.sizes || {}).forEach(k => { $f.find(`[name="sizes.${k}"]`).val(cfg.sizes[k]); $f.find(`.sz-val[data-for="${k}"]`).text(cfg.sizes[k] + ' %'); });
    $f.find('[name=mobileAuto]').prop('checked', !!cfg.mobileAuto);
    $f.find(`[name=theme][value=${cfg.theme}]`).prop('checked', true);
    const c = colors();
    Object.keys(c).forEach(k => $f.find(`[name="colors.${k}"]`).val(c[k]));
    Object.keys(cfg.show).forEach(k => $f.find(`[name="show.${k}"]`).prop('checked', !!cfg.show[k]));
    $('#fontVal').text(cfg.font);
  }

  function readCfgForm() {
    const $f = $('#cfgForm'); const c = { show: {}, colors: {}, sizes: {} };
    $f.find('[name^="sizes."]').each(function () { c.sizes[this.name.slice(6)] = Number(this.value); $f.find(`.sz-val[data-for="${this.name.slice(6)}"]`).text(this.value + ' %'); });
    ['cols', 'rows', 'refresh', 'rotate', 'font', 'radius', 'gap'].forEach(k => c[k] = Number($f.find(`[name=${k}]`).val()));
    ['mode', 'sort', 'group', 'title'].forEach(k => c[k] = $f.find(`[name=${k}]`).val());
    c.theme = $f.find('[name=theme]:checked').val() || 'dark';
    c.mobileAuto = $f.find('[name=mobileAuto]').is(':checked');
    $f.find('[name^="show."]').each(function () { c.show[this.name.slice(5)] = this.checked; });
    $f.find('[name^="colors."]').each(function () { c.colors[this.name.slice(7)] = this.value; });
    return c;
  }

  function preview() {
    cfg = merge(cfg, readCfgForm());
    $('#fontVal').text(cfg.font);
    applyLook(); buildPages(); render(); restartTimers();
  }

  function init(p) {
    P = p;
    if (p.themes) THEMES = Object.assign({}, THEMES, p.themes);
    load();
    const clock = () => { document.getElementById('lvClock').textContent = new Date().toLocaleTimeString('sk-SK', { hour: '2-digit', minute: '2-digit' }); };
    clock(); setInterval(clock, 10000);
    window.addEventListener('resize', () => { if (data) { buildPages(); render(); } });
    $('#btnFull').on('click', () => { document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen(); });
    // živý náhľad pri zmene
    $('#cfgForm').on('input change', 'input, select', function () {
      if (this.name && this.name.startsWith('colors.')) $('#cfgForm [name=theme][value=custom]').prop('checked', true);
      if (this.name === 'theme' && this.value !== 'custom') {
        const t = THEMES[this.value]; Object.keys(t).forEach(k => $(`#cfgForm [name="colors.${k}"]`).val(t[k]));
      }
      preview();
    });
    $('#cfgLocal').on('click', () => {
      const json = JSON.stringify(readCfgForm());
      const b64 = btoa(unescape(encodeURIComponent(json))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
      location.search = new URLSearchParams({ id: P.id, cfg: b64 }).toString();
    });
    $('#cfgReset').on('click', () => { location.search = 'id=' + P.id; });
    $('#cfgForm').on('submit', async (e) => {
      e.preventDefault();
      try {
        await FS.api('live_config_save', { event_id: P.id, config: readCfgForm() });
        FS.toast('Uložené pre všetky obrazovky');
        if (qs.has('cfg')) { location.search = 'id=' + P.id; return; }
        lastStamp = ''; cfg = null; load();
      } catch (err) { FS.err(err); }
    });
    if (P.canEdit) initEdit();
  }

  function initEdit() {
    let cur = null;
    const m = new bootstrap.Modal('#mCell');
    FS.api('lookups', {}, 'GET').then(L => {
      flags = L.flags;
      $('#mCellFlag').html('<option value=""></option>' + L.flags.map(f => `<option value="${f.id}">${esc(f.code + ' – ' + f.text)}</option>`).join(''));
      $('#mCellTimes').html(L.time_types.map(tt => `<div class="flex-fill"><label class="form-label">${esc(tt.code)}</label><input class="form-control" inputmode="decimal" data-tt="${tt.id}"></div>`).join(''));
    });
    $('#grid').on('click', '.lv-cell[data-id]', function () {
      const id = this.dataset.id;
      cur = data.start_list.find(r => String(r.id) === id);
      if (!cur) return;
      $('#mCellTitle').text(cur.team_display);
      $('#mCellTimes input').each(function () { const v = cur['time_' + this.dataset.tt]; this.value = v === null || v === undefined ? '' : ft(v); });
      const f = flags.find(x => String(x.id) === String(cur.flag_type_id));
      $('#mCellFlag').val(f && !Number(f.is_pending) ? cur.flag_type_id : '');
      m.show();
    });
    $('#fCell').on('submit', async (e) => {
      e.preventDefault();
      const d = { team_id: cur.team_id, team_label: cur.team_label, sex_type_id: cur.sex_type_id, categ_type_id: cur.categ_type_id, is_competitive: cur.is_competitive, is_league: cur.is_league, note: cur.note, flag_type_id: $('#mCellFlag').val() };
      $('#mCellTimes input').each(function () { d['time_' + this.dataset.tt] = this.value; });
      try { await FS.api('attempt_save', { id: cur.id, data: d }); m.hide(); lastStamp = ''; load(); } catch (err) { FS.err(err); }
    });
    $('#mCellBase').on('click', async () => {
      try { await FS.api('set_base', { event_id: P.id, attempt_id: cur.id }); m.hide(); lastStamp = ''; load(); } catch (err) { FS.err(err); }
    });
  }

  return { init };
})();
