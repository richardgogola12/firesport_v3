<?php
/** Dashboard člena: dochádzka, osobné údaje, foto a export. Bez ?id vlastná karta. */
require __DIR__ . '/inc/init.php';
$u = require_login_page();
$uid = (int)$u['id'];
$id = (int)($_GET['id'] ?? 0) ?: person_for_user($uid);
$p = person_row($id);
$acc = $p ? person_access($p) : 'none';
header('Cache-Control: private, no-store');
if ($acc === 'none') {
    http_response_code(403);
    page_header('Člen', '');
    echo '<div class="empty-state py-5"><i class="bi bi-lock"></i><h4>K tomuto členovi nemáš prístup</h4><a class="btn btn-fs mt-2" href="member.php">Môj prehľad</a></div>';
    page_footer();
    exit;
}
$full = $acc === 'full';
$self = $p['user_id'] !== null && (int)$p['user_id'] === $uid;
$admin = $u['role'] === 'admin';
$linked = $p['user_id'] !== null;
$canCard = $full && ($admin || !$self); // meno, družstvá, stav
$teams = person_teams_map([$id])[$id] ?? [];
$all = person_attendance_rows($id, $acc);
$years = array_values(array_unique(array_map(fn($r) => (int)substr($r['date'], 0, 4), $all)));
$year = (int)($_GET['y'] ?? 0);
if (!in_array($year, $years, true)) $year = 0;
$S = attendance_summary($year ? array_values(array_filter($all, fn($r) => (int)substr($r['date'], 0, 4) === $year)) : $all);
$photoOk = (bool)person_photo_allowed([$id]);
$hasPhoto = $photoOk && q('SELECT 1 FROM ' . t('person_photos') . ' WHERE person_id=?', [$id])->fetchColumn();
$priv = []; $privErr = '';
if ($full) { try { $priv = person_private($id); } catch (RuntimeException $e) { $privErr = $e->getMessage(); } }
$own = $canCard ? array_map('intval', q('SELECT team_id FROM ' . t('person_teams') . ' WHERE person_id=?', [$id])->fetchAll(PDO::FETCH_COLUMN)) : [];

page_header($self ? 'Môj prehľad' : $p['name'], $self ? 'member' : 'attendance');
?>
<div class="page-hero member-hero">
  <div class="member-photo<?= $full ? ' can-edit' : '' ?>" id="mPhoto">
    <?php if ($hasPhoto): ?><img src="api.php?action=person_photo&amp;id=<?= $id ?>" alt="Foto – <?= h($p['name']) ?>"><?php else: echo avatar_html(['id' => $id, 'name' => $p['name']], 'xl'); endif; ?>
    <?php if ($full): ?><label class="member-cam" title="Zmeniť foto"><i class="bi bi-camera-fill"></i><input type="file" id="mFile" accept="image/jpeg,image/png,image/webp" class="visually-hidden" aria-label="Zmeniť foto"></label><?php endif; ?>
  </div>
  <div class="ph-text">
    <div class="ph-kicker"><?= $self ? 'Môj prehľad' : 'Člen' ?><?= $p['active'] ? '' : ' · neaktívny' ?></div>
    <h1 class="ph-title"><?= h($p['name']) ?></h1>
    <div class="ph-sub"><?= $teams ? '<i class="bi bi-people"></i> ' . h(implode(', ', array_column($teams, 'name'))) : 'Zatiaľ bez družstva' ?></div>
  </div>
  <div class="ph-actions">
    <?php if ($years): ?><form method="get"><?php if (!$self): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?><select name="y" class="form-select" id="mYear" aria-label="Obdobie"><option value="0">Všetky roky</option><?php foreach ($years as $y): ?><option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option><?php endforeach; ?></select></form><?php endif; ?>
    <?php if ($full): ?><div class="dropdown"><button class="btn btn-fs dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-download"></i> Export</button>
      <ul class="dropdown-menu dropdown-menu-end shadow border-0">
        <li><button class="dropdown-item" data-export="zip"><i class="bi bi-file-earmark-zip me-2"></i>Všetko (ZIP: Excel, foto, údaje)</button></li>
        <li><button class="dropdown-item" data-export="xlsx"><i class="bi bi-file-earmark-excel me-2"></i>Excel</button></li>
        <li><button class="dropdown-item" data-export="pdf"><i class="bi bi-file-earmark-pdf me-2"></i>PDF s fotkou</button></li>
      </ul></div><?php endif; ?>
  </div>
