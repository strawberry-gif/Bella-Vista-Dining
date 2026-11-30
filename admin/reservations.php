<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';

require_role('admin');
$user = current_user();

require_once __DIR__ . '/../includes/expire-reservations.php';
maybe_expire_overdue();

$validStatuses = ['pending', 'confirmed', 'checked_in', 'completed', 'cancelled', 'rejected', 'no_show'];
$dateRe        = '/^\d{4}-\d{2}-\d{2}$/';
$today         = date('Y-m-d');

$q      = trim((string) get('q', ''));
$status = (string) get('status', 'all');
$range  = (string) get('range', 'upcoming');
$from   = (string) get('date_from', '');
$to     = (string) get('date_to', '');
$page   = max(1, (int) get('page', '1'));

if (!in_array($status, $validStatuses, true)) {
    $status = 'all';
}
if (!preg_match($dateRe, $from)) { $from = ''; }
if (!preg_match($dateRe, $to))   { $to   = ''; }

if ($from !== '' || $to !== '') {
    $range = 'custom';
} elseif ($range === 'past') {
    $to = date('Y-m-d', strtotime('-1 day'));
} elseif ($range === 'all') {
    
} else {
    $range = 'upcoming';
    $from  = $today;
}

$order   = ($range === 'upcoming' || $range === 'custom') ? 'asc' : 'desc';
$perPage = 25;

$result = search_reservations([
    'q' => $q, 'status' => $status, 'date_from' => $from, 'date_to' => $to, 'order' => $order,
], $perPage, ($page - 1) * $perPage);

$total      = (int) $result['total'];
$totalPages = max(1, (int) ceil($total / $perPage));
if ($page > $totalPages) {
    $page   = $totalPages;
    $result = search_reservations([
        'q' => $q, 'status' => $status, 'date_from' => $from, 'date_to' => $to, 'order' => $order,
    ], $perPage, ($page - 1) * $perPage);
}
$reservations = $result['rows'];
$offset       = ($page - 1) * $perPage;

$grouped = [];
foreach ($reservations as $r) {
    $grouped[$r['reservation_date']][] = $r;
}

$statusLabels = [
    'pending' => 'Pending', 'confirmed' => 'Confirmed', 'checked_in' => 'Checked in',
    'completed' => 'Completed', 'cancelled' => 'Cancelled', 'rejected' => 'Rejected', 'no_show' => 'No-show',
];

$view    = 'list';   
$baseUrl = BASE_URL . '/admin/reservations.php';

$link = function (array $over) use ($q, $status, $range, $from, $to, $page, $baseUrl): string {
    $params = array_merge([
        'q' => $q, 'status' => $status, 'range' => $range,
        'date_from' => $from, 'date_to' => $to, 'page' => $page,
    ], $over);
    if (array_key_exists('range', $over) && !array_key_exists('date_from', $over)) {
        $params['date_from'] = '';
        $params['date_to']   = '';
    }
    $params = array_filter($params, static function ($v) { return $v !== '' && $v !== null; });
    return $baseUrl . '?' . http_build_query($params);
};

$base      = '../';
$pageTitle = 'Reservations';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/admin-nav.php';
?>

