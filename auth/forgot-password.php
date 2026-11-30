<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/password-recovery.php';



if (is_logged_in()) {
    redirect(BASE_URL . '/');
}

$state = 'form';      
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();
    $identifier = post('identifier');

    if (!recovery_ready()) {
        $error = 'Password recovery is not available right now. Please contact the restaurant.';
    } elseif ($identifier === '' || mb_strlen($identifier) > 150) {
        $error = 'Please enter your email address or username.';
    } elseif (recovery_throttled('recovery_request', RECOVERY_REQUEST_IP_MAX, RECOVERY_REQUEST_IP_WINDOW)) {
        $error = 'Too many recovery requests from this connection. Please try again in ' . RECOVERY_REQUEST_IP_WINDOW . ' minutes.';
    } else {
        recovery_throttle_hit('recovery_request');
        try {
            recovery_submit_request($identifier);
        } catch (Throwable $e) {
            error_log('[recovery] request failed: ' . $e->getMessage());
        }
        $state = 'sent';          
    }
}

$restaurantName  = brand_name();
$base            = '../';
$pageTitle       = 'Forgot password';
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
      <h1>Forgot your<br><em>password?</em></h1>
      <p class="bv-subhero__lede">
        We do not send recovery e-mails. Tell us which account is yours, and a member of the restaurant
        team will confirm it is really you before helping you choose a new password.
      </p>
    </div>
  </section>

  <section class="bv-subsection">
    <div class="bv-wrap">
      <div class="bv-recover">
        <div class="bv-recover__card">
          <?php if ($state === 'sent'): ?>
            <h2>Request received</h2>
            <p class="bv-recover__notice" role="status">
              If an account matches what you entered, a recovery request is now waiting for an administrator.
              Nothing has been changed on your account.
            </p>
            <p>
              <strong>What happens next:</strong> an administrator will check your identity in person or through a
              trusted contact already on file. When that is done you will be given a one-time recovery code that
              works for <?= (int) RECOVERY_CODE_TTL_MIN ?> minutes.
            </p>
            <div class="bv-recover__actions">
              <a class="bv-btn bv-btn--red" href="<?= e(BASE_URL) ?>/auth/reset-password.php">I have a recovery code</a>
              <a class="bv-btn bv-btn--ghost-dark" href="<?= e(BASE_URL) ?>/?entered=1&amp;auth=signin">Back to sign in</a>
            </div>
          <?php else: ?>
            <h2>Request a recovery</h2>
            <?php if ($error !== ''): ?>
              <p class="bv-recover__error" role="alert"><?= e($error) ?></p>
            <?php endif; ?>
            <form method="post" action="<?= e(BASE_URL) ?>/auth/forgot-password.php" novalidate>
              <?= csrf_field() ?>
              <label class="bv-field">
                <span>Email or username</span>
                <input type="text" name="identifier" maxlength="150" autocomplete="username" autocapitalize="none"
                       spellcheck="false" required autofocus>
                <small>The same one you use to sign in. This works for every account type.</small>
              </label>
              <button type="submit" class="bv-btn bv-btn--red">Request recovery</button>
            </form>
            <p class="bv-recover__alt">
              Already have a code? <a href="<?= e(BASE_URL) ?>/auth/reset-password.php">Reset your password</a><br>
              Remembered it? <a href="<?= e(BASE_URL) ?>/?entered=1&amp;auth=signin">Back to sign in</a>
            </p>
          <?php endif; ?>
        </div>

        <aside class="bv-recover__steps" aria-label="How recovery works">
          <h2>How it works</h2>
          <ol>
            <li><strong>You ask.</strong> Enter your email or username here.</li>
            <li><strong>We verify you.</strong> An administrator confirms your identity in person or through a trusted contact.</li>
            <li><strong>You get a code.</strong> One-time, valid for <?= (int) RECOVERY_CODE_TTL_MIN ?> minutes.</li>
            <li><strong>You choose a new password.</strong> Enter the code on the reset page.</li>
          </ol>
        </aside>
      </div>
    </div>
  </section>
</main>

<?php include __DIR__ . '/../includes/public-footer.php'; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
