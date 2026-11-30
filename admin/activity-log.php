<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';

require_role('admin');
$user = current_user();

$type = get('type', 'activity');
if (!in_array($type, ['activity', 'reservation'], true)) $type = 'activity';

$dateFrom = get('date_from', date('Y-m-d', strtotime('-14 days')));
$dateTo   = get('date_to', date('Y-m-d'));
$action   = get('action', '');
$userId   = (int) get('user_id', '0');
$search   = get('search', '');

$page    = max(1, (int) get('page', '1'));
$perPage = 50;
$offset  = ($page - 1) * $perPage;

$filters = [
    'date_from' => $dateFrom,
    'date_to'   => $dateTo,
    'action'    => $action,
    'user_id'   => $userId,
    'search'    => $search,
];

if ($type === 'activity') {
    $rows  = get_activity_logs_filtered($filters, $perPage, $offset);
    $total = count_activity_logs_filtered($filters);
    $actionList = $pdo->query("SELECT DISTINCT action FROM activity_logs ORDER BY action ASC")->fetchAll(PDO::FETCH_COLUMN);
} else {
    $rows  = get_reservation_logs_filtered($filters, $perPage, $offset);
    $total = count_reservation_logs_filtered($filters);
    $actionList = $pdo->query("SELECT DISTINCT action FROM reservation_logs ORDER BY action ASC")->fetchAll(PDO::FETCH_COLUMN);
}

$totalPages = max(1, (int) ceil($total / $perPage));
$users = $pdo->query("SELECT id, name, role FROM users ORDER BY role ASC, name ASC")->fetchAll();
$baseUrl = BASE_URL . '/admin/activity-log.php';

function build_query(array $overrides): string {
    $base = [
        'type'      => $_GET['type']      ?? 'activity',
        'date_from' => $_GET['date_from'] ?? date('Y-m-d', strtotime('-14 days')),
        'date_to'   => $_GET['date_to']   ?? date('Y-m-d'),
        'action'    => $_GET['action']    ?? '',
        'user_id'   => $_GET['user_id']   ?? '',
        'search'    => $_GET['search']    ?? '',
        'page'      => $_GET['page']      ?? '1',
    ];
    $merged = array_merge($base, $overrides);
    $merged = array_filter($merged, function ($v) { return $v !== '' && $v !== null; });
    return http_build_query($merged);
}

$base      = '../';
$pageTitle = 'Activity Log';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/admin-nav.php';
?>

