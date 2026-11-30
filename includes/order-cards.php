<?php


const KITCHEN_LATE_MINUTES = 15;   


function kitchen_next_action(array $o, string $role): ?array {
    $cook  = in_array($role, ['kitchen', 'manager', 'admin'], true);
    $serve = in_array($role, ['staff', 'manager', 'admin'], true);
    if ($o['status'] === 'pending'   && $cook)  return ['preparing', 'Start preparing'];
    if ($o['status'] === 'preparing' && $cook)  return ['ready', 'Mark ready'];
    if ($o['status'] === 'ready'     && $serve) return ['served', 'Mark served'];
    return null;
}

const KITCHEN_WARN_MINUTES = 10;   


function kitchen_card(array $o, string $role): void {
    $action = kitchen_next_action($o, $role);
    $mins = max(0, (int) floor((time() - strtotime((string) $o['created_at'])) / 60));
    $late = in_array($o['status'], ['pending', 'preparing'], true) && $mins >= KITCHEN_LATE_MINUTES;
    $tier = $mins >= KITCHEN_LATE_MINUTES ? 'late' : ($mins >= KITCHEN_WARN_MINUTES ? 'warn' : 'ok');
    if ($o['status'] === 'ready') {
        $tier = 'ok';   
    }
    $elapsed = $mins < 60 ? $mins . ' min' : floor($mins / 60) . ' h ' . ($mins % 60) . ' min';
    ?>
    <article class="admin-panel kitchen-card kitchen-ticket is-<?= e((string) $o['status']) ?><?= $late ? ' is-late' : '' ?>">
      <header class="ticket-head">
        <div class="ticket-cell"><span class="ticket-label">Table</span><strong class="ticket-big"><?= e($o['table_number']) ?></strong></div>
        <div class="ticket-cell"><span class="ticket-label">Order</span><strong class="ticket-big">#<?= (int) $o['id'] ?></strong></div>
        <div class="ticket-cell ticket-timer is-<?= e($tier) ?>"><span class="ticket-label">Elapsed</span><strong class="ticket-big"><?= e($elapsed) ?></strong></div>
      </header>
      <div class="ticket-sub">
        <span class="res-status res-status-<?= e(order_status_badge_class((string) $o['status'])) ?>"><?= e(order_status_labels()[$o['status']] ?? ucfirst((string) $o['status'])) ?></span>
        <span><?= e($o['customer_name']) ?> &middot; Res #<?= (int) $o['reservation_id'] ?> &middot; party of <?= (int) $o['guest_count'] ?></span>
        <span class="muted">Placed <?= e(date('g:i A', strtotime((string) $o['created_at']))) ?> &middot; seating <?= e(format_time_display($o['reservation_time'])) ?><?= $late ? ' &middot; <strong class="ticket-late-flag">running late</strong>' : '' ?></span>
      </div>
      <ul class="ticket-items kitchen-card__items">
        <?php foreach ($o['items'] as $it): ?>
          <li><span class="ticket-qty"><?= (int) $it['quantity'] ?></span><span class="ticket-name"><?= e($it['item_name']) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <?php if (!empty($o['special_instructions'])): ?>
        <p class="ticket-note"><span class="ticket-note-label">Special instructions</span><?= e($o['special_instructions']) ?></p>
      <?php endif; ?>
      <?php if ($action): ?>
      <form method="post" class="kitchen-card__form">
        <?= csrf_field() ?>
        <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
        <input type="hidden" name="new_status" value="<?= e($action[0]) ?>">
        <button type="submit" class="btn-admin-primary ticket-action"><?= e($action[1]) ?></button>
      </form>
      <?php elseif ($o['status'] === 'ready'): ?>
        <p class="muted kitchen-card__form">Ready for service. Waitstaff will mark it served.</p>
      <?php endif; ?>
    </article>
    <?php
}
