<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/table-qr.php';

if (!is_logged_in()) {
    json_response(['ok' => false, 'error' => 'Please sign in.'], 401);
}

$user = current_user();
if ($user['role'] !== 'staff' && $user['role'] !== 'admin') {
    json_response(['ok' => false, 'error' => 'Not allowed.'], 403);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'POST only.'], 405);
}

verify_csrf();


const CHECKIN_FAIL_LIMIT  = 20;
const CHECKIN_FAIL_WINDOW = 5;   

function checkin_fail_audit(string $why, string $token): void {
    log_activity('qr_scan_failed', $why . ' [' . substr(preg_replace('/[^a-z0-9]/', '', $token), 0, 6) . ']');
}

$failStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM activity_logs WHERE user_id = ? AND action = 'qr_scan_failed'"
  . " AND created_at > (NOW() - INTERVAL " . (int) CHECKIN_FAIL_WINDOW . " MINUTE)"
);
$failStmt->execute([(int) $user['id']]);
if ((int) $failStmt->fetchColumn() >= CHECKIN_FAIL_LIMIT) {
    json_response(['ok' => false, 'error' => 'Too many failed scans. Please wait a few minutes.'], 429);
}

$token  = reservation_qr_extract_token(post('token'));
$lookup = post('mode') === 'lookup';   


if (strpos($token, 'table.php?t=') !== false) {
    json_response(['ok' => false, 'error' => 'That is a table QR code, not a reservation QR. Ask the guest for their booking QR.'], 422);
}

if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
    checkin_fail_audit('invalid format', $token);
    json_response(['ok' => false, 'error' => 'Invalid QR code format.'], 422);
}

$res = get_reservation_by_qr($token);

if (!$res) {
    checkin_fail_audit('unknown token', $token);
    json_response(['ok' => false, 'error' => 'No reservation found for this QR code.'], 404);
}

$summary = [
    'id'             => (int) $res['id'],
    'customer_name'  => $res['customer_name'],
    'customer_email' => $res['customer_email'],
    'table_number'   => $res['table_number'],
    'table_type'     => $res['table_type'],
    'guest_count'    => (int) $res['guest_count'],
    'date'           => $res['reservation_date'],
    'time_display'   => format_time_display($res['reservation_time']),
    'end_display'    => format_time_display($res['reservation_end']),
    'status'         => $res['status'],
];

if ($lookup) {
    json_response(['ok' => true, 'lookup' => true, 'reservation' => $summary]);
}

if ($res['status'] === 'checked_in') {
    json_response([
        'ok'          => false,
        'error'       => 'This reservation is already checked in.',
        'reservation' => $summary,
    ]);
}

if (in_array($res['status'], ['cancelled', 'rejected', 'no_show', 'completed'], true)) {
    json_response([
        'ok'          => false,
        'error'       => 'This reservation is ' . str_replace('_', ' ', $res['status']) . ' and cannot be checked in.',
        'reservation' => $summary,
    ]);
}

if ($res['status'] === 'pending') {
    json_response([
        'ok'          => false,
        'error'       => 'This reservation is still pending. Confirm it in the reservations list first.',
        'reservation' => $summary,
    ]);
}

$result = transition_reservation((int) $res['id'], 'checked_in', 'Checked in via QR scan');

if (empty($result['ok'])) {
    log_activity('qr_checkin_rejected', 'Reservation #' . $res['id'] . ': ' . ($result['error'] ?? 'rejected'));
    json_response([
        'ok'          => false,
        'error'       => $result['error'] ?? 'Could not check in.',
        'reservation' => $summary,
    ]);
}

log_activity(
    'reservation_checked_in',
    'Reservation #' . $res['id'] . ' checked in via QR (Table ' . $res['table_number'] . ')'
);

json_response([
    'ok'          => true,
    'reservation' => array_merge($summary, ['status' => 'checked_in']),
]);