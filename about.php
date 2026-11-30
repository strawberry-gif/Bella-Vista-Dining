<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/reservation.php';

$restaurantName  = brand_name();
$restaurantEmail = get_setting('restaurant_email', '');
$restaurantPhone = get_setting('restaurant_phone', '');
$restaurantAddr  = get_setting('restaurant_address', '');

$profile = require __DIR__ . '/includes/company-profile.php';
$fill    = static function (string $text) use ($restaurantName): string {
    return str_replace('{name}', $restaurantName, $text);
};

$tableCount = 0;
$seatCount  = 0;
try {
    $tableCount = (int) $pdo->query("SELECT COUNT(*) FROM tables WHERE is_active = 1")->fetchColumn();
    $seatCount  = (int) $pdo->query("SELECT COALESCE(SUM(capacity),0) FROM tables WHERE is_active = 1")->fetchColumn();
} catch (Throwable $e) {}
$openDays = 7 - count(get_closed_weekdays());

$base            = '';
$pageTitle       = 'About Us & Company History';
$bodyClass       = 'bv-public bv-subpage';
$cinematicHead   = false;
$fixedTheme      = 'light';   
$extraJs         = ['js/home.js'];
include __DIR__ . '/includes/header.php';
$navHome         = false;
$publicNavActive = 'about';
include __DIR__ . '/includes/public-nav.php';
?>

<main class="bv-subpage">
  <section class="bv-subhero">
    <div class="bv-wrap">
      <p class="bv-kicker">About us</p>
      <h1><?= e($fill($profile['headline'][0])) ?><br><em><?= e($fill($profile['headline'][1])) ?></em></h1>
      <?php foreach ($profile['intro'] as $para): ?>
        <p class="bv-subhero__lede"><?= e($fill($para)) ?></p>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="bv-subsection">
    <div class="bv-wrap bv-about-grid">
      <div class="bv-about-copy">
        <p class="bv-kicker">The house</p>
        <h2>A room built around<br><em style="color:var(--bv-red)">the table.</em></h2>
        <p>
          Bella Vista is a restaurant for the people at your table:
          a short seasonal menu, a room that hums at exactly the right
          volume, and service that knows when to step back.
        </p>
        <p>
          We cook what the week brings. Small menus, tight tables, and a
          glass poured before you have to ask. Bring people you like.
        </p>

        <div class="bv-about-facts">
          <div><dt>Dining tables</dt><dd><?= (int) $tableCount ?></dd></div>
          <div><dt>Seats</dt><dd><?= (int) $seatCount ?></dd></div>
          <div><dt>Days open</dt><dd><?= (int) $openDays ?><span style="font-size:.5em;color:var(--bv-muted)"> / 7</span></dd></div>
        </div>

        <h2>Company history</h2>
        <p><?= e($fill($profile['history_lead'])) ?></p>
        <?php if (!empty($profile['timeline'])): ?>
          <ol class="bv-timeline">
            <?php foreach ($profile['timeline'] as $row): ?>
              <li><strong><?= e($row[0]) ?></strong><?= e($fill($row[1])) ?></li>
            <?php endforeach; ?>
          </ol>
        <?php endif; ?>

        <h2>Visit us</h2>
        <p>
          <?php if ($restaurantAddr !== ''): ?><?= e($restaurantAddr) ?><br><?php endif; ?>
          <?php if ($restaurantPhone !== ''): ?>
            <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $restaurantPhone)) ?>" style="color:var(--bv-red)"><?= e($restaurantPhone) ?></a><br>
          <?php endif; ?>
          <?php if ($restaurantEmail !== ''): ?>
            <a href="mailto:<?= e($restaurantEmail) ?>" style="color:var(--bv-red)"><?= e($restaurantEmail) ?></a>
          <?php endif; ?>
          <?php if ($restaurantAddr === '' && $restaurantPhone === '' && $restaurantEmail === ''): ?>
            Contact details will be published once confirmed. Online reservations are open now.
          <?php endif; ?>
        </p>

        <p style="margin-top:2rem">
          <a class="bv-link" href="<?= e(BASE_URL) ?>/gallery.php">See the gallery</a>
        </p>
      </div>

      <div class="bv-about-visual">
        <img src="<?= e(img_url('redesign/interior-2.jpg', $base)) ?>"
             alt="The Bella Vista dining room at night" width="1600" height="2000" loading="eager" decoding="async">
        <span class="bv-about-visual__cap">The dining room &mdash; evening</span>
      </div>
    </div>
  </section>

  <section class="bv-sub-cta">
    <div class="bv-wrap">
      <p class="bv-kicker" style="color:rgba(244,233,215,.7)">Your table awaits</p>
      <h2>Come for dinner.<br><em>Stay for the evening.</em></h2>
      <div class="bv-sub-cta__actions">
        <a class="bv-btn bv-btn--cream" href="<?= e(BASE_URL) ?>/customer/reservation.php">Reserve a table</a>
        <a class="bv-btn bv-btn--ghost" href="<?= e(BASE_URL) ?>/gallery.php">View the gallery</a>
      </div>
    </div>
  </section>
</main>

<?php include __DIR__ . '/includes/public-footer.php'; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