</div>

<div class="row g-2 g-md-3 mb-3">
  <div class="col-12 col-md-4 col-lg-3"><div class="stat-tile stat-hero h-100"><div class="st-label">Účasť</div><div class="st-value"><?= $S['pct'] === null ? '—' : $S['pct'] . '<small> %</small>' ?></div><div class="st-sub"><?= $S['counts']['present'] + $S['counts']['late'] ?> z <?= $S['total'] ?> udalostí</div></div></div>
  <div class="col-6 col-md-4 col-lg-3"><div class="stat-tile h-100"><div class="st-label">Séria bez vynechania</div><div class="st-value"><?= $S['streak'] ?></div><div class="st-sub">posledné udalosti po sebe</div></div></div>
  <div class="col-6 col-md-4 col-lg-3"><div class="stat-tile h-100"><div class="st-label">Chýbanie</div><div class="st-value"><?= $S['counts']['excused'] + $S['counts']['absent'] ?></div><div class="st-sub"><?= $S['counts']['excused'] ?> ospravedlnené, <?= $S['counts']['absent'] ?> neospravedlnené</div></div></div>
  <div class="col-12 col-md-12 col-lg-3"><div class="stat-tile h-100"><div class="st-label">Najlepší čas družstva</div><div class="st-value"><?= $S['best'] ? h(fmt_time($S['best']['v'])) . '<small> s</small>' : '—' ?></div><div class="st-sub"><?= $S['best'] ? h($S['best']['event'] . ', ' . date('j. n. Y', strtotime($S['best']['date']))) : 'na udalostiach s účasťou' ?></div></div></div>
</div>

