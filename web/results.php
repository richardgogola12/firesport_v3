<?php
require __DIR__ . '/inc/init.php';
$id = (int)($_GET['id'] ?? 0);
$res = event_results_for_viewer($id);
if (!empty($res['denied'])) deny_private_page();
$ev = $res['event'];
if (!$ev) { http_response_code(404); exit('Udalosť neexistuje'); }
$tts = time_types();
$hasLeague = (bool)$ev['league_season_id'];
$filter = (string)($_GET['g'] ?? '');
// zoradenie v kategórii: výsledný čas (predvolené) / verdikt / štartové číslo
$sort = (string)($_GET['sort'] ?? 'time');
if (!isset(sort_modes()[$sort])) $sort = 'time';
foreach ($res['groups'] as &$__g) $__g['rows'] = sort_rows($__g['rows'], $sort);
unset($__g);
$res['non_competitive'] = sort_rows($res['non_competitive'], $sort === 'time' ? 'start' : $sort);
$qs = function (array $over = []) use ($id, $filter, $sort) {
    $p = array_merge(['id' => $id, 'g' => $filter, 'sort' => $sort], $over);
    if ($p['g'] === '') unset($p['g']);
    if ($p['sort'] === 'time') unset($p['sort']);
    return '?' . http_build_query($p);
};
// neverejná akcia bez pokusov (brigáda, schôdza, plánovaný tréning) – namiesto prázdnej listiny iba informácie
$plain = !$res['groups'] && !$res['non_competitive'] && event_is_private($id);
page_header(($plain ? 'Udalosť – ' : 'Výsledky – ') . $ev['name1'], 'events');

/** Pás „Najlepší zostrek“ nad tabuľkou kategórie (pri zhode viac držiteľov) */
function best_shot_html(?array $b): void
{
    if (!$b) return;
    echo '<div class="best-shot"><span class="bs-ico"><i class="bi bi-lightning-charge-fill"></i></span><span class="bs-lbl">Najlepší zostrek</span><span class="bs-time">' . h(fmt_time($b['time'])) . ' s</span><span class="bs-holders">';
    echo implode('', array_map(fn($x) => '<span class="bs-h">' . h($x['team']) . ' <small>' . h(implode(' = ', $x['targets'])) . '</small></span>', $b['holders']));
    echo '</span>' . (count($b['holders']) > 1 ? '<span class="bs-tie">zhoda</span>' : '') . '</div>';
}

