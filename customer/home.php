  <?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/ordering.php';
require_once __DIR__ . '/../includes/messaging.php';
require_once __DIR__ . '/../includes/dash-customer.php';

if (!is_logged_in()) {
    redirect(BASE_URL . '/?auth=signin');
}
$u = current_user();
if (($u['role'] ?? '') !== 'customer') {
    redirect(BASE_URL . '/auth/login.php');
}
$userId = (int) $u['id'];


$glance = ['active' => 0, 'latest' => null, 'ready' => 0, 'balance' => 0.0, 'last_pay' => null, 'unread' => 0];
try {
    foreach (get_customer_orders($userId, 20) as $o) {
        if (in_array($o['status'], ['pending', 'preparing', 'ready'], true)) {
            $glance['active']++;
            if ($glance['latest'] === null) { $glance['latest'] = $o['status']; }   
            if ($o['status'] === 'ready') { $glance['ready']++; }
        }
    }
    $stBal = $pdo->prepare('SELECT id, status, fee_forfeited FROM reservations WHERE user_id = ? ORDER BY reservation_date DESC, reservation_time DESC LIMIT 30');
    $stBal->execute([$userId]);
    foreach ($stBal->fetchAll() as $rb) {
        $billable = !in_array($rb['status'], ['cancelled', 'rejected'], true) || (int) $rb['fee_forfeited'] === 1;
        $bill = $billable ? reservation_bill((int) $rb['id']) : null;
        if ($bill && $rb['status'] !== 'rejected') { $glance['balance'] += $bill['balance_due']; }
    }
    $stPay = $pdo->prepare("SELECT amount, method, created_at FROM payments WHERE user_id = ? AND status = 'paid' ORDER BY id DESC LIMIT 1");
    $stPay->execute([$userId]);
    $glance['last_pay'] = $stPay->fetch() ?: null;
    $glance['unread'] = (int) msg_unread_total($u);
} catch (Throwable $e) {
    error_log('customer/home glance: ' . $e->getMessage());
}

$restaurantName  = brand_name();
$restaurantPhone = get_setting('restaurant_phone', '');
$openingTime     = (string) get_setting('opening_time', '10:00');
$closingTime     = (string) get_setting('closing_time', '22:00');
$maxParty        = get_max_party_size();
$advanceDays     = get_advance_booking_days();
$cancelCut       = get_cancellation_cutoff();

$stats = [
    'upcoming' => 0,
    'visits'   => 0,
    'favorite' => '—',
];

try {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM reservations
        WHERE user_id = :uid
          AND reservation_date >= CURDATE()
          AND status IN ('pending','confirmed')
    ");
    $stmt->execute([':uid' => $userId]);
    $stats['upcoming'] = (int) $stmt->fetchColumn();
} catch (Throwable $e) {}

try {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM reservations
        WHERE user_id = :uid
          AND status = 'completed'
    ");
    $stmt->execute([':uid' => $userId]);
    $stats['visits'] = (int) $stmt->fetchColumn();
} catch (Throwable $e) {}

