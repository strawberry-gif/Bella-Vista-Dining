<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

require_role('admin');
$user = current_user();

$validRoles = ['customer', 'staff', 'kitchen']; // Admin-created accounts are limited to operational roles.

function count_active_admins(PDO $pdo, ?int $excludeId = null): int {
    $sql = "SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1";
    $params = [];
    if ($excludeId !== null) {
        $sql .= " AND id <> ?";
        $params[] = $excludeId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post('action');

    if ($action === 'create') {
        $name     = post('name');
        $email    = post('email');
        $role     = post('role');
        $password = (string) ($_POST['password'] ?? '');

        $errors = [];

        if ($name === '' || mb_strlen($name) < 2) {
            $errors[] = 'Please enter a full name.';
        }
        if (mb_strlen($name) > 100) {
            $errors[] = 'Name is too long (max 100 characters).';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (mb_strlen($email) > 150) {
            $errors[] = 'Email is too long (max 150 characters).';
        }
        if (!in_array($role, $validRoles, true)) {
            $errors[] = 'Invalid role.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            $errors[] = 'Password must contain at least one letter and one number.';
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $errors[] = 'That email is already in use.';
            }
        }

        if ($errors) {
            set_flash('error', implode(' ', $errors));
        } else {
            [$firstName, $lastName] = split_full_name($name);

            
            $base  = normalize_username(str_replace(['.', '-'], '_', strstr($email, '@', true) ?: 'user')) ?: 'user';
            $uname = $base;
            $i     = 1;
            while (username_taken($uname)) {
                $suffix = (string) (++$i);
                $uname  = mb_substr($base, 0, 30 - strlen($suffix)) . $suffix;
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("
                INSERT INTO users (first_name, last_name, name, email, contact_number, username, password, role, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
            ");
            $stmt->execute([
                $firstName, $lastName, $name, strtolower($email),
                normalize_contact_number(post('contact_number')) ?: null,
                $uname, $hash, $role,
            ]);

            $newId = (int) $pdo->lastInsertId();
            log_activity('user_create', 'Created ' . $role . ' account: ' . $email . ' (#' . $newId . ')', (int) $user['id']);
            set_flash('success', 'User ' . $name . ' created.');
        }

        redirect(BASE_URL . '/admin/users.php');
    }

    
    if ($action === 'toggle_active') {
        $id = (int) post('user_id');

        if ($id <= 0) {
            set_flash('error', 'Invalid user.');
            redirect(BASE_URL . '/admin/users.php');
        }

        if ($id === (int) $user['id']) {
            set_flash('error', 'You cannot deactivate your own account.');
            redirect(BASE_URL . '/admin/users.php');
        }

        $stmt = $pdo->prepare("SELECT name, email, role, is_active FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if (!$row) {
            set_flash('error', 'User not found.');
            redirect(BASE_URL . '/admin/users.php');
        }

        $newState = (int) $row['is_active'] ? 0 : 1;

        if ($newState === 0 && $row['role'] === 'admin' && count_active_admins($pdo, $id) === 0) {
            set_flash('error', 'Cannot deactivate the last active admin.');
            redirect(BASE_URL . '/admin/users.php');
        }

        $stmt = $pdo->prepare("UPDATE users SET is_active = ? WHERE id = ?");
        $stmt->execute([$newState, $id]);

        log_activity(
            'user_toggle',
            ($newState ? 'Activated' : 'Deactivated') . ' user ' . $row['email'],
            (int) $user['id']
        );
        set_flash('success', $row['name'] . ' ' . ($newState ? 'activated' : 'deactivated') . '.');
        redirect(BASE_URL . '/admin/users.php');
    }

    if ($action === 'reset_password') {
        $id       = (int) post('user_id');
        $password = (string) ($_POST['new_password'] ?? '');

        $errors = [];

        if ($id <= 0) {
            $errors[] = 'Invalid user.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            $errors[] = 'Password must contain at least one letter and one number.';
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare("SELECT email FROM users WHERE id = ? LIMIT 1");
            $stmt->execute([$id]);
            $row = $stmt->fetch();

            if (!$row) {
                $errors[] = 'User not found.';
            }
        }

        if ($errors) {
            set_flash('error', implode(' ', $errors));
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$hash, $id]);

            log_activity('user_password', 'Reset password for ' . $row['email'], (int) $user['id']);
            set_flash('success', 'Password reset for ' . $row['email'] . '.');
        }

        redirect(BASE_URL . '/admin/users.php');
    }

    if ($action === 'update_self') {
        $id   = (int) $user['id'];
        $name = post('name');

        if ($name === '' || mb_strlen($name) < 2) {
            set_flash('error', 'Please enter your full name.');
            redirect(BASE_URL . '/admin/users.php');
        }
        if (mb_strlen($name) > 100) {
            set_flash('error', 'Name is too long.');
            redirect(BASE_URL . '/admin/users.php');
        }

        $stmt = $pdo->prepare("UPDATE users SET name = ? WHERE id = ?");
        $stmt->execute([$name, $id]);

        log_activity('profile_update', 'Updated own display name', $id);
        set_flash('success', 'Your name has been updated.');
        redirect(BASE_URL . '/admin/users.php');
    }
}

$search = get('search', '');
$roleFilter = get('role', 'all');
$statusFilter = get('status', 'all');

$where = [];
$params = [];

if ($search !== '') {
    $where[] = "(u.name LIKE :s1 OR u.email LIKE :s2 OR u.username LIKE :s3)";
    $params[':s1'] = $params[':s2'] = $params[':s3'] = '%' . $search . '%';
}
if (in_array($roleFilter, ['customer', 'staff', 'kitchen', 'manager', 'admin'], true)) {
    $where[] = "u.role = :role";
    $params[':role'] = $roleFilter;
}
if ($statusFilter === 'active') {
    $where[] = "u.is_active = 1";
} elseif ($statusFilter === 'inactive') {
    $where[] = "u.is_active = 0";
}

$sql = "
    SELECT u.id, u.name, u.email, u.role, u.is_active, u.created_at,
           (SELECT COUNT(*) FROM reservations r WHERE r.user_id = u.id) AS reservation_count
    FROM users u
";
if ($where) $sql .= " WHERE " . implode(' AND ', $where);
$sql .= " ORDER BY u.is_active DESC, u.role ASC, u.name ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

$totals = [
    'all'      => 0,
    'admin'    => 0,
    'staff'    => 0,
    'customer' => 0,
    'inactive' => 0,
];
foreach ($users as $u) {
    $totals['all']++;
    if (isset($totals[$u['role']])) $totals[$u['role']]++;
    if (!(int) $u['is_active']) $totals['inactive']++;
}

$base      = '../';
$pageTitle = 'Users';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/admin-nav.php';
?>

<div class="admin-shell">

  <header class="admin-page-head">
    <div>
      <h1>Users</h1>
      <p class="admin-page-sub">Manage staff, customers, and administrators.</p>
    </div>
    <button type="button" class="btn-admin-primary" data-bs-toggle="modal" data-bs-target="#userModal" id="btn-new-user">
      + New user
    </button>
  </header>

  <section class="admin-stats">
    <div class="stat-card">
      <span class="stat-label">Total</span>
      <span class="stat-value"><?= (int) $totals['all'] ?></span>
    </div>
    <div class="stat-card">
      <span class="stat-label">Admins</span>
      <span class="stat-value"><?= (int) $totals['admin'] ?></span>
    </div>
    <div class="stat-card">
      <span class="stat-label">Staff</span>
      <span class="stat-value"><?= (int) $totals['staff'] ?></span>
    </div>
    <div class="stat-card">
      <span class="stat-label">Customers</span>
      <span class="stat-value"><?= (int) $totals['customer'] ?></span>
    </div>
  </section>

  <section class="admin-panel">
    <header class="panel-head">
      <h2>Your profile</h2>
      <p class="panel-sub">Update the name shown throughout the admin area.</p>
    </header>

    <form method="post" class="settings-form" style="padding:0;background:transparent;border:0;">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_self">

      <div class="settings-grid">
        <div class="settings-field">
          <label class="settings-label" for="self_name">Display name</label>
          <input type="text" id="self_name" name="name" class="settings-input"
                 value="<?= e($user['name']) ?>" maxlength="100" required>
          <p class="settings-hint">This is your own admin account (<?= e($user['email']) ?>).</p>
        </div>
        <div class="settings-field">
          <label class="settings-label">Role</label>
          <input type="text" class="settings-input" value="<?= e($user['role']) ?>" disabled>
          <p class="settings-hint">Role cannot be changed from this form.</p>
        </div>
      </div>

      <div class="settings-actions" style="margin-top:1rem;">
        <button type="submit" class="settings-btn-primary">Save name</button>
      </div>
    </form>
  </section>

  <form class="log-filters" method="get">
    <div class="log-filter log-filter-grow">
      <label class="log-filter-label" for="search">Search</label>
      <input type="text" id="search" name="search" class="log-filter-input"
             value="<?= e($search) ?>" placeholder="Name or email…">
    </div>

    <div class="log-filter">
      <label class="log-filter-label" for="role">Role</label>
      <select id="role" name="role" class="log-filter-input">
        <option value="all" <?= $roleFilter === 'all' ? 'selected' : '' ?>>All roles</option>
        <option value="customer" <?= $roleFilter === 'customer' ? 'selected' : '' ?>>Customer</option>
        <option value="staff"    <?= $roleFilter === 'staff'    ? 'selected' : '' ?>>Staff</option>
        <option value="kitchen"  <?= $roleFilter === 'kitchen'  ? 'selected' : '' ?>>Kitchen</option>
        <option value="manager"  <?= $roleFilter === 'manager'  ? 'selected' : '' ?>>Manager</option>
        <option value="admin"    <?= $roleFilter === 'admin'    ? 'selected' : '' ?>>Admin</option>
      </select>
    </div>

    <div class="log-filter">
      <label class="log-filter-label" for="status">Status</label>
      <select id="status" name="status" class="log-filter-input">
        <option value="all"      <?= $statusFilter === 'all'      ? 'selected' : '' ?>>All</option>
        <option value="active"   <?= $statusFilter === 'active'   ? 'selected' : '' ?>>Active</option>
        <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
      </select>
    </div>

    <div class="log-filter-actions">
      <button type="submit" class="log-btn-primary">Filter</button>
      <a class="log-btn-ghost" href="<?= e(BASE_URL) ?>/admin/users.php">Reset</a>
    </div>
  </form>

  <?php if (empty($users)): ?>
    <div class="admin-panel">
      <div class="empty-state">
        <p>No users match those filters.</p>
      </div>
    </div>
  <?php else: ?>
    <div class="admin-table-wrap">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Name</th>
            <th>Email</th>
            <th>Role</th>
            <th>Reservations</th>
            <th>Status</th>
            <th>Joined</th>
            <th class="col-actions">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u): ?>
            <?php $isSelf = (int) $u['id'] === (int) $user['id']; ?>
            <tr class="<?= (int) $u['is_active'] ? '' : 'is-inactive' ?>">
              <td>
                <strong><?= e($u['name']) ?></strong>
                <?php if ($isSelf): ?>
                  <span class="pill pill-on" style="margin-left:.4rem;">you</span>
                <?php endif; ?>
              </td>
              <td class="muted"><?= e($u['email']) ?></td>
              <td>
                <span class="pill <?= $u['role'] === 'admin' ? 'pill-on' : '' ?>"><?= e($u['role']) ?></span>
              </td>
              <td><?= (int) $u['reservation_count'] ?></td>
              <td>
                <?php if ((int) $u['is_active']): ?>
                  <span class="pill pill-on">active</span>
                <?php else: ?>
                  <span class="pill pill-off">inactive</span>
                <?php endif; ?>
              </td>
              <td class="muted"><?= e(date('M j, Y', strtotime($u['created_at']))) ?></td>
              <td class="col-actions">
                <button type="button"
                        class="btn-row"
                        data-bs-toggle="modal"
                        data-bs-target="#resetModal"
                        data-reset
                        data-id="<?= (int) $u['id'] ?>"
                        data-name="<?= e($u['name']) ?>">
                  Reset password
                </button>

                <?php if (!$isSelf): ?>
                  <form method="post" class="inline-form" data-confirm="<?= (int) $u['is_active'] ? 'Deactivate' : 'Activate' ?> this user?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_active">
                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                    <button type="submit" class="btn-row">
                      <?= (int) $u['is_active'] ? 'Deactivate' : 'Activate' ?>
                    </button>
                  </form>
                <?php else: ?>
                  <span class="muted" style="font-size:.75rem;">—</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

</div>

<div class="modal fade" id="userModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content admin-modal">
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">

        <div class="modal-header">
          <h5 class="modal-title">New user</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>

        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label" for="name">Full name</label>
            <input type="text" class="form-control" id="name" name="name" maxlength="100" required>
          </div>

          <div class="mb-3">
            <label class="form-label" for="email">Email</label>
            <input type="email" class="form-control" id="email" name="email" maxlength="150" required>
          </div>

          <div class="row g-3">
            <div class="col-6">
              <label class="form-label" for="role">Role</label>
              <select class="form-select" id="role" name="role" required>
                <option value="staff">Staff</option>
                <option value="kitchen">Kitchen</option>
                <option value="customer">Customer</option>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label" for="password">Password</label>
              <div class="input-group">
                <input type="password" class="form-control" id="password" name="password" minlength="8" required autocomplete="new-password">
                <button class="btn-admin-ghost password-toggle" type="button" data-toggle-password="password" aria-label="Show password" title="Show password">Show</button>
              </div>
            </div>
          </div>

          <p class="modal-hint">
            Share the password with the user; they can change it from their profile.
          </p>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn-admin-ghost" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-admin-primary">Create user</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal fade" id="resetModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content admin-modal">
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="reset_password">
        <input type="hidden" name="user_id" value="" id="reset-user-id">

        <div class="modal-header">
          <h5 class="modal-title" id="resetModalLabel">Reset password</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>

        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label" for="new_password">New password</label>
            <div class="input-group">
              <input type="password" class="form-control" id="new_password" name="new_password" minlength="8" required autocomplete="new-password">
              <button class="btn-admin-ghost password-toggle" type="button" data-toggle-password="new_password" aria-label="Show password" title="Show password">Show</button>
            </div>
          </div>

          <p class="modal-hint">
            Minimum 8 characters, one letter and one number.
          </p>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn-admin-ghost" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-admin-primary">Reset</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script<?= nonce_attr() ?>>
(function () {
  'use strict';

  document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
    button.addEventListener('click', function () {
      var input = document.getElementById(button.getAttribute('data-toggle-password'));
      if (!input) return;
      var showing = input.type === 'password';
      input.type = showing ? 'text' : 'password';
      button.textContent = showing ? 'Hide' : 'Show';
      button.setAttribute('aria-label', showing ? 'Hide password' : 'Show password');
      button.setAttribute('title', showing ? 'Hide password' : 'Show password');
    });
  });


  var resetModal = document.getElementById('resetModal');
  if (resetModal) {
    resetModal.addEventListener('show.bs.modal', function (event) {
      var trigger = event.relatedTarget;
      if (!trigger) return;

      var id   = trigger.dataset.id || '';
      var name = trigger.dataset.name || '';

      document.getElementById('reset-user-id').value = id;
      document.getElementById('resetModalLabel').textContent = 'Reset password for ' + name;
    });
  }
})();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>