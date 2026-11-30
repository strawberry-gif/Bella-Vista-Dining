<?php

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/reservation-settings.php';
require_once __DIR__ . '/business-rules.php';
require_once __DIR__ . '/ordering.php';
require_once __DIR__ . '/notifications.php';


/** Parse a reservation's local date/time as restaurant-local Asia/Manila time. */
function reservation_start_timestamp(array $res): int|false {
    try {
        $dt = new DateTimeImmutable(
            (string) $res['reservation_date'] . ' ' . (string) $res['reservation_time'], 
            new DateTimeZone('Asia/Manila')
        );
        return $dt->getTimestamp();
    } catch (Throwable $e) {
        return false;
    }
}


/** Customer cancellation eligibility: Pending/Confirmed and at least 24 hours before start. */
function can_cancel_reservation(array $res, ?int $now = null): bool {
    $status = strtolower(trim((string) ($res['status'] ?? '')));
    if (!in_array($status, ['pending', 'confirmed'], true)) return false;
    $slotTs = reservation_start_timestamp($res);
    if ($slotTs === false) return false;
    $now = $now ?? time();
    return ($slotTs - (get_cancellation_cutoff() * 60)) >= $now;
}


function payment_reference_in_use(PDO $pdo, string $reference, bool $lock): bool {
    $sql = "SELECT id FROM payments WHERE reference = ? AND method IN ('online_downpayment','online_full')
            AND status IN ('pending_verification','paid','refund_due','refunded') LIMIT 1" . ($lock ? ' FOR UPDATE' : '');
    $st = $pdo->prepare($sql);
    $st->execute([$reference]);
    return $st->fetchColumn() !== false;
}


final class BvNamedLock {
    private $pdo; private $name;
    public function __construct(PDO $pdo, string $name) { $this->pdo = $pdo; $this->name = $name; }
    public function __destruct() {
        try { $this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$this->name]); } catch (Throwable $e) {  }
    }
}
function bv_named_lock(string $name, int $timeoutSeconds): ?BvNamedLock {
    global $pdo;
    $st = $pdo->prepare('SELECT GET_LOCK(?, ?)');
    $st->execute([$name, $timeoutSeconds]);
    return ((int) $st->fetchColumn() === 1) ? new BvNamedLock($pdo, $name) : null;
}

function is_restaurant_open_on(string $date): bool {
    $ts = strtotime($date);
    if ($ts === false) return false;
    $iso = (int) date('N', $ts);
    return !in_array($iso, get_closed_weekdays(), true);
}

function is_slot_in_past(string $date, string $time): bool {
    $dt = $date . ' ' . normalize_time($time);
    $ts = strtotime($dt);
    return $ts !== false && $ts < time();
}

function validate_reservation_date(string $date): ?string {
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)
        || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        return 'Invalid date.';
    }

    $ts = strtotime($date);
    if ($ts === false) return 'Invalid date.';

    $today   = strtotime(date('Y-m-d'));
    $maxDate = strtotime('+' . get_advance_booking_days() . ' days', $today);

    if ($ts < $today) {
        return 'You cannot book a date in the past.';
    }
    if ($ts > $maxDate) {
        return 'You can only book up to ' . get_advance_booking_days() . ' days in advance.';
    }
    if (!is_restaurant_open_on($date)) {
        return 'We are closed on that day. Please pick another date.';
    }
    return null;
}

function validate_guest_count(int $guests): ?string {
    if ($guests < 2) {
        return 'Reservations are for 2 to ' . get_max_party_size() . ' guests.';
    }
    if ($guests > get_max_party_size()) {
        return 'For parties larger than ' . get_max_party_size() . ', please contact us directly.';
    }
    return null;
}

function get_valid_slots(string $date): array {
    if (!is_restaurant_open_on($date)) return [];

    $openMin  = time_to_minutes(get_opening_time());
    $closeMin = time_to_minutes(get_closing_time());
    $duration = get_reservation_duration();
    $interval = get_slot_interval();

    $slots = [];
    for ($m = $openMin; $m + $duration <= $closeMin; $m += $interval) {
        $slots[] = minutes_to_time($m);
    }
    return $slots;
}

function is_valid_slot(string $date, string $time): bool {
    
    $raw = trim($time);
    if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::00)?$/', $raw)) return false;
    $t = normalize_time($raw);
    if (!is_restaurant_open_on($date) || is_slot_in_past($date, $t)) return false;

    $startMinute = time_to_minutes($t);
    $endMinute = $startMinute + get_reservation_duration();
    return $startMinute >= time_to_minutes(get_opening_time())
        && $endMinute <= time_to_minutes(get_closing_time());
}

function calculate_end_time(string $startTime): string {
    $start = time_to_minutes(normalize_time($startTime));
    return minutes_to_time($start + get_reservation_duration());
}


