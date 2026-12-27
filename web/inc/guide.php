<?php
/** Spoločné časti obrázkového návodu (navod.php) a príručky (prirucka.php): obal, kapitoly, obrázky s číslami, tlač na A4 */

const GUIDE_TITLES = ['navod' => 'Obrázkový návod', 'prirucka' => 'Príručka'];

/** Hlavička webu, lišta s tlačou a titulná strana dokumentu. $chapters = [kotva => názov] */
function guide_start(string $kind, string $sub, array $chapters): void
{
    $title = GUIDE_TITLES[$kind];
    $other = $kind === 'navod' ? 'prirucka' : 'navod';
    page_header($title, 'help');
    $cover = ['navod' => 'Od registrácie po prvú zapísanú dochádzku, krok za krokom.', 'prirucka' => 'Celý systém na jednom mieste, od prvého prihlásenia až po prácu administrátora.'][$kind];
    ?>
<link href="assets/guide.css?v=<?= h(APP_VERSION) ?>" rel="stylesheet">
<style>
@page { @bottom-left { content: "Firesport – <?= h($title) ?>"; } }
<?php $n = 0; foreach ($chapters as $id => $name): $n++; ?>
#<?= $id ?> { page: g<?= $n ?>; }
@page g<?= $n ?> { @top-right { content: "<?= $kind === 'prirucka' ? $n . '. ' : '' ?><?= h($name) ?>"; } }
<?php endforeach; ?>
</style>
<div class="no-print"><?php page_hero($title, h($sub), $kind === 'navod' ? 'images' : 'book', 'Pomoc',
    '<button type="button" class="btn btn-fs" data-print><i class="bi bi-printer"></i> Vytlačiť alebo uložiť PDF</button>'
    . '<a class="btn btn-outline-dark" href="' . $other . '.php"><i class="bi bi-' . ($other === 'navod' ? 'images' : 'book') . '"></i> ' . h(GUIDE_TITLES[$other]) . '</a>'); ?></div>
<article class="guide guide-<?= $kind ?>">
  <header class="g-cover">
    <div class="g-cover-brand"><span class="brand-badge"><i class="bi bi-fire"></i></span> Firesport</div>
    <?php guide_cover_art(); ?>
    <div class="g-cover-text">
      <div class="g-cover-title"><?= h($title) ?></div>
      <p><?= h($cover) ?></p>
    </div>
    <div class="g-cover-foot">Verzia systému <?= h(APP_VERSION) ?><br>Mená, obce a časy v obrázkoch sú vymyslené.</div>
  </header>
  <div class="g-toc" role="navigation" aria-label="Obsah">
    <h2>Obsah</h2>
    <ol<?= $kind === 'navod' ? ' class="plain"' : '' ?>><?php foreach ($chapters as $id => $name): ?><li><a href="#<?= $id ?>"><?= h($name) ?></a></li><?php endforeach; ?></ol>
  </div>
<?php
}

function guide_end(): void
{
    echo '</article>';
    page_footer();
}

/** Dráha požiarneho útoku: základňa, hadica, rozdeľovač a dva terče */
function guide_cover_art(): void
{
    ?>
    <svg class="g-art" viewBox="0 0 640 300" aria-hidden="true">
      <g fill="none" stroke-linecap="round" stroke-linejoin="round">
        <path d="M120 226 C 190 270, 230 170, 300 196" stroke="#fff" stroke-width="13"/>
        <path d="M340 184 C 400 150, 430 96, 520 92" stroke="#ffd34d" stroke-width="8"/>
        <path d="M340 204 C 410 236, 440 214, 520 214" stroke="#ffd34d" stroke-width="8"/>
      </g>
      <g fill="#fff">
        <path d="M34 236h92v12H34z"/><path d="M44 248h8v20h-8zM108 248h8v20h-8z"/>
        <rect x="58" y="200" width="46" height="34" rx="5"/><circle cx="112" cy="222" r="10"/>
        <rect x="298" y="176" width="44" height="38" rx="9"/>
      </g>
      <g><path d="M560 112v72M560 234v44" stroke="#fff" stroke-width="7"/>
        <circle cx="560" cy="86" r="34" fill="#fff"/><circle cx="560" cy="86" r="22" fill="#c81e1e"/><circle cx="560" cy="86" r="10" fill="#fff"/>
        <circle cx="560" cy="208" r="34" fill="#fff"/><circle cx="560" cy="208" r="22" fill="#c81e1e"/><circle cx="560" cy="208" r="10" fill="#fff"/></g>
      <path d="M20 280h600" stroke="#fff" stroke-opacity=".5" stroke-width="3" stroke-linecap="round"/>
    </svg>
<?php
}

function guide_img(string $name, string $alt): string
{
    $f = 'assets/guide/' . $name . '.webp';
    $s = @getimagesize(APP_ROOT . '/' . $f) ?: [0, 0];
    return '<img src="' . h($f) . '?v=' . h(APP_VERSION) . '" alt="' . h($alt) . '" width="' . (int)($s[0] / 2) . '" height="' . (int)($s[1] / 2) . '">';
}

/** Vysvetlivky k modrým číslam v obrázku (HTML povolené) */
function guide_legend(array $items): string
{
    return $items ? '<ol class="g-legend">' . implode('', array_map(fn($x) => '<li><span>' . $x . '</span></li>', $items)) . '</ol>' : '';
}

/** Obrázok s popisom. $size: '' celá šírka, 'mid' užší, 'side' vedľa popisu */
function guide_fig(string $name, string $alt, array $legend = [], string $size = ''): void
{
    echo '<figure class="g-fig ' . h($size) . '">' . guide_img($name, $alt) . '<figcaption><b>' . h($alt) . '</b>' . guide_legend($legend) . '</figcaption></figure>';
}

/** Krok návodu: číslo, nadpis, text a obrázok. $cls: 'phone' mobil vedľa textu, 'phone form' okno vedľa textu */
function guide_step(int $n, string $title, string $html, string $img, string $alt, array $legend = [], string $cls = ''): void
{
    echo '<section class="g-step' . ($cls ? ' ' . h($cls) : '') . '"><div class="g-num">' . $n . '</div><div class="g-step-body"><div class="g-step-text"><h3>' . h($title) . '</h3>' . $html . guide_legend($legend) . '</div>'
        . '<div class="g-shot">' . guide_img($img, $alt) . '</div></div></section>';
}

function guide_tip(string $html, string $kind = 'tip'): void
{
    echo '<div class="g-tip ' . h($kind) . '"><i class="bi bi-' . ($kind === 'warn' ? 'exclamation-triangle-fill' : 'lightbulb-fill') . '"></i><div>' . $html . '</div></div>';
}
