<?php
/* Stream overlay pre OBS / vMix – priehľadné pozadie.
 * Parametre: id, pos=bottom|top, show=base,last,next, scale=100, chroma=1 (zelené pozadie namiesto priehľadného) */
require __DIR__ . '/inc/bootstrap.php';
send_security_headers(true);
$id = (int)($_GET['id'] ?? 0);
$pos = ($_GET['pos'] ?? 'bottom') === 'top' ? 'top' : 'bottom';
$scale = max(40, min(250, (int)($_GET['scale'] ?? 100)));
$chroma = !empty($_GET['chroma']);
?><!doctype html>
<html lang="sk"><head><meta charset="utf-8"><title>Overlay</title>
<style>
  html, body { margin: 0; background: <?= $chroma ? '#00ff00' : 'transparent' ?>; font-family: "Segoe UI", Roboto, Arial, sans-serif; overflow: hidden; }
  .wrap { position: fixed; left: 2vw; right: 2vw; <?= $pos ?>: 3vh; display: flex; gap: 1vw; align-items: stretch; font-size: calc(<?= $scale ?> * 0.01 * 2.2vh); }
  .box { background: rgba(15, 23, 42, .92); color: #fff; border-radius: .5em; overflow: hidden; box-shadow: 0 .3em 1em rgba(0,0,0,.4); display: flex; flex-direction: column; transition: opacity .4s, transform .4s; }
  .box.hide { opacity: 0; transform: translateY(<?= $pos === 'top' ? '-' : '' ?>1em); }
  .lbl { background: #b91c1c; padding: .15em .7em; font-size: .7em; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; }
  .lbl.base { background: #d97706; } .lbl.next { background: #334155; } .lbl.last { background: #15803d; }
  .body { padding: .35em .8em .45em; display: flex; align-items: center; gap: .8em; }
  .team { font-weight: 800; font-size: 1.25em; white-space: nowrap; }
  .cat { font-size: .7em; opacity: .75; }
  .time { font-weight: 900; font-size: 1.7em; font-variant-numeric: tabular-nums; }
  .tt { font-size: .75em; opacity: .85; font-variant-numeric: tabular-nums; line-height: 1.25; }
  .place { background: #fbbf24; color: #111; font-weight: 900; border-radius: .3em; padding: .05em .45em; font-size: 1.6em; }
  .placeinfo { font-size: .7em; opacity: .85; line-height: 1.2; }
  .flag { font-weight: 900; font-size: 1.5em; }
  .flag.D { color: #f87171; } .flag.NP { color: #fbbf24; }
  .pts { background: #f59e0b; color: #111; font-weight: 800; border-radius: .3em; padding: 0 .4em; font-size: .8em; }
  .grow { flex: 1 1 auto; }
  .flash { animation: flash 1.2s ease 2; }
  @keyframes flash { 50% { background: rgba(21, 128, 61, .95); } }
</style></head>
<body>
<div class="wrap" id="wrap">
  <div class="box hide" id="bBase"><div class="lbl base">Na základni</div><div class="body" id="base"></div></div>
  <div class="box hide grow" id="bLast"><div class="lbl last">Výsledok</div><div class="body" id="last"></div></div>
  <div class="box hide" id="bNext"><div class="lbl next">Nasleduje</div><div class="body" id="next"></div></div>
</div>
<script>
(function () {
  const ID = <?= $id ?>;
  const qs = new URLSearchParams(location.search);
  const show = (qs.get('show') || 'base,last,next').split(',');
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const ft = v => (v === null || v === undefined || v === '') ? '–' : Number(v).toFixed(2).replace('.', ',');
  let lastKey = '';
  function team(r) { return `<div><div class="team">${esc(r.team_display)}</div><div class="cat">${esc(r.group_name || '')}${r.is_league ? ' · ligový' : ''}</div></div>`; }
  function setBox(id, html) {
    const b = document.getElementById('b' + id);
    if (!show.includes(id.toLowerCase()) || !html) { b.classList.add('hide'); return; }
    document.getElementById(id.toLowerCase()).innerHTML = html;
    b.classList.remove('hide');
  }
  async function tick() {
    try {
      const r = await fetch('api.php?action=overlay&event_id=' + ID, { cache: 'no-store' });
      const d = await r.json();
      if (!d.ok) return;
      setBox('Base', d.base ? team(d.base) : '');
      const nx = (d.next || []).filter(Boolean)[0];
      setBox('Next', nx ? team(nx) : '');
      // kým družstvo na základni ešte nemá za sebou pokus (úspešný či nie), výsledky nezobrazujeme
      const basePending = d.base && d.base.is_pending;
      const L = basePending ? null : d.last;
      let html = '';
      if (L && !L.is_pending) {
        const times = d.time_types.map(tt => `${esc(tt.code)} ${ft(L['time_' + tt.id])}`).join('<br>');
        let res;
        if (L.is_valid && L.final_time !== null) {
          res = `<div class="time">${ft(L.final_time)}</div>` +
            (L.place ? `<div class="place">${L.place}.</div><div class="placeinfo">miesto<br>${esc(L.group_name)}</div>` : '') +
            (L.league_place ? `<div class="pts">${Number(L.league_points)} lig. b.</div>` : '');
        } else {
          res = `<div class="flag ${esc(L.flag_code)}">${esc(L.flag_name || L.flag_code)}</div>`;
        }
        html = team(L) + `<div class="tt">${times}</div>` + res;
      }
      setBox('Last', html);
      const key = L ? L.id + '|' + L.final_time + '|' + L.flag_code : '';
      if (lastKey && key !== lastKey) { const b = document.getElementById('bLast'); b.classList.remove('flash'); void b.offsetWidth; b.classList.add('flash'); }
      lastKey = key;
    } catch (e) { }
  }
  tick();
  setInterval(tick, Math.max(1, Number(qs.get('refresh') || 2)) * 1000);
})();
</script>
</body></html>
