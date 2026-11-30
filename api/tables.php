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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!in_array($user['role'], ['staff', 'manager', 'admin'], true)) {
        json_response(['ok' => false, 'error' => 'Not allowed.'], 403);
    }

    verify_csrf();

    $action = post('action');

    if ($action === 'set_status') {
        $tableId   = (int) post('table_id');
        $newStatus = post('new_status');

        $allowedStatuses = ($user['role'] === 'manager')
            ? ['available', 'reserved', 'occupied', 'cleaning']   
            : ['available', 'cleaning'];
        if ($tableId <= 0 || !in_array($newStatus, $allowedStatuses, true)) {
            json_response(['ok' => false, 'error' => 'Invalid table or status.'], 422);
        }

        $stmt = $pdo->prepare("SELECT id, table_number, status FROM tables WHERE id = ? LIMIT 1");
        $stmt->execute([$tableId]);
        $table = $stmt->fetch();

        if (!$table) {
            json_response(['ok' => false, 'error' => 'Table not found.'], 404);
        }

        if ($user['role'] === 'manager') {
            $upd = $pdo->prepare("UPDATE tables SET status = ? WHERE id = ?");
            $upd->execute([$newStatus, $tableId]);
            log_activity('table_status_override', 'Manager override: table ' . $table['table_number'] . ' ' . $table['status'] . ' to ' . $newStatus);
            json_response(['ok' => true, 'status' => $newStatus]);
        }

        if ($newStatus === 'available' && $table['status'] !== 'cleaning') {
            json_response(['ok' => false, 'error' => 'Only a cleaning table can be freed.'], 422);
        }
        if ($newStatus === 'cleaning' && $table['status'] !== 'occupied') {
            json_response(['ok' => false, 'error' => 'Only an occupied table can be marked for cleaning.'], 422);
        }

        $upd = $pdo->prepare("UPDATE tables SET status = ? WHERE id = ?");
        $upd->execute([$newStatus, $tableId]);

        log_activity('table_status_change', 'Table ' . $table['table_number'] . ' → ' . $newStatus);

        json_response(['ok' => true, 'status' => $newStatus]);
    }

    if ($action === 'request_status') {
        $reqId  = (int) post('request_id');
        $status = post('new_status');
        if ($reqId <= 0 || !in_array($status, ['acknowledged', 'done'], true)) {
            json_response(['ok' => false, 'error' => 'Invalid request.'], 422);
        }
        if (!table_request_set_status($reqId, $status, (int) $user['id'])) {
            json_response(['ok' => false, 'error' => 'Request not found or already completed.'], 404);
        }
        log_activity('table_request_' . $status, 'Table request #' . $reqId);
        json_response(['ok' => true, 'status' => $status]);
    }

    json_response(['ok' => false, 'error' => 'Unknown action.'], 400);
}

$date   = get('date');
$time   = get('time');
$guests = (int) get('guests');
$type   = get('type');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    json_response(['ok' => false, 'error' => 'Invalid date.'], 422);
}

$errors = validate_reservation_request($date, $time, $guests);
if (!empty($errors)) {
    json_response(['ok' => false, 'errors' => $errors], 422);
}

$typeFilter = in_array($type, ['standard', 'family', 'vip'], true) ? $type : null;
$tables     = get_available_tables($date, $time, $guests, $typeFilter);

$payload = [];
foreach ($tables as $t) {
    $payload[] = [
        'id'           => (int) $t['id'],
        'table_number' => $t['table_number'],
        'table_type'   => $t['table_type'],
        'capacity'     => (int) $t['capacity'],
        'status'       => $t['status'],
    ];
}

json_response([
    'ok'     => true,
    'date'   => $date,
    'time'   => normalize_time($time),
    'end'    => calculate_end_time($time),
    'guests' => $guests,
    'tables' => $payload,
]);