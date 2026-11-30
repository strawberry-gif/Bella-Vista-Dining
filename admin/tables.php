<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

require_role('admin');
$user = current_user();

require_once __DIR__ . '/../includes/expire-reservations.php';
maybe_expire_overdue();

$validTypes = ['standard', 'family', 'vip'];
$validStatuses = ['available', 'reserved', 'occupied', 'cleaning'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'update_position') {
    verify_csrf();

    $id = (int) post('table_id');
    $x  = (float) post('position_x');
    $y  = (float) post('position_y');

    if ($id <= 0 || $x < 0 || $x > 100 || $y < 0 || $y > 100) {
        json_response(['ok' => false, 'error' => 'Invalid position.'], 422);
    }

    $stmt = $pdo->prepare("SELECT id FROM tables WHERE id = ?");
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        json_response(['ok' => false, 'error' => 'Table not found.'], 404);
    }

    $stmt = $pdo->prepare("UPDATE tables SET position_x = ?, position_y = ? WHERE id = ?");
    $stmt->execute([$x, $y, $id]);

    json_response(['ok' => true, 'table_id' => $id, 'position_x' => $x, 'position_y' => $y]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post('action');

    if ($action === 'create') {
        $number   = post('table_number');
        $type     = post('table_type');
        $capacity = (int) post('capacity');

        $errors = [];
        if ($number === '' || strlen($number) > 10) {
            $errors[] = 'Table number is required (max 10 characters).';
        }
        if (!in_array($type, $validTypes, true)) {
            $errors[] = 'Invalid table type.';
        }
        if ($capacity < 1 || $capacity > 20) {
            $errors[] = 'Capacity must be between 1 and 20.';
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare("SELECT id FROM tables WHERE table_number = ?");
            $stmt->execute([$number]);
            if ($stmt->fetch()) {
                $errors[] = 'That table number is already in use.';
            }
        }

        if ($errors) {
            set_flash('error', implode(' ', $errors));
        } else {
            $stmt = $pdo->prepare(
                "INSERT INTO tables (table_number, table_type, capacity, status, position_x, position_y, is_active)
                 VALUES (?, ?, ?, 'available', 50.00, 50.00, 1)"
            );
            $stmt->execute([$number, $type, $capacity]);

            log_activity('table_create', 'Created table ' . $number . ' (' . $type . ', cap ' . $capacity . ')');
            set_flash('success', 'Table ' . $number . ' created. Drag it into position on the floor.');
        }

        redirect(BASE_URL . '/admin/tables.php');
    }

    if ($action === 'update') {
        $id       = (int) post('table_id');
        $number   = post('table_number');
        $type     = post('table_type');
        $capacity = (int) post('capacity');

        $errors = [];
        if ($id <= 0) {
            $errors[] = 'Invalid table.';
        }
        if ($number === '' || strlen($number) > 10) {
            $errors[] = 'Table number is required (max 10 characters).';
        }
        if (!in_array($type, $validTypes, true)) {
            $errors[] = 'Invalid table type.';
        }
        if ($capacity < 1 || $capacity > 20) {
            $errors[] = 'Capacity must be between 1 and 20.';
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare("SELECT id FROM tables WHERE table_number = ? AND id <> ?");
            $stmt->execute([$number, $id]);
            if ($stmt->fetch()) {
                $errors[] = 'That table number is already in use.';
            }
        }

        if (empty($errors)) {
            $chk = $pdo->prepare("
                SELECT COUNT(*) FROM reservations
                WHERE table_id = ?
                  AND status IN ('pending', 'confirmed', 'checked_in')
                  AND CONCAT(reservation_date, ' ', reservation_end) > NOW()
                  AND guest_count > ?
            ");
            $chk->execute([$id, $capacity]);
            if ((int) $chk->fetchColumn() > 0) {
                $errors[] = 'Upcoming reservations on this table have more than ' . $capacity . ' guests. Move or cancel them first.';
            }
        }

        if ($errors) {
            set_flash('error', implode(' ', $errors));
        } else {
            $stmt = $pdo->prepare(
                "UPDATE tables SET table_number = ?, table_type = ?, capacity = ? WHERE id = ?"
            );
            $stmt->execute([$number, $type, $capacity, $id]);

            log_activity('table_update', 'Updated table #' . $id . ' → ' . $number . ' (' . $type . ', cap ' . $capacity . ')');
            set_flash('success', 'Table updated.');
        }

        redirect(BASE_URL . '/admin/tables.php');
    }

    if ($action === 'toggle_active') {
        $id = (int) post('table_id');
        if ($id > 0) {
            $stmt = $pdo->prepare("SELECT table_number, is_active FROM tables WHERE id = ?");
            $stmt->execute([$id]);
            $row = $stmt->fetch();

            if ($row) {
                $newState = $row['is_active'] ? 0 : 1;

                if ($newState === 0) {
                    $chk = $pdo->prepare("
                        SELECT COUNT(*) FROM reservations
                        WHERE table_id = ?
                          AND status IN ('pending', 'confirmed', 'checked_in')
                          AND CONCAT(reservation_date, ' ', reservation_end) > NOW()
                    ");
                    $chk->execute([$id]);
                    $upcoming = (int) $chk->fetchColumn();
                    if ($upcoming > 0) {
                        set_flash('error', 'Table ' . $row['table_number'] . ' has ' . $upcoming
                            . ' upcoming reservation' . ($upcoming === 1 ? '' : 's') . '. Move or cancel them before deactivating it.');
                        redirect(BASE_URL . '/admin/tables.php');
                    }
                }
                $stmt = $pdo->prepare("UPDATE tables SET is_active = ? WHERE id = ?");
                $stmt->execute([$newState, $id]);

                log_activity(
                    'table_toggle',
                    ($newState ? 'Activated' : 'Deactivated') . ' table ' . $row['table_number']
                );
                set_flash('success', 'Table ' . $row['table_number'] . ' ' . ($newState ? 'activated' : 'deactivated') . '.');
            }
        }
        redirect(BASE_URL . '/admin/tables.php');
    }

    if ($action === 'delete') {
        $id = (int) post('table_id');

        $stmt = $pdo->prepare("SELECT table_number FROM tables WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if (!$row) {
            set_flash('error', 'Table not found.');
            redirect(BASE_URL . '/admin/tables.php');
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE table_id = ?");
        $stmt->execute([$id]);
        $resCount = (int) $stmt->fetchColumn();

        if ($resCount > 0) {
            set_flash(
                'error',
                'Cannot delete ' . $row['table_number'] . ' — it has ' . $resCount .
                ' reservation(s) on record. Deactivate it instead.'
            );
        } else {
            $stmt = $pdo->prepare("DELETE FROM tables WHERE id = ?");
            $stmt->execute([$id]);

            log_activity('table_delete', 'Deleted table ' . $row['table_number']);
            set_flash('success', 'Table ' . $row['table_number'] . ' deleted.');
        }

        redirect(BASE_URL . '/admin/tables.php');
    }
}

$tables = $pdo->query(
    "SELECT t.*,
            (SELECT COUNT(*) FROM reservations r WHERE r.table_id = t.id) AS reservation_count
     FROM tables t
     ORDER BY t.is_active DESC, t.table_type ASC, t.table_number ASC"
)->fetchAll();

$totalTables   = count($tables);
$activeTables  = 0;
$byType        = ['standard' => 0, 'family' => 0, 'vip' => 0];
$totalSeats    = 0;

foreach ($tables as $t) {
    if ((int)$t['is_active'] === 1) {
        $activeTables++;
        $byType[$t['table_type']] = ($byType[$t['table_type']] ?? 0) + 1;
        $totalSeats += (int) $t['capacity'];
    }
}

$base      = '../';
$pageTitle = 'Manage Tables';
$extraJs   = ['js/floor-plan.js'];   
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/admin-nav.php';
?>

<div class="admin-shell">

  <header class="admin-page-head">
    <div>
      <h1>Tables</h1>
      <p class="admin-page-sub">Live floor plan, plus table setup, capacities and positions.</p>
    </div>
    <a class="report-btn-ghost" href="<?= e(BASE_URL) ?>/admin/table-qr.php">Table QR codes</a>
    <button type="button" class="btn-admin-primary" data-bs-toggle="modal" data-bs-target="#tableModal" id="btn-new-table">
      + New table
    </button>
  </header>

  <section class="admin-stats">
    <div class="stat-card">
      <span class="stat-label">Total tables</span>
      <span class="stat-value"><?= (int) $totalTables ?></span>
    </div>
    <div class="stat-card">
      <span class="stat-label">Active</span>
      <span class="stat-value"><?= (int) $activeTables ?></span>
    </div>
    <div class="stat-card">
      <span class="stat-label">Seats (active)</span>
      <span class="stat-value"><?= (int) $totalSeats ?></span>
    </div>
    <div class="stat-card">
      <span class="stat-label">Standard / Family / VIP</span>
      <span class="stat-value stat-value-sm">
        <?= (int) $byType['standard'] ?> / <?= (int) $byType['family'] ?> / <?= (int) $byType['vip'] ?>
      </span>
    </div>
  </section>

  <?php $fpHeading = 'h2'; include __DIR__ . '/../includes/floor-plan-app.php'; ?>

  <details class="admin-panel layout-editor">
    <summary class="layout-editor-summary">Edit table positions</summary>
    <p class="panel-sub">Drag a table to set its position on the floor plan above. Release to save.</p>

    <div class="floor-canvas" id="floor-canvas">
      <?php foreach ($tables as $t): ?>
        <?php if ((int)$t['is_active'] === 1): ?>
          <div class="floor-table type-<?= e($t['table_type']) ?> status-<?= e($t['status']) ?>"
               data-id="<?= (int) $t['id'] ?>"
               data-x="<?= e($t['position_x']) ?>"
               data-y="<?= e($t['position_y']) ?>"
               style="left: <?= e($t['position_x']) ?>%; top: <?= e($t['position_y']) ?>%;"
               title="<?= e($t['table_number']) ?> · <?= e($t['table_type']) ?> · <?= (int)$t['capacity'] ?> seats">
            <span class="floor-table-num"><?= e($t['table_number']) ?></span>
          </div>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>
    <div class="floor-save-hint" id="floor-save-hint" aria-live="polite"></div>
  </details>

  <section class="admin-panel">
    <header class="panel-head">
      <h2>All tables</h2>
      <p class="panel-sub">Every table on record, including deactivated ones.</p>
    </header>

    <?php if (empty($tables)): ?>
      <div class="empty-state">
        <p>No tables yet. Create your first one to get started.</p>
      </div>
    <?php else: ?>
      <div class="admin-table-wrap">
        <table class="admin-table">
          <thead>
            <tr>
              <th>Number</th>
              <th>Type</th>
              <th>Capacity</th>
              <th>Status</th>
              <th>Position</th>
              <th>Reservations</th>
              <th>Active</th>
              <th class="col-actions">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($tables as $t): ?>
              <tr class="<?= (int)$t['is_active'] ? '' : 'is-inactive' ?>">
                <td><strong><?= e($t['table_number']) ?></strong></td>
                <td><span class="pill pill-type-<?= e($t['table_type']) ?>"><?= e($t['table_type']) ?></span></td>
                <td><?= (int) $t['capacity'] ?></td>
                <td><span class="pill pill-status-<?= e($t['status']) ?>"><?= e($t['status']) ?></span></td>
                <td class="muted">
                  <?= e(number_format((float)$t['position_x'], 1)) ?>%,
                  <?= e(number_format((float)$t['position_y'], 1)) ?>%
                </td>
                <td><?= (int) $t['reservation_count'] ?></td>
                <td>
                  <?= (int)$t['is_active'] ? '<span class="pill pill-on">active</span>' : '<span class="pill pill-off">inactive</span>' ?>
                </td>
                <td class="col-actions">
                  <button type="button"
                          class="btn-row"
                          data-bs-toggle="modal"
                          data-bs-target="#tableModal"
                          data-edit
                          data-id="<?= (int) $t['id'] ?>"
                          data-number="<?= e($t['table_number']) ?>"
                          data-type="<?= e($t['table_type']) ?>"
                          data-capacity="<?= (int) $t['capacity'] ?>">
                    Edit
                  </button>

                  <form method="post" class="inline-form" data-confirm="<?= (int)$t['is_active'] ? 'Deactivate' : 'Activate' ?> this table?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_active">
                    <input type="hidden" name="table_id" value="<?= (int) $t['id'] ?>">
                    <button type="submit" class="btn-row">
                      <?= (int)$t['is_active'] ? 'Deactivate' : 'Activate' ?>
                    </button>
                  </form>

                  <form method="post" class="inline-form" data-confirm="Delete <?= e($t['table_number']) ?> permanently? This cannot be undone.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="table_id" value="<?= (int) $t['id'] ?>">
                    <button type="submit" class="btn-row btn-row-danger">Delete</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

</div>

<div class="modal fade" id="tableModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content admin-modal">
      <form method="post" id="table-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create" id="form-action">
        <input type="hidden" name="table_id" value="" id="form-table-id">

        <div class="modal-header">
          <h5 class="modal-title" id="tableModalLabel">New table</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>

        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label" for="table_number">Table number</label>
            <input type="text" class="form-control" id="table_number" name="table_number"
                   maxlength="10" required>
          </div>

          <div class="row g-3">
            <div class="col-6">
              <label class="form-label" for="table_type">Type</label>
              <select class="form-select" id="table_type" name="table_type" required>
                <option value="standard">Standard</option>
                <option value="family">Family</option>
                <option value="vip">VIP</option>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label" for="capacity">Capacity</label>
              <input type="number" class="form-control" id="capacity" name="capacity"
                     min="1" max="20" value="4" required>
            </div>
          </div>

          <p class="modal-hint">Position is set by dragging the table on the floor layout.</p>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn-admin-ghost" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-admin-primary" id="table-submit">Create table</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script<?= nonce_attr() ?>>window.CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;</script>
<script src="<?= e($base) ?>assets/js/tables.js"></script>

<?php include __DIR__ . '/../includes/footer.php'; ?>