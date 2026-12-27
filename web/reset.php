<?php
/** Úplný reštart systému (iba administrátor): prázdne tabuľky, ostane iba jeho účet */
require __DIR__ . '/inc/init.php';
require __DIR__ . '/inc/reset.php';
$u = require_admin_page();
page_header('Úplný reštart', 'admin');
page_hero('Úplný reštart', 'Vymaže všetky údaje a systém začne odznova, ako po inštalácii.', 'arrow-counterclockwise', 'Administrácia');
?>
<div class="row g-3" id="rstBox">
  <div class="col-lg-6"><div class="card fs-card h-100"><div class="card-body">
    <h5><i class="bi bi-trash text-danger"></i> Čo sa vymaže</h5>
    <table class="table table-sm mb-3"><tbody>
      <?php foreach (reset_counts() as $label => $n): ?><tr><td><?= h($label) ?></td><td class="text-end fw-semibold"><?= number_format($n, 0, ',', ' ') ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <p class="text-muted small mb-0">Vymažú sa aj ligy, bodovanie, fotky a osobné údaje členov a uložené nastavenia tabuliek. Číselníky sa vrátia na pôvodné hodnoty.</p>
  </div></div></div>
  <div class="col-lg-6"><div class="card fs-card h-100"><div class="card-body">
    <h5><i class="bi bi-shield-check text-success"></i> Čo ostane</h5>
    <ul class="mb-4">
      <li>Tvoj účet <b><?= h($u['username']) ?></b> s rovnakým heslom. Ostatné účty vrátane ďalších administrátorov sa zmažú.</li>
      <li>Záloha všetkého, čo sa vymaže. Vytvorí sa tesne pred reštartom, nájdeš ju v <a href="backup.php">Zálohe databázy</a> a sama sa nikdy nezmaže. Ak sa záloha nepodarí, nič sa nevymaže.</li>
      <li>Staršie zálohy a kľúč k osobným údajom <code>var/person-key.php</code>, bez ktorého sa zálohované osobné údaje nedajú prečítať.</li>
    </ul>
    <form id="rstForm" autocomplete="off">
      <div class="mb-3"><label class="form-label" for="rstWord">Na potvrdenie napíš <b><?= h(RESET_WORD) ?></b></label><input class="form-control" id="rstWord" autocomplete="off" autocapitalize="characters" spellcheck="false" required></div>
      <div class="mb-3"><label class="form-label" for="rstPass">Tvoje heslo</label><input class="form-control" type="password" id="rstPass" autocomplete="current-password" required></div>
      <button class="btn btn-danger" id="rstBtn" disabled><i class="bi bi-arrow-counterclockwise"></i> Vymazať všetko a začať odznova</button>
    </form>
  </div></div></div>
</div>
<?php page_footer([], 'const RESET_WORD = ' . json_encode(RESET_WORD) . ';' . <<<'JS'

const wordOk = () => $('#rstWord').val().trim().toLocaleUpperCase('sk') === RESET_WORD;
const check = () => $('#rstBtn').prop('disabled', !wordOk() || !$('#rstPass').val());
$('#rstForm').on('input', check).on('submit', async function (e) {
  e.preventDefault();
  if (!wordOk()) return;
  const $b = $('#rstBtn'), html = $b.html();
  $b.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Zálohujem a mažem, nezatváraj stránku…');
  try {
    const r = await FS.api('system_reset', { confirm: RESET_WORD, password: $('#rstPass').val() });
    // toto zariadenie: zabudni účty a nastavenia tabuliek, ktoré patrili k zmazaným údajom
    Object.keys(localStorage).filter(k => /^fs3_(accounts$|dt_|att_team$|onlymine_)/.test(k)).forEach(k => localStorage.removeItem(k));
    $('#rstBox').html(`<div class="col-12"><div class="alert alert-success mb-0"><h5><i class="bi bi-check-circle"></i> Systém je prázdny</h5><p>Pôvodné údaje sú v zálohe <a href="backup.php?download=${encodeURIComponent(r.backup)}">${FS.esc(r.backup)}</a>. Stiahni si ju do počítača.</p>${r.warning ? `<p class="text-danger">${FS.esc(r.warning)}</p>` : ''}<a class="btn btn-fs" href="admin.php?e=teams">Pridať prvé družstvo</a></div></div>`);
  } catch (err) {
    FS.err(err);
    $('#rstPass').val('');
    $b.html(html);
    check();
  }
});
JS);
