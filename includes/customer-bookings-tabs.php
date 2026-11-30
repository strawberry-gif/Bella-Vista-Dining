<?php

$bkPage = basename($_SERVER['PHP_SELF']);
$bkTabs = [
    ['Reservations',      '/customer/reservations.php', in_array($bkPage, ['reservations.php', 'reservation-details.php'], true)],
    ['Orders',            '/customer/orders.php',       $bkPage === 'orders.php'],
    ['Bills & receipts',  '/customer/bills.php',        $bkPage === 'bills.php'],
];
?>
<nav class="bookings-tabs" aria-label="My Bookings">
  <span class="bookings-tabs-title">My Bookings</span>
  <?php foreach ($bkTabs as $bkTab): ?>
    <a href="<?= e(BASE_URL . $bkTab[1]) ?>" class="<?= $bkTab[2] ? 'is-active' : '' ?>"<?= $bkTab[2] ? ' aria-current="page"' : '' ?>><?= e($bkTab[0]) ?></a>
  <?php endforeach; ?>
</nav>
