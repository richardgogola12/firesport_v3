<?php
function page_header(string $title, string $active = '', array $opts = []): void
{
    $u = current_user();
    $v = h(APP_VERSION);
    $csrf = $u ? csrf_token() : '';
    $bare = !empty($opts['bare']);
    $GLOBALS['__fs_bare'] = $bare;
    $nav = function (string $key, string $href, string $icon, string $label) use ($active) {
        $cls = $active === $key ? ' active' : '';
        return '<li class="nav-item"><a class="nav-link' . $cls . '" href="' . h($href) . '"><i class="bi bi-' . h($icon) . '"></i> ' . h($label) . '</a></li>';
    };
    ?>
<!doctype html>
<html lang="sk" data-bs-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="<?= h($csrf) ?>">
<meta name="theme-color" content="#991b1b">
<title><?= h($title) ?> · Firesport</title>
<link rel="icon" href="assets/icon.svg" type="image/svg+xml">
<link rel="manifest" href="manifest.json">
<link href="assets/vendor/bootstrap.min.css" rel="stylesheet">
<link href="assets/vendor/bootstrap-icons.min.css" rel="stylesheet">
<link href="assets/vendor/dataTables.bootstrap5.min.css" rel="stylesheet">
<link href="assets/vendor/responsive.bootstrap5.min.css" rel="stylesheet">
<link href="assets/vendor/select2.min.css" rel="stylesheet">
<link href="assets/vendor/select2-bootstrap-5-theme.min.css" rel="stylesheet">
<link href="assets/app.css?v=<?= $v ?>" rel="stylesheet">
</head>
<body class="<?= $bare ? 'bare' : 'd-flex flex-column min-vh-100' ?><?= str_contains($_SERVER['HTTP_USER_AGENT'] ?? '', 'FiresportApp') ? ' in-app' : '' ?>">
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
        <?php if ($u && $u['role'] === 'admin'): ?>
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle <?= $active === 'admin' ? 'active' : '' ?>" href="#" data-bs-toggle="dropdown"><i class="bi bi-gear"></i> Administrácia</a>
          <ul class="dropdown-menu shadow border-0">
            <?php foreach (entities() as $k => $e): if ($e['access'] !== 'admin') continue; ?>
              <li><a class="dropdown-item" href="admin.php?e=<?= h($k) ?>"><i class="bi bi-<?= h($e['icon']) ?> me-2 text-fs"></i><?= h($e['title']) ?></a></li>
            <?php endforeach; ?>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="update.php"><i class="bi bi-cloud-arrow-down me-2 text-fs"></i>Aktualizácia</a></li>
          </ul>
        </li>
        <?php endif; ?>
      </ul>
      <ul class="navbar-nav align-items-lg-center">
        <?php if ($u): ?>
          <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle d-flex align-items-center gap-2" href="#" data-bs-toggle="dropdown">
              <span class="avatar"><?= h(mb_strtoupper(mb_substr($u['name'] ?: $u['username'], 0, 1))) ?></span>
              <span><?= h($u['name'] ?: $u['username']) ?></span>
            </a>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0">
              <li><span class="dropdown-item-text small text-muted"><?= $u['role'] === 'admin' ? 'Administrátor' : 'Používateľ' ?></span></li>
              <li><a class="dropdown-item" href="profile.php"><i class="bi bi-fingerprint me-2 text-fs"></i>Profil a odtlačok prsta</a></li>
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
        $latest = [];
        $season = null;
        try {
            $latest = q('SELECT id, name1, event_date FROM ' . t('events') . ' ORDER BY event_date DESC, id DESC LIMIT 4')->fetchAll();
            $season = q('SELECT ls.id, CONCAT(l.name, " ", ls.year) AS name FROM ' . t('league_seasons') . ' ls LEFT JOIN ' . t('leagues') . ' l ON l.id=ls.league_id ORDER BY ls.active DESC, ls.year DESC LIMIT 1')->fetch();
        } catch (Throwable $e) {
        }
        $u = current_user();
        ?>
<section class="prefooter no-print">
  <div class="container-xl">
    <div class="row g-4">
      <div class="col-lg-4">
        <div class="d-flex align-items-center gap-2 mb-2"><span class="brand-badge"><i class="bi bi-fire"></i></span><span class="fs-5 fw-bold text-white">Firesport</span></div>
        <p class="small mb-3">Výsledky hasičských súťaží v požiarnom útoku – štartové listiny, časy, ligové bodovanie a živé výsledky pre divákov aj stream.</p>
        <a class="btn btn-sm btn-outline-light" href="league.php"><i class="bi bi-trophy"></i> Ligová tabuľka</a>
      </div>
      <div class="col-6 col-lg-2">
        <h6>Navigácia</h6>
        <ul class="list-unstyled small">
          <li><a href="index.php">Udalosti</a></li>
          <li><a href="league.php">Liga</a></li>
          <?php if ($u): ?><li><a href="profile.php">Môj profil</a></li><?php else: ?>
          <li><a href="login.php">Prihlásenie</a></li>
          <?php if (cfg('registration', true)): ?><li><a href="register.php">Registrácia</a></li><?php endif; ?><?php endif; ?>
        </ul>
      </div>
      <div class="col-6 col-lg-3">
        <h6>Posledné udalosti</h6>
        <ul class="list-unstyled small">
          <?php foreach ($latest as $ev): ?>
            <li><a href="results.php?id=<?= (int)$ev['id'] ?>"><?= h($ev['name1']) ?></a> <span class="opacity-50"><?= h(date('j. n.', strtotime($ev['event_date']))) ?></span></li>
          <?php endforeach; ?>
          <?php if (!$latest): ?><li class="opacity-50">zatiaľ žiadne</li><?php endif; ?>
        </ul>
      </div>
      <div class="col-lg-3">
        <h6>Pre organizátorov</h6>
        <ul class="list-unstyled small">
          <li><i class="bi bi-grid-3x3 me-1"></i> Live tabuľka na veľkú obrazovku</li>
          <li><i class="bi bi-broadcast me-1"></i> Overlay pre OBS stream</li>
          <li><i class="bi bi-phone me-1"></i> Android aplikácia s odtlačkom prsta</li>
          <?php if ($season): ?><li class="mt-2"><a href="league.php?season=<?= (int)$season['id'] ?>"><i class="bi bi-award me-1"></i><?= h($season['name']) ?></a></li><?php endif; ?>
        </ul>
      </div>
    </div>
  </div>
</section>
<footer class="site-footer no-print">
  <div class="container-xl d-flex flex-wrap justify-content-between gap-2 small">
    <span>© <?= date('Y') ?> Firesport · hasičský šport</span>
    <span>verzia <?= $v ?></span>
  </div>
</footer>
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
<script src="assets/vendor/select2.min.js"></script>
<script src="assets/vendor/Sortable.min.js"></script>
<script src="assets/app.js?v=<?= $v ?>"></script>
<?php foreach ($scripts as $s): ?>
<script src="assets/<?= h($s) ?>?v=<?= $v ?>"></script>
<?php endforeach; ?>
<?php if ($inline !== ''): ?><script><?= $inline ?></script><?php endif; ?>
</body>
</html>
<?php
}
