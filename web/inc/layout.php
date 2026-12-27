<?php
/** Hlavička stránky: ikona, nadtitulok, nadpis, podnadpis a akcie vpravo */
function page_hero(string $title, string $sub = '', string $icon = '', string $kicker = '', string $actions = ''): void
{
    echo '<div class="page-hero">';
    if ($icon) echo '<div class="ph-icon"><i class="bi bi-' . h($icon) . '"></i></div>';
    echo '<div class="ph-text">';
    if ($kicker !== '') echo '<div class="ph-kicker">' . $kicker . '</div>';
    echo '<h1 class="ph-title">' . h($title) . '</h1>';
    if ($sub !== '') echo '<div class="ph-sub">' . $sub . '</div>';
    echo '</div>';
    if ($actions !== '') echo '<div class="ph-actions">' . $actions . '</div>';
    echo '</div>';
}

/** Kruhový avatar s iniciálou a farbou podľa ID (ako na sociálnych sieťach) */
function avatar_html(array $user, string $size = ''): string
{
    $name = trim((string)($user['name'] ?? '')) ?: (string)($user['username'] ?? '?');
    $parts = preg_split('/\s+/u', $name);
    $ini = mb_strtoupper(mb_substr($parts[0], 0, 1) . (count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
    $hue = ((int)($user['id'] ?? 0) * 47) % 360;
    return '<span class="avatar' . ($size ? ' avatar-' . h($size) : '') . '" style="--av-h:' . $hue . '">' . h($ini) . '</span>';
}

/** Menu Administrácia: skupina => [[odkaz, ikona, názov], …]. Nový číselník bez skupiny sa zaradí medzi číselníky. */
function admin_menu(): array
{
    $ent = [];
    foreach (entities() as $k => $e) if ($e['access'] === 'admin') $ent[$k] = ['admin.php?e=' . $k, $e['icon'], $e['title']];
    $take = function (array $keys) use (&$ent): array {
        $out = [];
        foreach ($keys as $k) if (isset($ent[$k])) { $out[] = $ent[$k]; unset($ent[$k]); }
        return $out;
    };
    $people = $take(['users', 'teams']);
    $people[] = ['teams_dupes.php', 'intersect', 'Duplicity družstiev'];
    $league = $take(['leagues', 'league_seasons', 'league_points']);
    $league[] = ['import_pdhl.php', 'file-earmark-arrow-up', 'Import histórie PDHL'];
    return [
        'Ľudia a družstvá' => $people,
        'Liga' => $league,
        'Číselníky' => array_merge($take(['event_types', 'flag_types', 'categ_types', 'sex_types', 'time_types']), array_values($ent)),
        'Systém' => [
            ['update.php', 'cloud-arrow-down', 'Aktualizácia'],
            ['backup.php', 'database-down', 'Záloha databázy'],
            ['audit.php', 'clock-history', 'História zmien'],
            ['reset.php', 'arrow-counterclockwise', 'Úplný reštart'],
        ],
    ];
}

/** Je odkaz z menu Administrácia práve otvorená stránka? */
function admin_menu_current(string $href): bool
{
    $page = basename($_SERVER['SCRIPT_NAME'] ?? '');
    return $href === ($page === 'admin.php' ? 'admin.php?e=' . (is_string($_GET['e'] ?? null) ? $_GET['e'] : '') : $page);
}

function page_header(string $title, string $active = '', array $opts = []): void
{
    $u = current_user();
    $v = h(APP_VERSION);
    $csrf = $u ? csrf_token() : '';
    $bare = !empty($opts['bare']);
    $GLOBALS['__fs_bare'] = $bare;

    $nav = function (string $key, string $href, string $icon, string $label, int $n = 0) use ($active) {
        $cls = $active === $key ? ' active' : '';
        return '<li class="nav-item"><a class="nav-link' . $cls . '" href="' . h($href) . '"><i class="bi bi-' . h($icon) . '"></i> ' . h($label) . ($n ? ' <span class="badge rounded-pill text-bg-warning nav-count" title="Účty čakajúce na spárovanie s členom">' . $n . '</span>' : '') . '</a></li>';
    };
    ?>
<!doctype html>
<html lang="sk" data-bs-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="<?= h($csrf) ?>">
<meta name="fs-uid" content="<?= (int)(current_user()['id'] ?? 0) ?>">
<meta name="theme-color" content="#991b1b">
<title><?= h($title) ?> · Firesport</title>
<link rel="icon" href="assets/icon.svg" type="image/svg+xml">
<link rel="icon" href="assets/favicon-32.png" sizes="32x32" type="image/png">
<link rel="apple-touch-icon" href="assets/apple-touch-icon.png">
<link rel="manifest" href="manifest.json">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="Firesport">
<meta name="application-name" content="Firesport">
<link href="assets/vendor/bootstrap.min.css" rel="stylesheet">
<link href="assets/vendor/bootstrap-icons.min.css" rel="stylesheet">
<link href="assets/vendor/dataTables.bootstrap5.min.css" rel="stylesheet">
<link href="assets/vendor/responsive.bootstrap5.min.css" rel="stylesheet">
<link href="assets/vendor/buttons.bootstrap5.min.css" rel="stylesheet">
<link href="assets/vendor/colReorder.bootstrap5.min.css" rel="stylesheet">
<link href="assets/vendor/select2.min.css" rel="stylesheet">
<link href="assets/vendor/select2-bootstrap-5-theme.min.css" rel="stylesheet">
<link href="assets/app.css?v=<?= $v ?>" rel="stylesheet">
</head>
<body class="<?= $bare ? 'bare' : 'd-flex flex-column min-vh-100' ?>">
<?php if (!$bare): ?>
<nav class="navbar navbar-expand-lg navbar-dark fs-navbar sticky-top">
  <div class="container-xl">
    <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
      <span class="brand-badge"><i class="bi bi-fire"></i></span>
      <span class="fw-bold">Firesport</span>
    </a>
    <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#nav" aria-label="Menu"><i class="bi bi-list fs-2 text-white"></i></button>
    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav me-auto gap-lg-1">
        <?= $nav('events', 'index.php', 'calendar-week', 'Udalosti') ?>
        <?= $nav('league', 'league.php', 'trophy', 'Liga') ?>
        <?= $nav('teams', 'team.php', 'bar-chart-line', 'Družstvá') ?>
        <?= is_attendance_manager() ? $nav('attendance', 'attendance.php', 'clipboard-check', 'Dochádzka', $u['role'] === 'admin' ? accounts_waiting_count() : 0) : '' ?>
        <?= $u ? $nav('member', 'member.php', 'person-lines-fill', 'Môj prehľad') : '' ?>
        <?php if ($u && $u['role'] === 'admin'): ?>
        <li class="nav-item dropdown admin-nav">
          <a class="nav-link dropdown-toggle <?= $active === 'admin' ? 'active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-gear"></i> Administrácia</a>
          <div class="dropdown-menu shadow border-0 admin-menu">
            <?php foreach (admin_menu() as $group => $items): ?>
            <section>
              <h6 class="dropdown-header"><?= h($group) ?></h6>
              <?php foreach ($items as [$href, $icon, $label]): $on = $active === 'admin' && admin_menu_current($href); ?>
              <a class="dropdown-item<?= $on ? ' is-here' : '' ?>" href="<?= h($href) ?>"<?= $on ? ' aria-current="page"' : '' ?>><i class="bi bi-<?= h($icon) ?> me-2 text-fs"></i><?= h($label) ?></a>
              <?php endforeach; ?>
            </section>
            <?php endforeach; ?>
          </div>
        </li>
        <?php endif; ?>
      </ul>
      <ul class="navbar-nav align-items-lg-center">
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle <?= $active === 'help' ? 'active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-question-circle"></i> Pomoc</a>
          <ul class="dropdown-menu dropdown-menu-end shadow border-0">
            <li><a class="dropdown-item" href="navod.php"><i class="bi bi-images me-2 text-fs"></i>Obrázkový návod</a></li>
            <li><a class="dropdown-item" href="prirucka.php"><i class="bi bi-book me-2 text-fs"></i>Príručka</a></li>
            <li class="d-none" id="pwaInstallItem"><a class="dropdown-item" href="#" id="btnInstall"><i class="bi bi-download me-2 text-fs"></i>Inštalovať ako aplikáciu</a></li>
          </ul>
        </li>
        <?php if ($u): ?>
          <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle d-flex align-items-center gap-2" href="#" data-bs-toggle="dropdown">
              <?= avatar_html($u, 'nav') ?>
              <span class="acct-name"><?= h($u['name'] ?: $u['username']) ?></span>
            </a>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0 acct-menu" data-me-id="<?= (int)$u['id'] ?>" data-me-name="<?= h($u['name']) ?>" data-me-username="<?= h($u['username']) ?>" data-me-role="<?= h($u['role']) ?>">
              <li class="acct-head">
                <a href="profile.php" class="d-flex align-items-center gap-3 text-decoration-none text-reset">
                  <?= avatar_html($u, 'lg') ?>
                  <span class="lh-sm"><b class="d-block"><?= h($u['name'] ?: $u['username']) ?></b><small class="text-muted">@<?= h($u['username']) ?> · <?= $u['role'] === 'admin' ? 'administrátor' : 'používateľ' ?></small></span>
                </a>
              </li>
              <li><a class="dropdown-item" href="profile.php"><i class="bi bi-person-circle me-2 text-fs"></i>Profil a odtlačok prsta</a></li>
              <li><hr class="dropdown-divider"></li>
              <li><h6 class="dropdown-header">Prepnúť účet</h6></li>
              <li id="acctRecent"></li>
              <li><a class="dropdown-item d-flex align-items-center" href="#" id="btnAddAccount"><span class="acct-plus"><i class="bi bi-plus-lg"></i></span>Pridať účet</a></li>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item" href="#" id="btnLogout"><i class="bi bi-box-arrow-right me-2"></i>Odhlásiť</a></li>
            </ul>
          </li>
        <?php else: ?>
          <li class="nav-item"><a class="nav-link" href="login.php"><i class="bi bi-box-arrow-in-right"></i> Prihlásiť</a></li>
          <?php if (cfg('registration', true)): ?><li class="nav-item"><a class="btn btn-light btn-sm ms-lg-2 my-2 my-lg-0 fw-semibold" href="register.php">Registrácia</a></li><?php endif; ?>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>
<?php endif; ?>
<main class="<?= $bare ? '' : 'flex-grow-1 py-3 py-md-4' ?>">
<?php if (!$bare): ?><div class="<?= h($opts['container'] ?? 'container-xl') ?>"><?php endif; ?>
<?php
}

function page_footer(array $scripts = [], string $inline = ''): void
{
    $v = h(APP_VERSION);
    $bare = !empty($GLOBALS['__fs_bare']);
    if (!$bare) echo '</div>';
    echo '</main>';
    if (!$bare) {
        $u = current_user();
        ?>
<footer class="site-footer no-print">
  <div class="container-xl d-flex flex-wrap justify-content-between align-items-center gap-2 small">
    <span><i class="bi bi-fire text-fs"></i> © <?= date('Y') ?> Firesport · hasičský šport</span>
    <span class="d-flex gap-3"><a href="cookies.php">Cookies</a><span>verzia <?= $v ?></span></span>
  </div>
</footer>
<div class="cookie-bar no-print d-none" id="cookieBar">
  <div class="container-xl d-flex flex-wrap align-items-center gap-2">
    <i class="bi bi-cookie fs-4 text-fs"></i>
    <div class="flex-grow-1 small">Táto stránka používa iba <b>nevyhnutné cookies</b> na prihlásenie a uloženie tvojich nastavení. Nepoužívame reklamné ani analytické cookies. <a href="cookies.php">Viac informácií</a></div>
    <button type="button" class="btn btn-fs btn-sm px-3" id="cookieOk">Rozumiem</button>
  </div>
</div>
<?php } ?>
<div class="toast-container position-fixed bottom-0 end-0 p-3" id="toasts"></div>
<div class="modal fade" id="confirmModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content border-0 shadow">
      <div class="modal-body text-center pt-4">
        <div class="confirm-icon mb-2"><i class="bi bi-exclamation-triangle"></i></div>
        <div id="confirmText">Naozaj?</div>
      </div>
      <div class="modal-footer border-0 justify-content-center pb-4">
        <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Zrušiť</button>
        <button type="button" class="btn btn-danger px-4" id="confirmOk">Áno</button>
      </div>
    </div>
  </div>
</div>
<script src="assets/vendor/jquery.min.js"></script>
<script src="assets/vendor/bootstrap.bundle.min.js"></script>
<script src="assets/vendor/dataTables.min.js"></script>
<script src="assets/vendor/dataTables.bootstrap5.min.js"></script>
<script src="assets/vendor/dataTables.responsive.min.js"></script>
<script src="assets/vendor/responsive.bootstrap5.min.js"></script>
<script src="assets/vendor/dataTables.buttons.min.js"></script>
<script src="assets/vendor/buttons.bootstrap5.min.js"></script>
<script src="assets/vendor/jszip.min.js"></script>
<script src="assets/vendor/buttons.html5.min.js"></script>
<script src="assets/vendor/buttons.print.min.js"></script>
<script src="assets/vendor/dataTables.colReorder.min.js"></script>
<script src="assets/vendor/colReorder.bootstrap5.min.js"></script>
<script src="assets/vendor/select2.min.js"></script>
<script src="assets/vendor/Sortable.min.js"></script>
<script src="assets/app.js?v=<?= $v ?>"></script>
<script src="assets/dt-plus.js?v=<?= $v ?>"></script>
<?php foreach ($scripts as $s): ?>
<script src="assets/<?= h($s) ?>?v=<?= $v ?>"></script>
<?php endforeach; ?>
<?php if ($inline !== ''): ?><script><?= $inline ?></script><?php endif; ?>
</body>
</html>
<?php
}