function res_table(array $rows, array $tts, bool $hasLeague, bool $nonComp = false): void
{
    ?>
    <div class="table-responsive">
    <table class="table table-sm table-striped table-results align-middle mb-0">
      <thead><tr>
        <th class="text-center"><?= $nonComp ? '' : 'Miesto' ?></th>
        <th class="text-center" title="Štartové číslo">Št. č.</th>
        <th>Družstvo</th>
        <?php if ($nonComp): ?><th>Kat.</th><?php endif; ?>
        <?php foreach ($tts as $tt): ?><th class="text-end d-none d-sm-table-cell"><?= h($tt['code']) ?></th><?php endforeach; ?>
        <th class="text-end"><span class="d-none d-sm-inline">Výsledný čas</span><span class="d-sm-none">Čas</span></th>
        <th class="text-center"><span class="d-none d-sm-inline">Verdikt</span></th>
        <?php if ($hasLeague && !$nonComp): ?><th class="text-center d-none d-sm-table-cell">Liga</th><th class="text-center"><span class="d-none d-sm-inline">Lig. body</span><span class="d-sm-none">Body</span></th><?php endif; ?>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="text-center"><?= !$nonComp && $r['place'] ? '<span class="place-badge place-' . (int)$r['place'] . '">' . (int)$r['place'] . '</span>' : '' ?></td>
          <td class="text-center"><span class="startno"><?= (int)$r['start_no'] ?></span></td>
          <td class="fw-semibold team-cell"><?= $r['team_id'] ? '<a class="team-link" href="team.php?id=' . (int)$r['team_id'] . '">' . h($r['team_display']) . '</a>' : h($r['team_display']) ?><?php if ($r['note']): ?> <small class="text-muted">(<?= h($r['note']) ?>)</small><?php endif; ?>
            <div class="d-sm-none small text-muted fw-normal tabular"><?= implode(' · ', array_map(fn($tt) => in_array($tt['code'], $r['best_targets'] ?? [], true)
                ? '<span class="best-shot-txt"><i class="bi bi-lightning-charge-fill"></i>' . h($tt['code'] . ' ' . fmt_time($r['times'][$tt['id']] ?? null)) . '</span>'
                : '<span class="text-nowrap">' . h($tt['code'] . ' ' . fmt_time($r['times'][$tt['id']] ?? null)) . '</span>', $tts)) ?></div></td>
          <?php if ($nonComp): ?><td><?= h(($r['sex_code'] ?? '') . ' ' . ($r['categ_code'] ?? '')) ?></td><?php endif; ?>
          <?php foreach ($tts as $tt): $isBest = in_array($tt['code'], $r['best_targets'] ?? [], true); ?><td class="text-end time-cell d-none d-sm-table-cell"><?= $isBest ? '<span class="best-shot-cell" title="Najlepší zostrek v kategórii"><i class="bi bi-lightning-charge-fill"></i>' . h(fmt_time($r['times'][$tt['id']] ?? null)) . '</span>' : h(fmt_time($r['times'][$tt['id']] ?? null)) ?></td><?php endforeach; ?>
          <td class="text-end final-time"><?= $r['ranked'] ? h(fmt_time($r['final_time'])) : '' ?></td>
          <td class="text-center"><?php if ($r['flag_code']): ?><span class="badge text-bg-<?= h($r['flag_color']) ?>" title="<?= h($r['flag_name']) ?>"><?= h($r['flag_code']) ?></span><?php endif; ?></td>
          <?php if ($hasLeague && !$nonComp): ?>
            <td class="text-center d-none d-sm-table-cell"><?= $r['is_league'] ? ($r['league_place'] ? (int)$r['league_place'] . '.' : '<i class="bi bi-trophy text-warning"></i>') : '' ?></td>
            <td class="text-center"><?= $r['league_place'] ? '<span class="badge text-bg-warning fs-6">' . h(rtrim(rtrim(number_format((float)$r['league_points'], 2, ',', ''), '0'), ',')) . '</span>' : '' ?></td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php
}
?>
<?php
$kick = h(date('j. n. Y', strtotime($ev['event_date']))) . ' · ' . h($ev['event_type_name']) . ($ev['place'] ? ' · <i class="bi bi-geo-alt"></i> ' . h($ev['place']) : '');
$sub = h($ev['name1']) . ($ev['name2'] ? ' <span class="opacity-75">· ' . h($ev['name2']) . '</span>' : '') . ($hasLeague ? '<br><span class="ph-badge"><i class="bi bi-trophy-fill text-warning"></i> ' . h($ev['league_name'] . ' ' . $ev['season_year']) . '</span>' : '');
$canEditRes = can_edit_event($id);
$act = ($canEditRes ? '<a class="btn btn-fs" href="event.php?id=' . $id . '"><i class="bi bi-pencil-square"></i> Upraviť pokusy</a>' : '')
    . ($plain ? '' : '<button class="btn btn-fs" id="btnShare"><i class="bi bi-qr-code"></i> <span class="d-none d-sm-inline">Zdieľať / QR</span></button>'
    . '<button class="btn btn-outline-dark" id="btnPdf"><i class="bi bi-file-earmark-pdf"></i> <span class="d-none d-sm-inline">PDF</span></button>'
    . '<button class="btn btn-outline-dark" data-print><i class="bi bi-printer"></i> <span class="d-none d-sm-inline">Tlačiť</span></button>'
    . '<div class="form-check form-switch align-self-center ms-1"><input class="form-check-input" type="checkbox" id="autoRef"><label class="form-check-label small" for="autoRef">Auto obnova</label></div>');
page_hero($plain ? 'Udalosť' : 'Výsledková listina', $sub, $plain ? 'calendar-event' : 'list-ol', $kick, '<div class="no-print d-flex gap-2 flex-wrap align-items-center">' . $act . '</div>');
if (current_user() && !$canEditRes && !$plain): ?>
<div class="alert alert-light border d-flex align-items-center gap-2 no-print small"><i class="bi bi-lock text-muted fs-5"></i>
  <div>Pokusy tejto udalosti nemôžeš upravovať. Upravovať ich môže iba autor udalosti, administrátor alebo zapisovateľ, ktorého autor pridal.</div></div>
<?php endif; ?>
<?php
// vlastná účasť – pri brigáde či schôdzi bez pokusov je to jediný údaj, ktorý člen na stránke má
$myAtt = ($me = viewer_person_id()) ? q('SELECT status FROM ' . t('attendance') . ' WHERE event_id=? AND person_id=?', [$id, $me])->fetchColumn() : false;
if ($myAtt): ?><div class="alert alert-light border small no-print"><i class="bi bi-clipboard-check"></i> Tvoja dochádzka na tejto udalosti: <b><?= h(ATT_STATUSES[$myAtt] ?? $myAtt) ?></b>. Celú nájdeš v <a href="member.php">Môj prehľad</a>.</div><?php endif; ?>