function table_physical_status_allows_slot(PDO $db, int $tableId, string $date, string $startTime): bool {
    if ($date !== date('Y-m-d')) return true;

    $st = $db->prepare("SELECT status FROM tables WHERE id = ? AND is_active = 1");
    $st->execute([$tableId]);
    $status = $st->fetchColumn();
    if ($status === false) return false;
    if (!in_array((string) $status, ['occupied', 'cleaning'], true)) return true;

    $wantedStatus = $status === 'occupied' ? 'checked_in' : 'completed';
    $latest = $db->prepare("SELECT reservation_end FROM reservations WHERE table_id = ? AND reservation_date = ? AND status = ? ORDER BY reservation_end DESC, id DESC LIMIT 1");
    $latest->execute([$tableId, $date, $wantedStatus]);
    $end = $latest->fetchColumn();
    if (!$end) return false; 

    $releaseMinute = time_to_minutes(normalize_time((string) $end)) + get_turnover_buffer();
    return time_to_minutes(normalize_time($startTime)) >= $releaseMinute;
}

function get_available_tables(string $date, string $time, int $guests, ?string $typeFilter = null, ?int $excludeReservationId = null): array {
    global $pdo;

    $start       = normalize_time($time);
    $end         = calculate_end_time($start);
    $buffer      = get_turnover_buffer();
    $endBuffered = minutes_to_time(time_to_minutes($end) + $buffer);

    $sql = "
        SELECT t.id, t.table_number, t.table_type, t.capacity, t.status,
               t.position_x, t.position_y
        FROM tables t
        WHERE t.is_active = 1
          AND t.capacity >= :guests
    ";

    $params = [':guests' => $guests];

    if ($typeFilter !== null && in_array($typeFilter, ['standard', 'family', 'vip'], true)) {
        $sql .= " AND t.table_type = :type ";
        $params[':type'] = $typeFilter;
    }

    $excludeSql = '';
    if ($excludeReservationId !== null) {
        $excludeSql = ' AND r.id <> :exclude_id ';
        $params[':exclude_id'] = $excludeReservationId;
    }

    $sql .= "
          AND NOT EXISTS (
              SELECT 1 FROM reservations r
              WHERE r.table_id = t.id
                AND r.reservation_date = :date
                AND r.status IN ('pending', 'confirmed', 'checked_in')
                {$excludeSql}
                AND r.reservation_time < :new_end_buffered
                AND :new_start < ADDTIME(r.reservation_end, SEC_TO_TIME(:buffer * 60))
          )
        ORDER BY t.capacity ASC, t.table_number ASC
    ";

    $params[':date']             = $date;
    $params[':new_start']        = $start;
    $params[':new_end_buffered'] = $endBuffered;
    $params[':buffer']           = $buffer;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = array_filter($stmt->fetchAll(), static function ($t) use ($guests, $date, $start) {
        return guests_fit_table_type((string) $t['table_type'], $guests)
            && table_physical_status_allows_slot($GLOBALS['pdo'], (int) $t['id'], $date, $start);
    });
    return array_values($rows);
}

