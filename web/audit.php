<?php
require __DIR__ . '/inc/init.php';
require_admin_page();
page_header('História zmien', 'admin');
page_hero('História zmien', 'Kto, kedy a čo zmenil – pokusy, časy, udalosti aj číselníky. Zobrazí sa posledných 5000 záznamov.', 'clock-history', 'Administrácia');
?>
<div class="card fs-card"><div class="card-body p-2 p-md-3">
  <table id="audit" class="table table-sm table-hover align-middle w-100"></table>
</div></div>
<?php page_footer([], <<<'JS'
const ENT = { attempt: 'Pokus', events: 'Udalosť', event: 'Udalosť', teams: 'Družstvo', users: 'Používateľ', leagues: 'Liga', league_seasons: 'Ročník', league_points: 'Bodovanie', database: 'Databáza' };
const dt = new DataTable('#audit', {
  // stránkovanie a hľadanie na serveri – história môže byť veľmi dlhá
  serverSide: true, processing: true, searchDelay: 400,
  ajax: {
    url: 'api.php?action=audit_list',
    data: (d) => {
      const un = (v) => String(v || '').replace(/^\^/, '').replace(/\$$/, '').replace(/\\(.)/g, '$1');
      const act = un(d.columns[2].search.value);
      d.columns[2].search.value = act ? (Object.keys(FS.auditActions).find(k => FS.auditActions[k][0] === act) || act) : '';
      const ent = un(d.columns[3].search.value);
      d.columns[3].search.value = ent ? Object.keys(ENT).filter(k => ENT[k] === ent).join(',') || ent : '';
    },
  },
  order: [[0, 'desc']], pageLength: 25, scrollX: true, language: FS.dtLang,
  layout: { topStart: ['pageLength', { buttons: FS.exportButtons('História zmien') }], topEnd: 'search' },
  columns: [
    { title: 'Kedy', data: 'created_at', render: (d, t) => t === 'display' || t === 'export' ? new Date(d.replace(' ', 'T')).toLocaleString('sk-SK') : d },
    { title: 'Kto', data: 'user_name', render: (d, t, r) => t === 'display' ? `<b>${FS.esc(d || '—')}</b><div class="small text-muted">${FS.esc(r.ip)}</div>` : d },
    { title: 'Akcia', data: 'action', render: (d, t) => t === 'display' ? FS.auditBadge(d) : ((FS.auditActions[d] || [d])[0]) },
    { title: 'Čo', data: 'entity', render: (d, t) => ENT[d] || d },
    { title: 'Udalosť', data: 'event_name', defaultContent: '', render: (d, t, r) => d && t === 'display' ? `<a href="event.php?id=${Number(r.event_id)}">${FS.esc(d)}</a>` : (d || '') },
    { title: 'Popis', data: 'summary', render: (d) => FS.esc(d) },
    { title: 'Zmeny', data: 'changes', orderable: false, render: (d, t) => t === 'display' ? FS.auditChanges(d) : (d || '') },
  ],
});
FS.columnFilters(dt, [{ type: 'text' }, { type: 'text' }, { type: 'select', options: Object.values(FS.auditActions).map(x => ({ text: x[0] })) }, { type: 'select', options: [...new Set(Object.values(ENT))].map(x => ({ text: x })) }, { type: 'text' }, { type: 'text' }, null]);
JS);