<div id="resLive">
<?php
// kto je práve na základni (pre divákov na mobile)
$baseRow = null; $nextRows = [];
if (!empty($ev['base_attempt_id'])) {
    $allA = viewer_filter_attempts(event_attempts($id), $res['access']);
    foreach ($allA as $a) if ((int)$a['id'] === (int)$ev['base_attempt_id'] && $a['is_pending']) $baseRow = $a;
    if ($baseRow) $nextRows = next_attempts($allA, (int)$baseRow['id'], 2);
}
if ($baseRow): ?>
<div class="base-banner mb-3">
  <span class="live-dot"></span>
  <div class="flex-grow-1 min-w-0">
    <div class="bb-label">Na základni</div>
    <div class="bb-team text-truncate"><?= h($baseRow['team_display']) ?> <small><?= h(trim(($baseRow['sex_name'] ?? '') . ' ' . ($baseRow['categ_name'] ?? ''))) ?></small></div>
  </div>
  <?php if ($nextRows): ?><div class="bb-next d-none d-sm-block"><div class="bb-label">Pripravuje sa</div><?= h(implode(', ', array_column($nextRows, 'team_display'))) ?></div><?php endif; ?>
</div>
<?php endif; ?>

<?php if ($plain): $info = array_filter(['Začiatok' => $ev['start_time'] ? substr((string)$ev['start_time'], 0, 5) : '', 'Miesto' => (string)$ev['place'], 'Usporiadateľ' => (string)$ev['organizer']]); ?>
<?php if ($info): ?><div class="card shadow-sm mb-3"><div class="card-body d-flex flex-wrap gap-4"><?php foreach ($info as $k => $v): ?><div><div class="small text-muted"><?= h($k) ?></div><b><?= h($v) ?></b></div><?php endforeach; ?></div></div><?php endif; ?>
<?php else: ?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3 no-print">
  <ul class="nav nav-pills me-auto">
    <li class="nav-item"><a class="nav-link <?= $filter === '' ? 'active' : '' ?>" href="<?= h($qs(['g' => ''])) ?>">Všetko</a></li>
    <?php foreach ($res['groups'] as $g): ?>
      <li class="nav-item"><a class="nav-link <?= $filter === $g['key'] ? 'active' : '' ?>" href="<?= h($qs(['g' => $g['key']])) ?>"><?= h($g['sex_name'] . ' – ' . $g['categ_name']) ?></a></li>
    <?php endforeach; ?>
  </ul>
  <div class="sort-switch" role="group" aria-label="Zoradiť">
    <span class="ss-lbl"><i class="bi bi-sort-down"></i> Zoradiť:</span>
    <?php foreach (sort_modes() as $k => [$lbl, $ico]): ?>
      <a class="ss-opt <?= $sort === $k ? 'active' : '' ?>" href="<?= h($qs(['sort' => $k])) ?>"><i class="bi bi-<?= h($ico) ?>"></i> <?= h($lbl) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<?php foreach ($res['groups'] as $g): if ($filter !== '' && $filter !== $g['key']) continue; ?>
  <div class="card shadow-sm mb-3 results-group">
    <div class="card-body p-2 p-sm-3">
      <div class="group-title"><span class="dot"></span><?= h($g['sex_name']) ?> · <?= h($g['categ_name']) ?><span class="badge text-bg-light ms-auto"><?= count($g['rows']) ?> družstiev</span></div>
      <?php best_shot_html($g['best_shot'] ?? null); ?>
      <?php res_table($g['rows'], $tts, $hasLeague); ?>
    </div>
  </div>
<?php endforeach; ?>
<?php if (!$res['groups']): ?><div class="alert alert-light">Zatiaľ žiadne súťažné pokusy.</div><?php endif; ?>
<?php endif; ?>

<?php if ($res['non_competitive'] && $filter === ''): ?>
  <div class="card shadow-sm mb-3 results-group">
    <div class="card-body p-2 p-sm-3">
      <div class="group-title text-muted"><span class="dot" style="background:#94a3b8"></span>Mimo súťaž</div>
      <?php res_table($res['non_competitive'], $tts, $hasLeague, true); ?>
    </div>
  </div>
