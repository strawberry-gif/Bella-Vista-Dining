<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';

require_role('customer');

$restaurantName  = brand_name();
$restaurantPhone = trim((string) get_setting('restaurant_phone', ''));
$restaurantEmail = trim((string) get_setting('restaurant_email', ''));
$restaurantAddr  = trim((string) get_setting('restaurant_address', ''));

$dayNames   = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
$closedDays = [];
foreach (get_closed_weekdays() as $d) {
    if (isset($dayNames[(int) $d])) {
        $closedDays[] = $dayNames[(int) $d];
    }
}
$hours = format_time_display(get_opening_time()) . ' to ' . format_time_display(get_closing_time());

$messagesUrl = BASE_URL . '/customer/messages.php?new=1';

$base      = '../';
$pageTitle = 'Contact';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/customer-nav.php';
?>
<div class="detail-shell">
  <header class="admin-page-head">
    <div>
      <h1>Contact <?= e($restaurantName) ?></h1>
      <p class="admin-page-sub">Reach the team by message at any time, or use the details below.</p>
    </div>
  </header>

  <section class="admin-panel">
    <div class="settings-grid">
      <?php if ($restaurantAddr !== ''): ?>
        <div class="settings-field">
          <span class="settings-label">Address</span>
          <p class="settings-hint"><?= e($restaurantAddr) ?></p>
        </div>
      <?php endif; ?>
      <?php if ($restaurantPhone !== ''): ?>
        <div class="settings-field">
          <span class="settings-label">Phone</span>
          <p class="settings-hint"><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $restaurantPhone)) ?>"><?= e($restaurantPhone) ?></a></p>
        </div>
      <?php endif; ?>
      <?php if ($restaurantEmail !== ''): ?>
        <div class="settings-field">
          <span class="settings-label">Email</span>
          <p class="settings-hint"><a href="mailto:<?= e($restaurantEmail) ?>"><?= e($restaurantEmail) ?></a></p>
        </div>
      <?php endif; ?>
      <div class="settings-field">
        <span class="settings-label">Opening hours</span>
        <p class="settings-hint"><?= e($hours) ?><?= $closedDays ? '. Closed every ' . e(implode(', ', $closedDays)) : '' ?>.</p>
      </div>
    </div>

    <?php if ($restaurantAddr === '' && $restaurantPhone === '' && $restaurantEmail === ''): ?>
      <p class="muted">Phone, e-mail and address will be shown here once the restaurant publishes them. Messages and online reservations are open now.</p>
    <?php endif; ?>

    <p style="margin-top:1.25rem">
      <a class="bv-btn bv-btn--red" href="<?= e($messagesUrl) ?>">Send us a message</a>
    </p>
  </section>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
