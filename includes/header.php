<?php
if (!function_exists('e')) {
    require_once __DIR__ . '/functions.php';
}

$pageTitle     = $pageTitle     ?? brand_name();
$flashes       = get_flashes();
$extraCss      = $extraCss      ?? [];
$lateCss       = $lateCss       ?? [];

$extraJs       = $extraJs       ?? [];
$bodyClass     = $bodyClass     ?? '';
$cinematicHead = $cinematicHead ?? false;

require_once __DIR__ . '/theme.php';

$fixedTheme = (isset($fixedTheme) && theme_valid($fixedTheme)) ? $fixedTheme : null;
$savedTheme = $fixedTheme ?? theme_for_request();
$initialBg  = $savedTheme === 'light' ? '#fbf7f0' : '#14110f';

$scriptPath = str_replace('\\', '/', (string) ($_SERVER['PHP_SELF'] ?? ''));
if (strpos($scriptPath, '/admin/') !== false) {
    $bvSurface = 'bv-ops bv-admin';
} elseif (strpos($scriptPath, '/manager/') !== false) {
    $bvSurface = 'bv-ops bv-admin';
} elseif (strpos($scriptPath, '/kitchen/') !== false) {
    $bvSurface = 'bv-ops bv-staff';
} elseif (strpos($scriptPath, '/staff/') !== false) {
    $bvSurface = 'bv-ops bv-staff';
} elseif (strpos($scriptPath, '/customer/') !== false) {
    $bvSurface = 'bv-app bv-customer';
} else {
    $bvSurface = 'bv-public';
}
$bodyClasses = trim(($bodyClass ?? '') . ' ' . $bvSurface . (strpos($bvSurface, 'bv-public') === false ? ' mx' : ''));
$styleCssVer = @filemtime(__DIR__ . '/../assets/css/style.css') ?: '1';
$bellaJsVer  = @filemtime(__DIR__ . '/../assets/js/bella.js') ?: '1';
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= e($savedTheme) ?>"
      style="background-color:<?= e($initialBg) ?>;color-scheme:<?= e($savedTheme) ?>;">
<head>
  <style>
    html { background-color: <?= e($initialBg) ?>; color-scheme: <?= e($savedTheme) ?>; }
    html, body { margin: 0; padding: 0; }
  </style>

  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="<?= e($initialBg) ?>">
  <script<?= nonce_attr() ?>>window.BELLAVISTA_BASE_URL = <?= json_encode(BASE_URL, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
  <meta name="format-detection" content="telephone=no">
  <?php if (function_exists('current_user') && current_user() && in_array(current_user()['role'], ['customer', 'staff', 'admin', 'manager', 'kitchen'], true)): ?>
  <meta name="bv-messages-endpoint" content="<?= e(BASE_URL) ?>/api/messages.php">
  <?php endif; ?>
  <title><?= e($pageTitle) ?> — <?= e(brand_name()) ?></title>


  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="dns-prefetch" href="https://fonts.googleapis.com">
  <link rel="dns-prefetch" href="https://fonts.gstatic.com">


  <link rel="icon" type="image/png" href="<?= e(brand_logo_url('logo-monogram.png', ($base ?? '') . 'assets/img/')) ?>">

  
  <link rel="stylesheet" id="bv-fonts" href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300..700;1,300..700&amp;family=Jost:wght@300;400;500;600&amp;display=swap" media="print">
  <script<?= nonce_attr() ?>>(function(){var l=document.getElementById("bv-fonts");if(!l)return;function on(){l.media="all";}if(l.sheet){on();}else{l.addEventListener("load",on);}})();</script>
  <noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300..700;1,300..700&amp;family=Jost:wght@300;400;500;600&amp;display=swap"></noscript>
  <link rel="stylesheet" href="<?= e($base ?? '') ?>assets/bootstrap/bootstrap.min.css">
  <link rel="stylesheet" href="<?= e($base ?? '') ?>assets/css/style.css?v=<?= e($styleCssVer) ?>">

</head>
<body class="<?= e($bodyClasses) ?>">
<?php if (function_exists('current_user') && current_user()): ?>
  <?php require_once __DIR__ . '/notifications.php'; ?>
  <?= notif_bell_html() ?>
<?php endif; ?>
<?php if ($fixedTheme === null): ?>
<button type="button" class="theme-toggle" id="theme-toggle" data-csrf="<?= e(csrf_token()) ?>"
        data-endpoint="<?= e(BASE_URL) ?>/api/theme.php" aria-pressed="<?= $savedTheme === 'light' ? 'true' : 'false' ?>"
        aria-label="Switch between dark and light mode" title="Switch between dark and light mode">
  <span class="theme-toggle-icon" aria-hidden="true"><?= $savedTheme === 'light' ? '&#9790;' : '&#9728;' ?></span>
  <span class="theme-toggle-label"><?= $savedTheme === 'light' ? 'Dark' : 'Light' ?></span>
</button>
<script src="<?= e($base ?? '') ?>assets/js/theme.js" defer></script>
<?php endif; ?>
<?php if (!empty($flashes)): ?>
  <div class="bv-flashes" role="status" aria-live="polite">
    <?php foreach ($flashes as $flash): ?>
      <div class="bv-flash bv-flash--<?= e($flash['type'] ?? 'info') ?>">
        <span><?= e($flash['message'] ?? '') ?></span>
        <button type="button" class="bv-flash__close" aria-label="Dismiss">&times;</button>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>