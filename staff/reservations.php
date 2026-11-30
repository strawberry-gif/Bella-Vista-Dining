<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';

require_role('staff');
$user = current_user();
require_once __DIR__ . '/../includes/expire-reservations.php';
maybe_expire_overdue();

$statusFilter = get('status', 'all');
$dateFilter   = get('date', date('Y-m-d'));
$view         = get('view', 'date');
$search       = trim((string) get('q', ''));

if ($view === 'upcoming') {
    $dateFilter = null;
} elseif ($view === 'week') {
    $dateFilter = null;
}

if ($view === 'upcoming' || $view === 'week') {
    $sql = "
        SELECT r.*,
               t.table_number, t.table_type, t.capacity AS table_capacity,
               u.name AS customer_name, u.email AS customer_email
        FROM reservations r
        JOIN tables t ON t.id = r.table_id
        JOIN users  u ON u.id = r.user_id
        WHERE r.reservation_date >= :from_date
    ";
    $params = [':from_date' => date('Y-m-d')];

    if ($view === 'week') {
        $sql .= " AND r.reservation_date <= :to_date ";
        $params[':to_date'] = date('Y-m-d', strtotime('+7 days'));
    }

    if ($statusFilter !== 'all') {
        $sql .= " AND r.status = :status ";
        $params[':status'] = $statusFilter;
    }

    $sql .= reservation_search_clause($search, $params);

    $sql .= " ORDER BY r.reservation_date ASC, r.reservation_time ASC, r.id ASC ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $reservations = $stmt->fetchAll();
} else {
    $reservations = get_staff_reservations($dateFilter, $statusFilter === 'all' ? null : $statusFilter, $search);
}

$grouped = [];
foreach ($reservations as $r) {
    $key = $r['reservation_date'];
    if ($view === 'date') {
        $key = 'single';
    }
    $grouped[$key][] = $r;
}

$stats = [
    'total'      => count($reservations),
    'pending'    => 0,
    'confirmed'  => 0,
    'checked_in' => 0,
    'completed'  => 0,
    'no_show'    => 0,
    'cancelled'  => 0,
    'rejected'   => 0,
    'guests'     => 0,
];

foreach ($reservations as $r) {
    if (isset($stats[$r['status']])) {
        $stats[$r['status']]++;
    }
    if (in_array($r['status'], ['pending', 'confirmed', 'checked_in', 'completed'], true)) {
        $stats['guests'] += (int) $r['guest_count'];
    }
}

$statusLabels = [
    'pending'    => 'Pending',
    'confirmed'  => 'Confirmed',
    'checked_in' => 'Checked in',
    'completed'  => 'Completed',
    'cancelled'  => 'Cancelled',
    'rejected'   => 'Rejected',
    'no_show'    => 'No-show',
];

$base      = '../';
$pageTitle = 'Reservations';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/staff-nav.php';
?>

