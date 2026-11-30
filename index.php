<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/reservation.php';

if (is_logged_in()) {
    $currentUser = current_user();
    $roleHome = [
        'customer' => '/customer/home.php',
        'staff'    => '/staff/index.php',
        'admin'    => '/admin/insights.php',
        'manager'  => '/manager/index.php',
        'kitchen'  => '/kitchen/index.php',
    ];
    redirect(BASE_URL . ($roleHome[$currentUser['role'] ?? ''] ?? '/auth/login.php'));
    exit;
}

$entered = (isset($_GET['entered']) && $_GET['entered'] === '1') || isset($_GET['auth']);

if (!$entered) {
    $queryParams = $_GET;
    $queryParams['entered'] = '1';
    $doorUrl = '?' . http_build_query($queryParams);
    $entBase = e(BASE_URL) . '/assets';
    $entVer  = (string) (@filemtime(__DIR__ . '/assets/css/entrance.css') ?: '1');
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="#080706">
        <title>Enter Bella Vista &mdash; <?= e(brand_name()) ?></title>
        <link rel="icon" type="image/png" href="<?= brand_logo_url('logo-monogram.png', $entBase . '/img/') ?>">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;1,300;1,400&amp;family=Jost:wght@300;400&amp;display=swap">
        <link rel="stylesheet" href="<?= $entBase ?>/css/entrance.css?v=<?= e($entVer) ?>">
        <script src="<?= $entBase ?>/js/entrance.js?v=<?= e($entVer) ?>"></script>
    </head>
    <body class="is-locked">
        <a href="<?= e($doorUrl) ?>" id="entrance" aria-label="Enter Bella Vista">
          <div class="scene" id="scene">
            <div class="env-bg"></div>
            <div class="wall-light" aria-hidden="true"></div>
            <div class="side-wall left"><div class="wall-recess"><div class="wall-recess-inner"></div></div><div class="pilaster p1"></div><div class="pilaster p2"></div></div>
            <div class="side-wall right"><div class="wall-recess"><div class="wall-recess-inner"></div></div><div class="pilaster p1"></div><div class="pilaster p2"></div></div>
            <div class="baseboard"></div>
            <div class="env-floor"></div>
            <div class="sconce-unit left" aria-hidden="true"><div class="sconce-halo"></div><div class="sconce-plate"></div><div class="sconce"></div></div>
            <div class="sconce-unit right" aria-hidden="true"><div class="sconce-halo"></div><div class="sconce-plate"></div><div class="sconce"></div></div>
            <div class="cornice"></div>
            <div class="door-frame">
              <div class="portal" aria-hidden="true"><div class="vous"></div><div class="jamb l"></div><div class="jamb r"></div><div class="reveal"></div></div>
              <div class="arch">
                <div class="interior"></div>
                <div class="doors" id="doors">
                  <div class="door l"><span class="panel a"></span><span class="panel b"></span><span class="handle"></span></div>
                  <div class="door r"><span class="panel a"></span><span class="panel b"></span><span class="handle"></span></div>
                </div>
                <div class="gap"></div>
                <div class="door-floor"></div>
              </div>
              <div class="threshold" aria-hidden="true"></div>
            </div>
            <div class="glow-spill"></div>
          </div>
          <canvas id="dust" aria-hidden="true"></canvas>
          <div class="vignette"></div>
          <div class="grain"></div>
          <div class="flood"></div>
          <div class="e-ui">
            <div class="e-brand"><span class="mark"><?= e(strtoupper(brand_name())) ?></span></div>
            <div class="e-bottom">
              <span class="e-sub">THE ART OF ARRIVAL</span>
              <p class="e-quote">Some experiences are worth entering slowly.</p>
            </div>
          </div>
        </a>
    </body>
    </html>
    <?php
    exit;
}

$authTab = (string) get('auth', '');
if (!in_array($authTab, ['signin', 'signup'], true)) {
    $authTab = '';
}
$isSignup = ($authTab === 'signup');

$authOldEmail      = '';
$authOldFirstName  = '';
$authOldLastName   = '';
$authOldContact    = '';
$authOldUsername   = '';
$authOldName       = '';
$authOldAgreed     = false;

if ($authTab !== '') {
    $authOldEmail     = (string) ($_SESSION['auth_old_email'] ?? '');
    $authOldFirstName = (string) ($_SESSION['auth_old_first_name'] ?? '');
    $authOldLastName  = (string) ($_SESSION['auth_old_last_name'] ?? '');
    $authOldContact   = (string) ($_SESSION['auth_old_contact'] ?? '');
    $authOldUsername  = (string) ($_SESSION['auth_old_username'] ?? '');
    $authOldName      = (string) ($_SESSION['auth_old_name'] ?? '');
    $authOldAgreed    = !empty($_SESSION['auth_old_agreed']);
    unset(
        $_SESSION['auth_old_email'], $_SESSION['auth_old_first_name'], $_SESSION['auth_old_last_name'],
        $_SESSION['auth_old_contact'], $_SESSION['auth_old_username'], $_SESSION['auth_old_name'],
        $_SESSION['auth_old_agreed']
    );
}

$restaurantName    = (string) brand_name();
$companyProfile    = require __DIR__ . '/includes/company-profile.php';
$restaurantPhone   = (string) get_setting('restaurant_phone', '');
$restaurantEmail   = (string) get_setting('restaurant_email', '');
$restaurantAddress = (string) get_setting('restaurant_address', '');

