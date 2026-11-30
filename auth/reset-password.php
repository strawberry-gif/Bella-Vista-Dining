<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/password-recovery.php';



if (is_logged_in()) {
    redirect(BASE_URL . '/');
}

$error = '';
$code  = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();
    $code    = post('code');
    $new     = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    if (!recovery_ready()) {
        $error = 'Password recovery is not available right now. Please contact the restaurant.';
    } elseif ($code === '' || mb_strlen($code) > 40) {
        $error = 'Please enter the recovery code you were given.';
    } elseif (($pwError = recovery_password_error($new, $confirm)) !== null) {
        $error = $pwError;
    } elseif (recovery_throttled('recovery_redeem', RECOVERY_REDEEM_IP_MAX, RECOVERY_REDEEM_IP_WINDOW)) {
        $error = 'Too many attempts from this connection. Please try again in ' . RECOVERY_REDEEM_IP_WINDOW . ' minutes.';
    } else {
        recovery_throttle_hit('recovery_redeem');
        $result = recovery_redeem($code, $new);
        if ($result['ok']) {
            set_flash('success', 'Your password has been changed. You can sign in with the new password now.');
            redirect(BASE_URL . '/?auth=signin');
        }
        $error = $result['error'];
    }
}

$restaurantName  = brand_name();
$base            = '../';
$pageTitle       = 'Reset password';
$bodyClass       = 'bv-public bv-subpage bv-recover-page';
$cinematicHead   = false;
$fixedTheme      = 'light';
include __DIR__ . '/../includes/header.php';
$navHome         = false;
$publicNavActive = '';
include __DIR__ . '/../includes/public-nav.php';
?>

<main class="bv-subpage">
  <section class="bv-subhero">
    <div class="bv-wrap">
      <p class="bv-kicker">Account help</p>
      <h1>Choose a<br><em>new password.</em></h1>
      <p class="bv-subhero__lede">
        Enter the one-time recovery code an administrator gave you, then pick your new password.
      </p>
    </div>
  </section>

  <section class="bv-subsection">
    <div class="bv-wrap">
      <div class="bv-recover">
        <div class="bv-recover__card">
          <h2>Reset password</h2>
          <?php if ($error !== ''): ?>
            <p class="bv-recover__error" role="alert"><?= e($error) ?></p>
          <?php endif; ?>
          <form method="post" action="<?= e(BASE_URL) ?>/auth/reset-password.php" novalidate>
            <?= csrf_field() ?>
            <label class="bv-field">
              <span>Recovery code</span>
              <input type="text" name="code" value="<?= e($code) ?>" maxlength="40" autocomplete="off"
                     autocapitalize="characters" spellcheck="false" class="bv-recover__code" placeholder="XXXXXX-XXXXX-XXXXX" required>
              <small>Valid for <?= (int) RECOVERY_CODE_TTL_MIN ?> minutes after the administrator approved your request. It can be used once.</small>
            </label>
            <label class="bv-field">
              <span>New password</span>
              <input type="password" name="new_password" minlength="8" autocomplete="new-password" required>
              <small>At least 8 characters, one letter and one number.</small>
            </label>
            <label class="bv-field">
              <span>Confirm new password</span>
              <input type="password" name="confirm_password" minlength="8" autocomplete="new-password" required>
            </label>
            <button type="submit" class="bv-btn bv-btn--red">Change password</button>
          </form>
          <p class="bv-recover__alt">
            No code yet? <a href="<?= e(BASE_URL) ?>/auth/forgot-password.php">Request a recovery</a><br>
            <a href="<?= e(BASE_URL) ?>/?entered=1&amp;auth=signin">Back to sign in</a>
          </p>
        </div>

        <aside class="bv-recover__steps" aria-label="Good to know">
          <h2>Good to know</h2>
          <ol>
            <li><strong>Codes are private.</strong> Only enter a code an administrator gave you directly.</li>
            <li><strong>One try is enough.</strong> A code locks after <?= (int) RECOVERY_CODE_MAX_FAILS ?> wrong guesses.</li>
            <li><strong>Other devices sign out.</strong> After a reset, every older sign-in must sign in again.</li>
          </ol>
        </aside>
      </div>
    </div>
  </section>
</main>

<?php include __DIR__ . '/../includes/public-footer.php'; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
