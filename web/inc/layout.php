<?php
function page_header(string $title, string $active = '', array $opts = []): void
{
    $u = current_user();
    $v = h(APP_VERSION);
    $csrf = $u ? csrf_token() : '';
    $bare = !empty($opts['bare']);
    ?>
<!doctype html>
<html lang="sk" data-bs-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= h($csrf) ?>">
<meta name="theme-color" content="#b91c1c">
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
<body class="<?= $bare ? 'bare' : '' ?>">
<?php if (!$bare): ?>
<nav class="navbar navbar-expand-lg navbar-dark bg-fs sticky-top">
  <div class="container-fluid">
    <a class="navbar-brand fw-bold" href="index.php"><i class="bi bi-fire"></i> Firesport</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav"><span class="navbar-toggler-icon"></span></button>
    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link <?= $active === 'events' ? 'active' : '' ?>" href="index.php"><i class="bi bi-calendar-week"></i> Udalosti</a></li>
        <li class="nav-item"><a class="nav-link <?= $active === 'league' ? 'active' : '' ?>" href="league.php"><i class="bi bi-trophy"></i> Liga</a></li>
        <?php if ($u && $u['role'] === 'admin'): ?>
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle <?= $active === 'admin' ? 'active' : '' ?>" href="#" data-bs-toggle="dropdown"><i class="bi bi-gear"></i> Administrácia</a>
          <ul class="dropdown-menu">
            <?php foreach (entities() as $k => $e): if ($e['access'] !== 'admin') continue; ?>
              <li><a class="dropdown-item" href="admin.php?e=<?= h($k) ?>"><i class="bi bi-<?= h($e['icon']) ?>"></i> <?= h($e['title']) ?></a></li>
            <?php endforeach; ?>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="update.php"><i class="bi bi-cloud-arrow-down"></i> Aktualizácia</a></li>
          </ul>
        </li>
        <?php endif; ?>
      </ul>
      <ul class="navbar-nav">
        <?php if ($u): ?>
          <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown"><i class="bi bi-person-circle"></i> <?= h($u['name'] ?: $u['username']) ?></a>
            <ul class="dropdown-menu dropdown-menu-end">
              <li><a class="dropdown-item" href="profile.php"><i class="bi bi-fingerprint"></i> Profil a odtlačok prsta</a></li>
              <li><a class="dropdown-item" href="#" id="btnLogout"><i class="bi bi-box-arrow-right"></i> Odhlásiť</a></li>
            </ul>
          </li>
        <?php else: ?>
          <li class="nav-item"><a class="nav-link" href="login.php"><i class="bi bi-box-arrow-in-right"></i> Prihlásiť</a></li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>
<?php endif; ?>
<main class="<?= $bare ? '' : 'container-fluid py-3' ?>">
<?php
}

function page_footer(array $scripts = [], string $inline = ''): void
{
    $v = h(APP_VERSION);
    ?>
</main>
<div class="toast-container position-fixed bottom-0 end-0 p-3" id="toasts"></div>
<div class="modal fade" id="confirmModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content">
      <div class="modal-body" id="confirmText">Naozaj?</div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Zrušiť</button>
        <button type="button" class="btn btn-danger" id="confirmOk">Áno</button>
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
