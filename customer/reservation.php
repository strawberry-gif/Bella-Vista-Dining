<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/ordering.php';
require_once __DIR__ . '/../includes/floor-iso.php';

if (!is_logged_in()) {
    $_SESSION['auth_old_email'] = '';
    redirect(BASE_URL . '/?auth=signin');
}

$u = current_user();

require_once __DIR__ . '/../includes/expire-reservations.php';
maybe_expire_overdue();   
if (($u['role'] ?? '') !== 'customer') {
    redirect(BASE_URL . '/auth/login.php');
}
$userId = (int) $u['id'];

$maxParty    = get_max_party_size();
$advanceDays = get_advance_booking_days();
$cancelCut   = get_cancellation_cutoff();
$openingTime = (string) get_setting('opening_time', '10:00');
$closingTime = (string) get_setting('closing_time', '22:00');
$closedDays  = get_closed_weekdays();

$today  = new DateTimeImmutable('today');
$minDay = $today;
$maxDay = $today->modify('+' . max(1, $advanceDays) . ' days');


$editId = ($_SERVER['REQUEST_METHOD'] === 'POST') ? (int) post('edit', '0') : (int) get('edit', '0');
$editing = null;
if ($editId > 0) {
    $editing = get_reservation_with_table($editId);
    if (!$editing || (int) $editing['user_id'] !== $userId || !can_modify_reservation($editing)) {
        set_flash('error', 'That reservation can no longer be modified online.');
        redirect(BASE_URL . '/customer/reservations.php');
    }
}
$selectedTable = $editing ? (int) $editing['table_id'] : 0;
$notesValue    = $editing ? (string) ($editing['special_requests'] ?? '') : '';

$date  = get('date', $editing ? $editing['reservation_date'] : $today->format('Y-m-d'));
$party = max(2, min($maxParty, (int) get('party', $editing ? (int) $editing['guest_count'] : 2)));
$time  = get('time', $editing ? normalize_time($editing['reservation_time']) : '');

$flash  = '';
$errors = [];

$cartRaw    = '[]';
$payMethod  = 'online_downpayment';
$payRef     = '';
$accepted   = false;
$orderNotes = '';
$menuGroups = get_menu_grouped();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_is_valid()) {
        $errors[] = 'Session expired. Please try again.';
    } else {
        $date    = (string) post('date', $date);
        $party   = (int)    post('party', $party);
        $time    = post('time_custom') !== '' ? post('time_custom') : post('time', '');
        $tableId = (int)    post('table_id', 0);
        $notes   = trim((string) post('notes', ''));
        $cartRaw    = (string) ($_POST['cart'] ?? '[]');
        $payMethod  = post('payment_method', 'onsite_cash');
        $payRef     = post('payment_reference');
        $accepted   = post('accept_terms') === '1';
        $orderNotes = post('order_notes');
        $selectedTable = $tableId;
        $notesValue    = $notes;

        try {
            $d = new DateTimeImmutable($date);
        } catch (Throwable $e) {
            $errors[] = 'Invalid date.';
            $d = null;
        }

        if ($d) {
            $iso = (int) $d->format('N');
            if ($d < $minDay) {
                $errors[] = 'Reservations cannot be made for past dates.';
            } elseif ($advanceDays > 0 && $d > $maxDay) {
                $errors[] = 'Reservations open up to ' . $advanceDays . ' days ahead.';
            } elseif (in_array($iso, $closedDays, true)) {
                $errors[] = 'We are closed on that day.';
            }
        }

        if ($party < 2 || $party > $maxParty) {
            $errors[] = 'Party size must be between 2 and ' . $maxParty . '.';
        }

        if (!is_valid_slot($date, $time)) {
            $errors[] = 'Please choose a valid time slot.';
        }

        if ($tableId <= 0) {
            $errors[] = 'Please choose a table from the floor plan.';
        }

        if (empty($errors)) {
            if ($editing) {
                $result = modify_reservation_atomic($editId, $userId, $tableId, $date, $time, $party, $notes);
            } else {
                $result = create_reservation_atomic($userId, $tableId, $date, $time, $party, $notes, [
                    'cart'              => $cartRaw,
                    'payment_method'    => $payMethod,
                    'payment_reference' => $payRef,
                    'terms_accepted'    => $accepted,
                    'order_notes'       => $orderNotes !== '' ? $orderNotes : null,
                ]);
            }

            if (!empty($result['ok'])) {
                if ($editing) {
                    log_activity('reservation_modify', 'Modified reservation #' . $editId . ' → ' . $date . ' ' . $time);
                    set_flash('success', 'Your reservation has been updated.');
                    redirect(BASE_URL . '/customer/reservation-details.php?id=' . $editId);
                }
                log_activity('reservation_create', 'Reservation #' . (int) $result['reservation_id'] . ' for ' . $date . ' ' . $time);
                set_flash('success', 'Reservation received. The restaurant will confirm it shortly.');
                redirect(BASE_URL . '/customer/reservation.php?confirmed=' . (int) $result['reservation_id']);
            }

            if (!empty($result['errors'])) {
                foreach ($result['errors'] as $msg) {
                    $errors[] = $msg;
                }
            } else {
                $errors[] = 'Could not create the reservation. Please try again.';
            }
        }
    }
}

