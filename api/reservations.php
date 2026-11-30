<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';

if (!is_logged_in()) {
    json_response(['ok' => false, 'error' => 'Please sign in.'], 401);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'POST only.'], 405);
}

verify_csrf();

$user   = current_user();
$action = post('action');

if ($action === 'create') {
    if ($user['role'] !== 'customer') {
        json_response(['ok' => false, 'error' => 'Only customers can create reservations here.'], 403);
    }

    $tableId = (int) post('table_id');
    $date    = post('date');
    $time    = post('time');
    $guests  = (int) post('guests');

    if ($tableId <= 0) {
        json_response(['ok' => false, 'errors' => ['table' => 'Please select a table.']], 422);
    }

    $result = create_reservation_atomic((int) $user['id'], $tableId, $date, $time, $guests, post('notes') !== '' ? post('notes') : null, [
        'cart'              => (string) ($_POST['cart'] ?? ''),
        'payment_method'    => post('payment_method', 'onsite_cash'),
        'payment_reference' => post('payment_reference'),
        'terms_accepted'    => post('accept_terms') === '1',
        'order_notes'       => post('order_notes') !== '' ? post('order_notes') : null,
    ]);

    if (!empty($result['ok'])) {
        log_activity('reservation_create', 'Reservation #' . $result['reservation_id'] . ' for ' . $date . ' ' . $time);
        json_response([
            'ok'             => true,
            'reservation_id' => $result['reservation_id'],
        ]);
    }

    json_response(['ok' => false, 'errors' => $result['errors'] ?? ['general' => 'Could not create.']], 200);
}

if ($action === 'cancel') {
    if ($user['role'] !== 'customer') {
        json_response(['ok' => false, 'error' => 'Only the customer can cancel from here.'], 403);
    }

    $reservationId = (int) post('reservation_id');
    if ($reservationId <= 0) {
        json_response(['ok' => false, 'error' => 'Invalid reservation.'], 422);
    }

    $result = cancel_reservation($reservationId, (int) $user['id']);

    if (!empty($result['ok'])) {
        log_activity('reservation_cancel', 'Cancelled reservation #' . $reservationId);
        set_flash('info', 'Your reservation has been cancelled.');
        json_response(['ok' => true]);
    }

    json_response(['ok' => false, 'error' => $result['error'] ?? 'Could not cancel.'], 200);
}

if ($action === 'modify') {
    if ($user['role'] !== 'customer') {
        json_response(['ok' => false, 'error' => 'Only the customer can modify from here.'], 403);
    }

    $reservationId = (int) post('reservation_id');
    $tableId       = (int) post('table_id');
    $date          = post('date');
    $time          = post('time');
    $guests        = (int) post('guests');
    $notes         = post('notes');

    if ($reservationId <= 0 || $tableId <= 0) {
        json_response(['ok' => false, 'errors' => ['general' => 'Missing reservation or table.']], 422);
    }

    $result = modify_reservation_atomic($reservationId, (int) $user['id'], $tableId, $date, $time, $guests, $notes !== '' ? $notes : null);

    if (!empty($result['ok'])) {
        log_activity('reservation_modify', 'Modified reservation #' . $reservationId . ' → ' . $date . ' ' . $time);
        json_response(['ok' => true, 'reservation_id' => $reservationId]);
    }

    json_response(['ok' => false, 'errors' => $result['errors'] ?? ['general' => 'Could not modify.']], 200);
}

if ($action === 'staff_transition') {
    if (!in_array($user['role'], ['staff', 'manager', 'admin'], true)) {
        json_response(['ok' => false, 'error' => 'Not allowed.'], 403);
    }

    $reservationId = (int) post('reservation_id');
    $newStatus     = post('new_status');
    $notes         = post('notes');

    if ($reservationId <= 0 || $newStatus === '') {
        json_response(['ok' => false, 'error' => 'Missing reservation or status.'], 422);
    }

    $result = transition_reservation($reservationId, $newStatus, $notes !== '' ? $notes : null);

    if (!empty($result['ok'])) {
        log_activity(
            'reservation_' . $newStatus,
            'Reservation #' . $reservationId . ' → ' . $newStatus
        );
        json_response(['ok' => true, 'status' => $newStatus]);
    }

    json_response(['ok' => false, 'error' => $result['error'] ?? 'Could not update.'], 200);
}

json_response(['ok' => false, 'error' => 'Unknown action.'], 400);