<?php
require __DIR__ . '/inc/init.php';
$next = (string)($_GET['next'] ?? 'index.php');
if (!preg_match('~^[A-Za-z0-9_./?=&%-]*$~', $next) || str_contains($next, '//')) $next = 'index.php';
if (current_user()) { header('Location: ' . ($next ?: 'index.php')); exit; }
page_header('Prihlásenie', '', ['bare' => true]);
?>
<div class="login-wrap px-3">
  <div class="text-center mb-4">
    <div class="login-logo"><i class="bi bi-fire"></i></div>
    <h1 class="h3 fw-bold">Firesport</h1>
    <div class="text-muted">Hasičský šport – výsledky a časomiera</div>
  </div>
  <div class="card shadow-sm">
    <div class="card-body p-4">
      <form id="loginForm" autocomplete="on">
        <div class="mb-3">
          <label class="form-label" for="username">Prihlasovacie meno</label>
          <input class="form-control form-control-lg" id="username" name="username" autocomplete="username webauthn" required autofocus>
        </div>
        <div class="mb-3">
          <label class="form-label" for="password">Heslo</label>
          <input class="form-control form-control-lg" type="password" id="password" name="password" autocomplete="current-password" required>
        </div>
        <button class="btn btn-fs btn-lg w-100" type="submit"><i class="bi bi-box-arrow-in-right"></i> Prihlásiť</button>
      </form>
      <div id="waBox" class="d-none">
        <div class="text-center text-muted my-3 small">alebo</div>
        <button class="btn btn-outline-dark btn-lg w-100" id="btnFinger"><i class="bi bi-fingerprint"></i> Prihlásiť odtlačkom prsta</button>
      </div>
    </div>
  </div>
  <div class="text-center mt-3"><a href="index.php" class="text-muted small">Pokračovať bez prihlásenia (výsledky)</a></div>
</div>
<?php
$nextJs = json_encode($next);
page_footer([], <<<JS
const NEXT = $nextJs;
const go = () => location.href = NEXT || 'index.php';
if (FS.isApp() && window.FSAndroid.biometricAvailable && window.FSAndroid.biometricAvailable()) {
  // v Android aplikácii rieši odtlačok natívne BiometricPrompt
  $('#waBox').removeClass('d-none');
  $('#btnFinger').on('click', () => window.FSAndroid.biometricLogin());
} else if (FS.webauthnSupported() && window.isSecureContext) {
  $('#waBox').removeClass('d-none');
  $('#btnFinger').on('click', async () => {
    try { await FS.webauthnLogin($('#username').val()); go(); }
    catch (e) { if (e.name !== 'NotAllowedError') FS.err(e); else FS.toast('Prihlásenie zrušené', 'secondary'); }
  });
}
$('#loginForm').on('submit', async (e) => {
  e.preventDefault();
  const data = { username: $('#username').val(), password: $('#password').val() };
  if (FS.isApp() && window.FSAndroid.biometricHardware && window.FSAndroid.biometricHardware()) { data.device_token_request = 1; data.device_name = (window.FSAndroid.deviceName ? window.FSAndroid.deviceName() : 'Android'); }
  try {
    const r = await FS.api('login', data);
    if (r.device_token && window.FSAndroid.saveDeviceToken) window.FSAndroid.saveDeviceToken(r.device_token, data.username);
    go();
  } catch (err) { FS.err(err); }
});
JS);
