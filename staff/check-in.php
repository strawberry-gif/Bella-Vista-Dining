<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';

require_any_role(['staff', 'admin']);
$user = current_user();

$recentStmt = $pdo->prepare("
    SELECT r.id, r.reservation_time, r.reservation_end, r.guest_count,
           t.table_number,
           u.name AS customer_name
    FROM reservations r
    JOIN tables t ON t.id = r.table_id
    JOIN users  u ON u.id = r.user_id
    WHERE r.reservation_date = CURDATE()
      AND r.status = 'checked_in'
    ORDER BY r.updated_at DESC
    LIMIT 8
");
$recentStmt->execute();
$recent = $recentStmt->fetchAll();

$base      = '../';
$pageTitle = 'QR Check-in';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/staff-nav.php';
?>

<div class="checkin-shell">

  <header class="checkin-head">
    <div>
      <h1>QR check-in</h1>
      <p class="checkin-sub">Scan the customer's QR — we'll handle the rest.</p>
    </div>
  </header>

  <div class="checkin-layout">

    <section class="checkin-main">

      <div class="checkin-scanner-card">
        <div class="checkin-scanner-head">
          <span class="checkin-scanner-title">Camera</span>
          <span class="checkin-scanner-status" id="cam-status">Idle</span>
        </div>

        <div class="checkin-viewport" id="checkin-viewport">
          <div id="qr-reader"></div>
          <div class="checkin-overlay" id="checkin-overlay" hidden>
            <div class="checkin-corners">
              <span></span><span></span><span></span><span></span>
            </div>
            <div class="checkin-scanline"></div>
          </div>
        </div>

        <div class="checkin-camera-controls" id="camera-controls">
          <button type="button" class="checkin-btn-primary" id="btn-start-cam">Start camera</button>
          <button type="button" class="checkin-btn-ghost" id="btn-stop-cam" hidden>Stop</button>
        </div>

        <div class="checkin-camera-controls">
          <label class="checkin-btn-ghost" for="photo-scan">Scan from photo</label>
          <input type="file" id="photo-scan" accept="image/*" capture="environment" hidden>
        </div>
        <div id="qr-file-host" hidden></div>

        <div class="checkin-camera-note" id="cam-note" hidden></div>
      </div>

      <div class="checkin-manual-card">
        <div class="checkin-manual-head">
          <span class="checkin-manual-title">Or enter the QR token</span>
          <span class="checkin-manual-sub">Found below the customer's QR image. Pasting the scanned link also works.</span>
        </div>
        <form class="checkin-manual-form" id="manual-form" autocomplete="off">
          <input type="text" id="manual-token" class="checkin-manual-input"
                 placeholder="e.g. 3f1a9c02d8b74e6f..." maxlength="300" spellcheck="false">
          <button type="submit" class="checkin-btn-primary" id="manual-submit">Check in</button>
        </form>
      </div>

    </section>

    <aside class="checkin-aside">

      <div class="checkin-result" id="checkin-result" hidden></div>

      <div class="checkin-recent">
        <div class="checkin-recent-head">Today's check-ins</div>
        <?php if (empty($recent)): ?>
          <div class="checkin-recent-empty">No check-ins yet today.</div>
        <?php else: ?>
          <ul class="checkin-recent-list">
            <?php foreach ($recent as $r): ?>
              <li class="checkin-recent-item">
                <div class="checkin-recent-time"><?= e(format_time_display($r['reservation_time'])) ?></div>
                <div class="checkin-recent-body">
                  <div class="checkin-recent-name"><?= e($r['customer_name']) ?></div>
                  <div class="checkin-recent-meta">
                    <?= e($r['table_number']) ?> · <?= (int) $r['guest_count'] ?> guest<?= (int) $r['guest_count'] === 1 ? '' : 's' ?>
                  </div>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>

    </aside>

  </div>

</div>

<script<?= nonce_attr() ?>>
window.CHECKIN_CONFIG = {
  csrfToken: <?= json_encode(csrf_token()) ?>,
  baseUrl:   <?= json_encode(BASE_URL) ?>,
  prefill:   <?= json_encode(preg_match('/^[a-f0-9]{32}$/', strtolower(get('code'))) ? strtolower(get('code')) : '') ?>
};
</script>
<script src="<?= e($base) ?>assets/js/html5-qrcode.min.js"></script>
<script src="<?= e($base) ?>assets/js/check-in.js"></script>

<?php include __DIR__ . '/../includes/footer.php'; ?>