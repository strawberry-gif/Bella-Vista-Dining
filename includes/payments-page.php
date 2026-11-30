<?php


require_once __DIR__ . '/ordering.php';
$user = current_user();

$filter = get('status', 'attention');
$validFilters = ['attention', 'all', 'pending', 'pending_verification', 'paid', 'failed', 'refund_due', 'refunded'];
if (!in_array($filter, $validFilters, true)) {
    $filter = 'attention';
}
$self = BASE_URL . '/' . $payScript . '/payments.php?status=' . urlencode($filter);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    
    if ($payRole === 'admin') {
        set_flash('error', 'Administrator accounts have read-only access to payments. A manager or staff member must verify, reject or refund.');
        redirect($self);
    }

    $paymentId = (int) post('payment_id');
    $action    = post('action');
    $received  = null;
    if (post('amount') !== '') {
        $received = preg_match('/^\d{1,7}(\.\d{1,2})?$/', post('amount')) ? (float) post('amount') : -1.0;
    }

    if ($paymentId <= 0 || !in_array($action, ['paid', 'failed', 'refunded'], true)) {
        set_flash('error', 'Invalid request.');
    } elseif ($received !== null && $received <= 0) {
        set_flash('error', 'Enter a valid amount.');
    } else {
        $r = settle_payment($paymentId, $action, $user, $action === 'paid' ? $received : null);
        set_flash(!empty($r['ok']) ? 'success' : 'error', !empty($r['ok']) ? 'Payment #' . $paymentId . ' marked ' . $action . '.' : ($r['error'] ?? 'Could not update.'));
    }
    redirect($self);
}

$where = '1=1';
if ($filter === 'attention') {
    $where = "p.status IN ('pending','pending_verification','refund_due')";
} elseif ($filter !== 'all') {
    $where = 'p.status = ' . $pdo->quote($filter);
}
$rows = $pdo->query("
    SELECT p.*, r.reservation_date, r.reservation_time, t.table_number, u.name AS customer_name
    FROM payments p
    JOIN reservations r ON r.id = p.reservation_id
    JOIN tables t ON t.id = r.table_id
    JOIN users u ON u.id = p.user_id
    WHERE {$where}
    ORDER BY p.created_at DESC, p.id DESC
    LIMIT 200
")->fetchAll();

$totals = $pdo->query("
    SELECT COALESCE(SUM(CASE WHEN status='paid' THEN amount END),0) AS paid,
           COALESCE(SUM(CASE WHEN status IN ('pending','pending_verification') THEN amount END),0) AS pending,
           COALESCE(SUM(CASE WHEN status='refund_due' THEN amount END),0) AS refund_due
    FROM payments
")->fetch();

$base      = '../';
$pageTitle = 'Payments';
include __DIR__ . '/header.php';
include __DIR__ . '/' . ($payScript === 'manager' ? 'manager-nav.php' : 'admin-nav.php');
?>
<div class="admin-shell">
  <header class="admin-page-head">
    <div>
      <h1>Payment monitoring</h1>
      <p class="admin-page-sub">
        <?php if ($payRole === 'admin'): ?>
          <strong>Read-only oversight.</strong> Verify, reject and refund actions are reserved for managers and staff. This page shows the live state of every payment attempt.
          Online payments are a <strong>simulation</strong>: customers submit a reference number and a manager or staff member verifies it before it counts as paid.
        <?php else: ?>
          Online payments are a <strong>simulation</strong>: customers submit a reference number and a team member verifies it here before it counts as paid. Nothing is marked paid automatically.
        <?php endif; ?>
      </p>
    </div>
  </header>

  <section class="admin-stats">
    <div class="stat-card"><span class="stat-label">Verified paid</span><span class="stat-value"><?= e(peso((float) $totals['paid'])) ?></span></div>
    <div class="stat-card"><span class="stat-label">Awaiting payment / verification</span><span class="stat-value"><?= e(peso((float) $totals['pending'])) ?></span></div>
    <div class="stat-card"><span class="stat-label">Refunds due</span><span class="stat-value"><?= e(peso((float) $totals['refund_due'])) ?></span></div>
  </section>

  <form class="report-filters" method="get">
    <div class="report-filter">
      <label class="report-filter-label" for="status">Show</label>
      <select id="status" name="status" class="report-filter-input" data-autosubmit="1">
        <?php foreach (['attention' => 'Needs attention', 'all' => 'All', 'pending_verification' => 'Pending verification', 'pending' => 'Pending (onsite)', 'paid' => 'Paid', 'failed' => 'Failed', 'refund_due' => 'Refund due', 'refunded' => 'Refunded'] as $k => $label): ?>
          <option value="<?= e($k) ?>" <?= $filter === $k ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </form>

  <?php if (!$rows): ?>
    <div class="admin-panel"><div class="empty-state"><p>No payments in this view.</p></div></div>
  <?php else: ?>
    <div class="admin-table-wrap"><table class="admin-table">
      <thead><tr><th>#</th><th>Reservation</th><th>Customer</th><th>Method</th><th>Amount</th><th>Reference</th><th>Status</th><th class="col-actions">Action</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $p): ?>
          <tr>
            <td><?= (int) $p['id'] ?></td>
            <td>#<?= (int) $p['reservation_id'] ?> &middot; <?= e($p['table_number']) ?><br><span class="muted"><?= e(format_date_display($p['reservation_date'])) ?> <?= e(format_time_display($p['reservation_time'])) ?></span></td>
            <td><?= e($p['customer_name']) ?></td>
            <td><?= e(payment_method_label($p['method'])) ?></td>
            <td><?= e(peso((float) $p['amount'])) ?></td>
            <td><?= e((string) $p['reference']) ?></td>
            <td><?= e(payment_status_label((string) $p['status'])) ?></td>
            <td>
              <?php if ($payRole !== 'admin'): ?>
                <?php if (in_array($p['status'], ['pending', 'pending_verification'], true)): ?>
                  <form method="post" class="inline-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="payment_id" value="<?= (int) $p['id'] ?>">
                    <input type="text" name="amount" class="log-filter-input order-qty" inputmode="decimal" value="<?= e(number_format((float) $p['amount'], 2, '.', '')) ?>" aria-label="Amount received">
                    <button type="submit" name="action" value="paid" class="log-btn-ghost">Mark paid</button>
                    <button type="submit" name="action" value="failed" class="log-btn-ghost">Reject</button>
                  </form>
                <?php elseif ($p['status'] === 'refund_due'): ?>
                  <form method="post" class="inline-form" data-confirm="Confirm the refund has been given to the customer?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="payment_id" value="<?= (int) $p['id'] ?>">
                    <button type="submit" name="action" value="refunded" class="log-btn-ghost">Mark refunded</button>
                  </form>
                <?php endif; ?>
              <?php else: ?>
                <span class="muted" style="font-size:.78rem;">Monitoring only</span>
              <?php endif; ?>
              <a class="log-btn-ghost" href="<?= e(BASE_URL) ?>/receipt.php?id=<?= (int) $p['reservation_id'] ?>" target="_blank" rel="noopener">Receipt</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>
