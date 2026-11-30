<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';

require_role('admin');
$user = current_user();

$dateFrom = get('date_from', date('Y-m-01'));
$dateTo   = get('date_to', date('Y-m-d'));
$status   = get('status', 'all');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) $dateFrom = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo))   $dateTo   = date('Y-m-d');

if (strtotime($dateFrom) > strtotime($dateTo)) {
    $tmp      = $dateFrom;
    $dateFrom = $dateTo;
    $dateTo   = $tmp;
}

$validStatuses = ['all', 'pending', 'confirmed', 'checked_in', 'completed', 'cancelled', 'rejected', 'no_show'];
if (!in_array($status, $validStatuses, true)) $status = 'all';

$rows    = get_report_rows($dateFrom, $dateTo, $status);
$summary = get_report_summary($rows);

if (get('export') === 'csv') {
    $filename = 'reservations_' . $dateFrom . '_to_' . $dateTo . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');

    fputcsv($out, [
        'Reservation ID',
        'Date',
        'Start',
        'End',
        'Table',
        'Table Type',
        'Table Capacity',
        'Guests',
        'Status',
        'Customer Name',
        'Customer Email',
        'Reservation Fee',
        'Booked On',
    ]);

    foreach ($rows as $r) {
        fputcsv($out, [
            csv_safe($r['id']),
            csv_safe($r['reservation_date']),
            csv_safe(substr($r['reservation_time'], 0, 5)),
            csv_safe(substr($r['reservation_end'], 0, 5)),
            csv_safe($r['table_number']),
            csv_safe($r['table_type']),
            csv_safe($r['table_capacity']),
            csv_safe($r['guest_count']),
            csv_safe($r['status']),
            csv_safe($r['customer_name']),
            csv_safe($r['customer_email']),
            csv_safe(number_format((float) ($r['reservation_fee'] ?? 0), 2, '.', '')),
            csv_safe($r['created_at']),
        ]);
    }

    fclose($out);
    exit;
}

