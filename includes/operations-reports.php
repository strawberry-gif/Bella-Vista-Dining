<?php


require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/business-rules.php';

function ops_daily_report(string $date): array {
    global $pdo;

    
    $st = $pdo->prepare("
        SELECT r.id, r.reservation_time, r.reservation_end, r.guest_count, r.status, r.reservation_fee,
               r.fee_forfeited, t.table_number, t.table_type, u.name AS customer_name
        FROM reservations r
        JOIN tables t ON t.id = r.table_id
        JOIN users u ON u.id = r.user_id
        WHERE r.reservation_date = ?
        ORDER BY r.reservation_time ASC, t.table_number ASC
    ");
    $st->execute([$date]);
    $reservations = $st->fetchAll();

    $byStatus = ['pending' => 0, 'confirmed' => 0, 'checked_in' => 0, 'completed' => 0,
                 'cancelled' => 0, 'rejected' => 0, 'no_show' => 0];
    $guests = 0;
    $feesBooked = 0.0;
    $feesForfeited = 0.0;
    foreach ($reservations as $r) {
        $byStatus[$r['status']] = ($byStatus[$r['status']] ?? 0) + 1;
        $isActive = in_array($r['status'], ['pending', 'confirmed', 'checked_in', 'completed'], true);
        if ($isActive) {
            $guests += (int) $r['guest_count'];
            $feesBooked += (float) $r['reservation_fee'];
        }
        if ((int) $r['fee_forfeited'] === 1) {
            $feesForfeited += (float) $r['reservation_fee'];
        }
    }

    
    $st = $pdo->prepare("
        SELECT o.status, COUNT(DISTINCT o.id) AS orders, COALESCE(SUM(oi.line_total),0) AS amount
        FROM orders o
        JOIN reservations r ON r.id = o.reservation_id
        LEFT JOIN order_items oi ON oi.order_id = o.id
        WHERE r.reservation_date = ?
        GROUP BY o.status
    ");
    $st->execute([$date]);
    $orderStatus = ['pending' => ['orders' => 0, 'amount' => 0.0], 'preparing' => ['orders' => 0, 'amount' => 0.0],
                    'ready' => ['orders' => 0, 'amount' => 0.0], 'served' => ['orders' => 0, 'amount' => 0.0], 'cancelled' => ['orders' => 0, 'amount' => 0.0]];
    foreach ($st->fetchAll() as $row) {
        $orderStatus[$row['status']] = ['orders' => (int) $row['orders'], 'amount' => (float) $row['amount']];
    }
    $ordersTotal = $orderStatus['pending']['orders'] + $orderStatus['preparing']['orders'] + $orderStatus['ready']['orders'] + $orderStatus['served']['orders'];
    $foodSales   = $orderStatus['pending']['amount'] + $orderStatus['preparing']['amount'] + $orderStatus['ready']['amount'] + $orderStatus['served']['amount'];

    
    $st = $pdo->prepare("
        SELECT oi.item_name, SUM(oi.quantity) AS qty, SUM(oi.line_total) AS amount
        FROM order_items oi
        JOIN orders o ON o.id = oi.order_id
        JOIN reservations r ON r.id = o.reservation_id
        WHERE r.reservation_date = ? AND o.status <> 'cancelled'
        GROUP BY oi.item_name
        ORDER BY qty DESC, amount DESC
        LIMIT 5
    ");
    $st->execute([$date]);
    $topDishes = $st->fetchAll();

    
    $st = $pdo->prepare("
        SELECT p.status, p.method, COUNT(*) AS n, COALESCE(SUM(p.amount),0) AS amount
        FROM payments p JOIN reservations r ON r.id = p.reservation_id
        WHERE r.reservation_date = ?
        GROUP BY p.status, p.method
        ORDER BY p.status, p.method
    ");
    $st->execute([$date]);
    $paymentRows = $st->fetchAll();
    $paidTotal = 0.0; $awaitingVerification = 0.0;
    foreach ($paymentRows as $p) {
        
        
        if ($p['status'] === 'paid') $paidTotal += (float) $p['amount'];
        if ($p['status'] === 'pending_verification') $awaitingVerification += (float) $p['amount'];
    }

    
    
    
    
    
    
    $st = $pdo->prepare("
        SELECT
          COALESCE(SUM(CASE WHEN p.status = 'paid' THEN p.amount END), 0) AS paid_rows,
          COALESCE(SUM(CASE WHEN p.status IN ('refund_due','refunded')
                             AND (p.reference IS NULL OR p.reference NOT LIKE 'RF-%') THEN p.amount END), 0) AS reversed_rows,
          COALESCE(SUM(CASE WHEN p.status = 'refund_due' THEN p.amount END), 0) AS refund_due,
          COALESCE(SUM(CASE WHEN p.status = 'refunded'   THEN p.amount END), 0) AS refunded
        FROM payments p JOIN reservations r ON r.id = p.reservation_id
        WHERE r.reservation_date = ?
    ");
    $st->execute([$date]);
    $agg = $st->fetch();
    $grossPaid      = (float) $agg['paid_rows'] + (float) $agg['reversed_rows'];
    $refundsDue     = (float) $agg['refund_due'];
    $refundsDone    = (float) $agg['refunded'];
    $netRetained    = $grossPaid - $refundsDue - $refundsDone;

    
    
    
    
    
    $st = $pdo->prepare("
        SELECT r.id, r.status, r.reservation_fee, r.fee_forfeited, t.table_type,
               (SELECT COALESCE(SUM(oi.line_total),0) FROM orders o JOIN order_items oi ON oi.order_id = o.id
                 WHERE o.reservation_id = r.id AND o.status <> 'cancelled') AS food,
               (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.reservation_id = r.id AND p.status = 'paid') AS paid,
               (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.reservation_id = r.id AND p.status = 'pending_verification') AS pend,
               (SELECT COALESCE(SUM(CASE WHEN p.status = 'paid' OR (p.status IN ('refund_due','refunded') AND (p.reference IS NULL OR p.reference NOT LIKE 'RF-%'))
                                         THEN p.amount END),0) FROM payments p WHERE p.reservation_id = r.id) AS gross_res,
               (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.reservation_id = r.id AND p.status IN ('refund_due','refunded')) AS refunds_res
        FROM reservations r JOIN tables t ON t.id = r.table_id
        WHERE r.reservation_date = ?
    ");
    $st->execute([$date]);
    $outstanding = 0.0;       
    $expectedUnseated = 0.0;  
    $forfeitedCollected = 0.0; 
    foreach ($st->fetchAll() as $b) {
        $forfeited = (int) $b['fee_forfeited'] === 1;
        $status = (string) $b['status'];
        if ($forfeited) {
            $held = max(0.0, (float) $b['gross_res'] - (float) $b['refunds_res']);
            $forfeitedCollected += min((float) $b['reservation_fee'], $held);
        }
        if (in_array($status, ['cancelled', 'rejected', 'no_show'], true) && !$forfeited) {
            continue;   
        }
        $bill = compute_bill_amounts((string) $b['table_type'], (float) $b['food'], (float) $b['reservation_fee'],
                                     (float) $b['paid'], (float) $b['pend'], $forfeited, $status);
        $unpaid = max(0.0, $bill['balance_due'] - $bill['pending_verification']);   
        if ($forfeited || in_array($status, ['checked_in', 'completed'], true)) {
            $outstanding += $unpaid;
        } elseif (in_array($status, ['pending', 'confirmed'], true)) {
            $expectedUnseated += $unpaid;
        }
    }

    
    $tablesActive = (int) $pdo->query("SELECT COUNT(*) FROM tables WHERE is_active = 1")->fetchColumn();
    $blocksPerDay = (int) floor((time_to_minutes(BV_CLOSE_TIME) - time_to_minutes(BV_OPEN_TIME)) / BV_BLOCK_MINUTES);
    $activeBlocks = 0;
    foreach ($reservations as $r) {
        if (in_array($r['status'], ['pending', 'confirmed', 'checked_in', 'completed'], true)) $activeBlocks++;
    }
    $capacityBlocks = max(1, $tablesActive * $blocksPerDay);
    $isClosed = !is_restaurant_open_on_date($date);

    return [
        'date' => $date, 'is_closed' => $isClosed,
        'reservations' => $reservations, 'by_status' => $byStatus,
        'total_reservations' => count($reservations), 'guests' => $guests,
        'orders_total' => $ordersTotal, 'order_status' => $orderStatus,
        
        
        'ordered_total' => round($foodSales, 2), 'food_sales' => round($foodSales, 2),
        
        'food_served' => round($orderStatus['served']['amount'], 2), 'served_total' => round($orderStatus['served']['amount'], 2),
        'top_dishes' => $topDishes,
        
        'payment_rows' => $paymentRows,
        
        'gross_paid_total' => round($grossPaid, 2), 'refunds_due_total' => round($refundsDue, 2),
        'refunded_total' => round($refundsDone, 2), 'refunds_total' => round($refundsDue + $refundsDone, 2),
        'net_retained_total' => round($netRetained, 2), 'paid_total' => round($netRetained, 2),
        'forfeited_fees_collected' => round($forfeitedCollected, 2),
        'forfeited_fees_uncollected' => round(max(0.0, $feesForfeited - $forfeitedCollected), 2),
        
        'awaiting_verification_total' => round($awaitingVerification, 2),
        'outstanding_total' => round($outstanding, 2),
        'expected_unseated_total' => round($expectedUnseated, 2),
        'pending_total' => round($awaitingVerification + $outstanding, 2),
        'fees_booked' => round($feesBooked, 2), 'fees_forfeited' => round($feesForfeited, 2),
        'tables_active' => $tablesActive, 'blocks_booked' => $activeBlocks, 'blocks_capacity' => $capacityBlocks,
        'utilization_pct' => round(100 * $activeBlocks / $capacityBlocks, 1),
    ];
}

function is_restaurant_open_on_date(string $date): bool {
    $ts = strtotime($date);
    return $ts !== false && !in_array((int) date('N', $ts), BV_CLOSED_WEEKDAYS, true);
}

function ops_valid_date(string $d): string {
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false) {
        return $d;
    }
    return date('Y-m-d');
}


function ops_render_daily_report(array $rep, bool $showStats = true): void {
    $status = function (string $s): string {
        return '<span class="res-status res-status-' . e($s) . '">' . e(ucwords(str_replace('_', ' ', $s))) . '</span>';
    };
    ?>
    <?php if ($rep['is_closed']): ?>
      <div class="alert alert-warning" role="alert">The restaurant is closed on Mondays. Any figures below come from records on this date.</div>
    <?php endif; ?>

    <?php if ($showStats): ?>
    <section class="admin-stats">
      <div class="stat-card"><span class="stat-label">Reservations</span><span class="stat-value"><?= (int) $rep['total_reservations'] ?></span></div>
      <div class="stat-card"><span class="stat-label">Guests (active)</span><span class="stat-value"><?= (int) $rep['guests'] ?></span></div>
      <div class="stat-card"><span class="stat-label">Food orders</span><span class="stat-value"><?= (int) $rep['orders_total'] ?></span></div>
      <div class="stat-card"><span class="stat-label">Food orders placed (not collected sales)</span><span class="stat-value"><?= e(peso($rep['ordered_total'])) ?></span></div>
      <div class="stat-card"><span class="stat-label">Net payments retained</span><span class="stat-value"><?= e(peso($rep['paid_total'])) ?></span></div>
      <div class="stat-card"><span class="stat-label">Table utilization</span><span class="stat-value"><?= e((string) $rep['utilization_pct']) ?>%</span></div>
    </section>
    <?php endif; ?>

    <section class="admin-panel">
      <header class="panel-head"><h2>Reservation status summary</h2></header>
      <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><?php foreach ($rep['by_status'] as $s => $n): ?><th><?= e(ucwords(str_replace('_', ' ', $s))) ?></th><?php endforeach; ?></tr></thead>
        <tbody><tr><?php foreach ($rep['by_status'] as $s => $n): ?><td><?= (int) $n ?></td><?php endforeach; ?></tr></tbody>
      </table></div>
    </section>

    <section class="admin-panel">
      <header class="panel-head"><h2>Daily order summary</h2></header>
      <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Order status</th><th>Orders</th><th>Amount</th></tr></thead>
        <tbody>
          <?php foreach ($rep['order_status'] as $s => $row): ?>
            <tr><td><?= e(ucfirst($s)) ?></td><td><?= (int) $row['orders'] ?></td><td><?= e(peso($row['amount'])) ?></td></tr>
          <?php endforeach; ?>
          <tr><td><strong>Total ordered (placed, non-cancelled)</strong></td><td><strong><?= (int) $rep['orders_total'] ?></strong></td><td><strong><?= e(peso($rep['ordered_total'])) ?></strong></td></tr>
          <tr><td>Served food amount</td><td><?= (int) $rep['order_status']['served']['orders'] ?></td><td><?= e(peso($rep['served_total'])) ?></td></tr>
        </tbody>
      </table></div>
      <?php if (!empty($rep['top_dishes'])): ?>
        <p class="admin-page-sub" style="margin:.75rem 0 .25rem;">Top dishes</p>
        <div class="admin-table-wrap"><table class="admin-table">
          <thead><tr><th>Dish</th><th>Quantity</th><th>Amount</th></tr></thead>
          <tbody><?php foreach ($rep['top_dishes'] as $d): ?>
            <tr><td><?= e($d['item_name']) ?></td><td><?= (int) $d['qty'] ?></td><td><?= e(peso((float) $d['amount'])) ?></td></tr>
          <?php endforeach; ?></tbody>
        </table></div>
      <?php endif; ?>
    </section>

    <section class="admin-panel">
      <header class="panel-head"><h2>Food and payment figures</h2></header>
      <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Figure</th><th>Amount</th><th>What it means</th></tr></thead>
        <tbody>
          <tr><td>Total ordered</td><td><?= e(peso($rep['ordered_total'])) ?></td><td class="muted">Value of non-cancelled food orders placed for this date. Orders placed, not completed or paid sales.</td></tr>
          <tr><td>Served food amount</td><td><?= e(peso($rep['served_total'])) ?></td><td class="muted">Orders that reached Served. Served does not mean paid.</td></tr>
          <tr><td>Gross verified payments</td><td><?= e(peso($rep['gross_paid_total'])) ?></td><td class="muted">All money verified or recorded as received for this date's reservations, before refunds (reservation fees, food and any top-up together; the system cannot split them). Pending-verification payments and unpaid onsite placeholders are not included.</td></tr>
          <tr><td>Refunds paid out</td><td>-<?= e(peso($rep['refunded_total'])) ?></td><td class="muted">Refunds recorded as completed.</td></tr>
          <tr><td>Refunds due (not yet paid out)</td><td>-<?= e(peso($rep['refunds_due_total'])) ?></td><td class="muted">Owed back to customers (cancellations, or the excess over a forfeited fee).</td></tr>
          <tr><td><strong>Net retained payments</strong></td><td><strong><?= e(peso($rep['net_retained_total'])) ?></strong></td><td class="muted">Gross verified minus refunds paid and due. Includes forfeited reservation fees actually held (<?= e(peso($rep['forfeited_fees_collected'])) ?>).</td></tr>
          <tr><td>Pending: awaiting verification</td><td><?= e(peso($rep['awaiting_verification_total'])) ?></td><td class="muted">Online payments submitted by customers and not yet verified by staff.</td></tr>
          <tr><td>Pending: outstanding balance</td><td><?= e(peso($rep['outstanding_total'])) ?></td><td class="muted">Seated, completed or forfeited bills with a balance that is neither paid nor awaiting verification.</td></tr>
          <?php if ($rep['expected_unseated_total'] > 0): ?>
          <tr><td>Expected from guests not yet seated</td><td><?= e(peso($rep['expected_unseated_total'])) ?></td><td class="muted">Not counted as outstanding: those bills are not final until the guests are seated.</td></tr>
          <?php endif; ?>
        </tbody>
      </table></div>
      <p class="admin-page-sub" style="margin-top:.75rem;">Payments are recorded per reservation, not per order, so paid amounts cannot be split into food and fees. Payments are attributed to the reservation date, not the date they were verified.</p>
    </section>

    <section class="admin-panel">
      <header class="panel-head"><h2>Payments and reservation fees</h2></header>
      <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Payment status</th><th>Method</th><th>Count</th><th>Amount</th></tr></thead>
        <tbody>
          <?php if (empty($rep['payment_rows'])): ?>
            <tr><td colspan="4" class="muted">No payment records for this date.</td></tr>
          <?php endif; ?>
          <?php foreach ($rep['payment_rows'] as $p): ?>
            <tr><td><?= e(payment_status_label((string) $p['status'])) ?></td><td><?= e(payment_method_label($p['method'])) ?></td><td><?= (int) $p['n'] ?></td><td><?= e(peso((float) $p['amount'])) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
      <p class="admin-page-sub" style="margin-top:.75rem;">
        Reservation fees booked: <strong><?= e(peso($rep['fees_booked'])) ?></strong>
        &middot; forfeited (non-refundable): <strong><?= e(peso($rep['fees_forfeited'])) ?></strong> (<?= e(peso($rep['forfeited_fees_collected'])) ?> held, <?= e(peso($rep['forfeited_fees_uncollected'])) ?> not yet paid)
        &middot; not yet paid (awaiting verification + outstanding): <strong><?= e(peso($rep['pending_total'])) ?></strong>
        &middot; blocks booked: <?= (int) $rep['blocks_booked'] ?> of <?= (int) $rep['blocks_capacity'] ?>
      </p>
    </section>

    <section class="admin-panel">
      <header class="panel-head"><h2>Reservations</h2></header>
      <?php if (empty($rep['reservations'])): ?>
        <div class="empty-state"><p>No reservations on this date.</p></div>
      <?php else: ?>
        <div class="admin-table-wrap"><table class="admin-table">
          <thead><tr><th>Time</th><th>Table</th><th>Guest</th><th>Party</th><th>Fee</th><th>Status</th></tr></thead>
          <tbody><?php foreach ($rep['reservations'] as $r): ?>
            <tr>
              <td><?= e(format_time_display($r['reservation_time'])) ?></td>
              <td><?= e($r['table_number']) ?> <span class="pill pill-type-<?= e($r['table_type']) ?>"><?= e($r['table_type']) ?></span></td>
              <td><?= e($r['customer_name']) ?></td>
              <td><?= (int) $r['guest_count'] ?></td>
              <td><?= e(peso((float) $r['reservation_fee'])) ?><?= (int) $r['fee_forfeited'] === 1 ? ' (forfeited)' : '' ?></td>
              <td><?= $status($r['status']) ?></td>
            </tr>
          <?php endforeach; ?></tbody>
        </table></div>
      <?php endif; ?>
    </section>
    <?php
}
