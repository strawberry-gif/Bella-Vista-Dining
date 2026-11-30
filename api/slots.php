<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';

if (!is_logged_in()) {
    json_response(['ok' => false, 'error' => 'Please sign in.'], 401);
}

require_once __DIR__ . '/../includes/expire-reservations.php';
maybe_expire_overdue();

$date = get('date');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    json_response(['ok' => false, 'error' => 'Invalid date.'], 422);
}

$dateErr = validate_reservation_date($date);
if ($dateErr) {
    json_response(['ok' => false, 'error' => $dateErr, 'slots' => []]);
}

$slots = [];
foreach (get_valid_slots($date) as $s) {
    if (!is_slot_in_past($date, $s)) {
        $slots[] = [
            'value'   => $s,
            'display' => format_time_display($s),
        ];
    }
}

json_response([
    'ok'    => true,
    'date'  => $date,
    'slots' => $slots,
]);