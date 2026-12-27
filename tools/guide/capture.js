/**
 * Obrázky do návodu a príručky (web/assets/guide/*.webp).
 * Treba bežiacu testovaciu inštaláciu s údajmi zo seed.php:
 *   BASE=http://127.0.0.1:8088/ ADMIN_PASS=… node tools/guide/capture.js [časť názvu]
 * Červené čísla v obrázkoch sa kreslia priamo na stránku pred odfotením.
 */
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs'), os = require('os'), path = require('path');
const BASE = process.env.BASE || 'http://127.0.0.1:8088/';
const OUT = path.join(__dirname, '../../web/assets/guide');
const TMP = fs.mkdtempSync(path.join(os.tmpdir(), 'guide-'));
const only = process.argv[2] || '';
const PASS = { admin: process.env.ADMIN_PASS || 'ukazka-12345', user: 'ukazka-12345' };
const PC = { width: 1000, height: 760 }, WIDE = { width: 1280, height: 720 }, MOB = { width: 390, height: 844 };
let ev = {};

/* roh čísla: l, r = na okraji prvku, L, R = vedľa neho, t = pravý horný roh; vh = výška okna pri výreze cez clip */
/* názov, kto, okno, adresa, voľby: before(p), marks [[selektor, roh]], clip = selektor(y) výrezu, h = výška výrezu, pad */
const shots = () => [
  // --- mobil: člen ---
  ['m-registracia', null, MOB, 'register.php', { h: 770, before: async p => { await p.fill('#name', 'Jana Malá'); await p.fill('#email', 'jana.mala@example.com'); await p.fill('#username', 'jana.mala'); await p.fill('#password', 'ukazka-12345'); await p.fill('#password2', 'ukazka-12345'); }, marks: [['#name', 'r'], ['#username', 'r'], ['button[type=submit]', 'r']] }],
  ['m-prihlasenie', null, MOB, 'login.php', { h: 690, before: p => p.fill('#username', 'jana.mala'), marks: [['#username', 'r'], ['.form-check', 'r'], ['button[type=submit]', 'r']] }],
  ['m-udalosti', 'jana.mala', MOB, 'index.php', { h: 760, marks: [['.navbar-toggler', 'l'], ['.tl-yearbar', 'r'], ['.tl-card .btn-fs', 'l']] }],
  ['m-menu', 'jana.mala', MOB, 'index.php', { h: 330, before: async p => { await p.click('.navbar-toggler'); await p.waitForTimeout(450); }, marks: [['.navbar-nav >> text=Udalosti', 'r'], ['.navbar-nav >> text=Môj prehľad', 'r'], ['.navbar-nav >> text=Pomoc', 'r'], ['.acct-name', 'R']] }],
  ['m-prehlad', 'jana.mala', MOB, 'member.php', { h: 1000, marks: [['.member-cam', 'R'], ['.stat-hero', 'r'], ['#mLegend', 'r']] }],
  ['m-udaje', 'jana.mala', MOB, 'member.php', { clip: ['#mForm'], pad: 14, before: p => p.evaluate(() => { document.querySelector('.fs-navbar').classList.remove('sticky-top'); }), marks: [['#p_phone', 'r'], ['#p_emergency_name', 'r'], ['#mForm button[type=submit]', 'r']] }],
  ['m-detail', 'jana.mala', MOB, () => 'results.php?id=' + ev['Novoročný teambuilding'], { h: 320 }],
  ['m-vysledky', 'jana.mala', MOB, () => 'results.php?id=' + ev['Finále ligy'], { h: 860, marks: [['#btnPdf', 't'], ['.nav-pills', 'r'], ['.best-shot', 'r']] }],
  ['m-odtlacok', 'jana.mala', MOB, 'profile.php', { h: 480, marks: [['#waName', 'r'], ['#btnWaReg', 'r']] }],
  // --- počítač: zapisovanie ---
  ['sprava', 'admin', PC, 'index.php?view=manage', { h: 700, marks: [['.page-hero .btn-fs', 't'], ['tbody tr:nth-child(3) .btn-fs', 't'], ['tbody tr:nth-child(3) a[title=Dochádzka]', 't'], ['tbody tr:nth-child(3) .dropdown-toggle', 't'], ['tbody tr:nth-child(3) .bi-pencil', 't']] }],
  ['nova-udalost', 'admin', PC, 'index.php?view=manage', { vh: 1330, clip: ['.modal.show .modal-content'], pad: 16, before: async p => {
    await p.click('.page-hero .btn-fs'); await p.waitForSelector('.modal.show'); await p.waitForTimeout(400);
    await p.fill('.modal.show [name=name1]', 'Jarná brigáda'); await p.fill('.modal.show [name=place]', 'Horná Lúka');
    await p.evaluate(() => { const s = document.querySelector('.modal.show [name=event_type_id]'); s.value = [...s.options].find(o => o.text === 'Brigáda').value; $(s).trigger('change'); });
    await p.waitForTimeout(400); }, marks: [['.modal.show [name=event_date]', 'r'], ['.modal.show [name=name1]', 'r'], ['.modal.show [name=event_type_id] + .select2', 'r'], ['.modal.show [name=team_id] + .select2', 'r'], ['.modal.show .modal-footer .btn-fs', 't']] }],
  ['harok', 'admin', PC, () => 'attendance.php?id=' + ev['Vianočná brigáda'], { h: 960, before: async p => { for (const [i, st] of ['present', 'present', 'late', 'present', 'excused', 'absent'].entries()) { const x = p.locator('#attList .att-row').nth(i).locator('[data-st=' + st + '][aria-pressed=false]'); if (await x.count()) { await x.click(); await p.waitForTimeout(250); } } await p.waitForTimeout(700); }, marks: [['#attAdd + .select2', 't'], ['#attNew', 't'], ['[data-all=present]', 't'], ['#attList button >> nth=0', 'L'], ['#attManagers', 't']] }],
  ['zakladna', 'admin', PC, () => 'event.php?id=' + ev['Zimný pohár'], { clip: ['.base-panel', '.att-actions'], pad: 14, before: async p => { const i = p.locator('#baseTimes input'); await i.nth(0).fill('15,42'); await i.nth(1).fill('14,88'); }, marks: [['#baseTimes input >> nth=0', 't'], ['#baseFlag', 't'], ['#baseSave', 't'], ['#btnNext', 't'], ['#btnBulk', 't']] }],
  ['pokusy', 'admin', PC, () => 'event.php?id=' + ev['Zimný pohár'], { h: 1120 }],
  ['hromadne', 'admin', PC, () => 'event.php?id=' + ev['Novoročný teambuilding'], { clip: ['#mBulk .modal-content'], pad: 16, before: async p => { await p.click('#btnBulk'); await p.waitForTimeout(700); await p.evaluate(() => { const s = document.querySelector('#fBulk [name=team_ids]'); ['DHZ Horná Lúka', 'DHZ Vŕbová', 'DHZ Medvedie'].forEach((t, i) => { let o = [...s.options].find(o => o.text.includes(t)); if (!o) { o = new Option(t, i + 1); s.add(o); } o.selected = true; }); $(s).trigger('change'); }); await p.waitForTimeout(300); }, marks: [['#fBulk .select2-selection', 'r'], ['#fBulk [name=sex_type_id]', 't'], ['#fBulk .modal-footer .btn-fs', 't']] }],
  ['vysledky', 'admin', PC, () => 'results.php?id=' + ev['Finále ligy'], { h: 990, marks: [['#btnShare', 't'], ['#btnPdf', 't'], ['.sort-switch', 't']] }],
  ['zdielat', 'admin', PC, () => 'results.php?id=' + ev['Finále ligy'], { clip: ['.modal.show .modal-content'], pad: 16, before: async p => { await p.click('#btnShare'); await p.waitForTimeout(900); } }],
  ['live', 'admin', WIDE, () => 'live.php?id=' + ev['Zimný pohár'] + '&cfg=' + encodeURIComponent(Buffer.from(JSON.stringify({ cols: 4, rows: 3 })).toString('base64')), { h: 720, before: async p => { await p.evaluate(() => document.querySelector('.lv-tools').style.display = 'none'); } }],
  ['overlay', null, WIDE, () => 'overlay.php?id=' + ev['Zimný pohár'], { h: 720, before: p => p.addStyleTag({ content: 'html{background:linear-gradient(#a9cfe6 0 45%,#6f9d4c 45%)!important;height:100vh}' }) }],
  ['live-nastavenia', 'admin', PC, () => 'live.php?id=' + ev['Zimný pohár'], { h: 760, before: async p => { await p.click('[data-bs-target="#cfg"]'); await p.waitForTimeout(700); } }],
  ['liga', null, PC, 'league.php', { h: 820, before: async p => { await p.click('a[href*="season="]'); await p.waitForTimeout(1000); } }],
  ['druzstvo', null, PC, 'team.php?id=1', { h: 1000 }],
  // --- administrátor ---
  ['menu-admin', 'admin', WIDE, 'admin.php?e=event_types', { h: 330, before: async p => { await p.click('.admin-nav > a'); await p.waitForTimeout(300); } }],
  ['druhy', 'admin', PC, 'admin.php?e=event_types', { h: 640, marks: [['.page-hero .btn-fs', 't'], ['tbody tr:nth-child(3) td:nth-child(3) i', 'L'], ['tbody tr:nth-child(3) td:nth-child(4) i', 'L']] }],
  ['pouzivatel', 'admin', PC, 'admin.php?e=users', { vh: 1000, clip: ['.modal.show .modal-content'], pad: 16, before: async p => { await p.click('tbody tr:nth-child(3) .btn:has(.bi-pencil)'); await p.waitForSelector('.modal.show'); await p.waitForTimeout(500); }, marks: [['.modal.show [name=role] ~ .select2, .modal.show [name=role]:not(.select2-hidden-accessible)', 'r'], ['.modal.show [name=can_attendance]', 'l'], ['.modal.show [name=active]', 'l'], ['.modal.show [name=password]', 'r']] }],
  ['ucty', 'admin', PC, 'attendance.php', { h: 640, before: async p => { await p.click('[data-bs-target="#tAccounts"]'); await p.waitForTimeout(900); }, marks: [['[data-bs-target="#tAccounts"]', 'r'], ['#attAccounts tbody tr:nth-child(1) .btn', 'l']] }],
  ['sparovat', 'admin', PC, 'attendance.php', { vh: 900, clip: ['.modal.show .modal-content'], pad: 16, before: async p => { await p.click('[data-bs-target="#tAccounts"]'); await p.waitForTimeout(900); await p.click('#attAccounts tbody tr:nth-child(1) .btn'); await p.waitForTimeout(1000); } }],
  ['clenovia', 'admin', PC, 'attendance.php', { h: 860, before: async p => { await p.click('[data-bs-target="#tPeople"]'); await p.waitForTimeout(900); }, marks: [['#hDupes', 't'], ['#attPeople tbody tr:nth-child(1) .btn-fs', 't'], ['#attPeople tbody tr:nth-child(1) .bi-trash', 'R']] }],
  ['kto-kedy', 'admin', PC, 'attendance.php', { h: 830, before: async p => { await p.click('[data-bs-target="#tMatrix"]'); await p.waitForTimeout(1000); }, marks: [['#mxLegend', 'R'], ['#mxExport', 't']] }],
  ['tabulka', 'admin', PC, 'admin.php?e=teams', { h: 720, before: async p => { await p.click('.dt-search .btn:has(.bi-sliders), .btn:has(.bi-sliders)'); await p.waitForTimeout(500); }, marks: [['.dt-buttons .btn', 't'], ['tr.dt-filters input >> nth=0', 'r'], ['.dt-search input', 't'], ['.btn:has(.bi-sliders)', 't']] }],
  ['zaloha', 'admin', PC, 'backup.php', { h: 440, marks: [['.page-hero .btn-fs', 't']] }],
  ['historia', 'admin', PC, 'audit.php', { h: 620 }],
];