<div class="row g-3 mb-3">
  <div class="<?= $full ? 'col-lg-7' : 'col-12' ?>">
    <div class="card fs-card h-100"><div class="card-body">
      <div class="d-flex flex-wrap align-items-center gap-2 mb-2"><h2 class="h6 fw-bold mb-0">Dochádzka po mesiacoch</h2><div class="att-legend ms-auto" id="mLegend"></div></div>
      <div id="mChart" class="trend-chart"></div>
      <?php if ($S['types']): ?><div class="vstack gap-2 mt-3">
        <?php foreach ($S['types'] as $k => $x): $pc = (int)round(100 * $x['in'] / $x['total']); ?>
        <div class="att-type"><span class="text-truncate"><?= h($k) ?></span><span class="att-meter"><i style="width:<?= $pc ?>%"></i></span><span class="text-end"><b><?= $pc ?> %</b> <small class="text-muted"><?= $x['in'] ?>/<?= $x['total'] ?></small></span></div>
        <?php endforeach; ?></div><?php endif; ?>
    </div></div>
  </div>
  <?php if ($full): ?>
  <div class="col-lg-5">
    <div class="card fs-card h-100"><div class="card-body">
      <h2 class="h6 fw-bold mb-1">Osobné údaje</h2>
      <p class="small text-muted mb-3"><i class="bi bi-shield-lock"></i> <?= $linked ? 'Vidí ich iba ' . ($self ? 'ty' : 'člen') . ' a administrátor.' : 'Člen nemá účet. Údaje vidí iba ten, kto ho založil, a administrátor.' ?> V databáze sú šifrované. Všetky polia sú nepovinné.</p>
      <?php if ($privErr): ?><div class="alert alert-danger small"><?= h($privErr) ?></div><?php else: ?>
      <form id="mForm" class="row g-2" autocomplete="off">
        <?php if ($canCard && !$linked): ?><div class="col-12"><label class="form-label" for="p_name">Meno a priezvisko</label><input class="form-control" id="p_name" name="name" maxlength="128" value="<?= h($p['own_name']) ?>" required></div><?php endif; ?>
        <?php if ($canCard): ?><div class="col-12"><label class="form-label" for="p_teams">Družstvá</label><select class="form-select" id="p_teams" name="team_ids" multiple><?php foreach (person_assignable_teams() as $tm): ?><option value="<?= (int)$tm['id'] ?>" <?= in_array((int)$tm['id'], $own, true) ? 'selected' : '' ?>><?= h($tm['text']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
        <?php foreach (PERSON_FIELDS as $k => [$label, $max]): $type = ['birth_date' => 'date', 'phone' => 'tel', 'emergency_phone' => 'tel', 'email' => 'email'][$k] ?? 'text'; ?>
        <div class="<?= $k === 'address' ? 'col-12' : 'col-sm-6' ?>"><label class="form-label" for="p_<?= $k ?>"><?= h($label) ?></label><input class="form-control" type="<?= $type ?>" id="p_<?= $k ?>" name="<?= $k ?>" maxlength="<?= $max ?>" value="<?= h($priv[$k]) ?>"<?= $k === 'birth_date' ? ' max="' . date('Y-m-d') . '"' : '' ?>></div>
        <?php endforeach; ?>
        <?php if ($canCard): ?><div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="p_active" name="active" <?= $p['active'] ? 'checked' : '' ?>><label class="form-check-label" for="p_active">Aktívny – ponúkať v dochádzke</label></div></div><?php endif; ?>
        <div class="col-12 d-flex flex-wrap gap-2 mt-3"><button class="btn btn-fs" type="submit">Uložiť údaje</button>
          <div class="dropdown ms-auto"><button type="button" class="btn btn-light dropdown-toggle" data-bs-toggle="dropdown">Ďalšie</button>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0">
              <?php if ($hasPhoto): ?><li><button type="button" class="dropdown-item" data-do="photo_delete"><i class="bi bi-image me-2"></i>Odstrániť foto</button></li><?php endif; ?>
              <li><button type="button" class="dropdown-item" data-do="wipe"><i class="bi bi-eraser me-2"></i>Vymazať osobné údaje a foto</button></li>
              <?php if ($admin): ?>
              <?php if (!$linked): ?><li><button type="button" class="dropdown-item" data-pick="link"><i class="bi bi-link-45deg me-2"></i>Prepojiť s účtom</button></li><?php else: ?><li><button type="button" class="dropdown-item" id="mUnlink"><i class="bi bi-x-circle me-2"></i>Odpojiť od účtu @<?= h($p['username']) ?></button></li><?php endif; ?>
              <li><button type="button" class="dropdown-item" data-pick="merge"><i class="bi bi-intersect me-2"></i>Zlúčiť s iným členom</button></li>
              <?php endif; ?>
              <?php if ($admin || !$linked): ?><li><hr class="dropdown-divider"></li><li><button type="button" class="dropdown-item text-danger" data-do="delete"><i class="bi bi-trash me-2"></i>Zmazať člena</button></li><?php endif; ?>
            </ul></div></div>
      </form>
      <?php endif; ?>
    </div></div>
  </div>
  <?php endif; ?>
</div>

<div class="card fs-card"><div class="card-body p-2 p-md-3">
  <h2 class="h6 fw-bold mb-2">Záznamy dochádzky</h2>
  <table id="mTable" class="table table-sm table-hover align-middle w-100"></table>
</div></div>
<?php if (!$full): ?><div class="small text-muted mt-2"><i class="bi bi-info-circle"></i> Vidíš iba udalosti, ktorých dochádzku spravuješ. Osobné údaje člena vidí iba on a administrátor.</div><?php endif;
page_footer(['attendance.js'], 'FSAtt.member(' . json_encode(['id' => $id, 'name' => $p['name'], 'year' => $year, 'full' => $full, 'account' => $admin ? $p['username'] : null, 'months' => (object)$S['months']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . ');');
