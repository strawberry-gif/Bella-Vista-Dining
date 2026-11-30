<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

require_role('staff');
$user = current_user();

$today    = date('Y-m-d');
$weekEnd  = date('Y-m-d', strtotime('+14 days'));

$todayStmt = $pdo->prepare("
    SELECT s.id, s.user_id, s.shift_date, s.start_time, s.end_time, s.notes,
           u.name AS staff_name, u.email AS staff_email, u.role AS staff_role
    FROM shifts s
    JOIN users u ON u.id = s.user_id
    WHERE s.shift_date = :today
      AND u.is_active = 1
    ORDER BY s.start_time ASC, u.name ASC
");
$todayStmt->execute([':today' => $today]);
$todayShifts = $todayStmt->fetchAll();

$upcomingStmt = $pdo->prepare("
    SELECT s.id, s.user_id, s.shift_date, s.start_time, s.end_time, s.notes,
           u.name AS staff_name, u.email AS staff_email, u.role AS staff_role
    FROM shifts s
    JOIN users u ON u.id = s.user_id
    WHERE s.shift_date > :today
      AND s.shift_date <= :week_end
      AND u.is_active = 1
    ORDER BY s.shift_date ASC, s.start_time ASC, u.name ASC
");
$upcomingStmt->execute([
    ':today'    => $today,
    ':week_end' => $weekEnd,
]);
$upcomingShifts = $upcomingStmt->fetchAll();

$upcomingGrouped = [];
foreach ($upcomingShifts as $s) {
    $upcomingGrouped[$s['shift_date']][] = $s;
}

$onShiftNow = [];
$nowMin     = (int) date('H') * 60 + (int) date('i');
foreach ($todayShifts as $s) {
    $startMin = time_to_minutes($s['start_time']);
    $endMin   = time_to_minutes($s['end_time']);
    if ($nowMin >= $startMin && $nowMin < $endMin) {
        $onShiftNow[(int) $s['id']] = true;
    }
}

$base      = '../';
$pageTitle = 'Staff Roster';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/staff-nav.php';
?>

<div class="staff-shell">

  <header class="staff-page-head">
    <div>
      <h1>Staff roster</h1>
      <p class="staff-page-sub">
        <?= e(date('l, F j, Y')) ?>
        · <?= count($todayShifts) ?> shift<?= count($todayShifts) === 1 ? '' : 's' ?> today
      </p>
    </div>
  </header>

  <section class="staff-stats">
    <div class="staff-stat">
      <span class="staff-stat-label">Today</span>
      <span class="staff-stat-value"><?= count($todayShifts) ?></span>
    </div>
    <div class="staff-stat is-confirmed">
      <span class="staff-stat-label">On shift now</span>
      <span class="staff-stat-value"><?= count($onShiftNow) ?></span>
    </div>
    <div class="staff-stat">
      <span class="staff-stat-label">Next 14 days</span>
      <span class="staff-stat-value"><?= count($upcomingShifts) ?></span>
    </div>
  </section>

  <section class="staff-list-section">
    <h2 class="staff-day-heading">
      Today
      <span class="staff-day-count"><?= count($todayShifts) ?></span>
    </h2>

    <?php if (empty($todayShifts)): ?>
      <div class="staff-empty">
        <p class="staff-empty-title">No shifts scheduled today.</p>
        <p class="staff-empty-sub">Check back tomorrow, or ask an admin to add one.</p>
      </div>
    <?php else: ?>
      <div class="staff-res-list">
        <?php foreach ($todayShifts as $s): ?>
          <?php $isNow = isset($onShiftNow[(int) $s['id']]); ?>
          <article class="staff-res-card <?= $isNow ? 'is-now' : '' ?>">

            <div class="staff-res-time">
              <span class="staff-res-time-main"><?= e(format_time_display($s['start_time'])) ?></span>
              <span class="staff-res-time-end"><?= e(format_time_display($s['end_time'])) ?></span>
              <?php if ($isNow): ?>
                <span class="staff-res-now-tag">now</span>
              <?php endif; ?>
            </div>

            <div class="staff-res-main">
              <div class="staff-res-row">
                <span class="pill pill-type-<?= e($s['staff_role'] === 'staff' ? 'family' : 'vip') ?>">
                  <?= e($s['staff_role']) ?>
                </span>
                <?php if ((int) $s['user_id'] === (int) $user['id']): ?>
                  <span class="pill pill-on">you</span>
                <?php endif; ?>
              </div>

              <h3 class="staff-res-customer"><?= e($s['staff_name']) ?></h3>
              <span class="staff-res-email"><?= e($s['staff_email']) ?></span>

              <?php if (!empty($s['notes'])): ?>
                <div class="staff-res-meta">
                  <span class="staff-res-meta-item" style="width:100%;">
                    <span class="meta-label">Notes</span>
                    <span class="meta-value"><?= e($s['notes']) ?></span>
                  </span>
                </div>
              <?php endif; ?>
            </div>

            <div class="staff-res-actions">
              <span class="staff-res-closed">—</span>
            </div>

          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <?php if (!empty($upcomingGrouped)): ?>
    <section class="staff-list-section">
      <h2 class="staff-day-heading">
        Next 14 days
        <span class="staff-day-count"><?= count($upcomingShifts) ?></span>
      </h2>

      <?php foreach ($upcomingGrouped as $date => $list): ?>
        <h3 class="staff-day-heading" style="font-size:.95rem;margin-top:1.25rem;">
          <?= e(date('l, F j', strtotime($date))) ?>
          <span class="staff-day-count"><?= count($list) ?></span>
        </h3>

        <div class="staff-res-list">
          <?php foreach ($list as $s): ?>
            <article class="staff-res-card">
              <div class="staff-res-time">
                <span class="staff-res-time-main"><?= e(format_time_display($s['start_time'])) ?></span>
                <span class="staff-res-time-end"><?= e(format_time_display($s['end_time'])) ?></span>
              </div>

              <div class="staff-res-main">
                <div class="staff-res-row">
                  <span class="pill pill-type-<?= e($s['staff_role'] === 'staff' ? 'family' : 'vip') ?>">
                    <?= e($s['staff_role']) ?>
                  </span>
                  <?php if ((int) $s['user_id'] === (int) $user['id']): ?>
                    <span class="pill pill-on">you</span>
                  <?php endif; ?>
                </div>

                <h3 class="staff-res-customer"><?= e($s['staff_name']) ?></h3>
                <span class="staff-res-email"><?= e($s['staff_email']) ?></span>

                <?php if (!empty($s['notes'])): ?>
                  <div class="staff-res-meta">
                    <span class="staff-res-meta-item" style="width:100%;">
                      <span class="meta-label">Notes</span>
                      <span class="meta-value"><?= e($s['notes']) ?></span>
                    </span>
                  </div>
                <?php endif; ?>
              </div>

              <div class="staff-res-actions">
                <span class="staff-res-closed">—</span>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>