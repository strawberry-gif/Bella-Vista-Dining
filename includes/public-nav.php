<?php
$navName   = $restaurantName ?? brand_name();
$navActive = $publicNavActive ?? '';
$navHome   = $navHome ?? false;
$navPrefix = $navHome ? '' : BASE_URL . '/?entered=1';
$navLinks  = [
    'about'   => ['label' => 'About',   'href' => $navPrefix . '#about'],
    'story'   => ['label' => 'Story',   'href' => $navPrefix . '#story'],
    'menu'    => ['label' => 'Menu',    'href' => $navPrefix . '#menu'],
    'gallery' => ['label' => 'Gallery', 'href' => $navPrefix . '#gallery'],
    'floor'   => ['label' => 'The Room','href' => $navPrefix . '#floor'],
];
?>
<nav class="bv-nav<?= $navHome ? '' : ' is-solid' ?>" id="bv-nav" aria-label="Primary navigation">
  <a class="bv-nav__brand bv-logo bv-logo--lockup" href="<?= e(BASE_URL) ?>/">
    <img class="bv-logo__img bv-logo__img--monogram" src="<?= e(brand_logo_url('logo-monogram.png')) ?>" alt="" aria-hidden="true" decoding="async">
    <img class="bv-logo__img bv-logo__img--wordmark" src="<?= e(brand_logo_url('logo-wordmark.png')) ?>" alt="<?= e($navName) ?>" decoding="async">
  </a>

  <ul class="bv-nav__links" id="bv-nav-links">
    <?php foreach ($navLinks as $key => $link): ?>
      <li><a href="<?= e($link['href']) ?>" class="<?= $navActive === $key ? 'is-active' : '' ?>"><?= e($link['label']) ?></a></li>
    <?php endforeach; ?>
  </ul>

  <div class="bv-nav__actions">
    <?php if (function_exists('is_logged_in') && is_logged_in()): ?>
      <a class="bv-nav__signin" href="<?= e(BASE_URL) ?>/customer/home.php">My account</a>
    <?php else: ?>
      <a class="bv-nav__signin" href="<?= e(BASE_URL) ?>/?entered=1&auth=signin" <?= $navHome ? 'data-bv-auth-open="signin"' : '' ?>>Sign in</a>
    <?php endif; ?>
    <a class="bv-nav__cta" href="<?= e(BASE_URL) ?>/customer/reservation.php">
      <span>Reserve</span><span class="bv-nav__cta-arrow" aria-hidden="true">&#8599;</span>
    </a>
  </div>

  <button class="bv-nav__toggle" type="button" aria-expanded="false" aria-controls="bv-nav-links" aria-label="Open navigation">
    <span></span><span></span>
  </button>
</nav>