<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/table-qr.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'POST only.'], 405);
}
verify_csrf_json();

$table = table_by_qr_token(strtolower(post('t')));
if (!$table || (int) $table['is_active'] !== 1) {
    json_response(['ok' => false, 'error' => 'This table code is not valid.'], 404);
}

$r = table_request_create((int) $table['id'], post('type', 'assistance'), post('note'));
if (empty($r['ok'])) {
    json_response($r, 429);
}
json_response(['ok' => true, 'message' => 'Thank you. A team member has been notified for table ' . $table['table_number'] . '.']);