function is_table_available(int $tableId, string $date, string $time): bool {
    global $pdo;

    if (!table_physical_status_allows_slot($pdo, $tableId, $date, $time)) {
        return false;
    }

    $start       = normalize_time($time);
    $end         = calculate_end_time($start);
    $buffer      = get_turnover_buffer();
    $endBuffered = minutes_to_time(time_to_minutes($end) + $buffer);

    $stmt = $pdo->prepare("
        SELECT 1 FROM reservations
        WHERE table_id = :table_id
          AND reservation_date = :date
          AND status IN ('pending', 'confirmed', 'checked_in')
          AND reservation_time < :new_end_buffered
          AND :new_start < ADDTIME(reservation_end, SEC_TO_TIME(:buffer * 60))
        LIMIT 1
    ");

    $stmt->execute([
        ':table_id'         => $tableId,
        ':date'             => $date,
        ':new_start'        => $start,
        ':new_end_buffered' => $endBuffered,
        ':buffer'           => $buffer,
    ]);

    return !$stmt->fetch();
}

function validate_reservation_request(string $date, string $time, int $guests): array {
    $errors = [];

    $dateErr = validate_reservation_date($date);
    if ($dateErr) $errors['date'] = $dateErr;

    $guestErr = validate_guest_count($guests);
    if ($guestErr) $errors['guests'] = $guestErr;

    if (empty($errors)) {
        if (!is_valid_slot($date, $time)) {
            $errors['time'] = 'That time slot is not available.';
        }
    }

    return $errors;
}

function format_time_display(string $time): string {
    $ts = strtotime('1970-01-01 ' . normalize_time($time));
    return $ts !== false ? date('g:i A', $ts) : $time;
}

function format_date_display(string $date): string {
    $ts = strtotime($date);
    return $ts !== false ? date('D, M j, Y', $ts) : $date;
}

function create_reservation_atomic(int $userId, int $tableId, string $date, string $time, int $guests, ?string $notes = null, array $opts = []): array {
    global $pdo;

    $errors = validate_reservation_request($date, $time, $guests);

    
    if (empty($opts['terms_accepted'])) {
        $errors['terms'] = 'Please read and accept the Terms and Conditions to continue.';
    }

    
    $built = build_order_lines($opts['cart'] ?? []);
    if (!$built['ok']) {
        $errors['cart'] = implode(' ', $built['errors']);
    }

    
    $method = (string) ($opts['payment_method'] ?? 'onsite_cash');
    if (!array_key_exists($method, payment_methods())) {
        $errors['payment'] = 'Please choose a payment option.';
    }
    $payRef = trim((string) ($opts['payment_reference'] ?? ''));
    if (empty($errors['payment']) && is_online_method($method) && !preg_match('/^[A-Za-z0-9\-]{6,40}$/', $payRef)) {
        $errors['payment_reference'] = 'Enter the payment reference number (6 to 40 letters, numbers or dashes) for online payment.';
    }
    
    
    if (empty($errors['payment']) && empty($errors['payment_reference']) && is_online_method($method) && preg_match('/^(RF|POS)-/i', $payRef)) {
        $errors['payment_reference'] = 'That reference format is reserved. Enter the reference number from your bank or e-wallet receipt.';
    }
    
    
    if (empty($errors['payment']) && empty($errors['payment_reference']) && is_online_method($method)
        && payment_reference_in_use($pdo, $payRef, false)) {
        $errors['payment_reference'] = 'That payment reference has already been submitted. Check the number, or choose another payment option.';
    }

    if (!empty($errors)) {
        return ['ok' => false, 'errors' => $errors];
    }

    $start       = normalize_time($time);
    $end         = calculate_end_time($start);
    $buffer      = get_turnover_buffer();
    $endBuffered = minutes_to_time(time_to_minutes($end) + $buffer);
    $limit       = get_max_upcoming_reservations();

    $notes = $notes !== null ? mb_substr(trim($notes), 0, 500) : null;
    if ($notes === '') {
        $notes = null;
    }

    
    
    $refLock = null;
    if (is_online_method($method)) {
        $refLock = bv_named_lock('bv_payref_' . md5(strtolower($payRef)), 8);
        if ($refLock === null) {
            return ['ok' => false, 'errors' => ['payment_reference' => 'Another submission with this reference is in progress. Please wait a moment and try again.']];
        }
    }

    $pdo->beginTransaction();

    try {
        
        if (is_online_method($method) && payment_reference_in_use($pdo, $payRef, true)) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['payment_reference' => 'That payment reference has already been submitted. Check the number, or choose another payment option.']];
        }

        $stmt = $pdo->prepare(
            "SELECT id, table_number, capacity, table_type, is_active, status FROM tables WHERE id = ? FOR UPDATE"
        );
        $stmt->execute([$tableId]);
        $table = $stmt->fetch();

        if (!$table) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['table' => 'Table not found.']];
        }
        if ((int) $table['is_active'] !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['table' => 'That table is not available for booking.']];
        }
        
        if (!table_physical_status_allows_slot($pdo, $tableId, $date, $start)) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['table' => 'That table is occupied or being cleaned during the requested time. Please choose a later slot or ask staff to release the table once it is ready.']];
        }
        if ((int) $table['capacity'] < $guests) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['table' => 'That table cannot seat ' . $guests . ' guests.']];
        }

        $rangeErr = guest_range_error((string) $table['table_type'], $guests);
        if ($rangeErr) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['table' => $rangeErr]];
        }

        $fee = calculate_reservation_fee($guests, $table['table_type'] ?? 'standard');

        
        
        

        
        
        $lockUser = $pdo->prepare("SELECT id FROM users WHERE id = ? FOR UPDATE");
        $lockUser->execute([$userId]);

        $limitStmt = $pdo->prepare("
            SELECT COUNT(*) FROM reservations
            WHERE user_id = :user_id
              AND status IN ('pending', 'confirmed', 'checked_in')
              AND CONCAT(reservation_date, ' ', reservation_end) > NOW()
        ");
        $limitStmt->execute([':user_id' => $userId]);
        $upcoming = (int) $limitStmt->fetchColumn();

        if ($upcoming >= $limit) {
            $pdo->rollBack();
            return [
                'ok' => false,
                'errors' => [
                    'general' => 'You already have ' . $upcoming . ' upcoming reservation'
                               . ($upcoming === 1 ? '' : 's') . '. '
                               . 'The maximum is ' . $limit . '. '
                               . 'Please cancel one before booking another.'
                ]
            ];
        }

        $overlapSql = "
            SELECT id FROM reservations
            WHERE table_id = :table_id
              AND reservation_date = :date
              AND status IN ('pending', 'confirmed', 'checked_in')
              AND reservation_time < :new_end_buffered
              AND :new_start < ADDTIME(reservation_end, SEC_TO_TIME(:buffer * 60))
            LIMIT 1
            FOR UPDATE
        ";
        $stmt = $pdo->prepare($overlapSql);
        $stmt->execute([
            ':table_id'         => $tableId,
            ':date'             => $date,
            ':new_start'        => $start,
            ':new_end_buffered' => $endBuffered,
            ':buffer'           => $buffer,
        ]);

        if ($stmt->fetch()) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['table' => 'Sorry, that table was just reserved for this time. Please pick another.']];
        }

        $qr = bin2hex(random_bytes(16));

        $ins = $pdo->prepare("
            INSERT INTO reservations
                (user_id, table_id, reservation_date, reservation_time, reservation_end,
                 guest_count, reservation_fee, special_requests, status, qr_code,
                 payment_method, terms_accepted_at)
            VALUES
                (:user_id, :table_id, :date, :time, :end, :guests, :fee, :notes, 'pending', :qr,
                 :pmethod, NOW())
        ");
        $ins->execute([
            ':user_id'  => $userId,
            ':table_id' => $tableId,
            ':date'     => $date,
            ':time'     => $start,
            ':end'      => $end,
            ':guests'   => $guests,
            ':fee'      => $fee['total'],
            ':notes'    => $notes,
            ':qr'       => $qr,
            ':pmethod'  => $method,
        ]);

        $reservationId = (int) $pdo->lastInsertId();

        $orderId = null;
        if (!empty($built['lines'])) {
            $orderId = create_order_tx($pdo, $reservationId, $userId, $built['lines'], $opts['order_notes'] ?? null);
        }

        $bill = compute_bill_amounts((string) $table['table_type'], (float) $built['subtotal'], (float) $fee['total'], 0.0);
        $payAmount = payment_amount_for_method($method, (float) $bill['total_due']);
        $paymentId = 0;
        if ($payAmount > 0) {
            $paymentId = create_payment_tx($pdo, $reservationId, $userId, $method, $payAmount, is_online_method($method) ? $payRef : null);
        }

        $log = $pdo->prepare("
            INSERT INTO reservation_logs (reservation_id, action, performed_by, notes)
            VALUES (?, 'created', ?, ?)
        ");
        $log->execute([
            $reservationId,
            $userId,
            'Reservation created via customer booking (status: pending)',
        ]);

        $pdo->commit();

        
        $notifRes = array_merge($table, [
            'id'               => $reservationId,
            'user_id'          => $userId,
            'reservation_date' => $date,
            'reservation_time' => $start,
            'guest_count'      => $guests,
        ]);
        notify_reservation_event($notifRes, 'created', 'Awaiting confirmation');
        if ($paymentId > 0 && is_online_method($method)) {
            notify_roles(
                ['admin', 'manager'],
                'payment_pending',
                'Payment awaiting verification — #' . $reservationId,
                format_date_display($date) . ' ' . format_time_display($start) . ' · Table ' . $table['table_number']
                    . ' · ' . peso((float) $payAmount) . ' ' . payment_method_label($method),
                BASE_URL . '/admin/payments.php?status=pending_verification',
                'payment', $paymentId,
                'payment_pending:' . $paymentId
            );
        }
        if ($orderId !== null) {
            notify_roles(
                ['kitchen'],
                'order_created',
                'New pre-order — #' . $orderId,
                'Table ' . $table['table_number'] . ' · Res #' . $reservationId . ' · ' . format_time_display($start),
                BASE_URL . '/kitchen/index.php',
                'order', (int) $orderId,
                'order_created:' . (int) $orderId
            );
        }

        return [
            'ok'             => true,
            'reservation_id' => $reservationId,
            'order_id'       => $orderId,
            'bill'           => $bill,
            'qr_code'        => $qr,
            'table'          => $table,
            'start'          => $start,
            'end'            => $end,
            'fee'            => $fee,
        ];

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        
        if ($e instanceof PDOException && (string) $e->getCode() === '23000' && strpos($e->getMessage(), 'active_online_reference') !== false) {
            return ['ok' => false, 'errors' => ['payment_reference' => 'That payment reference has already been submitted. Check the number, or choose another payment option.']];
        }
        error_log('create_reservation_atomic failed: ' . $e->getMessage());

        return [
            'ok'     => false,
            'errors' => ['general' => 'Could not save the reservation. Please try again.'],
        ];
    }
}

