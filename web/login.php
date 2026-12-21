<?php
require __DIR__ . '/inc/init.php';
$next = (string)($_GET['next'] ?? 'index.php');
if (!preg_match('~^[A-Za-z0-9_./?=&%-]*$~', $next) || str_contains($next, '//')) $next = 'index.php';
if (current_user()) { header('Location: ' . ($next ?: 'index.php')); exit; }
page_header('Prihlásenie', '', ['bare' => true]);
?>
<div class="auth-wrap">
  <div class="auth-card">
    <div class="text-center mb-4">
      <div class="auth-logo mb-3"><i class="bi bi-fire"></i></div>
      <h1 class="h3 fw-bold mb-1">Vitaj späť</h1>
      <div class="text-muted">Prihlás sa do systému Firesport</div>
    </div>
    <div class="card border-0">
      <div class="card-body p-4">
        <div id="savedAccts" class="d-none mb-3">
          <div class="small text-muted mb-2">Účty na tomto zariadení</div>
          <div class="d-flex flex-column gap-1" id="savedList"></div>
        </div>
        <form id="loginForm" autocomplete="on">
          <div class="form-floating mb-3">
            <input class="form-control" id="username" name="username" placeholder="meno" autocomplete="username webauthn" required autofocus maxlength="64">
            <label for="username">Prihlasovacie meno</label>
          </div>
          <div class="form-floating mb-3">
            <input class="form-control" type="password" id="password" name="password" placeholder="heslo" autocomplete="current-password" required>
            <label for="password">Heslo</label>
          </div>
          <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" id="remember" name="remember">
            <label class="form-check-label" for="remember">Zapamätať si ma na tomto zariadení <span class="text-muted small">(30 dní)</span></label>
          </div>
          <button class="btn btn-fs btn-lg w-100" type="submit"><i class="bi bi-box-arrow-in-right"></i> Prihlásiť</button>
        </form>
        <div id="waBox" class="d-none">
          <div class="d-flex align-items-center gap-2 my-3 text-muted small"><hr class="flex-grow-1"><span>alebo</span><hr class="flex-grow-1"></div>
          <button class="btn btn-outline-dark btn-lg w-100" id="btnFinger"><i class="bi bi-fingerprint"></i> Odtlačkom prsta</button>
        </div>
      </div>
    </div>
    <div class="text-center mt-3 small">
      <?php if (cfg('registration', true)): ?>Nemáš účet? <a href="register.php" class="fw-semibold">Zaregistruj sa</a><br><?php endif; ?>
      <a href="index.php" class="text-muted">Pokračovať bez prihlásenia</a>
    </div>
  </div>
</div>
<?php
$nextJs = json_encode($next);
page_footer([], <<<JS
const NEXT = $nextJs;
const go = () => location.href = NEXT || 'index.php';
// voľba „Zapamätať si ma“ sa pamätá v prehliadači (predvolene zapnutá)
$('#remember').prop('checked', localStorage.getItem('fs3_remember') !== '0').on('change', function () { localStorage.setItem('fs3_remember', this.checked ? '1' : '0'); });
const remember = () => $('#remember').is(':checked');
// uložené účty – zapamätaný sa prihlási jedným klikom, ostatné predvyplnia meno
const saved = FS.accounts.list();
if (saved.length) {
  $('#savedAccts').removeClass('d-none');
  saved.forEach(u => {
    const b = $('<button type="button" class="acct-row border"></button>').html(FS.accountAvatar(u, 'md') + '<span class="flex-grow-1 text-start lh-sm"><b class="d-block"></b><small class="text-muted"></small></span><i class="bi bi-chevron-right text-muted"></i>');
    b.find('b').text(u.name || u.username); b.find('small').text('@' + u.username);
    b.on('click', async () => {
      // zapamätaný účet sa prihlási bez hesla (server overí token zariadenia), inak sa predvyplní meno
      if (await FS.quickSwitch(u)) return;
      $('#username').val(u.username); $('#password').val('').trigger('focus'); $('.acct-row').removeClass('is-current'); b.addClass('is-current');
    });
    $('#savedList').append(b);
  });
}
if (FS.webauthnSupported() && window.isSecureContext) {
  $('#waBox').removeClass('d-none');
  $('#btnFinger').on('click', async () => {
    try { const r = await FS.webauthnLogin($('#username').val(), remember()); FS.accounts.save(r.user); go(); }
    catch (e) { if (e.name !== 'NotAllowedError') FS.err(e); else FS.toast('Prihlásenie zrušené', 'secondary'); }
  });
}
$('#loginForm').on('submit', async (e) => {
  e.preventDefault();
  const data = { username: $('#username').val(), password: $('#password').val(), remember: remember() };
  try {
    const r = await FS.api('login', data);
    FS.accounts.save(r.user);
    // ponúkni uloženie hesla do správcu hesiel prehliadača (Chrome/Edge/Android); ostatné prehliadače to zistia z formulára
    if (window.PasswordCredential) {
      try { await navigator.credentials.store(new PasswordCredential({ id: data.username, password: data.password, name: r.user.name || data.username })); } catch (e) { }
    }
    go();
  } catch (err) { FS.err(err); }
});
JS);
