<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/expire-reservations.php';

require_role('manager');
$user = current_user();
maybe_expire_overdue();

$statuses = ['available' => 'Available', 'reserved' => 'Reserved', 'occupied' => 'Occupied', 'cleaning' => 'Clean-up'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $tableId   = (int) post('table_id');
    $newStatus = post('new_status');
    $reason    = mb_substr(post('reason'), 0, 100);

    $st = $pdo->prepare("SELECT id, table_number, status FROM tables WHERE id = ? AND is_active = 1");
    $st->execute([$tableId]);
    $t = $st->fetch();

    if (!$t || !array_key_exists($newStatus, $statuses)) {
        set_flash('error', 'Invalid table or status.');
    } elseif ($t['status'] === $newStatus) {
        set_flash('info', 'That table is already ' . $statuses[$newStatus] . '.');
    } else {
        $pdo->prepare("UPDATE tables SET status = ? WHERE id = ?")->execute([$newStatus, $tableId]);
        log_activity('table_status_override', 'Manager override: table ' . $t['table_number'] . ' ' . $t['status'] . ' to ' . $newStatus
            . ($reason !== '' ? ' (' . $reason . ')' : ''));
        set_flash('success', 'Table ' . $t['table_number'] . ' set to ' . $statuses[$newStatus] . '.');
    }
    redirect(BASE_URL . '/manager/tables.php');
}

$tables = $pdo->query("
    SELECT t.id, t.table_number, t.table_type, t.capacity, t.status,
           (SELECT COUNT(*) FROM reservations r WHERE r.table_id = t.id AND r.reservation_date = CURDATE()
              AND r.status IN ('pending','confirmed','checked_in')) AS today_count
    FROM tables t WHERE t.is_active = 1 ORDER BY t.table_type ASC, t.table_number ASC
")->fetchAll();

$base      = '../';
$pageTitle = 'Manager - Tables';
$extraJs   = ['js/floor-plan.js'];   
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/manager-nav.php';
?>
<div class="admin-shell">
  <header class="admin-page-head">
    <div>
      <h1>Tables</h1>
      <p class="admin-page-sub">The live floor plan, the same view staff use. Override a table's status from its panel, or with a reason below. Every override is written to the activity log; reservations are not changed.</p>
    </div>
  </header>

  <?php $fpHeading = 'h2'; include __DIR__ . '/../includes/floor-plan-app.php'; ?>

  <section class="admin-panel">
    <header class="panel-head"><h2>Status override with a reason</h2></header>

  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead><tr><th>Table</th><th>Type</th><th>Seats</th><th>Today's bookings</th><th>Status</th><th>Override</th></tr></thead>
      <tbody>
        <?php foreach ($tables as $t): ?>
          <tr>
            <td><strong><?= e($t['table_number']) ?></strong></td>
            <td><span class="pill pill-type-<?= e($t['table_type']) ?>"><?= e(table_type_label($t['table_type'])) ?></span></td>
            <td><?= (int) $t['capacity'] ?></td>
            <td><?= (int) $t['today_count'] ?></td>
            <td><span class="pill pill-status-<?= e($t['status']) ?>"><?= e($statuses[$t['status']] ?? $t['status']) ?></span></td>
            <td>
              <form method="post" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="table_id" value="<?= (int) $t['id'] ?>">
                <select name="new_status" class="log-filter-input" aria-label="New status for <?= e($t['table_number']) ?>">
                  <?php foreach ($statuses as $k => $label): ?>
                    <option value="<?= e($k) ?>" <?= $k === $t['status'] ? 'selected' : '' ?>><?= e($label) ?></option>
                  <?php endforeach; ?>
                </select>
                <input type="text" name="reason" class="log-filter-input" maxlength="100" placeholder="Reason (optional)" aria-label="Reason">
                <button type="submit" class="log-btn-ghost">Apply</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  </section>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