function next_available_date(): string {
    $today = strtotime(date('Y-m-d'));
    for ($i = 0; $i < 60; $i++) {
        $candidate = date('Y-m-d', strtotime("+{$i} days", $today));
        if (!is_restaurant_open_on($candidate)) continue;
        foreach (get_valid_slots($candidate) as $slot) {
            if (!is_slot_in_past($candidate, $slot)) {
                return $candidate;
            }
        }
    }
    return date('Y-m-d', strtotime('+1 day'));
}

function get_reservation_with_table(int $id): ?array {
    global $pdo;

    $stmt = $pdo->prepare("
        SELECT r.*,
               t.table_number, t.table_type, t.qr_token AS table_qr_token,
               t.capacity AS table_capacity,
               t.position_x, t.position_y
        FROM reservations r
        JOIN tables t ON t.id = r.table_id
        WHERE r.id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_reservation_logs(int $reservationId): array {
    global $pdo;

    $stmt = $pdo->prepare("
        SELECT rl.action, rl.notes, rl.created_at, u.name AS performed_by_name
        FROM reservation_logs rl
        LEFT JOIN users u ON u.id = rl.performed_by
        WHERE rl.reservation_id = ?
        ORDER BY rl.created_at ASC, rl.id ASC
    ");
    $stmt->execute([$reservationId]);
    return $stmt->fetchAll();
}

function cancel_reservation(int $reservationId, int $userId): array {
    global $pdo;

    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare("SELECT * FROM reservations WHERE id = ? FOR UPDATE");
        $stmt->execute([$reservationId]);
        $res = $stmt->fetch();

        if (!$res) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Reservation not found.'];
        }
        if ((int) $res['user_id'] !== $userId) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'That reservation is not yours.'];
        }
        if (!in_array(strtolower(trim((string) $res['status'])), ['pending', 'confirmed'], true)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'This reservation can no longer be cancelled.'];
        }

        $slotTs = reservation_start_timestamp($res);
        $cutoff = get_cancellation_cutoff() * 60;

        if ($slotTs === false || $slotTs - $cutoff < time()) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Cancellations must be made at least 24 hours before the reservation. Please contact the restaurant.'];
        }

        $upd = $pdo->prepare("UPDATE reservations SET status = 'cancelled' WHERE id = ?");
        $upd->execute([$reservationId]);
        apply_cancellation_effects($pdo, $res, 'cancelled');

        $log = $pdo->prepare("
            INSERT INTO reservation_logs (reservation_id, action, performed_by, notes)
            VALUES (?, 'cancelled', ?, 'Cancelled by customer')
        ");
        $log->execute([$reservationId, $userId]);

        release_table_if_unused($pdo, (int) $res['table_id'], (string) $res['reservation_date'], $reservationId);

        $pdo->commit();

        $tn = $pdo->prepare("SELECT table_number FROM tables WHERE id = ?");
        $tn->execute([(int) $res['table_id']]);
        notify_reservation_event(
            array_merge($res, ['table_number' => (string) $tn->fetchColumn()]),
            'cancelled',
            'Cancelled by customer'
        );

        return ['ok' => true];

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('cancel_reservation failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not cancel right now. Please try again.'];
    }
}


