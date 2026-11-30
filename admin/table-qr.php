<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/table-qr.php';

require_role('admin');
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (post('action') === 'rotate') {
        $id = (int) post('table_id');
        if ($id > 0 && table_qr_rotate($id)) {
            log_activity('table_qr_rotated', 'Table id ' . $id . ' QR token replaced');
            set_flash('success', 'New QR code generated. Reprint it; the old printed code no longer works.');
        } else {
            set_flash('error', 'Table not found.');
        }
    }
    redirect(BASE_URL . '/admin/table-qr.php');
}

table_qr_ensure_tokens();
$tables = $pdo->query("SELECT id, table_number, table_type, capacity, qr_token FROM tables WHERE is_active = 1 ORDER BY table_number ASC")->fetchAll();

$base      = '../';
$pageTitle = 'Table QR codes';
$extraJs   = ['js/qrcode.min.js', 'js/table-qr-sheet.js'];
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/admin-nav.php';
?>
<div class="admin-shell tq-shell">
  <header class="admin-page-head tq-noprint">
    <div>
      <h1>Table QR codes</h1>
      <p class="admin-page-sub">Permanent codes for each table. Guests who scan one open that table's page to request assistance or view the menu. The code contains only a random token, no reservation or personal data. Reservation QR codes (for check-in) are separate and are never printed here.</p>
    </div>
    <button type="button" class="report-btn-ghost" data-print="1">Print sheet</button>
  </header>

  <?php if (($qrWarn = table_qr_loopback_warning()) !== ''): ?>
    <div class="tq-warn tq-noprint" role="alert"><?= e($qrWarn) ?></div>
  <?php endif; ?>

  <div class="tq-grid">
    <?php foreach ($tables as $t): $url = table_qr_url($t['qr_token']); ?>
      <article class="tq-card">
        <div class="tq-code" data-qr-url="<?= e($url) ?>" role="img" aria-label="QR code for table <?= e($t['table_number']) ?>"></div>
        <h2><?= e($t['table_number']) ?></h2>
        <p><?= e(ucfirst($t['table_type'])) ?> · <?= (int) $t['capacity'] ?> seats</p>
        <p class="tq-hint"><?= e(brand_name()) ?> · Scan for service &amp; menu</p>
        <form method="post" class="tq-noprint" data-confirm="Replace the QR code for <?= e($t['table_number']) ?>? The printed code will stop working.">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="rotate">
          <input type="hidden" name="table_id" value="<?= (int) $t['id'] ?>">
          <button type="submit" class="tq-rotate">Replace code</button>
        </form>
      </article>
    <?php endforeach; ?>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
