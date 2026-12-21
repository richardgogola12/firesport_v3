<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/results.php';

$msg = '';
$err = '';
$cfgExists = is_file(APP_ROOT . '/config.local.php');

// Ak už je nainštalované (existuje admin), inštalátor je zablokovaný
if ($cfgExists) {
    try {
        if (schema_version() > 0 && (int)q('SELECT COUNT(*) FROM ' . t('users') . " WHERE role='admin'")->fetchColumn() > 0) {
            header('Location: index.php');
            exit;
        }
    } catch (Throwable $e) {
        error_log('[firesport_v3] install: ' . $e->getMessage());
        $err = 'Nepodarilo sa pripojiť k databáze. Skontroluj údaje v config.local.php (podrobnosti sú v logu servera).';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!$cfgExists) {
            $conf = [
                'db' => [
                    'host' => trim($_POST['db_host'] ?? ''), 'name' => trim($_POST['db_name'] ?? ''),
                    'user' => trim($_POST['db_user'] ?? ''), 'pass' => (string)($_POST['db_pass'] ?? ''), 'charset' => 'utf8mb4',
                ],
                'base_url' => rtrim(trim($_POST['base_url'] ?? ''), '/'),
                'session_name' => 'FS3SESS',
                'update' => ['cron_key' => bin2hex(random_bytes(16))],
            ];
            $php = "<?php\n// Lokálna konfigurácia – NEcommitovať do gitu\nreturn " . var_export($conf, true) . ";\n";
            if (@file_put_contents(APP_ROOT . '/config.local.php', $php) === false) {
                throw new RuntimeException('Nedá sa zapísať config.local.php – vytvor ho ručne podľa config.sample.php.');
            }
            @chmod(APP_ROOT . '/config.local.php', 0640);
            global $CONFIG;
            $CONFIG = array_replace_recursive(require APP_ROOT . '/config.sample.php', $conf);
            unset($CONFIG['_missing']);
        }
        $done = schema_migrate();
        $hasAdmin = (int)q('SELECT COUNT(*) FROM ' . t('users') . " WHERE role='admin'")->fetchColumn();
        if (!$hasAdmin) {
            $un = trim($_POST['admin_user'] ?? '');
            $pw = (string)($_POST['admin_pass'] ?? '');
            if (!preg_match('/^[A-Za-z0-9._-]{3,32}$/', $un) || strlen($pw) < 8) throw new RuntimeException('Zadaj meno administrátora (3–32 znakov) a heslo (min. 8 znakov).');
            q('INSERT INTO ' . t('users') . " (username, password_hash, name, role) VALUES (?,?,?,'admin')", [$un, password_hash($pw, PASSWORD_DEFAULT), trim($_POST['admin_name'] ?? '') ?: $un]);
        }
        if (!empty($_POST['demo']) && !(int)q('SELECT COUNT(*) FROM ' . t('teams'))->fetchColumn()) {
            q('INSERT INTO ' . t('teams') . " (name, city) VALUES ('DHZ Imeľ','Imeľ'),('DHZ Nesvady','Nesvady')");
        }
        $msg = 'Inštalácia hotová (migrácie: ' . (implode(', ', $done) ?: 'žiadne nové') . '). <a href="login.php">Prihlásiť sa</a>';
        $cfgExists = true;
    } catch (PDOException $e) {
        error_log('[firesport_v3] install: ' . $e->getMessage());
        $err = 'Chyba databázy – skontroluj prístupové údaje (podrobnosti sú v logu servera).';
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }
}
?><!doctype html>
<html lang="sk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Inštalácia · Firesport</title>
<link href="assets/vendor/bootstrap.min.css" rel="stylesheet">
</head><body class="bg-light">
<div class="container py-5" style="max-width:560px">
  <h2 class="mb-4">🔥 Firesport – inštalácia</h2>
  <?php if ($msg): ?><div class="alert alert-success"><?= $msg ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert alert-danger"><?= h($err) ?></div><?php endif; ?>
  <?php if (!$msg): ?>
  <form method="post" class="card card-body shadow-sm">
    <?php if (!$cfgExists): ?>
      <h5>Databáza</h5>
      <div class="row g-2 mb-3">
        <div class="col-6"><label class="form-label">Server</label><input class="form-control" name="db_host" required></div>
        <div class="col-6"><label class="form-label">Databáza</label><input class="form-control" name="db_name" required></div>
        <div class="col-6"><label class="form-label">Používateľ</label><input class="form-control" name="db_user" required></div>
        <div class="col-6"><label class="form-label">Heslo</label><input class="form-control" type="password" name="db_pass"></div>
        <div class="col-12"><label class="form-label">Verejná adresa aplikácie</label><input class="form-control" name="base_url" value="<?= h(base_url()) ?>"></div>
      </div>
    <?php else: ?>
      <div class="alert alert-info small">config.local.php existuje – vytvoria sa tabuľky s prefixom <b><?= h(cfg('prefix')) ?></b>.</div>
    <?php endif; ?>
    <h5>Administrátor</h5>
    <div class="row g-2 mb-3">
      <div class="col-6"><label class="form-label">Prihlasovacie meno</label><input class="form-control" name="admin_user" value="admin" required></div>
      <div class="col-6"><label class="form-label">Heslo</label><input class="form-control" type="password" name="admin_pass" minlength="8" required></div>
      <div class="col-12"><label class="form-label">Meno</label><input class="form-control" name="admin_name"></div>
    </div>
    <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="demo" id="demo" checked><label class="form-check-label" for="demo">Vložiť družstvá DHZ Imeľ a DHZ Nesvady</label></div>
    <button class="btn btn-danger btn-lg">Nainštalovať</button>
  </form>
  <?php endif; ?>
</div>
</body></html>