if (get('export') === 'pdf') {
    require_once __DIR__ . '/../includes/pdf-report.php';

    $pdfStatusLabels = [
        'pending'    => 'Pending',
        'confirmed'  => 'Confirmed',
        'checked_in' => 'Checked in',
        'completed'  => 'Completed',
        'cancelled'  => 'Cancelled',
        'rejected'   => 'Rejected',
        'no_show'    => 'No-show',
    ];

    bv_pdf_report([
        'brand'         => brand_name(),
        'address'       => (string) get_setting('restaurant_address', ''),
        'phone'         => (string) get_setting('restaurant_phone', ''),
        'title'         => 'Reservation report',
        'period'        => date('M j, Y', strtotime($dateFrom)) . ' to ' . date('M j, Y', strtotime($dateTo)),
        'printed_by'    => (string) ($user['name'] ?? ''),
        'filename'      => 'reservations_' . $dateFrom . '_to_' . $dateTo . '.pdf',
        'status_labels' => $pdfStatusLabels,
        'rows'          => $rows,
        'summary'       => [
            'Total reservations' => (int) $summary['total'],
            'Guests'             => (int) $summary['guests'],
            'Confirmed'          => (int) $summary['confirmed'],
            'Checked in'         => (int) $summary['checked_in'],
            'Completed'          => (int) $summary['completed'],
            'Cancelled'          => (int) $summary['cancelled'],
            'No-show'            => (int) $summary['no_show'],
            'Fees (active)'      => 'PHP ' . number_format((float) $summary['fees'], 2),
        ],
    ]);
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

$queryBase = http_build_query([
    'date_from' => $dateFrom,
    'date_to'   => $dateTo,
    'status'    => $status,
]);

$base      = '../';
$pageTitle = 'Reports';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/admin-nav.php';
?>

<?php $printTitle = 'Reservation report'; $printPeriod = date('M j, Y', strtotime($dateFrom)) . ' to ' . date('M j, Y', strtotime($dateTo)); ?>
<div class="admin-shell report-doc">
<?php include __DIR__ . '/../includes/print-header.php'; ?>

  <header class="admin-page-head">
    <div>
      <h1>Reservation reports</h1>
      <p class="admin-page-sub">
        <?= e(date('M j, Y', strtotime($dateFrom))) ?> – <?= e(date('M j, Y', strtotime($dateTo))) ?>
        · <?= (int) $summary['total'] ?> reservation<?= $summary['total'] === 1 ? '' : 's' ?>
      </p>
    </div>
  </header>

  <form class="report-filters" method="get">
    <div class="report-filter">
      <label class="report-filter-label" for="date_from">From</label>
      <input type="date" id="date_from" name="date_from" class="report-filter-input" value="<?= e($dateFrom) ?>">
    </div>
    <div class="report-filter">
      <label class="report-filter-label" for="date_to">To</label>
      <input type="date" id="date_to" name="date_to" class="report-filter-input" value="<?= e($dateTo) ?>">
    </div>
    <div class="report-filter">
      <label class="report-filter-label" for="status">Status</label>
      <select id="status" name="status" class="report-filter-input">
        <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All statuses</option>
        <option value="pending"    <?= $status === 'pending'    ? 'selected' : '' ?>>Pending</option>
        <option value="confirmed"  <?= $status === 'confirmed'  ? 'selected' : '' ?>>Confirmed</option>
        <option value="checked_in" <?= $status === 'checked_in' ? 'selected' : '' ?>>Checked in</option>
        <option value="completed"  <?= $status === 'completed'  ? 'selected' : '' ?>>Completed</option>
        <option value="cancelled"  <?= $status === 'cancelled'  ? 'selected' : '' ?>>Cancelled</option>
        <option value="rejected"   <?= $status === 'rejected'   ? 'selected' : '' ?>>Rejected</option>
        <option value="no_show"    <?= $status === 'no_show'    ? 'selected' : '' ?>>No-show</option>
      </select>
    </div>
    <div class="report-filter-actions">
      <button type="submit" class="report-btn-primary">Apply</button>
      <a class="report-btn-ghost" href="<?= e(BASE_URL) ?>/admin/reports.php">Reset</a>
      <a class="report-btn-ghost" href="?<?= e($queryBase) ?>&export=csv">Export CSV</a>
      <a class="report-btn-ghost" href="?<?= e($queryBase) ?>&export=pdf">Download PDF</a>
      <button type="button" class="report-btn-ghost" data-print="1">Print</button>
    </div>
  </form>

  <section class="report-summary">
    <div class="report-summary-card">
      <span class="report-summary-label">Total</span>
      <span class="report-summary-value"><?= (int) $summary['total'] ?></span>
    </div>
    <div class="report-summary-card">
      <span class="report-summary-label">Guests</span>
      <span class="report-summary-value"><?= (int) $summary['guests'] ?></span>
    </div>
    <div class="report-summary-card">
      <span class="report-summary-label">Confirmed</span>
      <span class="report-summary-value report-tone-confirmed"><?= (int) $summary['confirmed'] ?></span>
    </div>
    <div class="report-summary-card">
      <span class="report-summary-label">Checked in</span>
      <span class="report-summary-value report-tone-checked"><?= (int) $summary['checked_in'] ?></span>
    </div>
    <div class="report-summary-card">
      <span class="report-summary-label">Completed</span>
      <span class="report-summary-value report-tone-completed"><?= (int) $summary['completed'] ?></span>
    </div>
    <div class="report-summary-card">
      <span class="report-summary-label">Cancelled</span>
      <span class="report-summary-value report-tone-cancelled"><?= (int) $summary['cancelled'] ?></span>
    </div>
    <div class="report-summary-card">
      <span class="report-summary-label">No-show</span>
      <span class="report-summary-value report-tone-noshow"><?= (int) $summary['no_show'] ?></span>
    </div>
    <div class="report-summary-card">
      <span class="report-summary-label">Pending</span>
      <span class="report-summary-value report-tone-pending"><?= (int) $summary['pending'] ?></span>
    </div>
    <div class="report-summary-card">
      <span class="report-summary-label">Fees (active bookings)</span>
      <span class="report-summary-value">₱<?= number_format((float) $summary['fees'], 2) ?></span>
    </div>
  </section>

  <?php if (empty($rows)): ?>
    <div class="admin-panel">
      <div class="empty-state">
        <p>No reservations match those filters.</p>
      </div>
    </div>
  <?php else: ?>

    <div class="report-table-wrap">
      <table class="report-table">
        <thead>
          <tr>
            <th>#</th>
            <th>Date</th>
            <th>Time</th>
            <th>Table</th>
            <th>Guests</th>
            <th>Status</th>
            <th>Fee</th>
            <th>Customer</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="report-cell-id">
                <a class="report-id-link" href="<?= e(BASE_URL) ?>/staff/reservation-view.php?id=<?= (int) $r['id'] ?>">
                  #<?= (int) $r['id'] ?>
                </a>
              </td>
              <td><?= e(date('D, M j, Y', strtotime($r['reservation_date']))) ?></td>
              <td><?= e(format_time_display($r['reservation_time'])) ?> – <?= e(format_time_display($r['reservation_end'])) ?></td>
              <td>
                <div class="report-cell-strong"><?= e($r['table_number']) ?></div>
                <div class="report-cell-meta"><?= e($r['table_type']) ?> · <?= (int) $r['table_capacity'] ?> seats</div>
              </td>
              <td><?= (int) $r['guest_count'] ?></td>
              <td>
                <span class="res-status res-status-<?= e($r['status']) ?>">
                  <?= e($statusLabels[$r['status']] ?? $r['status']) ?>
                </span>
              </td>
              <td>₱<?= number_format((float) ($r['reservation_fee'] ?? 0), 2) ?></td>
              <td>
                <div class="report-cell-strong"><?= e($r['customer_name']) ?></div>
                <div class="report-cell-meta"><?= e($r['customer_email']) ?></div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

  <?php endif; ?>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>