function overdue_resolution_status(string $currentStatus): ?string {
    if ($currentStatus === 'confirmed') {
        return 'no_show';
    }
    if ($currentStatus === 'pending') {
        return 'cancelled';
    }
    return null;
}


function is_reservation_overdue(array $res, ?int $now = null): bool {
    $now     = $now ?? time();
    $startTs = strtotime($res['reservation_date'] . ' ' . $res['reservation_time']);
    if ($startTs === false) {
        return false;
    }
    return $now > $startTs + get_checkin_grace_minutes() * 60;
}


function overdue_transition_error(array $res, string $newStatus, ?int $now = null): ?string {
    $resolution = overdue_resolution_status((string) ($res['status'] ?? ''));
    if ($resolution === null || $newStatus === $resolution || !is_reservation_overdue($res, $now)) {
        return null;
    }
    $grace = get_checkin_grace_minutes();
    if ($newStatus === 'checked_in') {
        return 'Too late to check in. The ' . $grace . '-minute grace period has passed and the table can be released.';
    }
    return 'The ' . $grace . '-minute grace period has passed: a ' . $res['status'] . ' reservation can only be recorded as '
         . $resolution . ' (policy), it cannot be ' . $newStatus . '.';
}


function apply_cancellation_effects(PDO $pdo, array $res, string $newStatus, ?int $now = null): bool {
    $now = $now ?? time();
    $tt = $pdo->prepare("SELECT table_type FROM tables WHERE id = ?");
    $tt->execute([(int) $res['table_id']]);
    $type = (string) $tt->fetchColumn();

    $sameDay          = $res['reservation_date'] <= date('Y-m-d', $now);
    $pendingOverdue   = ($res['status'] ?? '') === 'pending' && is_reservation_overdue($res, $now);
    $forfeit = in_array($type, ['family', 'vip'], true)
        && (float) $res['reservation_fee'] > 0
        && ($newStatus === 'no_show'
            || ($newStatus === 'cancelled' && $sameDay && !$pendingOverdue));

    $pdo->prepare("INSERT INTO order_status_history (order_id, from_status, to_status, changed_by) SELECT id, status, 'cancelled', NULL FROM orders WHERE reservation_id = ? AND status <> 'cancelled'")
        ->execute([(int) $res['id']]);
    $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE reservation_id = ? AND status <> 'cancelled'")
        ->execute([(int) $res['id']]);
    $pdo->prepare("UPDATE payments SET status = 'failed' WHERE reservation_id = ? AND status IN ('pending','pending_verification')")
        ->execute([(int) $res['id']]);
    if (!$forfeit) {
        $pdo->prepare("UPDATE payments SET status = 'refund_due' WHERE reservation_id = ? AND status = 'paid'")
            ->execute([(int) $res['id']]);
    } else {
        
        
        
        $paidSt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE reservation_id = ? AND status = 'paid'");
        $paidSt->execute([(int) $res['id']]);
        $excess = round((float) $paidSt->fetchColumn() - (float) $res['reservation_fee'], 2);
        if ($excess > 0.004) {
            $tpl = $pdo->prepare("SELECT user_id, method FROM payments WHERE reservation_id = ? AND status = 'paid' ORDER BY id DESC LIMIT 1");
            $tpl->execute([(int) $res['id']]);
            $t = $tpl->fetch();
            if ($t) {
                $pdo->prepare("INSERT INTO payments (reservation_id, user_id, method, amount, status) VALUES (?, ?, ?, ?, 'refund_due')")
                    ->execute([(int) $res['id'], (int) $t['user_id'], $t['method'], $excess]);
                $rid = (int) $pdo->lastInsertId();
                $pdo->prepare("UPDATE payments SET reference = ? WHERE id = ?")->execute(['RF-' . str_pad((string) $rid, 6, '0', STR_PAD_LEFT), $rid]);
            }
        }
    }
    $pdo->prepare("UPDATE reservations SET fee_forfeited = ? WHERE id = ?")
        ->execute([$forfeit ? 1 : 0, (int) $res['id']]);
    return $forfeit;
}