$openingTime = (string) get_setting('opening_time', '10:00');
$closingTime = (string) get_setting('closing_time', '22:00');

$maxParty    = (int) get_max_party_size();
$advanceDays = (int) get_advance_booking_days();

// Full-day availability: show a notice only when no remaining start time has a free table of any type.
require_once __DIR__ . '/includes/availability-summary.php';
$fullyBookedToday = bv_today_fully_booked();
$cancelCut   = (int) get_cancellation_cutoff();

$closedDays = get_closed_weekdays();
$dowLabels  = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
$openDays   = [];
foreach ($dowLabels as $iso => $label) {
    if (!in_array($iso, $closedDays, true)) {
        $openDays[] = $label;
    }
}

$telHref = preg_replace('/[^0-9+]/', '', $restaurantPhone);

$slug = static fn ($value): string =>
    trim((string) preg_replace('/[^a-z0-9_-]+/', '-', mb_strtolower((string) $value)), '-');

$displayTime = static fn (string $time): string =>
    format_time_display(substr($time, 0, 5) . ':00');

$formatLeadTime = static function (int $minutes): string {
    if ($minutes >= 60 && $minutes % 60 === 0) {
        $h = intdiv($minutes, 60);
        return $h . ' ' . ($h === 1 ? 'hour' : 'hours');
    }
    return $minutes . ' min';
};

$fetchRows = static function (PDO $pdo, string $sql): array {
    try {
        return $pdo->query($sql)->fetchAll();
    } catch (Throwable $e) {
        error_log('[index.php] ' . $e->getMessage());
        return [];
    }
};