<div class="admin-shell">

  <header class="admin-page-head">
    <div>
      <h1>Reservations</h1>
      <p class="admin-page-sub">Search, filter and manage every reservation. Status changes follow the same rules and are logged like staff actions.</p>
      <?php $sweepAt = overdue_sweep_last_run(); ?>
      <p class="admin-page-sub">Overdue check (15-minute grace): <?= $sweepAt > 0 ? 'last ran ' . e(date('M j, g:i A', $sweepAt)) : 'has not run yet' ?>. It runs automatically about once a minute while the system is in use; a scheduled task is optional.</p>
    </div>
  </header>

  <div class="log-tabs">
    <a class="log-tab <?= $range === 'upcoming' ? 'is-active' : '' ?>" href="<?= e($link(['range' => 'upcoming', 'page' => 1])) ?>">Upcoming</a>
    <a class="log-tab <?= $range === 'past' ? 'is-active' : '' ?>" href="<?= e($link(['range' => 'past', 'page' => 1])) ?>">Past</a>
    <a class="log-tab <?= $range === 'all' ? 'is-active' : '' ?>" href="<?= e($link(['range' => 'all', 'page' => 1])) ?>">All</a>
    <?php if ($range === 'custom'): ?>
      <span class="log-tab is-active">Custom dates</span>
    <?php endif; ?>
  </div>

  <form class="log-filters" method="get">
    <div class="log-filter log-filter-grow">
      <label class="log-filter-label" for="q">Search</label>
      <input type="search" id="q" name="q" class="log-filter-input" maxlength="100"
             value="<?= e($q) ?>" placeholder="Customer name, email, table or #ID">
    </div>

    <div class="log-filter">
      <label class="log-filter-label" for="status">Status</label>
      <select id="status" name="status" class="log-filter-input">
        <option value="all">All statuses</option>
        <?php foreach ($statusLabels as $key => $label): ?>
          <option value="<?= e($key) ?>" <?= $status === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="log-filter">
      <label class="log-filter-label" for="date_from">From</label>
      <input type="date" id="date_from" name="date_from" class="log-filter-input" value="<?= e($from) ?>">
    </div>

    <div class="log-filter">
      <label class="log-filter-label" for="date_to">To</label>
      <input type="date" id="date_to" name="date_to" class="log-filter-input" value="<?= e($to) ?>">
    </div>

    <input type="hidden" name="range" value="<?= e($range === 'custom' ? 'upcoming' : $range) ?>">

    <div class="log-filter-actions">
      <button type="submit" class="log-btn-primary">Filter</button>
      <a class="log-btn-ghost" href="<?= e($baseUrl) ?>">Reset</a>
    </div>
  </form>

  <div class="log-summary">
    <strong><?= (int) $total ?></strong> reservation<?= $total === 1 ? '' : 's' ?>
    <?php if ($total > 0): ?>
      · showing <?= (int) ($offset + 1) ?>–<?= (int) min($offset + $perPage, $total) ?>
    <?php endif; ?>
  </div>

  <?php if (empty($reservations)): ?>
    <div class="admin-panel">
      <div class="empty-state"><p>No reservations match those filters.</p></div>
    </div>
  <?php else: ?>

    <?php foreach ($grouped as $groupKey => $list): ?>
      <h2 class="staff-day-heading">
        <?= e(date('l, F j, Y', strtotime($groupKey))) ?>
        <span class="staff-day-count"><?= count($list) ?></span>
      </h2>
      <div class="staff-res-list">
        <?php foreach ($list as $r): ?>
          <?php include __DIR__ . '/../includes/reservation-card.php'; ?>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>

    <nav class="log-pagination">
      <?php if ($page > 1): ?>
        <a class="log-page-link" href="<?= e($link(['page' => $page - 1])) ?>">← Previous</a>
      <?php else: ?>
        <span class="log-page-link is-disabled">← Previous</span>
      <?php endif; ?>

      <span class="log-page-info">Page <?= (int) $page ?> of <?= (int) $totalPages ?></span>

      <?php if ($page < $totalPages): ?>
        <a class="log-page-link" href="<?= e($link(['page' => $page + 1])) ?>">Next →</a>
      <?php else: ?>
        <span class="log-page-link is-disabled">Next →</span>
      <?php endif; ?>
    </nav>

  <?php endif; ?>

</div>

<script<?= nonce_attr() ?>>
window.STAFF_CONFIG = {
  csrfToken: <?= json_encode(csrf_token()) ?>,
  baseUrl: <?= json_encode(BASE_URL) ?>
};
</script>
<script src="<?= e($base) ?>assets/js/staff-reservations.js"></script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
