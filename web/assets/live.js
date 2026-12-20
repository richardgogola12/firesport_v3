/* Live tabuľka (mriežka štvorcov, predvolene 6×5) */
window.FSLive = (function () {
  'use strict';
  let P, data = null, cfg = null, page = 0, pages = [], lastStamp = '', rotTimer = null, refTimer = null, flags = [];
  const qs = new URLSearchParams(location.search);
  const LOCAL_KEYS = ['cols', 'rows', 'mode', 'group', 'refresh', 'rotate', 'font', 'title'];

  function effectiveCfg(server) {
    const c = JSON.parse(JSON.stringify(server));
    LOCAL_KEYS.forEach(k => { if (qs.has(k)) c[k] = ['cols', 'rows', 'refresh', 'rotate', 'font'].includes(k) ? Number(qs.get(k)) : qs.get(k); });
    if (qs.has('show')) { const s = qs.get('show').split(','); Object.keys(c.show).forEach(k => c.show[k] = s.includes(k)); }
    return c;
  }

  async function load() {
    try {
      const j = await FS.api('live', { event_id: P.id }, 'GET');
      if (j.stamp === lastStamp && cfg) return;
      lastStamp = j.stamp;
      data = j;
      const prevCfg = JSON.stringify(cfg);
      cfg = effectiveCfg(j.config);
      if (JSON.stringify(cfg) !== prevCfg) { fillCfgForm(); restartTimers(); }
      buildPages();
      render();
    } catch (e) { console.error(e); }
  }

  function buildPages() {
    const per = cfg.cols * cfg.rows;
    pages = [];
    const groups = data.groups;
    const push = (title, items) => {
      if (!items.length) { pages.push({ title, items: [] }); return; }
      for (let i = 0; i < items.length; i += per) pages.push({ title, items: items.slice(i, i + per) });
    };
    if (cfg.mode === 'start') {
      let list = data.start_list;
      if (cfg.group !== 'all' && cfg.group !== 'rotate') list = list.filter(r => ((r.sex_type_id || 0) + '-' + (r.categ_type_id || 0)) === cfg.group);
      if (cfg.group === 'rotate') groups.forEach(g => push(g.sex_name + ' – ' + g.categ_name, data.start_list.filter(r => r.is_competitive && ((r.sex_type_id || 0) + '-' + (r.categ_type_id || 0)) === g.key)));
      else push('Štartová listina', list);
    } else {
      if (cfg.group === 'all') {
        groups.forEach(g => push(g.sex_name + ' – ' + g.categ_name, g.rows));
      } else if (cfg.group === 'rotate') {
        groups.forEach(g => push(g.sex_name + ' – ' + g.categ_name, g.rows));
      } else {
        const g = groups.find(x => x.key === cfg.group);
        push(g ? g.sex_name + ' – ' + g.categ_name : '', g ? g.rows : []);
      }
    }
    if (!pages.length) pages.push({ title: '', items: [] });
    if (page >= pages.length) page = 0;
  }

  function cellHtml(r) {
    const s = cfg.show;
    const cls = ['lv-cell'];
    if (String(r.id) === String(data.base?.id)) cls.push('base');
    if (String(r.id) === String(data.last?.id)) cls.push('last');
    if (r.is_pending) cls.push('pending');
    if (r.flag_code === 'D' || r.flag_code === 'NP') cls.push('st-' + r.flag_code);
    if (P.canEdit) cls.push('clickable');
    const place = cfg.mode === 'start' ? (r.start_no + '.') : (r.place ? r.place + '.' : '');
    const times = s.times ? data.time_types.map(tt => `<span class="lv-tt">${FS.esc(tt.code)} ${FS.fmtTime(r['time_' + tt.id]) || '–'}</span>`).join('<br>') : '';
    let right = '';
    if (r.is_valid && s.time) right = `<span class="lv-final">${FS.fmtTime(r.final_time)}</span>`;
    else if (!r.is_pending && s.flag) right = `<span class="lv-flag text-${FS.esc(r.flag_color || 'secondary')}">${FS.esc(r.flag_code || '')}</span>`;
    else if (String(r.id) === String(data.base?.id)) right = '<span class="lv-flag text-warning"><i class="bi bi-geo-fill"></i></span>';
    const pts = s.league && r.league_place ? `<span class="lv-pts">${Number(r.league_points)} b</span>` : (s.league && r.is_league ? '<span class="lv-pts" style="background:#475569;color:#fff"><i class="bi bi-trophy"></i></span>' : '');
    return `<div class="${cls.join(' ')}" data-id="${r.id}">${pts}
      <div class="lv-top">${s.place || cfg.mode === 'start' ? `<div class="lv-place">${place}</div>` : ''}
        <div><div class="lv-team">${FS.esc(r.team_display)}</div><div class="lv-cat">${FS.esc([r.sex_code, r.categ_code].filter(Boolean).join(' · '))}</div></div></div>
      <div class="lv-times"><div>${times}</div><div>${right}</div></div></div>`;
  }

  function render() {
    const per = cfg.cols * cfg.rows;
    const pg = pages[page] || { items: [], title: '' };
    const grid = document.getElementById('grid');
    grid.style.gridTemplateColumns = `repeat(${cfg.cols}, 1fr)`;
    grid.style.gridTemplateRows = `repeat(${cfg.rows}, 1fr)`;
    grid.style.setProperty('--fs', (cfg.font || 100) / 100);
    let html = pg.items.map(cellHtml).join('');
    for (let i = pg.items.length; i < per; i++) html += '<div class="lv-cell empty"></div>';
    grid.innerHTML = html;
    document.getElementById('lvTitle').textContent = cfg.title || data.event.name1;
    document.getElementById('lvSub').textContent = [data.event.name2, data.event.league].filter(Boolean).join(' · ');
    document.getElementById('lvGroup').textContent = pg.title;
    document.getElementById('lvPage').textContent = pages.length > 1 ? `strana ${page + 1}/${pages.length}` : '';
  }

  function restartTimers() {
    clearInterval(rotTimer); clearInterval(refTimer);
    refTimer = setInterval(load, Math.max(1, cfg.refresh || 3) * 1000);
    rotTimer = setInterval(() => { if (pages.length > 1) { page = (page + 1) % pages.length; render(); } }, Math.max(3, cfg.rotate || 10) * 1000);
  }

  function fillCfgForm() {
    const $f = $('#cfgForm');
    const $g = $f.find('[name=group]').empty();
    $g.append('<option value="rotate">Striedať kategórie</option><option value="all">Všetky</option>');
    data.groups.forEach(g => $g.append($('<option>').val(g.key).text(g.sex_name + ' – ' + g.categ_name)));
    ['cols', 'rows', 'mode', 'group', 'refresh', 'rotate', 'font', 'title'].forEach(k => $f.find(`[name=${k}]`).val(cfg[k]));
    Object.keys(cfg.show).forEach(k => $f.find(`[name="show.${k}"]`).prop('checked', !!cfg.show[k]));
  }

  function readCfgForm() {
    const $f = $('#cfgForm'); const c = {};
    ['cols', 'rows', 'refresh', 'rotate', 'font'].forEach(k => c[k] = Number($f.find(`[name=${k}]`).val()));
    ['mode', 'group', 'title'].forEach(k => c[k] = $f.find(`[name=${k}]`).val());
    c.show = {}; ['place', 'times', 'time', 'flag', 'league'].forEach(k => c.show[k] = $f.find(`[name="show.${k}"]`).is(':checked'));
    return c;
  }

  function init(p) {
    P = p;
    load();
    $('#btnFull').on('click', () => { document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen(); });
    $('#cfgLocal').on('click', () => {
      const c = readCfgForm();
      const u = new URLSearchParams({ id: P.id });
      LOCAL_KEYS.forEach(k => { if (c[k] !== '' && c[k] !== undefined) u.set(k, c[k]); });
      u.set('show', Object.keys(c.show).filter(k => c.show[k]).join(','));
      location.search = u.toString();
    });
    $('#cfgForm').on('submit', async (e) => {
      e.preventDefault();
      try {
        await FS.api('live_config_save', { event_id: P.id, config: readCfgForm() }, 'POST');
        FS.toast('Uložené');
        // zruš lokálne prepísanie
        if (LOCAL_KEYS.some(k => qs.has(k))) { location.search = 'id=' + P.id; return; }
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
      $('#mCellFlag').html('<option value=""></option>' + L.flags.map(f => `<option value="${f.id}">${FS.esc(f.code + ' – ' + f.text)}</option>`).join(''));
      $('#mCellTimes').html(L.time_types.map(tt => `<div class="flex-fill"><label class="form-label">${FS.esc(tt.code)}</label><input class="form-control" inputmode="decimal" data-tt="${tt.id}"></div>`).join(''));
    });
    $('#grid').on('click', '.lv-cell[data-id]', function () {
      const id = this.dataset.id;
      cur = data.start_list.find(r => String(r.id) === id);
      if (!cur) return;
      $('#mCellTitle').text(cur.team_display);
      $('#mCellTimes input').each(function () { const v = cur['time_' + this.dataset.tt]; this.value = v === null || v === undefined ? '' : FS.fmtTime(v); });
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
