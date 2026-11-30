<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/reservation.php';

$restaurantName = brand_name();


$captions = [
    'the-room'       => ['The room', 'Evening service'],
    'the-table'      => ['The table', 'Shared plates'],
    'window-tables'  => ['The window', 'Late afternoon'],
    'the-plate'      => ['The plate', 'Seasonal'],
    'the-ritual'     => ['The ritual', 'Together'],
    'the-pass'       => ['The pass', 'Service'],
];
$photoDir = __DIR__ . '/assets/img/gallery';
$photos = [];
if (is_dir($photoDir)) {
    foreach (scandir($photoDir) ?: [] as $file) {
        if (preg_match('/^[A-Za-z0-9._ -]+\.(jpe?g|png|webp)$/i', $file)) {
            $slug  = strtolower(pathinfo($file, PATHINFO_FILENAME));
            $label = $captions[$slug][0] ?? ucwords(trim(str_replace(['-', '_'], ' ', $slug)));
            $note  = $captions[$slug][1] ?? 'Bella Vista';
            $photos[] = [
                'src'    => BASE_URL . '/assets/img/gallery/' . rawurlencode($file) . '?v=' . (int) @filemtime($photoDir . '/' . $file),
                'label'  => $label,
                'note'   => $note,
                'file'   => $file,
            ];
        }
    }
}

$order = ['the-room.jpg' => 0, 'the-table.jpg' => 1, 'the-pass.jpg' => 2, 'the-plate.jpg' => 3, 'the-ritual.jpg' => 4, 'window-tables.jpg' => 5];
usort($photos, static fn ($a, $b) => ($order[$a['file']] ?? 99) <=> ($order[$b['file']] ?? 99));

$base            = '';
$pageTitle       = 'Gallery';
$bodyClass       = 'bv-public bv-subpage';
$cinematicHead   = false;
$fixedTheme      = 'light';   
$extraJs         = ['js/home.js'];
include __DIR__ . '/includes/header.php';
$navHome         = false;
$publicNavActive = 'gallery';
include __DIR__ . '/includes/public-nav.php';
?>

<main class="bv-subpage">
  <section class="bv-subhero">
    <div class="bv-wrap">
      <p class="bv-kicker">Gallery</p>
      <h1>The room,<br><em>in moments.</em></h1>
      <p class="bv-subhero__lede">
        A small collection of the spaces, the light, and the plates that make
        <?= e($restaurantName) ?> what it is.
      </p>
    </div>
  </section>

  <section class="bv-gallerypage">
    <div class="bv-wrap">
      <?php if (empty($photos)): ?>
        <p class="bv-prose">Photographs are being prepared.</p>
      <?php else: ?>
        <div class="bv-masonry">
          <?php foreach ($photos as $i => $photo): ?>
            <figure data-bv-reveal style="--i:<?= (int) ($i % 3) ?>">
              <img src="<?= e($photo['src']) ?>" alt="<?= e($photo['label']) ?> at <?= e($restaurantName) ?>"
                   loading="eager" decoding="async">
              <figcaption>
                <span><?= sprintf('%02d', $i + 1) ?> / <?= e($photo['label']) ?></span>
                <span><?= e($photo['note']) ?></span>
              </figcaption>
            </figure>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;margin-top:2.5rem">
        <a class="bv-link" href="<?= e(BASE_URL) ?>/about.php" style="color:var(--bv-ink)">About the house</a>
        <a class="bv-btn bv-btn--red" href="<?= e(BASE_URL) ?>/customer/reservation.php">Reserve a table</a>
      </div>
    </div>
  </section>

  <section class="bv-sub-cta">
    <div class="bv-wrap">
      <p class="bv-kicker" style="color:rgba(244,233,215,.7)">Your table awaits</p>
      <h2>See it for yourself.<br><em>Stay for the evening.</em></h2>
      <div class="bv-sub-cta__actions">
        <a class="bv-btn bv-btn--cream" href="<?= e(BASE_URL) ?>/customer/reservation.php">Reserve a table</a>
        <a class="bv-btn bv-btn--ghost" href="<?= e(BASE_URL) ?>/about.php">About us</a>
      </div>
    </div>
  </section>
</main>

<?php include __DIR__ . '/includes/public-footer.php'; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
