<?php  ?>
<?php
  $isToday = $r['reservation_date'] === date('Y-m-d');
  $slotTs  = strtotime($r['reservation_date'] . ' ' . $r['reservation_time']);
  $now     = time();
  $pastGrace = is_reservation_overdue($r, $now);   
  $phase   = '';
  if ($isToday) {
      if ($slotTs + get_reservation_duration() * 60 < $now) {
          $phase = 'is-past';
      } elseif ($slotTs <= $now) {
          $phase = 'is-now';
      }
  }
?>
<article class="staff-res-card <?= e($phase) ?>" data-reservation-id="<?= (int) $r['id'] ?>">

  <div class="staff-res-time">
    <span class="staff-res-time-main"><?= e(format_time_display($r['reservation_time'])) ?></span>
    <span class="staff-res-time-end"><?= e(format_time_display($r['reservation_end'])) ?></span>
    <?php if ($phase === 'is-now'): ?>
      <span class="staff-res-now-tag">now</span>
    <?php endif; ?>
  </div>

  <div class="staff-res-main">
    <div class="staff-res-row">
      <span class="res-status res-status-<?= e($r['status']) ?>">
        <?= e($statusLabels[$r['status']] ?? $r['status']) ?>
      </span>
      <a class="staff-res-id staff-res-id-link" href="<?= e(BASE_URL) ?>/<?= e(in_array(($user['role'] ?? ''), ['manager', 'admin'], true) ? $user['role'] : 'staff') ?>/reservation-view.php?id=<?= (int) $r['id'] ?>">#<?= (int) $r['id'] ?></a>
      <?php if ($view !== 'date'): ?>
        <span class="staff-res-date"><?= e(date('D, M j', strtotime($r['reservation_date']))) ?></span>
      <?php endif; ?>
    </div>

    <h3 class="staff-res-customer"><?= e($r['customer_name']) ?></h3>
    <span class="staff-res-email"><?= e($r['customer_email']) ?></span>

    <div class="staff-res-meta">
      <span class="staff-res-meta-item">
        <span class="meta-label">Table</span>
        <span class="meta-value"><?= e($r['table_number']) ?></span>
      </span>
      <span class="staff-res-meta-item">
        <span class="meta-label">Type</span>
        <span class="meta-value"><?= e($r['table_type']) ?></span>
      </span>
      <span class="staff-res-meta-item">
        <span class="meta-label">Guests</span>
        <span class="meta-value"><?= (int) $r['guest_count'] ?></span>
      </span>
    </div>
    <?php if (!empty($r['special_requests'])): ?>
      <p class="staff-res-note"><strong>Request:</strong> <?= e($r['special_requests']) ?></p>
    <?php endif; ?>
    <?php if ((float) ($r['reservation_fee'] ?? 0) > 0): ?>
      <p class="staff-res-note"><strong>Fee:</strong> ₱<?= number_format((float) $r['reservation_fee'], 2) ?></p>
    <?php endif; ?>
  </div>

  <div class="staff-res-actions">
    <?php if ($r['status'] === 'pending' && $pastGrace): ?>
      <button type="button" class="staff-btn staff-btn-reject"
              data-action="cancelled"
              data-reservation-id="<?= (int) $r['id'] ?>">
        Cancel
      </button>
    <?php elseif ($r['status'] === 'pending'): ?>
      <button type="button" class="staff-btn staff-btn-confirm"
              data-action="confirmed"
              data-reservation-id="<?= (int) $r['id'] ?>">
        Confirm
      </button>
      <button type="button" class="staff-btn staff-btn-reject"
              data-action="rejected"
              data-reservation-id="<?= (int) $r['id'] ?>">
        Reject
      </button>
    <?php elseif ($r['status'] === 'confirmed'): ?>
      <?php if (!$pastGrace): ?>
      <button type="button" class="staff-btn staff-btn-checkin"
              data-action="checked_in"
              data-reservation-id="<?= (int) $r['id'] ?>">
        Check in
      </button>
      <?php endif; ?>
      <button type="button" class="staff-btn staff-btn-noshow"
              data-action="no_show"
              data-reservation-id="<?= (int) $r['id'] ?>">
        No-show
      </button>
    <?php elseif ($r['status'] === 'checked_in'): ?>
      <button type="button" class="staff-btn staff-btn-complete"
              data-action="completed"
              data-reservation-id="<?= (int) $r['id'] ?>">
        Complete
      </button>
    <?php else: ?>
      <span class="staff-res-closed">—</span>
    <?php endif; ?>
  </div>

</article>