<?php endif; ?>
<?php if (!$plain): ?><div class="small text-muted">Výsledný čas je väčší z časov <?= h(implode(' / ', array_column($tts, 'code'))) ?>. Pri rovnosti rozhoduje rýchlejší terč.</div><?php endif; ?>
<?php
$shareJs = 'const SHARE = ' . json_encode([
    'url' => base_url() . '/results.php?id=' . $id . '&live=1',
    'title' => $ev['name1'] . ($ev['name2'] ? ' – ' . $ev['name2'] : ''),
    'date' => date('j. n. Y', strtotime($ev['event_date'])) . ($ev['place'] ? ' · ' . $ev['place'] : ''),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . ";\n";
// podklady pre PDF výsledkovú listinu (logo ligy, kategórie, časy)
$logo = null;
if ($hasLeague) {
    $logo = q('SELECT l.logo FROM ' . t('league_seasons') . ' ls JOIN ' . t('leagues') . ' l ON l.id=ls.league_id WHERE ls.id=?', [$ev['league_season_id']])->fetchColumn() ?: null;
    if ($logo && !preg_match('#^data:image/(png|jpeg|webp);base64,#', $logo)) $logo = null;
}
$pdfRow = function (array $r, bool $nc) use ($tts) {
    return [
        'place' => $nc ? null : $r['place'], 'no' => (int)$r['start_no'], 'team' => $r['team_display'], 'note' => (string)$r['note'],
        'cat' => trim(($r['sex_code'] ?? '') . ' ' . ($r['categ_code'] ?? '')),
        'times' => array_map(fn($tt) => fmt_time($r['times'][$tt['id']] ?? null), $tts),
        'final' => $r['ranked'] ? fmt_time($r['final_time']) : '', 'flag' => (string)$r['flag_code'], 'best' => $r['best_targets'] ?? [],
        'league' => (int)$r['is_league'], 'lplace' => $r['league_place'] ?? null,
        'lpts' => isset($r['league_points']) && $r['league_place'] ? rtrim(rtrim(number_format((float)$r['league_points'], 2, ',', ''), '0'), ',') : '',
    ];
};
$pdf = [
    'title' => $ev['name1'], 'title2' => (string)$ev['name2'],
    'meta' => implode(' · ', array_filter([date('j. n. Y', strtotime($ev['event_date'])), $ev['place'], $ev['event_type_name']])),
    'date' => date('j. n. Y', strtotime($ev['event_date'])), 'place' => (string)$ev['place'],
    'league' => $hasLeague ? $ev['league_name'] . ' ' . $ev['season_year'] : '', 'logo' => $logo,
    'tts' => array_column($tts, 'code'),
    'groups' => array_values(array_map(fn($g) => ['name' => $g['sex_name'] . ' – ' . $g['categ_name'], 'rows' => array_map(fn($r) => $pdfRow($r, false), $g['rows']),
        'best' => $g['best_shot'] ? ['time' => fmt_time($g['best_shot']['time']), 'holders' => array_map(fn($x) => $x['team'] . ' (' . implode(' = ', $x['targets']) . ')', $g['best_shot']['holders'])] : null],
        array_filter($res['groups'], fn($g) => $filter === '' || $filter === $g['key']))),
    'nc' => $filter === '' ? array_map(fn($r) => $pdfRow($r, true), $res['non_competitive']) : [],
    'file' => 'vysledky-' . $ev['event_date'] . '-' . $id . '.pdf',
];
// dáta pre PDF sú v obnovovanej časti, aby PDF zodpovedalo aktuálnemu stavu
echo '<script type="application/json" id="pdfData">' . json_encode($pdf, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . '</script></div>';
page_footer(['vendor/qrcode.min.js'], $shareJs . <<<'JS'
$('#btnPdf').on('click', function () { FS.resultsPdf(JSON.parse(document.getElementById('pdfData').textContent), this); });
const k = 'fs3_autoref';
if (new URLSearchParams(location.search).get('live') === '1' && localStorage.getItem(k) === null) localStorage.setItem(k, '1');
$('#autoRef').prop('checked', localStorage.getItem(k) === '1').on('change', function () { localStorage.setItem(k, this.checked ? '1' : '0'); });
$('#btnShare').on('click', () => FS.shareQr(SHARE));
// obnova iba výsledkov (bez znovunačítania celej stránky); kategórie a zoradenie tiež bez reloadu
let busy = false;
async function refresh(url, push) {
  if (busy) return; busy = true;
  try {
    const r = await fetch(url || location.href, { credentials: 'same-origin', cache: 'no-store' });
    if (!r.ok) return;
    const doc = new DOMParser().parseFromString(await r.text(), 'text/html');
    const fresh = doc.getElementById('resLive'), cur = document.getElementById('resLive');
    if (!fresh || !cur) { if (url) location.href = url; return; }
    if (fresh.innerHTML !== cur.innerHTML) cur.innerHTML = fresh.innerHTML;
    if (push) { history.pushState(null, '', url); document.title = doc.title; }
  } catch (e) { /* sieť – skúsi sa pri ďalšej obnove */ } finally { busy = false; }
}
$(document).on('click', '#resLive .nav-pills a, #resLive .sort-switch a', function (e) {
  if (e.ctrlKey || e.metaKey || e.shiftKey || e.button) return;
  e.preventDefault(); refresh(this.href, true);
});
window.addEventListener('popstate', () => refresh(location.href, false));
setInterval(() => { if ($('#autoRef').is(':checked') && !document.hidden) refresh(); }, 15000);
document.addEventListener('visibilitychange', () => { if (!document.hidden && $('#autoRef').is(':checked')) refresh(); });
JS);
