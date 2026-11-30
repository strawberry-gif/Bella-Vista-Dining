<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/operations-reports.php';

require_role('admin');

$date = ops_valid_date(get('date', date('Y-m-d')));
$rep  = ops_daily_report($date);

$base      = '../';
$pageTitle = 'Daily report';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/admin-nav.php';
?>
<?php $printTitle = 'Daily report: reservations and food sales'; $printPeriod = date('l, F j, Y', strtotime($date)); ?>
<div class="admin-shell">
<?php include __DIR__ . '/../includes/print-header.php'; ?>
  <header class="admin-page-head">
    <div>
      <h1>Daily reservations and food orders</h1>
      <p class="admin-page-sub"><?= e(date('l, F j, Y', strtotime($date))) ?> &middot; all figures come from live database records.</p>
    </div>
  </header>

  <form class="report-filters" method="get">
    <div class="report-filter">
      <label class="report-filter-label" for="date">Date</label>
      <input type="date" id="date" name="date" class="report-filter-input" value="<?= e($date) ?>">
    </div>
    <div class="report-filter report-filter-actions">
      <button type="submit" class="btn-admin-primary">View report</button>
    </div>
  </form>

  <?php ops_render_daily_report($rep); ?>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