$menuItems = $fetchRows($pdo, "
    SELECT name, description, price, category, image
    FROM menu_items
    WHERE status = 'available'
    ORDER BY category ASC, name ASC
");

$menuGroups = [];
foreach ($menuItems as $item) {
    $menuGroups[(string) $item['category']][] = $item;
}
$menuOrder = ['Main Courses / Specialties', 'Appetizers & Soups', 'Desserts & Drinks'];
uksort($menuGroups, static function ($a, $b) use ($menuOrder) {
    $ia = array_search($a, $menuOrder, true);
    $ib = array_search($b, $menuOrder, true);
    $ia = $ia === false ? 99 : $ia;
    $ib = $ib === false ? 99 : $ib;
    return $ia <=> $ib;
});
$menuImages = [
    'main-courses-specialties' => ['menu/crispy-pata.jpg', 'menu/beef-kare-kare.jpg', 'menu/chicken-inasal.jpg'],
    'appetizers-soups'         => ['menu/sinigang-na-hipon.jpg', 'menu/lumpiang-shanghai.jpg'],
    'desserts-drinks'          => ['menu/halo-halo.jpg', 'menu/leche-flan.jpg'],
    'starters' => ['menu/sinigang-na-hipon.jpg', 'menu/lumpiang-shanghai.jpg'],
    'mains'    => ['menu/crispy-pata.jpg', 'menu/beef-kare-kare.jpg', 'menu/chicken-inasal.jpg'],
    'desserts' => ['menu/halo-halo.jpg', 'menu/leche-flan.jpg'],
    'drinks'   => ['redesign/interior-1.jpg', 'redesign/chef.jpg'],
];
$menuFirstKey = array_key_first($menuGroups) ?? '';

$floorTables = $fetchRows($pdo, "
    SELECT id, table_number, table_type, capacity, position_x, position_y
    FROM tables
    WHERE is_active = 1
    ORDER BY table_number ASC
    LIMIT 24
");

$isoTables = [];
$seatTotal = 0;
foreach ($floorTables as $idx => $t) {
    $id       = (int) $t['id'];
    $cap      = max(1, min((int) $t['capacity'], 12));
    $seatTotal += $cap;
    $typeSlug = $slug($t['table_type']);

    if (strpos($typeSlug, 'vip') !== false)         $kind = 'vip';
    elseif (strpos($typeSlug, 'family') !== false)  $kind = 'family';
    else                                            $kind = 'standard';

    if ($kind === 'vip')         { $wk = 0.10; $dk = 0.10; }
    elseif ($kind === 'family')  { $wk = 0.07 + ceil($cap / 2) * 0.016; $dk = 0.07; }
    else                         { $wk = $dk = 0.05 + min($cap, 8) * 0.007; }

    $chairs = [];
    if ($wk > $dk + 0.0001) {
        $top = (int) ceil($cap / 2);
        $bot = (int) floor($cap / 2);
        for ($k = 0; $k < $top; $k++) $chairs[] = ['n', (($k + 0.5) / $top) * 100];
        for ($k = 0; $k < $bot; $k++) $chairs[] = ['s', (($k + 0.5) / $bot) * 100];
    } elseif ($cap <= 4) {
        foreach (array_slice(['n', 's', 'w', 'e'], 0, $cap) as $side) $chairs[] = [$side, 50];
    } else {
        $base  = intdiv($cap, 4);
        $extra = $cap % 4;
        foreach (['n', 's', 'w', 'e'] as $si => $side) {
            $n = $base + ($si < $extra ? 1 : 0);
            for ($k = 0; $k < $n; $k++) $chairs[] = [$side, (($k + 0.5) / $n) * 100];
        }
    }

    $x = (float) $t['position_x'];
    $y = (float) $t['position_y'];
    if ($x <= 0 && $y <= 0) { $x = 10 + (($id * 17) % 80); $y = 10 + (($id * 23) % 80); }   
    $x = max(0, min(100, $x));
    $y = max(0, min(100, $y));

    $isoTables[] = [
        'id'       => $id,
        'number'   => (string) $t['table_number'],
        'type'     => (string) $t['table_type'],
        'capacity' => (int) $t['capacity'],
        'kind'     => $kind,
        'x'        => 12 + $x * 0.72,
        'y'        => 26 + $y * 0.66,
        'w'        => $wk,
        'd'        => $dk,
        'chairs'   => $chairs,
    ];
}

$isoDeco = [
    ['iso-steel',  4,   2,   34, 5,   .045, 0],
    ['iso-dark',   10,  2.6, 9,  3.8, .012, .045],
    ['iso-dark',   25,  2.6, 6,  3.8, .012, .045],
    ['iso-steel',  10,  11,  22, 3.6, .040, 0],
    ['iso-bar',      46, 3,  38, 6,   .050, 0],
    ['iso-bar-dark', 46, .5, 38, 2,   .090, 0],
    ['iso-stone',  86,  14,  13, 30,  .100, 0],
];
for ($k = 0; $k < 6; $k++) {
    $isoDeco[] = [$k % 2 ? 'iso-bottle-b' : 'iso-bottle-a', 48 + $k * 6, .9, 1.4, 1.4, .030, .090];
}
foreach ([50, 57, 64, 71, 78] as $sx) {
    $isoDeco[] = ['iso-stool', $sx, 11, 2.6, 2.6, .034, 0];
}
foreach ([[42.5, 6], [3.5, 40], [95, 56], [94, 92], [3.5, 94]] as $pl) {
    $isoDeco[] = ['iso-pot',  $pl[0] - 1.2, $pl[1] - 1.2, 2.4, 2.4, .020, 0];
    $isoDeco[] = ['iso-leaf', $pl[0] - 2.2, $pl[1] - 2.2, 4.4, 4.4, .055, .020];
}

$openLabel = count($openDays) === 7 ? 'Open daily' : (count($openDays) . ' days a week');
$base          = '';
$pageTitle     = 'A table held for you';
$bodyClass     = 'bv-public bv-home';
$fixedTheme    = 'light';   
$cinematicHead = false;
$extraJs       = ['js/home.js'];
if (altcha_enabled()) {
    $extraJs[] = 'vendor/altcha/altcha.min.js';   
    $extraJs[] = 'js/altcha-register.js';
}

include __DIR__ . '/includes/header.php';
$navHome = true;
$publicNavActive = '';
include __DIR__ . '/includes/public-nav.php';
?>

<a class="bv-skip" href="#about">Skip to content</a>

<main id="bv-main">

<div class="bv-entrance" id="bv-curtain" aria-hidden="true"></div>

<header class="bv-hero" id="top">
  <div class="bv-hero__media" aria-hidden="true">
    <div class="bv-hero__mask">
      <img class="bv-hero__img"
           src="<?= e(img_url('redesign/interior-1.jpg', $base)) ?>"
           width="1600" height="1067" alt="" fetchpriority="high" decoding="async">
      <span class="bv-hero__shade"></span>
    </div>
  </div>

  <div class="bv-hero__inner">
    <h1 class="bv-hero__title" data-split="chars" aria-label="A table, held for you.">
      <span class="bv-hero__line">A table,</span>
      <span class="bv-hero__line bv-hero__line--em">held for you.</span>
    </h1>

    <p class="bv-hero__tagline" data-hero-in="1">
      Seasonal cooking, candlelit rooms, and the quiet luxury
      of an evening that is entirely yours.
    </p>
    <div class="bv-hero__actions" data-hero-in="2">
      <a class="bv-btn bv-btn--cream" href="<?= e(BASE_URL) ?>/customer/reservation.php">Reserve a table</a>
      <a class="bv-btn bv-btn--ghost" href="#about">Enter the room</a>
    </div>
  </div>

  <div class="bv-hero__plate" data-bv-depth="16" aria-hidden="true">
    <span class="bv-hero__plate-ring"></span>
    <img src="<?= e(img_url('menu/crispy-pata.jpg', $base)) ?>"
         width="1600" height="1067" alt="" decoding="async">
  </div>

  <svg class="bv-hero__sprig" data-bv-depth="26" viewBox="0 0 220 280" fill="none" aria-hidden="true">
    <path d="M28 268C58 214 96 154 152 28" stroke="#C6A36A" stroke-width="1.4"/>
    <path d="M94 150c-30-2-51-17-58-41 28-4 52 8 58 41Z" stroke="#C6A36A" stroke-width="1.2"/>
    <path d="M112 112c-18-24-18-50-3-69 20 19 23 45 3 69Z" stroke="#C6A36A" stroke-width="1.2"/>
    <path d="M128 96c27-6 48-25 52-50-28 1-49 18-52 50Z" stroke="#C6A36A" stroke-width="1.2"/>
    <path d="M151 55c-7-22 1-41 22-53 10 21 2 41-22 53Z" stroke="#C6A36A" stroke-width="1.2"/>
  </svg>

</header>

<div class="bv-strip" aria-hidden="true">
  <span>Seasonal menu</span>
  <span><?= count($floorTables) ?> tables</span>
  <span>Candlelit dining</span>
  <span><?= e($openLabel) ?></span>
</div>

<section class="bv-story" id="about">
  <div class="bv-wrap bv-story__grid">
    <div class="bv-story__text">
      <p class="bv-kicker">About us</p>
      <h2 class="bv-display" data-split="words" aria-label="A room that remembers you.">
        A room that <em>remembers you.</em>
      </h2>
      <span class="bv-draw" aria-hidden="true"></span>
      <p class="bv-lede" data-bv-reveal style="--i:1">
        <?= e(str_replace('{name}', $restaurantName, $companyProfile['intro'][0])) ?>
      </p>
      <p class="bv-lede" data-bv-reveal style="--i:2">
        <?= e(str_replace('{name}', $restaurantName, $companyProfile['intro'][1])) ?>
      </p>

      <dl class="bv-stats" data-bv-reveal style="--i:3">
        <div><dt>Tables</dt><dd data-count="<?= count($floorTables) ?>"><?= count($floorTables) ?></dd></div>
        <div><dt>Seats</dt><dd data-count="<?= (int) $seatTotal ?>"><?= (int) $seatTotal ?></dd></div>
        <div><dt>Days open</dt><dd><span data-count="<?= count($openDays) ?>"><?= count($openDays) ?></span><span style="font-size:.45em;color:var(--bv-muted)"> / 7</span></dd></div>
      </dl>

      <p class="bv-story__signature" data-bv-reveal style="--i:4">Bella Vista, the dining room</p>
      <p style="margin-top:1.4rem" data-bv-reveal style="--i:5">
        <a class="bv-link" href="<?= e(BASE_URL) ?>/about.php">More about us</a>
      </p>
    </div>

    <div class="bv-story__visual" data-bv-reveal style="--i:2">
      <span class="bv-story__frame" aria-hidden="true"></span>
      <div class="bv-story__main bv-mask" data-bv-clip="up">
        <img src="<?= e(img_url('redesign/interior-4.jpg', $base)) ?>"
                          alt="The dining room at <?= e($restaurantName) ?>, set with linen and glassware"
             width="1600" height="1067" loading="lazy" decoding="async" data-bv-parallax="9">
      </div>
      <div class="bv-story__detail bv-mask" data-bv-clip="left" style="--i:2">
        <img src="<?= e(img_url('redesign/chef.jpg', $base)) ?>"
             alt="A table spread of seasonal plates, shared in the middle"
             width="1600" height="1067" loading="lazy" decoding="async" data-bv-parallax="-7">
      </div>
    </div>
  </div>
</section>

<section class="bv-philosophy" id="story">
  <div class="bv-wrap">
    <p class="bv-kicker">Company history</p>
    <blockquote class="bv-philosophy__quote" data-bv-reveal>
      <?= e($companyProfile['history_pull']) ?>
    </blockquote>
    <span class="bv-draw bv-draw--gold" aria-hidden="true"></span>
    <p class="bv-philosophy__note" data-bv-reveal style="--i:2">
      <?= e($companyProfile['history_lead']) ?>
    </p>

    <div class="bv-principles">
      <article data-bv-reveal style="--i:0">
        <span class="bv-draw bv-draw--gold" aria-hidden="true"></span>
        <h3>Seasonal</h3>
        <p>The menu follows the market, not the calendar. What arrives
           that morning decides what leaves the pass that night.</p>
      </article>
      <article data-bv-reveal style="--i:1">
        <span class="bv-draw bv-draw--gold" aria-hidden="true"></span>
        <h3>Candlelit</h3>
        <p>Low light, linen, and a room that lets conversation lead.
           Designed for long dinners and the people around them.</p>
      </article>
      <article data-bv-reveal style="--i:2">
        <span class="bv-draw bv-draw--gold" aria-hidden="true"></span>
        <h3>Unhurried</h3>
        <p>Your table is yours for the evening. No rush, no choreography,
           just the pace you came for.</p>
      </article>
    </div>
  </div>
</section>

<section class="bv-menu" id="menu">
  <div class="bv-wrap">
    <header class="bv-menu__head">
      <div>
        <p class="bv-kicker">The menu</p>
        <h2 class="bv-display" data-bv-reveal>A taste of<br><em>the season.</em></h2>
        <p class="bv-lede" data-bv-reveal style="--i:1;color:var(--bv-muted)">
          A short look at what&rsquo;s on the pass tonight.
          The full menu changes with what the market brings.
        </p>
      </div>

      <div class="bv-menu__tabs" role="tablist" aria-label="Menu categories">
        <?php $mIdx = 0; foreach ($menuGroups as $category => $items):
            $key = $slug($category); ?>
          <button class="bv-menu__tab" type="button" role="tab"
                  id="bv-menu-tab-<?= e($key) ?>"
                  aria-controls="bv-menu-panel-<?= e($key) ?>"
                  aria-selected="<?= $mIdx === 0 ? 'true' : 'false' ?>"
                  data-bv-menu-tab="<?= e($key) ?>"><?= e($category) ?></button>
        <?php $mIdx++; endforeach; ?>
      </div>
    </header>

    <?php if (empty($menuGroups)): ?>
      <p class="bv-lede" style="color:rgba(244,233,215,.6)">The menu is being written. Please check back soon.</p>
    <?php else: ?>
      <?php $pIdx = 0; foreach ($menuGroups as $category => $items):
          $key = $slug($category);
          
          $catFallback = ($menuImages[$key] ?? ['menu/crispy-pata.jpg'])[0];
          $imgs = [];
          foreach ($items as $mi) {
              $imgs[] = menu_img_rel($mi['image'] ?? null, $catFallback);
          } ?>
        <div class="bv-menu__panel" role="tabpanel"
             id="bv-menu-panel-<?= e($key) ?>" aria-labelledby="bv-menu-tab-<?= e($key) ?>"
             data-bv-menu-panel="<?= e($key) ?>" <?= $pIdx === 0 ? '' : 'hidden' ?>>
          <div class="bv-menu__visual">
            <figure class="bv-menu__image bv-mask" style="margin:0" data-menu-stack>
              <?php foreach ((array) $imgs as $n => $img): ?>
                <img src="<?= e(img_url($img, $base)) ?>"
                     class="<?= $n === 0 ? 'is-on' : '' ?>"
                     alt="<?= $n === 0 ? e($category) . ' at ' . e($restaurantName) : '' ?>"
                     width="1200" height="1500" loading="<?= ($pIdx === 0 && $n === 0) ? 'eager' : 'lazy' ?>" decoding="async">
              <?php endforeach; ?>
              <figcaption class="bv-menu__image-label">
                <?= e($category) ?><span>From the kitchen</span>
              </figcaption>
            </figure>
          </div>

          <div>
            <ul class="bv-dishes">
              <?php foreach ($items as $i => $item): ?>
                <li class="bv-dish" data-dish="<?= (int) $i ?>">
                  <span class="bv-dish__num"><?= sprintf('%02d', $i + 1) ?></span>
                  <div>
                    <h3 class="bv-dish__name"><?= e($item['name']) ?></h3>
                    <?php if (!empty($item['description'])): ?>
                      <p class="bv-dish__desc"><?= e($item['description']) ?></p>
                    <?php endif; ?>
                  </div>
                  <span class="bv-dish__price">&#8369;<?= number_format((float) $item['price'], 0) ?></span>
                </li>
              <?php endforeach; ?>
            </ul>

            <div class="bv-menu__foot">
              <a class="bv-link" href="<?= e(BASE_URL) ?>/customer/menu.php">View the full menu</a>
            </div>
          </div>
        </div>
      <?php $pIdx++; endforeach; ?>
    <?php endif; ?>
  </div>
</section>

<section class="bv-gallery" id="gallery">
  <div class="bv-wrap">
    <header class="bv-gallery__head">
      <div>
        <p class="bv-kicker">Gallery</p>
        <h2 class="bv-display" data-bv-reveal>The room,<br><em>in moments.</em></h2>
      </div>
      <a class="bv-link" href="<?= e(BASE_URL) ?>/gallery.php">View the full gallery</a>
    </header>

    <div class="bv-gallery__grid">
      <a class="bv-gal bv-gal--a" href="<?= e(img_url('redesign/interior-2.jpg', $base)) ?>" data-lightbox data-bv-clip="up">
        <img src="<?= e(img_url('redesign/interior-2.jpg', $base)) ?>"
             alt="The main dining room, with dark timber, low light and set tables"
             width="1600" height="1067" loading="lazy" decoding="async">
        <span class="bv-gal__cap"><span>01 / The room</span><span>Evening</span></span>
      </a>
      <a class="bv-gal bv-gal--b" href="<?= e(img_url('menu/chicken-inasal.jpg', $base)) ?>" data-lightbox data-bv-clip="left" style="--i:1">
        <img src="<?= e(img_url('menu/chicken-inasal.jpg', $base)) ?>"
             alt="Grilled chicken inasal with garlic rice and calamansi"
             width="1600" height="1067" loading="lazy" decoding="async">
        <span class="bv-gal__cap"><span>02 / The table</span><span>Shared</span></span>
      </a>
      <a class="bv-gal bv-gal--c" href="<?= e(img_url('redesign/interior-3.jpg', $base)) ?>" data-lightbox data-bv-clip="right" style="--i:2">
        <img src="<?= e(img_url('redesign/interior-3.jpg', $base)) ?>"
             alt="The window tables at Bella Vista, set for service"
             width="1600" height="1067" loading="lazy" decoding="async">
        <span class="bv-gal__cap"><span>03 / The pass</span><span>Service</span></span>
      </a>
      <a class="bv-gal bv-gal--d" href="<?= e(img_url('menu/beef-kare-kare.jpg', $base)) ?>" data-lightbox data-bv-clip="left" style="--i:3">
        <img src="<?= e(img_url('menu/beef-kare-kare.jpg', $base)) ?>"
             alt="Beef kare-kare in peanut sauce with bagoong"
             width="1600" height="1067" loading="lazy" decoding="async">
        <span class="bv-gal__cap"><span>04 / The plate</span><span>Seasonal</span></span>
      </a>
      <a class="bv-gal bv-gal--e" href="<?= e(img_url('redesign/chef.jpg', $base)) ?>" data-lightbox data-bv-clip="up" style="--i:4">
        <img src="<?= e(img_url('redesign/chef.jpg', $base)) ?>"
             alt="A table of dishes being shared, seen from above"
             width="1600" height="1067" loading="lazy" decoding="async">
        <span class="bv-gal__cap"><span>05 / The ritual</span><span>Together</span></span>
      </a>
    </div>

    <div class="bv-gallery__foot">
      <a class="bv-btn bv-btn--ink" href="<?= e(BASE_URL) ?>/gallery.php">Open the gallery</a>
    </div>
  </div>
</section>

<section class="bv-floor" id="floor">
  <div class="bv-wrap">
    <header class="bv-floor__head">
      <div>
        <p class="bv-kicker">The room</p>
        <h2 class="bv-display" data-bv-reveal>Pick your table,<br><em>pick your evening.</em></h2>
        <p class="bv-lede" data-bv-reveal style="--i:1">
          Every table on our floor, exactly as you&rsquo;ll find it.
          Select one to see its size and place.
        </p>
      </div>
      <p class="bv-floor__hint" data-bv-reveal style="--i:2">
        Standard &middot; family &middot; private<br>
        Live availability after sign in
      </p>
    </header>

    <?php if (empty($isoTables)): ?>
      <p class="bv-lede">The floor plan is being prepared.</p>
    <?php else: ?>
      <div class="iso" id="bv-iso" data-bv-logged-in="<?= is_logged_in() ? '1' : '0' ?>">
        <div class="iso__viewport" role="group" aria-label="Isometric floor plan of the restaurant">
          <div class="iso__stage">
            <span class="iso-box iso-floor"><b class="t"></b><b class="f"></b><b class="l"></b></span>
            <span class="iso-wall iso-wall--a" aria-hidden="true"></span>
            <span class="iso-wall iso-wall--b" aria-hidden="true"></span>

            <span class="iso-zone iso-zone--rug"     aria-hidden="true" style="left:9%;top:24%;width:78%;height:72%"></span>
            <span class="iso-zone iso-zone--kitchen" aria-hidden="true" style="left:2%;top:1%;width:38%;height:17%"></span>
            <span class="iso-zone iso-zone--mat"     aria-hidden="true" style="left:0;top:76%;width:7%;height:12%"></span>

            <?php foreach ($isoDeco as $d):
                $dStyle = sprintf(
                    'left:%.2F%%;top:%.2F%%;width:%.2F%%;height:%.2F%%;--h:calc(var(--s) * %.3F);',
                    $d[1], $d[2], $d[3], $d[4], $d[5]
                );
                if ($d[6] > 0) {
                    $dStyle .= sprintf('transform:translateZ(calc(var(--s) * %.3F));', $d[6]);
                }
            ?>
              <span class="iso-box iso-deco <?= e($d[0]) ?>" aria-hidden="true" style="<?= e($dStyle) ?>"><b class="t"></b><b class="f"></b><b class="l"></b></span>
            <?php endforeach; ?>

            <span class="iso-tag" aria-hidden="true" style="left:21%;top:8%;--z:.085"><em>KITCHEN</em></span>
            <span class="iso-tag" aria-hidden="true" style="left:65%;top:6%;--z:.14"><em>BAR</em></span>
            <span class="iso-tag" aria-hidden="true" style="left:92.5%;top:29%;--z:.125"><em>WC</em></span>
            <span class="iso-tag" aria-hidden="true" style="left:4%;top:82%;--z:.05"><em>ENTRANCE</em></span>

            <?php foreach ($isoTables as $i => $tb):
              $tStyle = sprintf(
                  'left:%.2F%%;top:%.2F%%;--w:calc(var(--s) * %.4F);--d:calc(var(--s) * %.4F);--i:%d;',
                  $tb['x'], $tb['y'], $tb['w'], $tb['d'], (int) $i
              );
            ?>
              <div class="iso-t iso-t--<?= e($tb['kind']) ?>"
                   role="button" tabindex="0"
                   style="<?= e($tStyle) ?>"
                   data-table-id="<?= (int) $tb['id'] ?>"
                   data-table-number="<?= e($tb['number']) ?>"
                   data-table-type="<?= e($tb['type']) ?>"
                   data-table-capacity="<?= (int) $tb['capacity'] ?>"
                   aria-label="Table <?= e($tb['number']) ?>, <?= e($tb['type']) ?>, seats <?= (int) $tb['capacity'] ?>">
                <span class="iso-shadow"></span>

                <?php foreach ($tb['chairs'] as $chair):
                    $side = $chair[0];
                    $pos  = sprintf('%.1F', $chair[1]);
                    switch ($side) {
                        case 'n': $cs = "left:calc({$pos}% - var(--c) / 2);top:calc(-1 * (var(--c) + var(--g)));"; break;
                        case 's': $cs = "left:calc({$pos}% - var(--c) / 2);top:calc(100% + var(--g));"; break;
                        case 'w': $cs = "left:calc(-1 * (var(--c) + var(--g)));top:calc({$pos}% - var(--c) / 2);"; break;
                        default:  $cs = "left:calc(100% + var(--g));top:calc({$pos}% - var(--c) / 2);"; break;
                    }
                ?>
                  <span class="iso-box iso-chair iso-chair--<?= e($side) ?>" style="<?= e($cs) ?>">
                    <b class="t"></b><b class="f"></b><b class="l"></b>
                    <span class="iso-box iso-back"><b class="t"></b><b class="f"></b><b class="l"></b></span>
                  </span>
                <?php endforeach; ?>

                <span class="iso-box iso-tbl"><b class="t"></b><b class="f"></b><b class="l"></b></span>
                <span class="iso-box iso-candle"><b class="t"></b><b class="f"></b><b class="l"></b></span>
                <span class="iso-badge"><em><?= e($tb['number']) ?></em></span>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="iso-info" id="bv-iso-info" aria-live="polite">
          <p class="iso-info__hint">Select a table to see its size and place.</p>
          <div class="iso-info__card">
            <span class="iso-info__title" id="bv-iso-title"></span>
            <span class="iso-info__meta" id="bv-iso-meta"></span>
            <button type="button" class="bv-btn bv-btn--cream" id="bv-iso-cta" style="min-height:42px;padding:.6rem 1rem">Reserve this table</button>
          </div>
        </div>

        <ul class="iso-legend">
          <li>Standard</li>
          <li>Family</li>
          <li>Private</li>
        </ul>
      </div>
    <?php endif; ?>
  </div>
</section>

<section class="bv-full-booked" id="bv-full-booked" role="status" aria-live="polite"<?= $fullyBookedToday ? '' : ' hidden' ?>>
  <div class="bv-wrap bv-full-booked__inner">
    <span class="bv-full-booked__eyebrow">Reservations update</span>
    <h2>We're fully booked today.</h2>
    <p>All tables are reserved for today's remaining service. Please choose another date to find an available table.</p>
    <a class="bv-btn bv-btn--cream" href="<?= e(BASE_URL) ?>/customer/reservation.php">Choose another date</a>
  </div>
</section>


<section class="bv-reserve" id="reserve">
  <div class="bv-reserve__media" aria-hidden="true">
    <img src="<?= e(img_url('redesign/interior-2.jpg', $base)) ?>"
         width="1600" height="1067" alt="" loading="lazy" decoding="async">
  </div>
  <div class="bv-wrap bv-reserve__body">
    <h2 class="bv-reserve__title" data-split="words" aria-label="Your table is waiting.">Your table <em>is waiting.</em></h2>
    <span class="bv-draw bv-draw--gold bv-draw--center" aria-hidden="true"></span>
    <p class="bv-reserve__lede" data-bv-reveal style="--i:2">
      Choose a date, a time, and a table from our floor.
      Reserve in less than a minute.
    </p>
    <div class="bv-reserve__actions" data-bv-reveal style="--i:3">
      <a class="bv-btn bv-btn--cream" href="<?= e(BASE_URL) ?>/customer/reservation.php">Reserve your table</a>
      <a class="bv-btn bv-btn--ghost" href="#floor">See the room</a>
    </div>

    <div class="bv-reserve__meta" data-bv-reveal style="--i:4">
      <span>Open <?= e($displayTime($openingTime)) ?> &ndash; <?= e($displayTime($closingTime)) ?></span>
      <span><?= e($openLabel) ?></span>
      <span>Cancel at least 24 hours before</span>
      <?php if ($advanceDays > 0): ?><span>Booking opens <?= (int) $advanceDays ?> days ahead</span><?php endif; ?>
      <span>Max online party <?= (int) $maxParty ?></span>
    </div>
  </div>
</section>

<?php include __DIR__ . '/includes/public-footer.php'; ?>

</main>

<div class="bv-lightbox" id="bv-lightbox" role="dialog" aria-modal="true" aria-label="Gallery image" hidden>
  <button class="bv-lightbox__close" type="button" aria-label="Close image">&times;</button>
  <button class="bv-lightbox__nav bv-lightbox__nav--prev" type="button" aria-label="Previous image">&#8249;</button>
  <figure class="bv-lightbox__fig"><img alt=""><figcaption></figcaption></figure>
  <button class="bv-lightbox__nav bv-lightbox__nav--next" type="button" aria-label="Next image">&#8250;</button>
</div>

<div class="bv-auth" id="bv-auth" data-initial="<?= e($authTab) ?>" hidden>
  <div class="bv-auth__scrim" data-bv-auth-close></div>

  <aside class="bv-auth__panel" role="dialog" aria-modal="true" aria-labelledby="bv-auth-title">
    <button class="bv-auth__close" type="button" data-bv-auth-close aria-label="Close sign in">&times;</button>
    <p class="bv-auth__kicker">Reservations &amp; account</p>
    <h2 class="bv-auth__title" id="bv-auth-title">A table,<br><em>held for you.</em></h2>
    <p class="bv-auth__sub">Sign in to book, change or cancel your table.</p>

    <div class="bv-auth__tabs" role="tablist">
      <button class="bv-auth__tab <?= $isSignup ? '' : 'is-active' ?>" type="button" role="tab"
              id="bv-auth-tab-signin" data-bv-auth-tab="signin"
              aria-controls="bv-auth-panel-signin" aria-selected="<?= $isSignup ? 'false' : 'true' ?>">Sign in</button>
      <button class="bv-auth__tab <?= $isSignup ? 'is-active' : '' ?>" type="button" role="tab"
              id="bv-auth-tab-signup" data-bv-auth-tab="signup"
              aria-controls="bv-auth-panel-signup" aria-selected="<?= $isSignup ? 'true' : 'false' ?>">Create account</button>
    </div>

    <div class="bv-auth__panel-body" id="bv-auth-panel-signin" role="tabpanel"
         aria-labelledby="bv-auth-tab-signin" data-bv-auth-panel="signin" <?= $isSignup ? 'hidden' : '' ?>>
      <form method="post" action="<?= e(BASE_URL) ?>/auth/login.php" novalidate>
        <?= csrf_field() ?>
        <label class="bv-field">
          <span>Email or username</span>
          <input type="text" name="email" value="<?= e($authOldEmail) ?>" maxlength="150" autocomplete="username" required>
        </label>
        <label class="bv-field">
          <span>Password</span>
          <input type="password" name="password" autocomplete="current-password" required>
        </label>
        <p class="bv-auth__forgot"><a href="<?= e(BASE_URL) ?>/auth/forgot-password.php">Forgot password?</a></p>
        <button type="submit" class="bv-btn bv-btn--red">Sign in</button>
      </form>
      <p class="bv-auth__alt">New here?
        <button type="button" data-bv-auth-switch="signup">Create an account</button>
      </p>
    </div>

    <div class="bv-auth__panel-body" id="bv-auth-panel-signup" role="tabpanel"
         aria-labelledby="bv-auth-tab-signup" data-bv-auth-panel="signup" <?= $isSignup ? '' : 'hidden' ?>>
      <form method="post" action="<?= e(BASE_URL) ?>/auth/register.php" novalidate>
        <?= csrf_field() ?>
        <div class="bv-field-row">
          <label class="bv-field">
            <span>First name</span>
            <input type="text" name="first_name" value="<?= e($authOldFirstName) ?>" maxlength="60" autocomplete="given-name" required>
          </label>
          <label class="bv-field">
            <span>Last name</span>
            <input type="text" name="last_name" value="<?= e($authOldLastName) ?>" maxlength="60" autocomplete="family-name" required>
          </label>
        </div>
        <label class="bv-field">
          <span>Email</span>
          <input type="text" name="email" value="<?= e($authOldEmail) ?>" maxlength="150" autocomplete="email" inputmode="email" required>
        </label>
        <label class="bv-field">
          <span>Contact number</span>
          <input type="tel" name="contact_number" value="<?= e($authOldContact) ?>" maxlength="20" autocomplete="tel" placeholder="e.g. 0917 123 4567" required>
        </label>
        <label class="bv-field">
          <span>Username</span>
          <input type="text" name="username" value="<?= e($authOldUsername) ?>" minlength="3" maxlength="30" pattern="[A-Za-z0-9_]{3,30}" autocomplete="username" required>
          <small>3&ndash;30 characters: letters, numbers or underscore.</small>
        </label>
        <label class="bv-field">
          <span>Password</span>
          <input type="password" name="password" minlength="8" autocomplete="new-password" required>
          <small>At least 8 characters, one letter and one number.</small>
        </label>
        <label class="bv-field">
          <span>Confirm password</span>
          <input type="password" name="confirm_password" minlength="8" autocomplete="new-password" required>
        </label>
        <label class="bv-field">
          <span>Role</span>
          <input type="text" value="Customer" readonly disabled>
          <small>Public registration always creates a customer account.</small>
        </label>
        <label class="bv-check">
          <input type="checkbox" name="terms" value="1" <?= $authOldAgreed ? 'checked' : '' ?> required>
          <span>I agree to the <a href="<?= e(BASE_URL) ?>/terms.php" data-bv-terms-open>Terms &amp; Privacy Notice</a>.</span>
        </label>
        <?php if (altcha_enabled()): ?>
        <link rel="stylesheet" href="<?= e($base) ?>assets/vendor/altcha/altcha.css">
        <div class="bv-altcha">
          <altcha-widget data-bv-altcha challenge="<?= e(altcha_challenge_url()) ?>" name="altcha" type="checkbox" auto="off" configuration="<?= e(json_encode(['minDuration' => 0])) ?>" language="en"></altcha-widget>
        </div>
        <p class="bv-altcha__msg" data-bv-altcha-msg role="alert" hidden></p>
        <?php else: ?>
        <p class="bv-altcha__msg" role="alert">Registration is temporarily unavailable. Please try again later.<?php if (DEV_MODE): ?> (Setup: make config/ writable or set BV_ALTCHA_SECRET, see README.)<?php endif; ?></p>
        <?php endif; ?>
        <button type="submit" class="bv-btn bv-btn--red"<?= altcha_enabled() ? '' : ' disabled' ?>>Create my account</button>
      </form>
      <p class="bv-auth__alt">Already registered?
        <button type="button" data-bv-auth-switch="signin">Sign in</button>
      </p>
    </div>
  </aside>
</div>

<div class="bv-terms" id="bv-terms" role="dialog" aria-modal="true" aria-labelledby="bv-terms-title" hidden>
  <div class="bv-terms__scrim" data-bv-terms-close></div>
  <div class="bv-terms__box">
    <button class="bv-terms__close" type="button" data-bv-terms-close aria-label="Close terms">&times;</button>
    <p class="bv-auth__kicker">Legal</p>
    <h2 class="bv-auth__title" id="bv-terms-title">Terms &amp; <em>Privacy Notice</em></h2>
    <p class="bv-auth__sub">Last updated: <?= e(date('F j, Y')) ?></p>
    <div class="bv-prose bv-terms__body">
      <?php include __DIR__ . '/includes/terms-content.php'; ?>
    </div>
    <div class="bv-terms__actions">
      <button type="button" class="bv-btn bv-btn--red" data-bv-terms-agree>I agree</button>
      <button type="button" class="bv-btn bv-btn--ghost" data-bv-terms-close>Close</button>
    </div>
  </div>
</div>

<script<?= nonce_attr() ?>>
(function () {
  var box = document.getElementById('bv-full-booked');
  if (!box || !window.fetch) return;
  function check() {
    if (document.hidden) return;
    fetch('<?= e(BASE_URL) ?>/api/landing-availability.php', { cache: 'no-store', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) { if (d && d.ok === true) box.hidden = d.fully_booked !== true; })
      .catch(function () {});
  }
  setInterval(check, 30000);
  document.addEventListener('visibilitychange', check);
})();
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>