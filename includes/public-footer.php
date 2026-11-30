<?php

$footerName    = $restaurantName ?? brand_name();
$footerPhone   = $restaurantPhone ?? (string) get_setting('restaurant_phone', '');
$footerEmail   = $restaurantEmail ?? (string) get_setting('restaurant_email', '');
$footerAddress = $restaurantAddress ?? (string) get_setting('restaurant_address', '');
$footerTel     = preg_replace('/[^0-9+]/', '', (string) $footerPhone);
$footerOpening = $openingTime ?? (string) get_setting('opening_time', '10:00');
$footerClosing = $closingTime ?? (string) get_setting('closing_time', '22:00');
$footerOpen    = $openLabel ?? ((7 - count(get_closed_weekdays())) . ' days a week');
$footerTime    = static fn (string $time): string => format_time_display(substr($time, 0, 5) . ':00');
?>
<footer class="bv-footer">
  <div class="bv-wrap">
    <p class="bv-footer__mark" aria-hidden="true" data-bv-reveal>Bella Vista</p>

    <div class="bv-footer__cols">
      <div data-bv-reveal style="--i:1">
        <span class="bv-logo bv-logo--monogram bv-footer__logo"><img class="bv-logo__img bv-logo__img--monogram" src="<?= e(brand_logo_url('logo-monogram.png')) ?>" alt="<?= e($footerName) ?>" decoding="async"></span>
        <p class="bv-footer__brand"><?= e($footerName) ?></p>
        <?php if ($footerAddress !== ''): ?>
          <p class="bv-footer__address"><?= e($footerAddress) ?></p>
        <?php else: ?>
          <p class="bv-footer__address">A dining room for seasonal food,<br>low light and long conversations.</p>
        <?php endif; ?>
      </div>

      <div data-bv-reveal style="--i:2">
        <h3>Visit</h3>
        <ul>
          <li><a href="<?= e(BASE_URL) ?>/about.php">About</a></li>
          <li><a href="<?= e(BASE_URL) ?>/gallery.php">Gallery</a></li>
          <li><a href="<?= e(BASE_URL) ?>/terms.php">Terms &amp; privacy</a></li>
          <?php if ($footerTel !== ''): ?><li><a href="tel:<?= e($footerTel) ?>"><?= e($footerPhone) ?></a></li><?php endif; ?>
          <?php if ($footerEmail !== ''): ?><li><a href="mailto:<?= e($footerEmail) ?>"><?= e($footerEmail) ?></a></li><?php endif; ?>
        </ul>
      </div>

      <div data-bv-reveal style="--i:3">
        <h3>Hours</h3>
        <ul>
          <li class="bv-footer__small"><?= e($footerTime($footerOpening)) ?> &ndash; <?= e($footerTime($footerClosing)) ?></li>
          <li class="bv-footer__small"><?= e($footerOpen) ?></li>
          <li class="bv-footer__small">Last seating may vary</li>
          <li><a href="<?= e(BASE_URL) ?>/customer/reservation.php">Reserve a table</a></li>
        </ul>
      </div>
    </div>

    <div class="bv-footer__bottom">
      <span>&copy; <?= e(date('Y')) ?> <?= e($footerName) ?></span>
      <span>Seasonal kitchen &middot; <?= e($footerOpen) ?></span>
    </div>
  </div>
</footer>
