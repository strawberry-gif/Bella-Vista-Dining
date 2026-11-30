<?php

if (empty($bill)) return;
?>
<section class="bill-panel">
  <h2 class="detail-section-title">Food orders and bill</h2>

  <?php if (empty($orders)): ?>
    <p class="muted">No food has been ordered for this reservation yet.</p>
  <?php endif; ?>

  <?php foreach ($orders as $o): ?>
    <div class="bill-order<?= $o['status'] === 'cancelled' ? ' is-cancelled' : '' ?>">
      <div class="bill-order__head">
        <strong>Order #<?= (int) $o['id'] ?></strong>
        <span class="muted"><?= e(date('M j, g:i A', strtotime((string) $o['created_at']))) ?></span>
        <span class="res-status res-status-<?= e(order_status_badge_class((string) $o['status'])) ?>"><?= e(order_status_labels()[$o['status']] ?? ucfirst((string) $o['status'])) ?></span>
      </div>
      <ul class="bill-lines">
        <?php foreach ($o['items'] as $it): ?>
          <li><span><?= (int) $it['quantity'] ?> &times; <?= e($it['item_name']) ?></span><span><?= e(peso((float) $it['line_total'])) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <?php if (!empty($o['special_instructions'])): ?><p class="muted">Note: <?= e($o['special_instructions']) ?></p><?php endif; ?>
    </div>
  <?php endforeach; ?>

  <dl class="bill-totals">
    <?php if (!empty($bill['forfeited'])): ?>
      <div><dt>Reservation fee forfeited (non-refundable)</dt><dd><?= e(peso($bill['reservation_fee'])) ?></dd></div>
    <?php else: ?>
      <div><dt>Food subtotal</dt><dd><?= e(peso($bill['food_subtotal'])) ?></dd></div>
      <?php if ($bill['minimum_adjustment'] > 0): ?>
        <div><dt>Minimum order top-up (<?= e(peso($bill['minimum_order'])) ?> minimum)</dt><dd><?= e(peso($bill['minimum_adjustment'])) ?></dd></div>
      <?php endif; ?>
      <?php if ($bill['reservation_fee'] > 0): ?>
        <div><dt>Reservation fee applied to food</dt><dd>-<?= e(peso($bill['fee_applied'])) ?></dd></div>
        <?php if ($bill['unused_fee'] > 0): ?><div><dt>Unused fee (not refundable)</dt><dd><?= e(peso($bill['unused_fee'])) ?></dd></div><?php endif; ?>
      <?php endif; ?>
    <?php endif; ?>
    <div class="is-strong"><dt>Total due</dt><dd><?= e(peso($bill['total_due'])) ?></dd></div>
    <div><dt>Paid (verified)</dt><dd><?= e(peso($bill['paid'])) ?></dd></div>
    <?php if ($bill['pending_verification'] > 0): ?><div><dt>Awaiting verification</dt><dd><?= e(peso($bill['pending_verification'])) ?></dd></div><?php endif; ?>
    <div class="is-strong"><dt>Balance</dt><dd><?= e(peso($bill['balance_due'])) ?></dd></div>
  </dl>

  <?php if (!empty($bill['reservation_id']) && $bill['paid'] > 0): ?>
    <p><a class="log-btn-ghost" href="<?= e(BASE_URL) ?>/receipt.php?id=<?= (int) $bill['reservation_id'] ?>" target="_blank" rel="noopener">View / print receipt</a></p>
  <?php endif; ?>

  <?php if (!empty($payments)): ?>
    <h3 class="bill-sub">Payments</h3>
    <ul class="bill-lines">
      <?php foreach ($payments as $p): ?>
        <li><span><?= e(payment_method_label($p['method'])) ?><?= !empty($p['reference']) ? ' &middot; ref ' . e($p['reference']) : '' ?></span>
            <span><?= e(peso((float) $p['amount'])) ?> &middot; <?= e(payment_status_label((string) $p['status'])) ?></span></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