<div class="staff-shell res-fp">

  <header class="staff-page-head">
    <div>
      <h1>Reservations</h1>
      <p class="staff-page-sub">
        Signed in as <?= e($user['name']) ?> · <?= e(date('l, F j, Y')) ?>
      </p>
    </div>
  </header>

  <section class="staff-controls">
    <div class="staff-tabs">
      <a class="staff-tab <?= $view === 'date' ? 'is-active' : '' ?>"
         href="?view=date&date=<?= e(date('Y-m-d')) ?>&status=<?= e($statusFilter) ?>&q=<?= e(urlencode($search)) ?>">Today</a>
      <a class="staff-tab <?= ($view === 'date' && $dateFilter === date('Y-m-d', strtotime('+1 day'))) ? 'is-active' : '' ?>"
         href="?view=date&date=<?= e(date('Y-m-d', strtotime('+1 day'))) ?>&status=<?= e($statusFilter) ?>&q=<?= e(urlencode($search)) ?>">Tomorrow</a>
      <a class="staff-tab <?= $view === 'week' ? 'is-active' : '' ?>"
         href="?view=week&status=<?= e($statusFilter) ?>&q=<?= e(urlencode($search)) ?>">Next 7 days</a>
      <a class="staff-tab <?= $view === 'upcoming' ? 'is-active' : '' ?>"
         href="?view=upcoming&status=<?= e($statusFilter) ?>&q=<?= e(urlencode($search)) ?>">All upcoming</a>
    </div>

    <div class="staff-filters">
      <form method="get" class="staff-filter-form">
        <input type="hidden" name="view" value="<?= e($view) ?>">
        <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
        <?php if ($dateFilter && $view === 'date'): ?>
          <input type="hidden" name="date" value="<?= e($dateFilter) ?>">
        <?php endif; ?>
        <label class="staff-filter-label" for="q">Search</label>
        <input type="search" id="q" name="q" class="staff-filter-input" maxlength="100"
               value="<?= e($search) ?>" placeholder="Name, email, table or #ID">
        <button type="submit" class="staff-filter-btn">Find</button>
      </form>

      <form method="get" class="staff-filter-form">
        <input type="hidden" name="view" value="date">
        <label class="staff-filter-label" for="date">Date</label>
        <input type="date" id="date" name="date" class="staff-filter-input"
               value="<?= e($dateFilter ?? date('Y-m-d')) ?>">
        <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
        <input type="hidden" name="q" value="<?= e($search) ?>">
        <button type="submit" class="staff-filter-btn">Go</button>
      </form>

      <form method="get" class="staff-filter-form">
        <input type="hidden" name="view" value="<?= e($view) ?>">
        <?php if ($dateFilter && $view === 'date'): ?>
          <input type="hidden" name="date" value="<?= e($dateFilter) ?>">
        <?php endif; ?>
        <input type="hidden" name="q" value="<?= e($search) ?>">
        <label class="staff-filter-label" for="status">Status</label>
        <select id="status" name="status" class="staff-filter-input" data-autosubmit="1">
          <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All statuses</option>
          <option value="pending"    <?= $statusFilter === 'pending'    ? 'selected' : '' ?>>Pending</option>
          <option value="confirmed"  <?= $statusFilter === 'confirmed'  ? 'selected' : '' ?>>Confirmed</option>
          <option value="checked_in" <?= $statusFilter === 'checked_in' ? 'selected' : '' ?>>Checked in</option>
          <option value="completed"  <?= $statusFilter === 'completed'  ? 'selected' : '' ?>>Completed</option>
          <option value="cancelled"  <?= $statusFilter === 'cancelled'  ? 'selected' : '' ?>>Cancelled</option>
          <option value="rejected"   <?= $statusFilter === 'rejected'   ? 'selected' : '' ?>>Rejected</option>
          <option value="no_show"    <?= $statusFilter === 'no_show'    ? 'selected' : '' ?>>No-show</option>
        </select>
      </form>
    </div>
  </section>

  <section class="staff-stats">
    <div class="staff-stat">
      <span class="staff-stat-label">Total</span>
      <span class="staff-stat-value"><?= (int) $stats['total'] ?></span>
    </div>
    <div class="staff-stat is-pending">
      <span class="staff-stat-label">Pending</span>
      <span class="staff-stat-value"><?= (int) $stats['pending'] ?></span>
    </div>
    <div class="staff-stat is-confirmed">
      <span class="staff-stat-label">Confirmed</span>
      <span class="staff-stat-value"><?= (int) $stats['confirmed'] ?></span>
    </div>
    <div class="staff-stat is-checked-in">
      <span class="staff-stat-label">Checked in</span>
      <span class="staff-stat-value"><?= (int) $stats['checked_in'] ?></span>
    </div>
    <div class="staff-stat">
      <span class="staff-stat-label">Guests</span>
      <span class="staff-stat-value"><?= (int) $stats['guests'] ?></span>
    </div>
  </section>

  <section class="staff-list-section">

    <?php if (empty($reservations)): ?>
      <div class="staff-empty">
        <p class="staff-empty-title">No reservations found.</p>
        <p class="staff-empty-sub">Try a different date, status or search term.</p>
      </div>
    <?php else: ?>

      <?php foreach ($grouped as $groupKey => $list): ?>
        <?php if ($view !== 'date'): ?>
          <h2 class="staff-day-heading">
            <?= e(date('l, F j', strtotime($groupKey))) ?>
            <span class="staff-day-count"><?= count($list) ?></span>
          </h2>
        <?php endif; ?>

        <div class="staff-res-list">
          <?php foreach ($list as $r): ?>
            <?php include __DIR__ . '/../includes/reservation-card.php'; ?>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>

    <?php endif; ?>
  </section>

</div>

<script<?= nonce_attr() ?>>
window.STAFF_CONFIG = {
  csrfToken: <?= json_encode(csrf_token()) ?>,
  baseUrl: <?= json_encode(BASE_URL) ?>
};
</script>
<script src="<?= e($base) ?>assets/js/staff-reservations.js"></script>

<?php include __DIR__ . '/../includes/footer.php'; ?>