try {
    $stmt = $pdo->prepare("
        SELECT t.table_type, COUNT(*) AS c
        FROM reservations r
        JOIN tables t ON t.id = r.table_id
        WHERE r.user_id = :uid
        GROUP BY t.table_type
        ORDER BY c DESC
        LIMIT 1
    ");
    $stmt->execute([':uid' => $userId]);
    $row = $stmt->fetch();
    if ($row) {
        $stats['favorite'] = ucfirst($row['table_type']);
    }
} catch (Throwable $e) {}

$next = null;
try {
    $stmt = $pdo->prepare("
        SELECT r.*, t.table_number, t.table_type, t.capacity
        FROM reservations r
        LEFT JOIN tables t ON t.id = r.table_id
        WHERE r.user_id = :uid
          AND r.reservation_date >= CURDATE()
          AND r.status IN ('pending','confirmed')
        ORDER BY r.reservation_date ASC, r.reservation_time ASC
        LIMIT 1
    ");
    $stmt->execute([':uid' => $userId]);
    $next = $stmt->fetch() ?: null;
} catch (Throwable $e) {}

try {
    $stmt = $pdo->prepare("
        SELECT r.*, t.table_number, t.table_type
        FROM reservations r
        LEFT JOIN tables t ON t.id = r.table_id
        WHERE r.user_id = :uid
        ORDER BY r.reservation_date DESC, r.reservation_time DESC
        LIMIT 5
    ");
    $stmt->execute([':uid' => $userId]);
    $recent = $stmt->fetchAll();
} catch (Throwable $e) {
    $recent = [];
}

try {
    $featuredPool = $pdo->query("
        SELECT name, description, price, category, image
        FROM menu_items
        WHERE status = 'available'
        ORDER BY FIELD(category, 'Starters', 'Mains', 'Desserts', 'Drinks'), name ASC
    ")->fetchAll();
} catch (Throwable $e) {
    $featuredPool = [];
}
$featured = [];
foreach (['Starters', 'Mains', 'Desserts'] as $want) {
    foreach ($featuredPool as $candidate) {
        if (strcasecmp((string) $candidate['category'], $want) === 0) {
            $featured[] = $candidate;
            break;
        }
    }
}
foreach ($featuredPool as $candidate) {
    if (count($featured) >= 3) break;
    if (!in_array($candidate, $featured, true)) $featured[] = $candidate;
}
$featured = array_slice($featured, 0, 3);
$dishImages = [
    'starters' => 'menu/sinigang-na-hipon.jpg',
    'mains'    => 'menu/crispy-pata.jpg',
    'desserts' => 'menu/halo-halo.jpg',
    'drinks'   => 'redesign/interior-1.jpg',
];

$base           = '../';
$pageTitle      = 'Welcome back';
$extraJs        = ['js/cinematic.js'];
$bodyClass      = 'cin-body cin-dash-body';
$cinematicHead  = true;

include __DIR__ . '/../includes/header.php';
?>

<?php include __DIR__ . '/../includes/customer-cin-nav.php'; ?>
<section class="bv-home-booking-alert" id="bv-home-booking-alert" role="status" aria-live="polite" hidden>
  <div class="bv-home-booking-alert__copy">
    <span class="bv-home-booking-alert__eyebrow">Today's availability</span>
    <strong id="bv-alert-title">Checking tables&hellip;</strong>
    <span id="bv-alert-text"></span>
  </div>
  <a class="bv-home-booking-alert__button" id="bv-alert-btn" href="<?= e(BASE_URL) ?>/customer/reservation.php?date=<?= e((new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d')) ?>">Choose another date</a>
</section>

<?php mx_customer_dashboard($u, $stats, $glance, $next); ?>

<main class="dash-main mx-below">

  <section class="dash-explore" aria-label="Explore Bella Vista">
    <a class="dash-explore__card" href="<?= e(BASE_URL) ?>/about.php">
      <span class="dash-explore__label">About us</span>
      <span class="dash-explore__sub">Our story and history</span>
    </a>
    <a class="dash-explore__card" href="<?= e(BASE_URL) ?>/gallery.php">
      <span class="dash-explore__label">Gallery</span>
      <span class="dash-explore__sub">The food and the garden</span>
    </a>
    <a class="dash-explore__card" href="<?= e(BASE_URL) ?>/customer/menu.php">
      <span class="dash-explore__label">Menu</span>
      <span class="dash-explore__sub">Browse and pre-order dishes</span>
    </a>
  </section>

  <?php if ($next): ?>
    <section class="dash-next" aria-label="Next reservation">
      <div class="dash-next__inner">
        <div class="dash-next__badge">Next reservation</div>

        <div class="dash-next__grid">
          <div>
            <span class="dash-next__label">Date</span>
            <span class="dash-next__value">
              <?= e(format_date_display($next['reservation_date'])) ?>
            </span>
          </div>
          <div>
            <span class="dash-next__label">Time</span>
            <span class="dash-next__value">
              <?= e(format_time_display($next['reservation_time'])) ?>
            </span>
          </div>
          <div>
            <span class="dash-next__label">Table</span>
            <span class="dash-next__value">
              <?= e($next['table_number'] ?? '—') ?>
              <small><?= e(ucfirst($next['table_type'] ?? '')) ?></small>
            </span>
          </div>
          <div>
            <span class="dash-next__label">Guests</span>
            <span class="dash-next__value">
              <?= (int) $next['guest_count'] ?>
            </span>
          </div>
        </div>

        <div class="dash-next__actions">
          <a class="cin-btn cin-btn--solid" href="<?= e(BASE_URL) ?>/customer/reservation-details.php?id=<?= (int) $next['id'] ?>">
            Manage booking
          </a>
          <a class="cin-btn cin-btn--ghost" href="<?= e(BASE_URL) ?>/customer/reservation-details.php?id=<?= (int) $next['id'] ?>#qrcode">
            Show QR pass
          </a>
          <?php if ($cancelCut > 0): ?>
            <span class="dash-next__hint">
              Cancel or modify at least 24 hours before.
            </span>
          <?php endif; ?>
        </div>
      </div>
    </section>
  <?php endif; ?>

  <?php if (!empty($featured)): ?>
    <section class="dash-featured">
      <header class="dash-featured__head">
        <div>
          <p class="cin-section__eyebrow">Tonight's pass</p>
          <h2 class="dash-featured__title">
            A taste of the <em>season.</em>
          </h2>
        </div>
      </header>

      <div class="dash-featured__grid">
        <?php foreach ($featured as $i => $item): ?>
          <article class="dash-dish" style="--i:<?= (int) $i ?>;">
            <div class="dash-dish__thumb" data-category="<?= e(strtolower($item['category'])) ?>">
              <img src="<?= e(img_url(menu_img_rel($item['image'] ?? null, $dishImages[strtolower($item['category'])] ?? 'menu/crispy-pata.jpg'), $base)) ?>"
                   alt="<?= e($item['name']) ?>" loading="lazy" decoding="async">
            </div>
            <div class="dash-dish__body">
              <span class="dash-dish__cat"><?= e($item['category']) ?></span>
              <h3 class="dash-dish__name"><?= e($item['name']) ?></h3>
              <p class="dash-dish__desc"><?= e($item['description']) ?></p>
              <span class="dash-dish__price">
                ₱<?= number_format((float) $item['price'], 2) ?>
              </span>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

  <?php if (!empty($recent)): ?>
    <section class="dash-history">
      <header class="dash-history__head">
        <h2 class="dash-history__title">Recent activity</h2>
        <a class="dash-history__link" href="<?= e(BASE_URL) ?>/customer/reservations.php">
          See all →
        </a>
      </header>

      <ul class="dash-history__list">
        <?php foreach ($recent as $r): ?>
          <li class="dash-history__item">
            <div class="dash-history__date">
              <strong><?= e(format_date_display($r['reservation_date'])) ?></strong>
              <span><?= e(format_time_display($r['reservation_time'])) ?></span>
            </div>
            <div class="dash-history__meta">
              <span>Table <?= e($r['table_number'] ?? '—') ?></span>
              <span>·</span>
              <span><?= (int) $r['guest_count'] ?> guests</span>
            </div>
            <span class="dash-status status-<?= e($r['status']) ?>">
              <?= e(ucfirst($r['status'])) ?>
            </span>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>

  <section class="dash-contact">
    <div>
      <p class="cin-section__eyebrow">Questions?</p>
      <h2 class="dash-contact__title">
        We're a call <em>away.</em>
      </h2>
    </div>
    <div class="dash-contact__actions">
      <?php if ($restaurantPhone !== ''): ?>
        <a class="cin-btn cin-btn--solid" href="tel:<?= e($restaurantPhone) ?>">
          Call <?= e($restaurantPhone) ?>
        </a>
      <?php endif; ?>
      <a class="cin-btn cin-btn--ghost" href="<?= e(BASE_URL) ?>/customer/reservation.php">
        Book a table
      </a>
    </div>
  </section>

</main>
<script<?= nonce_attr() ?>>
(function () {
  var alertBox = document.getElementById('bv-home-booking-alert');
  if (!alertBox) return;
  alertBox.hidden = true;
  fetch('<?= e(BASE_URL) ?>/api/today-availability.php', {
    credentials: 'same-origin',
    cache: 'no-store',
    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
  })
  .then(function (response) {
    if (!response.ok) throw new Error('Availability check failed');
    return response.json();
  })
  .then(function (data) {
    if (!data || data.ok !== true) { alertBox.hidden = true; return; }
    var title = document.getElementById('bv-alert-title');
    var text  = document.getElementById('bv-alert-text');
    var btn   = document.getElementById('bv-alert-btn');
    alertBox.classList.remove('is-open', 'is-full', 'is-info');
    if (data.closed_today) {
      alertBox.classList.add('is-info');
      title.textContent = 'We are closed today';
      text.textContent = 'Bella Vista is closed on Mondays. Pick another date to reserve a table.';
      btn.textContent = 'Choose another date';
    } else if (data.no_remaining_slots) {
      alertBox.classList.add('is-info');
      title.textContent = 'No more reservation times today';
      text.textContent = 'All of today\u2019s dining times have passed. Reserve for another date.';
      btn.textContent = 'Choose another date';
    } else if (data.fully_booked === true && Number(data.checked_slots) > 0) {
      alertBox.classList.add('is-full');
      title.textContent = 'Fully booked for today';
      text.textContent = 'All remaining reservation times are booked. Choose another date to find an available table.';
      btn.textContent = 'Choose another date';
    } else {
      var t = data.next_slot_by_type || {};
      var parts = [];
      if (t.standard) parts.push(t.standard + ' standard');
      if (t.family) parts.push(t.family + ' family');
      if (t.vip) parts.push(t.vip + ' VIP');
      alertBox.classList.add('is-open');
      title.textContent = 'Tables are available today';
      text.textContent = 'Next open time: ' + data.next_slot + ' \u00B7 ' + data.next_slot_tables + ' table'
        + (Number(data.next_slot_tables) === 1 ? '' : 's') + ' free (' + parts.join(', ') + ').';
      btn.textContent = 'Reserve a table';
    }
    alertBox.hidden = false;
  })
  .catch(function () { alertBox.hidden = true; });
})();
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>