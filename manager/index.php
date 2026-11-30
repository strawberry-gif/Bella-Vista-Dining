<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/operations-reports.php';
require_once __DIR__ . '/../includes/expire-reservations.php';
require_once __DIR__ . '/../includes/dash-widgets.php';
require_once __DIR__ . '/../includes/dash-ops.php';

require_role('manager');
maybe_expire_overdue();

$date = ops_valid_date(get('date', date('Y-m-d')));
$rep  = ops_daily_report($date);

$base      = '../';
$pageTitle = 'Manager - Daily report';
$extraJs   = ['js/auto-refresh.js'];
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/manager-nav.php';
?>
<div data-live-region="ops-hero"><?php mx_ops_dashboard('manager'); ?></div>
<div class="admin-shell mx-below" data-auto-refresh="30">
  <header class="admin-page-head" data-live-region="report-head">
    <div>
      <h1>Daily operations report</h1>
      <p class="admin-page-sub"><?= e(date('l, F j, Y', strtotime($date))) ?> &middot; all figures come from live database records. <span data-live-status>Updates automatically every 30 seconds.</span></p>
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

  <div data-live-region="report-body">
  <?php
    ops_render_daily_report($rep);
  ?>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
