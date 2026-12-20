<?php
require __DIR__ . '/inc/init.php';
if (current_user()) { header('Location: index.php'); exit; }
if (!cfg('registration', true)) { http_response_code(403); exit('Registrácia je vypnutá.'); }
page_header('Registrácia', '', ['bare' => true]);
?>
<div class="auth-wrap">
  <div class="auth-card">
    <div class="text-center mb-4">
      <div class="auth-logo mb-3"><i class="bi bi-person-plus"></i></div>
      <h1 class="h3 fw-bold mb-1">Nový účet</h1>
      <div class="text-muted">Po registrácii môžeš zakladať vlastné udalosti</div>
    </div>
    <div class="card border-0">
      <div class="card-body p-4">
        <form id="regForm" autocomplete="on" novalidate>
          <div class="form-floating mb-3">
            <input class="form-control" id="name" name="name" placeholder="Meno" autocomplete="name" required maxlength="128">
            <label for="name">Meno a priezvisko / DHZ</label>
          </div>
          <div class="form-floating mb-3">
            <input class="form-control" type="email" id="email" name="email" placeholder="e-mail" autocomplete="email" required maxlength="190">
            <label for="email">E-mail</label>
          </div>
          <div class="form-floating mb-3">
            <input class="form-control" id="username" name="username" placeholder="meno" autocomplete="username" required pattern="[A-Za-z0-9._\-]{3,32}" maxlength="32">
            <label for="username">Prihlasovacie meno</label>
            <div class="form-text">3–32 znakov: písmená bez diakritiky, čísla, bodka, pomlčka.</div>
          </div>
          <div class="row g-2 mb-3">
            <div class="col-sm-6"><div class="form-floating">
              <input class="form-control" type="password" id="password" name="password" placeholder="heslo" autocomplete="new-password" minlength="8" required>
              <label for="password">Heslo</label></div></div>
            <div class="col-sm-6"><div class="form-floating">
              <input class="form-control" type="password" id="password2" name="password2" placeholder="heslo" autocomplete="new-password" minlength="8" required>
              <label for="password2">Zopakuj heslo</label></div></div>
            <div class="col-12"><div class="progress mt-1" style="height:4px"><div class="progress-bar" id="pwBar" style="width:0"></div></div><div class="form-text" id="pwHint">Aspoň 8 znakov.</div></div>
          </div>
          <!-- pasca na roboty – ľudia toto pole nevidia -->
          <div style="position:absolute;left:-9999px" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
          <button class="btn btn-fs btn-lg w-100" type="submit"><i class="bi bi-person-check"></i> Zaregistrovať</button>
        </form>
      </div>
    </div>
    <div class="text-center mt-3 small">Už máš účet? <a href="login.php" class="fw-semibold">Prihlás sa</a></div>
  </div>
</div>
<?php
page_footer([], <<<'JS'
$('#password').on('input', function () {
  const v = this.value; let s = 0;
  if (v.length >= 8) s++; if (v.length >= 12) s++; if (/[A-Z]/.test(v) && /[a-z]/.test(v)) s++; if (/\d/.test(v)) s++; if (/[^A-Za-z0-9]/.test(v)) s++;
  const c = ['bg-danger', 'bg-danger', 'bg-warning', 'bg-warning', 'bg-success', 'bg-success'][s];
  $('#pwBar').css('width', (s * 20) + '%').attr('class', 'progress-bar ' + c);
  $('#pwHint').text(['Aspoň 8 znakov.', 'Slabé heslo', 'Priemerné heslo', 'Dobré heslo', 'Silné heslo', 'Veľmi silné heslo'][s]);
});
$('#regForm').on('submit', async function (e) {
  e.preventDefault();
  if (!this.checkValidity()) { this.classList.add('was-validated'); return; }
  const data = Object.fromEntries(new FormData(this).entries());
  try { await FS.api('register', data); location.href = 'index.php'; } catch (err) { FS.err(err); }
});
JS);
