<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

require_role($profileRole);
$user = current_user();
$profileHomeUrl = BASE_URL . '/' . $profileRole . '/' . $profileHomeFile;

$errors  = [];
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = post('action');

    if ($action === 'update_name') {
        $firstName = post('first_name');
        $lastName  = post('last_name');
        $contact   = post('contact_number');

        if ($firstName === '' || mb_strlen($firstName) < 2) {
            $errors[] = 'Please enter your first name.';
        } elseif (mb_strlen($firstName) > 60) {
            $errors[] = 'First name is too long (max 60 characters).';
        }
        if ($lastName === '' || mb_strlen($lastName) < 2) {
            $errors[] = 'Please enter your last name.';
        } elseif (mb_strlen($lastName) > 60) {
            $errors[] = 'Last name is too long (max 60 characters).';
        }
        $contactClean = normalize_contact_number($contact);
        if ($contact === '' || $contactClean === '') {
            $errors[] = 'Please enter a contact number with 7 to 15 digits.';
        }

        if (empty($errors)) {
            $name = make_display_name($firstName, $lastName);
            $stmt = $pdo->prepare(
                "UPDATE users SET first_name = ?, last_name = ?, name = ?, contact_number = ? WHERE id = ?"
            );
            $stmt->execute([$firstName, $lastName, $name, $contactClean, (int) $user['id']]);

            log_activity('profile_update', 'Updated profile details', (int) $user['id']);
            set_flash('success', 'Profile updated.');
            redirect(BASE_URL . '/' . $profileRole . '/profile.php');
        }
    }

    if ($action === 'update_password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new     = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        if ($current === '') {
            $errors[] = 'Please enter your current password.';
        }
        if (strlen($new) < 8) {
            $errors[] = 'New password must be at least 8 characters.';
        }
        if (!preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
            $errors[] = 'New password must contain at least one letter and one number.';
        }
        if ($new !== $confirm) {
            $errors[] = 'New passwords do not match.';
        }
        if ($new !== '' && $new === $current) {
            $errors[] = 'New password must be different from the current one.';
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
            $stmt->execute([(int) $user['id']]);
            $hash = (string) $stmt->fetchColumn();

            if ($hash === '' || !password_verify($current, $hash)) {
                $errors[] = 'Current password is incorrect.';
            }
        }

        if (empty($errors)) {
            $newHash = password_hash($new, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$newHash, (int) $user['id']]);

            log_activity('password_change', 'Changed account password', (int) $user['id']);
            set_flash('success', 'Password changed. Please sign in again.');

            
            logout_user();
            session_start();
            redirect(BASE_URL . '/?auth=signin');
        }
    }
}

$fresh = current_user();

$base      = '../';
$pageTitle = 'My Profile';
include __DIR__ . '/header.php';
include $profileNav;
?>

<div class="detail-shell">

  <a class="detail-back" href="<?= e($profileHomeUrl) ?>">← <?= e($profileHomeLabel) ?></a>

  <article class="detail-card">

    <header class="detail-head">
      <div>
        <span class="detail-eyebrow">Account</span>
        <h1 class="detail-title">My profile</h1>
        <p class="detail-sub">Manage your name and password.</p>
      </div>
    </header>

    <?php if (!empty($errors)): ?>
      <div class="detail-banner detail-banner-danger">
        <?php foreach ($errors as $err): ?>
          <div><?= e($err) ?></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="detail-grid">

      <section class="rv-block">
        <h2 class="rv-block-title">Account details</h2>
        <dl class="rv-dl">
          <div>
            <dt>Name</dt>
            <dd><?= e($fresh['name']) ?></dd>
          </div>
          <div>
            <dt>Username</dt>
            <dd class="rv-mono"><?= e($fresh['username'] ?? '—') ?></dd>
          </div>
          <div>
            <dt>Email</dt>
            <dd class="rv-mono"><?= e($fresh['email']) ?></dd>
          </div>
          <div>
            <dt>Contact number</dt>
            <dd class="rv-mono"><?= e($fresh['contact_number'] ?? '—') ?></dd>
          </div>
          <div>
            <dt>Role</dt>
            <dd><?= e(ucfirst((string) $fresh['role'])) ?></dd>
          </div>
          <div>
            <dt>Member since</dt>
            <dd><?= e(date('M j, Y', strtotime($fresh['created_at']))) ?></dd>
          </div>
        </dl>
      </section>

      <section class="rv-block">
        <h2 class="rv-block-title">Edit details</h2>

        <form method="post" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="update_name">

          <div class="settings-field" style="margin-bottom:1rem;">
            <label class="settings-label" for="first_name">First name</label>
            <input type="text" id="first_name" name="first_name" class="settings-input"
                   value="<?= e($fresh['first_name'] ?? '') ?>" maxlength="60" required>
          </div>
          <div class="settings-field" style="margin-bottom:1rem;">
            <label class="settings-label" for="last_name">Last name</label>
            <input type="text" id="last_name" name="last_name" class="settings-input"
                   value="<?= e($fresh['last_name'] ?? '') ?>" maxlength="60" required>
          </div>
          <div class="settings-field" style="margin-bottom:1rem;">
            <label class="settings-label" for="contact_number">Contact number</label>
            <input type="tel" id="contact_number" name="contact_number" class="settings-input"
                   value="<?= e($fresh['contact_number'] ?? '') ?>" maxlength="20" required>
          </div>

          <button type="submit" class="settings-btn-primary">Save details</button>
        </form>
      </section>

      <section class="rv-block" style="grid-column:1 / -1;">
        <h2 class="rv-block-title">Change password</h2>

        <form method="post" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="update_password">

          <div class="settings-grid" style="grid-template-columns:1fr 1fr 1fr;">

            <div class="settings-field">
              <label class="settings-label" for="current_password">Current password</label>
              <input type="password" id="current_password" name="current_password"
                     class="settings-input" autocomplete="current-password" required>
            </div>

            <div class="settings-field">
              <label class="settings-label" for="new_password">New password</label>
              <input type="password" id="new_password" name="new_password"
                     class="settings-input" autocomplete="new-password"
                     minlength="8" required>
              <p class="settings-hint">At least 8 characters, one letter and one number.</p>
            </div>

            <div class="settings-field">
              <label class="settings-label" for="confirm_password">Confirm new password</label>
              <input type="password" id="confirm_password" name="confirm_password"
                     class="settings-input" autocomplete="new-password" required>
            </div>

          </div>

          <div class="settings-actions" style="margin-top:1.25rem;">
            <button type="submit" class="settings-btn-primary">Change password</button>
            <span class="settings-actions-hint">You'll be signed out after changing your password.</span>
          </div>
        </form>
      </section>

    </div>

  </article>
</div>

<?php include __DIR__ . '/footer.php'; ?>