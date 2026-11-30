<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/floor-iso.php';

if (!is_logged_in()) {
    json_response(['ok' => false, 'error' => 'Please sign in.'], 401);
}

$user = current_user();
if (!in_array($user['role'], ['staff', 'manager', 'admin'], true)) {
    json_response(['ok' => false, 'error' => 'Not allowed.'], 403);
}

require_once __DIR__ . '/../includes/expire-reservations.php';
maybe_expire_overdue();   

$date = get('date', date('Y-m-d'));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    json_response(['ok' => false, 'error' => 'Invalid date.'], 422);
}

$time = get('time');
if ($time !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
    json_response(['ok' => false, 'error' => 'Invalid time.'], 422);
}

$tables = get_floor_plan_data($date, $time !== '' ? $time : null);
$stats  = get_floor_stats($tables);


$stageTables = array_map(static function (array $t): array {
    return [
        'id' => $t['id'], 'table_number' => $t['table_number'], 'table_type' => $t['table_type'],
        'capacity' => $t['capacity'], 'position_x' => $t['position_x'], 'position_y' => $t['position_y'],
        'status' => $t['status'],
    ];
}, $tables);

$extra = ['layout' => floor_iso_layout_hash($stageTables)];
if (get('stage') === '1') {
    $extra['stage_html'] = floor_iso_stage_html($stageTables, ['id' => 'fp-stage', 'mode' => 'view']);
}

json_response($extra + [
    'ok'          => true,
    'date'        => $date,
    'server_time' => date('Y-m-d H:i:s'),
    'view_time'   => date('H:i', floor_view_timestamp($date, $time !== '' ? $time : null)),
    'is_today'    => $date === date('Y-m-d'),
    'opening'     => substr(get_opening_time(), 0, 5),
    'closing'     => substr(get_closing_time(), 0, 5),
    'tables'      => $tables,
    'stats'       => $stats,
]);