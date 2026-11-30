<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';

require_role('admin');
$user = current_user();

$settingDefs = [
    'restaurant_name'                         => ['label' => 'Restaurant name',                 'type' => 'text',   'hint' => 'Shown across the customer site.'],
    'restaurant_phone'                        => ['label' => 'Phone',                           'type' => 'text',   'hint' => 'Contact number shown to customers. Leave blank until the official number is confirmed (empty values are hidden).'],
    'restaurant_email'                        => ['label' => 'Email',                           'type' => 'text',   'hint' => 'Contact email shown to customers. Leave blank until the official address is confirmed (empty values are hidden).'],
    'restaurant_address'                      => ['label' => 'Address',                         'type' => 'text',   'hint' => 'Physical address. Leave blank until the official address is confirmed (empty values are hidden).'],
    'public_base_url'                         => ['label' => 'Public site address',             'type' => 'text',   'hint' => 'Used inside printed table QR codes so phones can open them, e.g. http://192.168.1.20/Bella_Vista_Dining_System. Leave blank to use the address you are browsing from.'],
    'advance_booking_days'                    => ['label' => 'Advance booking (days)',          'type' => 'number', 'hint' => 'How far ahead customers can book.'],
    'floor_poll_interval_seconds'             => ['label' => 'Floor poll interval (sec)',       'type' => 'number', 'hint' => 'Minimum 3 seconds.'],
    'max_upcoming_reservations_per_customer'  => ['label' => 'Max upcoming reservations',       'type' => 'number', 'hint' => 'How many active reservations a customer can hold at once.'],
    'checkin_early_minutes'                   => ['label' => 'Early check-in window (min)',     'type' => 'number', 'hint' => 'How many minutes before the slot starts a customer can be checked in.'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $changed = [];
    $errors  = [];

    foreach ($settingDefs as $key => $def) {
        if (!array_key_exists($key, $_POST)) continue;

        $raw = trim((string) $_POST[$key]);
        $val = $raw;

        if ($def['type'] === 'number') {
            if (!ctype_digit($val) && !preg_match('/^-?\d+$/', $val)) {
                $errors[] = $def['label'] . ' must be a whole number.';
                continue;
            }
            $val = (string) (int) $val;

            if ($key === 'allow_custom_start_times')                                       $val = ((int) $val) === 0 ? '0' : '1';
            if ($key === 'slot_interval_minutes'                      && (int) $val < 5)  $val = '5';
            if ($key === 'reservation_duration_minutes'               && (int) $val < 15) $val = '15';
            if ($key === 'turnover_buffer_minutes'                    && (int) $val < 0)  $val = '0';
            if ($key === 'advance_booking_days'                       && (int) $val < 1)  $val = '1';
            if ($key === 'max_party_size'                             && (int) $val < 1)  $val = '1';
            if ($key === 'cancellation_cutoff_minutes'                && (int) $val < 0)  $val = '0';
            if ($key === 'floor_poll_interval_seconds'                && (int) $val < 3)  $val = '3';
            if ($key === 'max_upcoming_reservations_per_customer'     && (int) $val < 1)  $val = '1';
            if ($key === 'checkin_grace_minutes'                      && (int) $val < 0)  $val = '0';
            if ($key === 'checkin_early_minutes'                      && (int) $val < 0)  $val = '0';
        }

        if ($def['type'] === 'time') {
            if (!preg_match('/^\d{2}:\d{2}$/', $val)) {
                $errors[] = $def['label'] . ' must be HH:MM.';
                continue;
            }
        }

        if ($key === 'public_base_url' && $val !== '') {
            $val = rtrim($val, '/');
            if (!preg_match('#^https?://[A-Za-z0-9.\-]+(:\d{1,5})?(/[A-Za-z0-9._~\-/]*)?$#', $val)) {
                $errors[] = $def['label'] . ' must look like http://192.168.1.20/Bella_Vista_Dining_System';
                continue;
            }
        }

        if ($key === 'closed_days') {
            $parts = array_filter(array_map('trim', explode(',', $val)), 'strlen');
            $clean = [];
            foreach ($parts as $p) {
                if (ctype_digit($p) && (int) $p >= 1 && (int) $p <= 7) {
                    $clean[] = (int) $p;
                }
            }
            $clean = array_unique($clean);
            sort($clean);
            $val = implode(',', $clean);
        }

        $settingDefs[$key]['_clean'] = $val;
    }

    if (empty($errors)) {
        foreach ($settingDefs as $key => $def) {
            if (!isset($def['_clean'])) continue;

            $val     = $def['_clean'];
            $current = get_setting($key, '');

            if ($val !== (string) $current) {
                if (update_setting($key, $val)) {
                    $changed[] = $key;
                }
            }
        }
    }

    if (!empty($errors)) {
        set_flash('error', implode(' ', $errors));
    }
    if (!empty($changed)) {
        log_activity('settings_update', 'Updated settings: ' . implode(', ', $changed));
        set_flash('success', 'Saved ' . count($changed) . ' setting' . (count($changed) === 1 ? '' : 's') . '.');
    } elseif (empty($errors)) {
        set_flash('info', 'No changes to save.');
    }

    redirect(BASE_URL . '/admin/settings.php');
}

$settings = get_all_settings();

if (brand_setting_is_legacy()) {
    $settings['restaurant_name'] = ['setting_key' => 'restaurant_name', 'setting_value' => DEFAULT_BRAND_NAME, 'updated_at' => null];
}

$base      = '../';
$pageTitle = 'Settings';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/admin-nav.php';
?>

<div class="admin-shell">

  <header class="admin-page-head">
    <div>
      <h1>Settings</h1>
    </div>
  </header>

  <?php if (brand_setting_is_legacy()): ?>
    <div class="alert alert-warning" role="alert">
      The stored restaurant name is empty or still a legacy name. The site already displays <strong><?= e(DEFAULT_BRAND_NAME) ?></strong>,
      and the form below is pre-filled with it: press Save to store it permanently.
    </div>
  <?php endif; ?>

  <form class="settings-form" method="post">
    <?= csrf_field() ?>

    <section class="settings-section">
      <header class="settings-section-head">
        <h2>Restaurant</h2>
        <p class="settings-section-sub">Public-facing details.</p>
      </header>
      <div class="settings-grid">
        <?php foreach (['restaurant_name','restaurant_phone','restaurant_email','restaurant_address','public_base_url'] as $key): ?>
          <?php $def = $settingDefs[$key]; $val = $settings[$key]['setting_value'] ?? ''; ?>
          <div class="settings-field">
            <label class="settings-label" for="<?= e($key) ?>"><?= e($def['label']) ?></label>
            <input type="text" id="<?= e($key) ?>" name="<?= e($key) ?>" class="settings-input" value="<?= e($val) ?>">
            <p class="settings-hint"><?= e($def['hint']) ?></p>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="settings-section">
      <header class="settings-section-head">
        <h2>Official dining policy</h2>
        <p class="settings-section-sub">Fixed by the official project specification and enforced on the server. These values cannot be edited here.</p>
      </header>
      <div class="settings-grid">
        <div class="settings-field"><span class="settings-label">Operating days</span><p class="settings-hint">Tuesday to Sunday. Closed every Monday.</p></div>
        <div class="settings-field"><span class="settings-label">Operating hours</span><p class="settings-hint">10:00 AM to 10:00 PM. Reservations are 2-hour dining blocks.</p></div>
        <div class="settings-field"><span class="settings-label">Grace period</span><p class="settings-hint"><?= (int) BV_GRACE_MINUTES ?> minutes past the reserved time, then the table is released.</p></div>
        <div class="settings-field"><span class="settings-label">Cancellation</span><p class="settings-hint">At least 24 hours before. Family and VIP fees are non-refundable for same-day cancellations.</p></div>
        <div class="settings-field"><span class="settings-label">Standard table</span><p class="settings-hint">2 to 4 guests. No reservation fee. Minimum food order <?= e(peso(BV_STANDARD_MIN_ORDER)) ?>.</p></div>
        <div class="settings-field"><span class="settings-label">Family table</span><p class="settings-hint">5 to 8 guests. <?= e(peso(BV_FAMILY_FEE)) ?> consumable reservation fee.</p></div>
        <div class="settings-field"><span class="settings-label">VIP function room</span><p class="settings-hint"><?= e(peso(BV_VIP_FEE)) ?> consumable fee, up to 15 guests; <?= e(peso(BV_VIP_EXTRA_GUEST_FEE)) ?> per extra guest, maximum 20.</p></div>
      </div>
    </section>

    <section class="settings-section">
      <header class="settings-section-head">
        <h2>Reservation rules</h2>
        <p class="settings-section-sub">Booking limits enforced by the server.</p>
      </header>
      <div class="settings-grid">
        <?php foreach ([
            'advance_booking_days',
            'max_upcoming_reservations_per_customer',
            'checkin_early_minutes',
        ] as $key): ?>
          <?php $def = $settingDefs[$key]; $val = $settings[$key]['setting_value'] ?? ''; ?>
          <div class="settings-field">
            <label class="settings-label" for="<?= e($key) ?>"><?= e($def['label']) ?></label>
            <input type="number" id="<?= e($key) ?>" name="<?= e($key) ?>" class="settings-input" value="<?= e($val) ?>">
            <p class="settings-hint"><?= e($def['hint']) ?></p>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="settings-section">
      <header class="settings-section-head">
        <h2>Live floor</h2>
        <p class="settings-section-sub">Refresh timing for the staff floor plan.</p>
      </header>
      <div class="settings-grid">
        <?php foreach (['floor_poll_interval_seconds'] as $key): ?>
          <?php $def = $settingDefs[$key]; $val = $settings[$key]['setting_value'] ?? ''; ?>
          <div class="settings-field">
            <label class="settings-label" for="<?= e($key) ?>"><?= e($def['label']) ?></label>
            <input type="number" id="<?= e($key) ?>" name="<?= e($key) ?>" class="settings-input" value="<?= e($val) ?>">
            <p class="settings-hint"><?= e($def['hint']) ?></p>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <div class="settings-actions">
      <button type="submit" class="settings-btn-primary">Save changes</button>
      <span class="settings-actions-hint">Changes take effect immediately across the system.</span>
    </div>

  </form>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>