const draw = async (p, marks) => {
  const pts = [];
  for (const [sel, corner] of marks) {
    const b = await p.locator(sel).first().boundingBox().catch(() => null);
    if (!b) throw new Error('chýba ' + sel);
    const x = corner === 'l' ? b.x - 4 : corner === 'L' ? b.x - 16 : corner === 'R' ? b.x + b.width + 16 : corner === 'r' ? b.x + b.width - 6 : b.x + b.width - 8;
    const y = corner === 't' ? b.y - 2 : b.y + Math.min(b.height / 2, 40);
    pts.push([x, y]);
  }
  await p.evaluate(pts => pts.forEach(([x, y], i) => {
    const d = document.createElement('div');
    d.textContent = i + 1;
    d.style.cssText = `position:absolute;left:${x + scrollX - 13}px;top:${y + scrollY - 13}px;width:26px;height:26px;border-radius:50%;background:#0b4f9e;color:#fff;font:700 15px/22px system-ui;text-align:center;border:2px solid #fff;box-shadow:0 1px 5px rgba(0,0,0,.45);z-index:99999`;
    document.body.appendChild(d);
  }), pts);
};

(async () => {
  fs.mkdirSync(OUT, { recursive: true });
  const b = await chromium.launch({ args: ['--lang=sk-SK'], env: { ...process.env, LANGUAGE: 'sk', LANG: 'sk_SK.UTF-8' } });
  const open = async (who, vp) => {
    const c = await b.newContext({ viewport: vp, deviceScaleFactor: 2, locale: 'sk-SK', timezoneId: 'Europe/Bratislava', reducedMotion: 'reduce' });
    await c.addInitScript(() => localStorage.setItem('fs3_cookies_ok', '1'));
    const p = await c.newPage();
    if (who) {
      await p.goto(BASE + 'login.php');
      await p.fill('#username', who); await p.fill('#password', PASS[who] || PASS.user);
      await p.click('button[type=submit]'); await p.waitForURL('**/index.php');
    }
    return p;
  };
  const first = await open('admin', PC);
  ev = await first.evaluate(() => Object.fromEntries([...document.querySelectorAll('.tl-title a')].map(a => [a.textContent, +a.href.split('=')[1]])));
  const list = shots().filter(s => s[0].includes(only));
  // skupiny s rovnakým prihlásením a oknom idú naraz v samostatných oknách
  const groups = {};
  list.forEach(s => (groups[s[1] + JSON.stringify(s[2])] ||= []).push(s));
  let bad = 0;
  await Promise.all(Object.values(groups).map(async g => {
    const p = await open(g[0][1], g[0][2]);
    for (const [name, , vp, url, o] of g) {
      try {
        await p.setViewportSize({ width: vp.width, height: Math.max(vp.height, o.h || 0, o.vh || 0) });
        await p.goto(BASE + (typeof url === 'function' ? url() : url), { waitUntil: 'load' });
        await p.waitForTimeout(900);
        if (o.before) await o.before(p);
        await p.addStyleTag({ content: '*{caret-color:transparent!important}' });
        let clip = { x: 0, y: 0, width: vp.width, height: o.h };
        if (o.clip) {
          const bs = [];
          for (const s of o.clip) bs.push(await p.locator(s).first().evaluate(e => { const r = e.getBoundingClientRect(); return { x: r.x + scrollX, y: r.y + scrollY, r: r.right + scrollX, b: r.bottom + scrollY }; }));
          const pad = o.pad || 0, x = Math.max(0, Math.min(...bs.map(q => q.x)) - pad), y = Math.max(0, Math.min(...bs.map(q => q.y)) - pad);
          clip = { x, y, width: Math.min(vp.width, Math.max(...bs.map(q => q.r)) + pad) - x, height: Math.max(...bs.map(q => q.b)) + pad - y };
        }
        await p.mouse.move(1, 1); await p.waitForTimeout(250);
        if (o.marks) await draw(p, o.marks);
        await p.screenshot({ path: path.join(TMP, name + '.png'), clip, fullPage: !!o.clip });
        execFileSync('python3', ['-c', 'import sys;from PIL import Image;Image.open(sys.argv[1]).convert("RGB").save(sys.argv[2],quality=80,method=4)', path.join(TMP, name + '.png'), path.join(OUT, name + '.webp')]);
      } catch (e) { bad++; console.log('✗', name, String(e.message).split('\n')[0]); }
    }
  }));
  await b.close();
  fs.rmSync(TMP, { recursive: true });
  console.log(list.length - bad + '/' + list.length);
  process.exit(bad ? 1 : 0);
})();
