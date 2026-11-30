<?php

$restaurantName  = $restaurantName  ?? brand_name();
$restaurantEmail = $restaurantEmail ?? get_setting('restaurant_email', '');
$restaurantPhone = $restaurantPhone ?? get_setting('restaurant_phone', '');
$cancelCut       = $cancelCut       ?? get_cancellation_cutoff();
$graceMinutes    = $graceMinutes    ?? get_checkin_grace_minutes();
?>
<h2>1. Reservations and dining hours</h2>
<p>
  <?= e($restaurantName) ?> is open <strong>Tuesday to Sunday, 10:00 AM to 10:00 PM</strong> and is closed every Monday for maintenance.
  Tables are reserved in <strong>2-hour dining blocks</strong>. A reservation is confirmed once its status shows &ldquo;Confirmed&rdquo; under My bookings; until then it is pending.
</p>
<p>
  <strong>Standard tables</strong> (S1&ndash;S4, 2 to 4 guests) have no reservation fee but a minimum food order of &#8369;1,000, applied when guests are seated; any shortfall is added to the bill.
  <strong>Family tables</strong> (F1&ndash;F3, 5 to 8 guests) have a &#8369;500 reservation fee.
  <strong>VIP function rooms</strong> (VIP Room 1 and 2) have a &#8369;2,500 reservation fee for up to 15 guests, plus &#8369;300 for each additional guest up to a maximum of 20.
  Family and VIP reservation fees are fully consumable: they are deducted from your final food bill.
</p>

<h2>2. Cancellation policy</h2>
<p>
  Reservations must be cancelled or modified at least <strong>24 hours</strong> before the reservation start time.
  Within 24 hours, please contact the restaurant directly. Reservation fees for Family and VIP tables are
  <strong>non-refundable</strong> if the reservation is cancelled on the day itself (or if the guests do not arrive).
</p>

<h2>3. Grace period</h2>
<p>
  A reserved table is held for a maximum of <strong><?= (int) $graceMinutes ?> minutes</strong> past the scheduled reservation time.
  After that the table is released to walk-in guests and the reservation is marked as a no-show.
  If you expect to be late, please call the restaurant as early as possible.
</p>

<h2>4. Outside food, billing and payment</h2>
<p>
  Bringing outside food and beverages is <strong>strictly prohibited</strong> inside the dining premises.
  Payments can be settled online (downpayment or full payment) or on site by cash or card after your meal.
  Online payments are verified by the restaurant before they are marked as paid.
</p>

<h2>5. Privacy</h2>
<p>We collect only the minimum information required to operate reservations:</p>
<ul>
  <li>Your name and email address (from registration)</li>
  <li>Reservation details (date, time, table, party size, notes)</li>
  <li>Activity history (for security and audit purposes)</li>
</ul>
<p>
  This data is used only to operate the reservation system and to contact you about your
  booking. We do not sell or share personal data with third parties.
</p>

<h2>6. Account security</h2>
<p>
  You are responsible for keeping your account password confidential. If you believe your
  account has been compromised, please change your password immediately from your profile
  page or contact us directly.
</p>

<h2>7. Changes to these terms</h2>
<p>
  We may update these terms from time to time. The &ldquo;Last updated&rdquo; date at the top of this
  page reflects the most recent revision. Continued use of the reservation system constitutes
  acceptance of the current terms.
</p>

<h2>8. Contact</h2>
<p>If you have any questions about these terms or your reservation:</p>
<ul>
  <?php if ($restaurantEmail !== ''): ?>
    <li>Email: <a href="mailto:<?= e($restaurantEmail) ?>" style="color:var(--bv-red)"><?= e($restaurantEmail) ?></a></li>
  <?php endif; ?>
  <?php if ($restaurantPhone !== ''): ?>
    <li>Phone: <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $restaurantPhone)) ?>" style="color:var(--bv-red)"><?= e($restaurantPhone) ?></a></li>
  <?php endif; ?>
</ul>
