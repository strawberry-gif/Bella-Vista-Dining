<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/reservation.php';

$restaurantName  = brand_name();
$restaurantEmail = get_setting('restaurant_email', '');
$restaurantPhone = get_setting('restaurant_phone', '');
$cancelCut       = get_cancellation_cutoff();
$graceMinutes    = get_checkin_grace_minutes();

$base            = '';
$pageTitle       = 'Terms & Privacy';
$bodyClass       = 'bv-public bv-subpage';
$cinematicHead   = false;
$fixedTheme      = 'light';   
include __DIR__ . '/includes/header.php';
$navHome         = false;
$publicNavActive = '';
include __DIR__ . '/includes/public-nav.php';
?>

<main class="bv-subpage">
  <section class="bv-subhero">
    <div class="bv-wrap">
      <p class="bv-kicker">Legal</p>
      <h1>Terms &amp;<br><em>Privacy Notice</em></h1>
      <p class="bv-subhero__lede">Last updated: <?= e(date('F j, Y')) ?></p>
    </div>
  </section>

  <section class="bv-gallerypage">
    <div class="bv-wrap">
      <div class="bv-prose">
        <?php include __DIR__ . '/includes/terms-content.php'; ?>

        <p style="margin-top:2.5rem">
          <a class="bv-btn bv-btn--red" href="<?= e(BASE_URL) ?>/?auth=signup">Return to sign-up</a>
        </p>
      </div>
    </div>
  </section>
</main>

<?php include __DIR__ . '/includes/public-footer.php'; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