$confirmedRef = get('confirmed', '');
$confirmedBooking = null;
if ($confirmedRef !== '') {
    try {
        $stmt = $pdo->prepare("
            SELECT r.*, t.table_number, t.table_type, t.capacity
            FROM reservations r
            LEFT JOIN tables t ON t.id = r.table_id
            WHERE r.user_id = :uid AND r.id = :id
            LIMIT 1
        ");
        $stmt->execute([
            ':uid' => $userId,
            ':id'  => (int) $confirmedRef,
        ]);
        $confirmedBooking = $stmt->fetch() ?: null;
    } catch (Throwable $e) {
        $confirmedBooking = null;
    }
}

$timeSlots = array_values(array_filter(
    get_valid_slots($date),
    static function ($slot) use ($date) {
        return !is_slot_in_past($date, $slot);
    }
));
$customTime = '';
if ($time !== '') {
    $time = normalize_time($time);
    if (!is_valid_slot($date, $time)) {
        $time = '';
    } elseif (!in_array($time, $timeSlots, true)) {
        $customTime = substr($time, 0, 5);   
    }
}
$openHm  = substr(get_opening_time(), 0, 5);
$lastHm  = minutes_to_time(time_to_minutes(get_closing_time()) - get_reservation_duration());
$lastHm  = substr($lastHm, 0, 5);

try {
    $floorTables = $pdo->query("
        SELECT id, table_number, table_type, capacity, position_x, position_y
        FROM tables
        WHERE is_active = 1
        ORDER BY table_number ASC
        LIMIT 24
    ")->fetchAll();
} catch (Throwable $e) {
    $floorTables = [];
}

$feeByType  = [];
$feeEnabled = false;
foreach (['standard', 'family', 'vip'] as $feeType) {
    $feeByType[$feeType] = calculate_reservation_fee($party, $feeType);
    if (!empty($feeByType[$feeType]['enabled'])) {
        $feeEnabled = true;
    }
}
$feeNote = static function (array $f, string $type): string {
    $parts = [];
    if ($f['base'] > 0)           $parts[] = 'base ₱' . number_format($f['base'], 2);
    if ($f['extra_fee'] > 0)      $parts[] = $f['extra_guests'] . ' extra guest' . ($f['extra_guests'] === 1 ? '' : 's') . ' ₱' . number_format($f['extra_fee'], 2);
    if ($f['type_surcharge'] > 0) $parts[] = $type . ' table ₱' . number_format($f['type_surcharge'], 2);
    return implode(' + ', $parts);
};

$bookedIds = [];
if ($date !== '' && $time !== '') {
    try {
        $start       = normalize_time($time);
        $end         = calculate_end_time($start);
        $buffer      = get_turnover_buffer();
        $endBuffered = minutes_to_time(time_to_minutes($end) + $buffer);

        $exSql = $editing ? ' AND id <> :ex ' : '';
        $stmt = $pdo->prepare("
            SELECT DISTINCT table_id FROM reservations
            WHERE reservation_date = :d
              AND status IN ('pending', 'confirmed', 'checked_in')
              {$exSql}
              AND reservation_time < :new_end_buffered
              AND :new_start < ADDTIME(reservation_end, SEC_TO_TIME(:buffer * 60))
        ");
        $stmt->execute([
            ':d'                => $date,
            ':new_start'        => $start,
            ':new_end_buffered' => $endBuffered,
            ':buffer'           => $buffer,
        ] + ($editing ? [':ex' => $editId] : []));
        $bookedIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) {
        $bookedIds = [];
    }
}

try {
    $stmt = $pdo->prepare("
        SELECT r.*, t.table_number, t.table_type
        FROM reservations r
        LEFT JOIN tables t ON t.id = r.table_id
        WHERE r.user_id = :uid
          AND r.reservation_date >= CURDATE()
          AND r.status IN ('pending','confirmed')
        ORDER BY r.reservation_date ASC, r.reservation_time ASC
        LIMIT 5
    ");
    $stmt->execute([':uid' => $userId]);
    $upcoming = $stmt->fetchAll();
} catch (Throwable $e) {
    $upcoming = [];
}

$base           = '../';
$pageTitle      = 'Reserve Your Table';
$extraJs        = ['js/cart.js', 'js/cinematic.js', 'js/reservation.js']; 
$bodyClass      = 'cin-body cin-res-body';
$cinematicHead  = true;

include __DIR__ . '/../includes/header.php';
?>

<?php include __DIR__ . '/../includes/customer-cin-nav.php'; ?>

<main class="res-main">

  <?php if ($confirmedBooking): ?>
    <section class="res-confirm">
      <div class="res-confirm__inner">
        <p class="cin-section__eyebrow">Reservation received</p>
        <h1 class="res-confirm__title">
          Your request is <em>in.</em>
        </h1>
        <p class="res-confirm__lede">
          Your table is held and the restaurant will confirm it shortly.
          Follow its status any time under <strong>My Bookings</strong>.
        </p>

        <dl class="res-confirm__facts">
          <div>
            <dt>Reference</dt>
            <dd>#<?= (int) $confirmedBooking['id'] ?></dd>
          </div>
          <div>
            <dt>Date</dt>
            <dd><?= e(format_date_display($confirmedBooking['reservation_date'])) ?></dd>
          </div>
          <div>
            <dt>Time</dt>
            <dd><?= e(format_time_display($confirmedBooking['reservation_time'])) ?></dd>
          </div>
          <div>
            <dt>Table</dt>
            <dd><?= e($confirmedBooking['table_number'] ?? '—') ?></dd>
          </div>
          <div>
            <dt>Guests</dt>
            <dd><?= (int) $confirmedBooking['guest_count'] ?></dd>
          </div>
          <?php if ((float) ($confirmedBooking['reservation_fee'] ?? 0) > 0): ?>
            <div>
              <dt>Reservation fee</dt>
              <dd>₱<?= number_format((float) $confirmedBooking['reservation_fee'], 2) ?></dd>
            </div>
          <?php endif; ?>
        </dl>

        <?php
          $confBill = reservation_bill((int) $confirmedBooking['id']);
          $confOrders = get_orders_for_reservation((int) $confirmedBooking['id']);
          $confPays = get_payments_for_reservation((int) $confirmedBooking['id']);
        ?>
        <?php if ($confBill): ?>
          <dl class="res-confirm__facts">
            <?php if ($confBill['food_subtotal'] > 0): ?><div><dt>Food pre-order</dt><dd><?= e(peso($confBill['food_subtotal'])) ?></dd></div><?php endif; ?>
            <?php if ($confBill['minimum_adjustment'] > 0): ?><div><dt>Minimum order top-up</dt><dd><?= e(peso($confBill['minimum_adjustment'])) ?></dd></div><?php endif; ?>
            <?php if ($confBill['fee_applied'] > 0): ?><div><dt>Fee applied to food</dt><dd>-<?= e(peso($confBill['fee_applied'])) ?></dd></div><?php endif; ?>
            <div><dt>Estimated total due</dt><dd><?= e(peso($confBill['total_due'])) ?></dd></div>
            <?php foreach ($confPays as $cp): ?>
              <div><dt><?= e(payment_method_label($cp['method'])) ?></dt><dd><?= e(peso((float) $cp['amount'])) ?> &middot; <?= e(payment_status_label((string) $cp['status'])) ?></dd></div>
            <?php endforeach; ?>
          </dl>
          <p class="res-confirm__note">Online payments are not paid until the restaurant verifies your reference number. Until then they show as <strong>pending verification</strong>.</p>
        <?php endif; ?>

        <div class="res-confirm__actions">
          <a class="cin-btn cin-btn--solid" href="<?= e(BASE_URL) ?>/customer/reservations.php">
            View my bookings
          </a>
          <a class="cin-btn cin-btn--ghost" href="<?= e(BASE_URL) ?>/customer/reservation.php">
            Book another table
          </a>
        </div>

        <?php if ($cancelCut > 0): ?>
          <p class="res-confirm__note">
            Cancel or modify at least 24 hours before your reservation. Your table is held for 15 minutes past the reserved time.
          </p>
        <?php endif; ?>
      </div>
    </section>

  <?php else: ?>

    <div class="res-day-alert" id="res-day-alert" role="status" aria-live="polite" hidden>
      <div class="res-day-alert__copy">
        <strong id="res-day-alert-title">Fully booked for this date</strong>
        <span id="res-day-alert-text">All remaining reservation times are fully booked. Choose another date to continue.</span>
      </div>
      <button type="button" class="res-day-alert__button" id="res-day-alert-date">Choose another date</button>
    </div>


    <section class="res-hero">
      <p class="cin-section__eyebrow"><?= $editing ? 'Modify reservation #' . (int) $editId : 'Reserve' ?></p>
      <h1 class="res-hero__title">
        Pick a table,<br><em>pick your evening.</em>
      </h1>
      <p class="res-hero__lede">
        Choose a date, a time, and a table from our floor.
        Reservations are 2-hour dining blocks. Cancel or modify at least 24 hours before your slot.
      </p>
    </section>

    <?php if (!empty($errors)): ?>
      <div class="res-alert" role="alert">
        <ul>
          <?php foreach ($errors as $err): ?>
            <li><?= e($err) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <form method="post" class="res-form" id="res-form" novalidate>
      <?= csrf_field() ?>
      <?php if ($editing): ?>
        <input type="hidden" name="edit" value="<?= (int) $editId ?>">
      <?php endif; ?>

      <div class="res-step">
        <div class="res-step__head">
          <span class="res-step__num">01</span>
          <h2 class="res-step__title">When are you dining?</h2>
        </div>

        <div class="res-step__grid">
          <label class="res-field">
            <span>Date</span>
            <input
              type="date"
              name="date"
              id="res-date"
              data-closed="<?= e(implode(',', array_map('intval', $closedDays))) ?>"
              value="<?= e($date) ?>"
              min="<?= e($minDay->format('Y-m-d')) ?>"
              <?php if ($advanceDays > 0): ?>
                max="<?= e($maxDay->format('Y-m-d')) ?>"
              <?php endif; ?>
              required>
            <small>Open up to <?= (int) $advanceDays ?> days ahead.</small>
          </label>

          <label class="res-field">
            <span>Party size</span>
            <select name="party" id="res-party" required>
              <?php for ($i = 2; $i <= $maxParty; $i++): ?>
                <option value="<?= $i ?>" <?= $i === $party ? 'selected' : '' ?>>
                  <?= $i ?> guests
                </option>
              <?php endfor; ?>
            </select>
            <small>Standard 2 to 4 &middot; Family 5 to 8 &middot; VIP room up to 15 (max <?= (int) $maxParty ?>).</small>
          </label>
        </div>

        <div class="res-step__slots">
          <span class="res-field__label">Time</span>
          <div class="res-slots" id="res-slots" role="radiogroup" aria-label="Time slot">
            <?php foreach ($timeSlots as $slot): ?>
              <label class="res-slot">
                <input
                  type="radio"
                  name="time"
                  value="<?= e($slot) ?>"
                  <?= $slot === $time && $customTime === '' ? 'checked' : '' ?>>
                <span><?= e(format_time_display($slot)) ?></span>
              </label>
            <?php endforeach; ?>
            <?php if (empty($timeSlots)): ?>
              <p class="res-step__hint">No time slots are available on this date. Please pick another day.</p>
            <?php endif; ?>
          </div>
          <label class="res-custom-time">
            <span>Choose an exact start time</span>
            <input type="time" id="res-custom-time" name="time_custom"
                   value="<?= e($customTime) ?>"
                   min="<?= e($openHm) ?>" max="<?= e($lastHm) ?>" step="60">
            <small>Any minute from <?= e(format_time_display($openHm)) ?> to <?= e(format_time_display($lastHm)) ?>. Your end time is automatically set 2 hours later.</small>
          </label>
          <div class="res-schedule-preview" aria-live="polite" id="res-schedule-preview">
            <strong>Dining period</strong>
            <span id="res-schedule-period">Choose a start time to see your 2-hour dining period.</span>
          </div>
        </div>
      </div>

      <div class="res-step">
        <div class="res-step__head">
          <span class="res-step__num">02</span>
          <h2 class="res-step__title">Choose your table.</h2>
        </div>

        <p class="res-step__hint" id="res-floor-hint">
          <?php if ($time !== ''): ?>
            Choose any available table for <?= e(format_time_display($time)) ?>.
          <?php else: ?>
            Select a date and time above to see live availability.
          <?php endif; ?>
        </p>

        <?php if (empty($floorTables)): ?>
          <div class="res-empty">Floor plan coming soon.</div>
        <?php else: ?>
          <?php
            
            $derived = [];
            if ($time !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) {
                try {
                    foreach (get_floor_plan_data((string) $date, substr(normalize_time($time), 0, 5)) as $fp) {
                        $derived[(int) $fp['id']] = (string) $fp['status'];
                    }
                } catch (Throwable $e) {
                    $derived = [];
                }
            }
            $statusWords = ['available' => 'Available', 'pending_approval' => 'Pending approval', 'reserved' => 'Reserved', 'occupied' => 'Occupied', 'cleaning' => 'Clean-up'];
            $isoTables = [];
            foreach ($floorTables as $t) {
                $tid       = (int) $t['id'];
                $type      = (string) $t['table_type'];
                $isBooked  = in_array($tid, $bookedIds, true);
                $fitsParty = guests_fit_table_type($type, $party);
                $dst       = $derived[$tid] ?? '';
                $status    = '';
                if ($time !== '') {
                    if ($isBooked) {
                        $status = $dst === 'occupied' ? 'occupied' : ($dst === 'pending_approval' ? 'pending_approval' : 'reserved');
                    } elseif (in_array($dst, ['occupied', 'cleaning'], true) && $tid !== $selectedTable) {
                        $status = $dst;
                    } else {
                        $status = 'available';
                    }
                }
                $busy       = $isBooked || in_array($status, ['occupied', 'cleaning'], true);
                $selectable = !$busy && $fitsParty;
                $tf         = $feeByType[$type] ?? $feeByType['standard'];

                $isoTables[] = [
                    'id'           => $tid,
                    'table_number' => $t['table_number'],
                    'table_type'   => $type,
                    'capacity'     => (int) $t['capacity'],
                    'position_x'   => $t['position_x'],
                    'position_y'   => $t['position_y'],
                    'status'       => $status,
                    'locked'       => $busy,
                    'small'        => !$busy && !$fitsParty,
                    'disabled'     => !$selectable,
                    'checked'      => $selectable && $selectedTable === $tid,
                    'selected'     => $selectable && $selectedTable === $tid,
                    'title'        => $t['table_number'] . ' · ' . table_type_label($type) . ' · ' . table_type_range_label($type),
                    'attrs'        => [
                        'capacity'  => (int) $t['capacity'],
                        'type'      => $type,
                        'category'  => table_type_label($type),
                        'range'     => table_type_range_label($type),
                        'status-label' => $status !== '' ? $statusWords[$status] : '',
                        'fits'      => $fitsParty ? '1' : '0',
                        'min'       => number_format(minimum_food_order($type), 2, '.', ''),
                        'fee'       => number_format((float) $tf['total'], 2, '.', ''),
                        'fee-note'  => $feeNote($tf, $type),
                    ],
                ];
            }
          ?>
          <?= floor_iso_css_link($base) ?>
          <div class="res-floor">
            <div class="fx-scroll" id="res-floor">
              <?= floor_iso_stage_html($isoTables, ['id' => 'res-fx', 'mode' => 'select', 'label' => 'Isometric floor plan: choose your table']) ?>
            </div>

            <div class="fx-info" id="fx-info" aria-live="polite" data-party="<?= (int) $party ?>">
              <p class="fx-info__hint">Select a table to see its category, seats and reservation fee.</p>
              <div class="fx-info__card">
                <span class="fx-info__title" id="fx-info-title"></span>
                <span class="fx-info__meta" id="fx-info-meta"></span>
                <span class="fx-info__status" id="fx-info-status"></span>
                <span class="fx-info__meta" id="fx-info-note"></span>
              </div>
            </div>

            <?= floor_iso_legend_html(['available', 'pending_approval', 'reserved', 'occupied', 'cleaning', 'request']) ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="res-step">
        <div class="res-step__head">
          <span class="res-step__num">03</span>
          <h2 class="res-step__title">Anything we should know?</h2>
        </div>

        <label class="res-field res-field--wide">
          <span>Notes <small>(optional)</small></span>
          <textarea
            name="notes"
            rows="3"
            maxlength="500"
            placeholder="Allergies, celebrations, seating preferences…"><?= e($notesValue) ?></textarea>
        </label>
      </div>

      <?php if (!$editing): ?>
      <div class="res-step">
        <div class="res-step__head">
          <span class="res-step__num">04</span>
          <h2 class="res-step__title">Pre-order your food.</h2>
        </div>
        <p class="res-step__hint">Optional for every table type. <strong>Standard tables have a minimum food order of <?= e(peso(BV_STANDARD_MIN_ORDER)) ?></strong>, applied when you are seated: any shortfall is added to your bill. Prices are confirmed by the restaurant system when you submit.</p>
        <?php include __DIR__ . '/../includes/menu-cart.php'; ?>
        <label class="res-field res-field--wide">
          <span>Special instructions for the kitchen <small>(optional)</small></span>
          <textarea name="order_notes" rows="2" maxlength="300" placeholder="No peanuts, serve dessert last…"><?= e($orderNotes) ?></textarea>
        </label>
      </div>

      <div class="res-step">
        <div class="res-step__head">
          <span class="res-step__num">05</span>
          <h2 class="res-step__title">How would you like to pay?</h2>
        </div>
        <div class="res-pay" role="radiogroup" aria-label="Payment option">
          <?php foreach (payment_methods() as $mKey => $mLabel): ?>
            <label class="res-pay__opt">
              <input type="radio" name="payment_method" value="<?= e($mKey) ?>" <?= $payMethod === $mKey ? 'checked' : '' ?>>
              <span><?= e($mLabel) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
        <div class="res-field res-field--wide" data-pay-ref hidden>
          <label for="pay-ref"><span>Payment reference number</span></label>
          <input type="text" id="pay-ref" name="payment_reference" maxlength="40" autocomplete="off" value="<?= e($payRef) ?>" placeholder="e.g. GC-123456789">
          <small><strong>Payment simulation:</strong> no real gateway is connected. Pay by bank or e-wallet transfer to the restaurant, enter the reference here, and the team verifies it. Your payment stays <em>pending verification</em> until then. It is never marked paid automatically.</small>
        </div>
        <div class="res-bill" data-cart-bill aria-live="polite"></div>
      </div>

      <div class="res-step">
        <div class="res-step__head">
          <span class="res-step__num">06</span>
          <h2 class="res-step__title">Terms and conditions.</h2>
        </div>
        <ul class="res-terms">
          <li><strong>Grace period:</strong> your table is held for 15 minutes past the reserved time, then released to walk-in guests.</li>
          <li><strong>Cancellation:</strong> cancel at least 24 hours before. Family and VIP reservation fees are non-refundable when cancelled on the day itself.</li>
          <li><strong>Reservation fees:</strong> Family table <?= e(peso(BV_FAMILY_FEE)) ?>; VIP room <?= e(peso(BV_VIP_FEE)) ?>. The fee is consumable against your food bill. Standard tables have no fee but a minimum food order of <?= e(peso(BV_STANDARD_MIN_ORDER)) ?>, applied when you are seated (any shortfall is added to your bill).</li>
          <li><strong>VIP extra guests:</strong> <?= e(peso(BV_VIP_EXTRA_GUEST_FEE)) ?> for each guest above 15 (maximum 20).</li>
          <li><strong>Outside food and beverages</strong> are strictly prohibited.</li>
          <li><strong>Payment:</strong> online downpayment or full payment, or cash / card on site after your meal.</li>
        </ul>
        <label class="res-check">
          <input type="checkbox" name="accept_terms" value="1" <?= $accepted ? 'checked' : '' ?> required>
          <span>I have read and agree to the <a href="<?= e(BASE_URL) ?>/terms.php" target="_blank" rel="noopener">full Terms and Conditions</a>.</span>
        </label>
      </div>
      <?php endif; ?>

      <div class="res-submit">
        <?php if ($feeEnabled): ?>
          <p class="res-fee" id="res-fee" aria-live="polite">Select a table to see the reservation fee.</p>
        <?php endif; ?>
        <button type="submit" class="cin-btn cin-btn--solid res-submit__btn">
          <?= $editing ? 'Save changes' : 'Reserve this table' ?>
        </button>
        <?php if ($editing): ?>
          <a class="cin-btn cin-btn--ghost" href="<?= e(BASE_URL) ?>/customer/reservation-details.php?id=<?= (int) $editId ?>">Keep original booking</a>
        <?php endif; ?>
        <p class="res-submit__note">
          <?php if ($cancelCut > 0): ?>
            Cancel or modify at least 24 hours before.
          <?php endif; ?>
        </p>
      </div>
    </form>

    <?php if (!empty($upcoming)): ?>
      <section class="res-upcoming">
        <h2 class="res-upcoming__title">Your upcoming bookings</h2>
        <ul class="res-upcoming__list">
          <?php foreach ($upcoming as $b): ?>
            <li class="res-upcoming__item">
              <div>
                <strong><?= e(format_date_display($b['reservation_date'])) ?></strong>
                <span><?= e(format_time_display($b['reservation_time'])) ?></span>
              </div>
              <div>
                <span>Table <?= e($b['table_number'] ?? '—') ?></span>
                <span><?= (int) $b['guest_count'] ?> guests</span>
              </div>
              <span class="res-upcoming__status status-<?= e($b['status']) ?>">
                <?= e(ucfirst($b['status'])) ?>
              </span>
            </li>
          <?php endforeach; ?>
        </ul>
        <a class="cin-btn cin-btn--ghost" href="<?= e(BASE_URL) ?>/customer/reservations.php">
          See all bookings
        </a>
      </section>
    <?php endif; ?>

  <?php endif; ?>

</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>