function can_transition(string $from, string $to, string $role): bool {
    $matrix = [
        'pending'    => ['confirmed', 'rejected', 'cancelled'],
        'confirmed'  => ['checked_in', 'no_show', 'cancelled'],
        'checked_in' => ['completed'],
        'completed'  => [],
        'cancelled'  => [],
        'rejected'   => [],
        'no_show'    => [],
    ];

    if (!isset($matrix[$from]) || !in_array($to, $matrix[$from], true)) {
        return false;
    }

    if ($role === 'customer') {
        return $to === 'cancelled' && in_array($from, ['pending', 'confirmed'], true);
    }

    if (in_array($role, ['staff', 'manager', 'admin'], true)) {
        return in_array($to, ['confirmed', 'rejected', 'checked_in', 'completed', 'no_show'], true)
               || ($to === 'cancelled' && in_array($from, ['pending', 'confirmed'], true));
    }

    return false;
}



function release_table_if_unused(PDO $pdo, int $tableId, string $reservationDate, int $excludeReservationId = 0, ?int $now = null): bool {
    if ($tableId <= 0 || $reservationDate !== date('Y-m-d', $now ?? time())) {
        return false;
    }
    $lock = $pdo->prepare("SELECT id FROM tables WHERE id = ? FOR UPDATE");
    $lock->execute([$tableId]);
    $lock->fetchAll();
    $stmt = $pdo->prepare("
        UPDATE tables SET status = 'available'
        WHERE id = ? AND status = 'reserved'
          AND NOT EXISTS (
              SELECT 1 FROM reservations r
              WHERE r.table_id = ? AND r.reservation_date = ? AND r.id <> ?
                AND r.status IN ('pending', 'confirmed', 'checked_in')
          )
    ");
    $stmt->execute([$tableId, $tableId, $reservationDate, $excludeReservationId]);
    return $stmt->rowCount() > 0;
}

function apply_table_side_effect(int $tableId, string $newReservationStatus, string $reservationDate, int $excludeReservationId = 0): void {
    global $pdo;

    if ($reservationDate !== date('Y-m-d')) {
        return;
    }

    
    if ($newReservationStatus === 'confirmed') {
        $stmt = $pdo->prepare("UPDATE tables SET status = 'reserved' WHERE id = ? AND status = 'available'");
        $stmt->execute([$tableId]);
        return;
    }

    $toTableStatus = [
        'checked_in' => 'occupied',
        'completed'  => 'cleaning',
    ];

    if (isset($toTableStatus[$newReservationStatus])) {
        $stmt = $pdo->prepare("UPDATE tables SET status = ? WHERE id = ?");
        $stmt->execute([$toTableStatus[$newReservationStatus], $tableId]);
        return;
    }

    if (in_array($newReservationStatus, ['no_show', 'rejected', 'cancelled'], true)) {
        release_table_if_unused($pdo, $tableId, $reservationDate, $excludeReservationId);
    }
}

function transition_reservation(int $reservationId, string $newStatus, ?string $notes = null): array {
    global $pdo;

    $user = current_user();
    if (!$user) {
        return ['ok' => false, 'error' => 'Not authenticated.'];
    }

    $validStatuses = ['pending', 'confirmed', 'checked_in', 'completed', 'cancelled', 'rejected', 'no_show'];
    if (!in_array($newStatus, $validStatuses, true)) {
        return ['ok' => false, 'error' => 'Invalid target status.'];
    }

    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare("SELECT * FROM reservations WHERE id = ? FOR UPDATE");
        $stmt->execute([$reservationId]);
        $res = $stmt->fetch();

        if (!$res) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Reservation not found.'];
        }

        if ($res['status'] === $newStatus) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'That reservation is already ' . $newStatus . '.'];
        }

        if (!can_transition($res['status'], $newStatus, $user['role'])) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Cannot move from ' . $res['status'] . ' to ' . $newStatus . '.'];
        }

        
        $overdueError = overdue_transition_error($res, $newStatus);
        if ($overdueError !== null) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => $overdueError];
        }

        if ($newStatus === 'completed') {
            $endTs = strtotime($res['reservation_date'] . ' ' . $res['reservation_end']);
            if ($endTs !== false && time() < $endTs) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'This reservation cannot be completed before its scheduled dining block ends. Please wait until ' . format_time_display((string) $res['reservation_end']) . '.'];
            }
        }

        if ($newStatus === 'checked_in') {
            $slotTs  = strtotime($res['reservation_date'] . ' ' . $res['reservation_time']);
            $endTs   = strtotime($res['reservation_date'] . ' ' . $res['reservation_end']);
            $todayTs = strtotime(date('Y-m-d'));
            $resTs   = strtotime($res['reservation_date']);
            $grace   = get_checkin_grace_minutes();

            if ($resTs !== $todayTs) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'QR check-in is only valid on the reservation date.'];
            }
            $early = get_checkin_early_minutes();
            if (time() < $slotTs - $early * 60) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Too early to check in. Please wait until ' . $early . ' minutes before the slot.'];
            }
            if (time() > $slotTs + $grace * 60) {
                $pdo->rollBack();
                return [
                    'ok' => false,
                    'error' => 'Too late to check in. The ' . $grace . '-minute grace period has passed and the table can be released.',
                ];
            }
        }

        $upd = $pdo->prepare("UPDATE reservations SET status = ? WHERE id = ?");
        $upd->execute([$newStatus, $reservationId]);

        if (in_array($newStatus, ['cancelled', 'no_show', 'rejected'], true)) {
            $forfeited = apply_cancellation_effects($pdo, $res, $newStatus);
            if ($forfeited) {
                $notes = trim(($notes ?? '') . ' [reservation fee forfeited]');
            }
        }

        $log = $pdo->prepare("
            INSERT INTO reservation_logs (reservation_id, action, performed_by, notes)
            VALUES (?, ?, ?, ?)
        ");
        $log->execute([
            $reservationId,
            $newStatus,
            (int) $user['id'],
            $notes,
        ]);

        apply_table_side_effect((int) $res['table_id'], $newStatus, $res['reservation_date'], $reservationId);

        $pdo->commit();

        $tn = $pdo->prepare("SELECT table_number FROM tables WHERE id = ?");
        $tn->execute([(int) $res['table_id']]);
        notify_reservation_event(
            array_merge($res, ['table_number' => (string) $tn->fetchColumn(), 'status' => $newStatus]),
            $newStatus,
            $notes
        );

        return ['ok' => true, 'status' => $newStatus, 'reservation_id' => $reservationId];

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('transition_reservation failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not update. Please try again.'];
    }
}