<div class="admin-shell">

  <header class="admin-page-head">
    <div>
      <h1>Activity log</h1>
      <p class="admin-page-sub">Every lifecycle event and user action across the system.</p>
    </div>
  </header>

  <div class="log-tabs">
    <a class="log-tab <?= $type === 'activity' ? 'is-active' : '' ?>"
       href="<?= e($baseUrl) . '?' . e(build_query(['type' => 'activity', 'action' => '', 'page' => '1'])) ?>">
      User activity
    </a>
    <a class="log-tab <?= $type === 'reservation' ? 'is-active' : '' ?>"
       href="<?= e($baseUrl) . '?' . e(build_query(['type' => 'reservation', 'action' => '', 'page' => '1'])) ?>">
      Reservation events
    </a>
  </div>

  <form class="log-filters" method="get">
    <input type="hidden" name="type" value="<?= e($type) ?>">

    <div class="log-filter">
      <label class="log-filter-label" for="date_from">From</label>
      <input type="date" id="date_from" name="date_from" class="log-filter-input" value="<?= e($dateFrom) ?>">
    </div>

    <div class="log-filter">
      <label class="log-filter-label" for="date_to">To</label>
      <input type="date" id="date_to" name="date_to" class="log-filter-input" value="<?= e($dateTo) ?>">
    </div>

    <div class="log-filter">
      <label class="log-filter-label" for="action">Action</label>
      <select id="action" name="action" class="log-filter-input">
        <option value="">All actions</option>
        <?php foreach ($actionList as $a): ?>
          <option value="<?= e($a) ?>" <?= $action === $a ? 'selected' : '' ?>>
            <?= e(str_replace('_', ' ', $a)) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="log-filter">
      <label class="log-filter-label" for="user_id">User</label>
      <select id="user_id" name="user_id" class="log-filter-input">
        <option value="">All users</option>
        <?php foreach ($users as $u): ?>
          <option value="<?= (int) $u['id'] ?>" <?= $userId === (int) $u['id'] ? 'selected' : '' ?>>
            <?= e($u['name']) ?> (<?= e($u['role']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="log-filter log-filter-grow">
      <label class="log-filter-label" for="search">Search</label>
      <input type="text" id="search" name="search" class="log-filter-input" value="<?= e($search) ?>" placeholder="Action or details…">
    </div>

    <div class="log-filter-actions">
      <button type="submit" class="log-btn-primary">Filter</button>
      <a class="log-btn-ghost" href="<?= e($baseUrl) . '?' . e(build_query(['type' => $type, 'date_from' => date('Y-m-d', strtotime('-14 days')), 'date_to' => date('Y-m-d'), 'action' => '', 'user_id' => '', 'search' => '', 'page' => '1'])) ?>">Reset</a>
    </div>
  </form>

  <div class="log-summary">
    <strong><?= (int) $total ?></strong> event<?= $total === 1 ? '' : 's' ?>
    <?php if ($total > 0): ?>
      · showing <?= (int) ($offset + 1) ?>–<?= (int) min($offset + $perPage, $total) ?>
    <?php endif; ?>
  </div>

  <?php if (empty($rows)): ?>
    <div class="admin-panel">
      <div class="empty-state">
        <p>No log entries match those filters.</p>
      </div>
    </div>
  <?php else: ?>

    <div class="log-table-wrap">
      <table class="log-table">
        <thead>
          <tr>
            <th class="log-col-time">When</th>
            <th class="log-col-action">Action</th>
            <th class="log-col-user">By</th>
            <th class="log-col-context">
              <?= $type === 'reservation' ? 'Reservation' : 'Details' ?>
            </th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <tr>
              <td class="log-cell-time">
                <div><?= e(date('M j, Y', strtotime($row['created_at']))) ?></div>
                <div class="log-time-small"><?= e(date('g:i A', strtotime($row['created_at']))) ?></div>
              </td>

              <td class="log-cell-action">
                <span class="log-pill log-pill-<?= e(str_replace('_', '-', $row['action'])) ?>">
                  <?= e(str_replace('_', ' ', $row['action'])) ?>
                </span>
              </td>

              <td class="log-cell-user">
                <?php if (!empty($row['user_name'])): ?>
                  <div><?= e($row['user_name']) ?></div>
                  <div class="log-meta-small"><?= e($row['user_role'] ?? '') ?></div>
                <?php else: ?>
                  <span class="muted">system</span>
                <?php endif; ?>
              </td>

              <td class="log-cell-context">
                <?php if ($type === 'activity'): ?>
                  <?php if (!empty($row['details'])): ?>
                    <?= e($row['details']) ?>
                  <?php else: ?>
                    <span class="muted">—</span>
                  <?php endif; ?>
                <?php else: ?>
                  <div class="log-res-row">
                    <?php if (!empty($row['reservation_id'])): ?>
                      <a class="log-res-link" href="<?= e(BASE_URL) ?>/staff/reservation-view.php?id=<?= (int) $row['reservation_id'] ?>">
                        #<?= (int) $row['reservation_id'] ?>
                      </a>
                    <?php endif; ?>
                    <?php if (!empty($row['customer_name'])): ?>
                      <span class="log-res-customer"><?= e($row['customer_name']) ?></span>
                    <?php endif; ?>
                  </div>
                  <div class="log-meta-small">
                    <?php if (!empty($row['table_number'])): ?>
                      Table <?= e($row['table_number']) ?> ·
                    <?php endif; ?>
                    <?php if (!empty($row['reservation_date'])): ?>
                      <?= e(date('M j', strtotime($row['reservation_date']))) ?>
                      <?= e(substr($row['reservation_time'], 0, 5)) ?>
                    <?php endif; ?>
                  </div>
                  <?php if (!empty($row['notes'])): ?>
                    <div class="log-notes"><?= e($row['notes']) ?></div>
                  <?php endif; ?>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalPages > 1): ?>
      <nav class="log-pagination">
        <?php if ($page > 1): ?>
          <a class="log-page-link" href="<?= e($baseUrl) . '?' . e(build_query(['page' => $page - 1])) ?>">← Previous</a>
        <?php else: ?>
          <span class="log-page-link is-disabled">← Previous</span>
        <?php endif; ?>

        <span class="log-page-info">Page <?= (int) $page ?> of <?= (int) $totalPages ?></span>

        <?php if ($page < $totalPages): ?>
          <a class="log-page-link" href="<?= e($baseUrl) . '?' . e(build_query(['page' => $page + 1])) ?>">Next →</a>
        <?php else: ?>
          <span class="log-page-link is-disabled">Next →</span>
        <?php endif; ?>
      </nav>
    <?php endif; ?>

  <?php endif; ?>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>