function get_reservation_by_qr(string $token): ?array {
    global $pdo;

    $stmt = $pdo->prepare("
        SELECT r.*,
               t.table_number, t.table_type, t.capacity AS table_capacity,
               u.name AS customer_name, u.email AS customer_email
        FROM reservations r
        JOIN tables t ON t.id = r.table_id
        JOIN users  u ON u.id = r.user_id
        WHERE r.qr_code = ?
        LIMIT 1
    ");
    $stmt->execute([$token]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_lifecycle_actions(string $status, string $role, ?array $res = null): array {
    $order = ['confirmed', 'rejected', 'checked_in', 'completed', 'no_show', 'cancelled'];
    $allowed = [];

    
    $current = $res !== null ? array_merge($res, ['status' => $status]) : null;

    foreach ($order as $target) {
        if (!can_transition($status, $target, $role)) {
            continue;
        }
        if ($current !== null && overdue_transition_error($current, $target) !== null) {
            continue;
        }
        $allowed[] = $target;
    }

    return $allowed;
}


function can_modify_reservation(array $res): bool {
    return can_cancel_reservation($res);
}

function modify_reservation_atomic(
    int $reservationId, int $userId, int $tableId,
    string $date, string $time, int $guests, ?string $notes = null
): array {
    global $pdo;

    $errors = validate_reservation_request($date, $time, $guests);
    if (!empty($errors)) {
        return ['ok' => false, 'errors' => $errors];
    }

    $start       = normalize_time($time);
    $end         = calculate_end_time($start);
    $buffer      = get_turnover_buffer();
    $endBuffered = minutes_to_time(time_to_minutes($end) + $buffer);

    $notes = $notes !== null ? mb_substr(trim($notes), 0, 500) : null;
    if ($notes === '') {
        $notes = null;
    }

    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare("SELECT * FROM reservations WHERE id = ? FOR UPDATE");
        $stmt->execute([$reservationId]);
        $res = $stmt->fetch();

        if (!$res) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['general' => 'Reservation not found.']];
        }
        if ((int) $res['user_id'] !== $userId) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['general' => 'That reservation is not yours.']];
        }
        if (!can_modify_reservation($res)) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['general' => 'This reservation can no longer be changed online. Please call us.']];
        }

        $unchanged = (int) $res['table_id'] === $tableId
            && $res['reservation_date'] === $date
            && normalize_time($res['reservation_time']) === $start
            && (int) $res['guest_count'] === $guests
            && (string) ($res['special_requests'] ?? '') === (string) ($notes ?? '');
        if ($unchanged) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['general' => 'No changes to save.']];
        }

        $tstmt = $pdo->prepare(
            "SELECT id, table_number, capacity, table_type, is_active, status FROM tables WHERE id = ? FOR UPDATE"
        );
        $tstmt->execute([$tableId]);
        $table = $tstmt->fetch();

        if (!$table) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['table' => 'Table not found.']];
        }
        if ((int) $table['is_active'] !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['table' => 'That table is not available for booking.']];
        }
        if ((int) $table['capacity'] < $guests) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['table' => 'That table cannot seat ' . $guests . ' guests.']];
        }
        $rangeErr = guest_range_error((string) $table['table_type'], $guests);
        if ($rangeErr) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['table' => $rangeErr]];
        }

        $ov = $pdo->prepare("
            SELECT id FROM reservations
            WHERE table_id = :table_id
              AND reservation_date = :date
              AND id <> :rid
              AND status IN ('pending', 'confirmed', 'checked_in')
              AND reservation_time < :new_end_buffered
              AND :new_start < ADDTIME(reservation_end, SEC_TO_TIME(:buffer * 60))
            LIMIT 1
            FOR UPDATE
        ");
        $ov->execute([
            ':table_id'         => $tableId,
            ':date'             => $date,
            ':rid'              => $reservationId,
            ':new_start'        => $start,
            ':new_end_buffered' => $endBuffered,
            ':buffer'           => $buffer,
        ]);
        if ($ov->fetch()) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['table' => 'Sorry, that table is already reserved for this time. Please pick another.']];
        }

        $fee = calculate_reservation_fee($guests, $table['table_type'] ?? 'standard');

        
        
        
        
        if (abs((float) $fee['total'] - (float) $res['reservation_fee']) >= 0.005) {
            $payCheck = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE reservation_id = ? AND status IN ('pending','pending_verification','paid','refund_due','refunded')");
            $payCheck->execute([$reservationId]);
            if ((int) $payCheck->fetchColumn() > 0) {
                $pdo->rollBack();
                return ['ok' => false, 'errors' => ['general' => 'This change affects the reservation fee and an existing payment is attached. For payment accuracy, please contact the restaurant so staff can reconcile the balance without altering payment history.']];
            }
        }

        
        if (!table_physical_status_allows_slot($pdo, $tableId, $date, $start)) {
            $pdo->rollBack();
            return ['ok' => false, 'errors' => ['table' => 'That table is occupied or being cleaned during the requested time. Please choose a later slot or contact the restaurant.']];
        }

        $oldTableStmt = $pdo->prepare("SELECT table_number FROM tables WHERE id = ?");
        $oldTableStmt->execute([(int) $res['table_id']]);
        $oldTableNo = (string) $oldTableStmt->fetchColumn();

        $upd = $pdo->prepare("
            UPDATE reservations
            SET table_id = :table_id, reservation_date = :date, reservation_time = :time,
                reservation_end = :end, guest_count = :guests, reservation_fee = :fee,
                special_requests = :notes
            WHERE id = :id
        ");
        $upd->execute([
            ':table_id' => $tableId,
            ':date'     => $date,
            ':time'     => $start,
            ':end'      => $end,
            ':guests'   => $guests,
            ':fee'      => $fee['total'],
            ':notes'    => $notes,
            ':id'       => $reservationId,
        ]);

        $summary = 'Changed by customer: '
            . $res['reservation_date'] . ' ' . substr($res['reservation_time'], 0, 5)
            . ', table ' . $oldTableNo . ', ' . (int) $res['guest_count'] . ' guests'
            . ' → '
            . $date . ' ' . substr($start, 0, 5)
            . ', table ' . $table['table_number'] . ', ' . $guests . ' guests';

        $log = $pdo->prepare("
            INSERT INTO reservation_logs (reservation_id, action, performed_by, notes)
            VALUES (?, 'modified', ?, ?)
        ");
        $log->execute([$reservationId, $userId, mb_substr($summary, 0, 255)]);

        
        apply_table_side_effect((int) $res['table_id'], 'cancelled', $res['reservation_date']);
        if ($res['status'] === 'confirmed' && $date === date('Y-m-d')) {
            $mark = $pdo->prepare("UPDATE tables SET status = 'reserved' WHERE id = ? AND status = 'available'");
            $mark->execute([$tableId]);
        }

        $pdo->commit();

        notify_reservation_event(
            array_merge($res, [
                'table_number'     => (string) $table['table_number'],
                'reservation_date' => $date,
                'reservation_time' => $start,
                'guest_count'      => $guests,
            ]),
            'modified',
            'Updated by customer'
        );

        return [
            'ok'             => true,
            'reservation_id' => $reservationId,
            'table'          => $table,
            'start'          => $start,
            'end'            => $end,
            'fee'            => $fee,
        ];

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('modify_reservation_atomic failed: ' . $e->getMessage());

        return ['ok' => false, 'errors' => ['general' => 'Could not save the changes. Please try again.']];
    }
}
