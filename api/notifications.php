<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notifications.php';

if (!is_logged_in()) {
    json_response(['ok' => false, 'error' => 'Please sign in.'], 401);
}
$user = current_user();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' && session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_json();
    $action = post('action');

    if ($action === 'read') {
        $id = (int) post('id');
        notif_mark_read($id, $user);
        json_response(['ok' => true, 'unread' => notif_unread_count($user)]);
    }
    if ($action === 'read_all') {
        notif_mark_all_read($user);
        json_response(['ok' => true, 'unread' => 0]);
    }
    json_response(['ok' => false, 'error' => 'Unknown action.'], 400);
}

$action = get('action', 'unread');

if ($action === 'unread') {
    json_response(['ok' => true, 'unread' => notif_unread_count($user)]);
}

if ($action === 'list') {
    $rows = notif_list($user, (int) get('limit', '10'), (int) get('offset', '0'), get('unread') === '1');
    $out  = [];
    foreach ($rows as $n) {
        $out[] = [
            'id'         => (int) $n['id'],
            'type'       => $n['type'],
            'title'      => $n['title'],
            'body'       => $n['body'],
            'link'       => $n['link'],
            'is_read'    => (int) $n['is_read'] === 1,
            'created_at' => $n['created_at'],
            'time_ago'   => notif_time_ago((string) $n['created_at']),
        ];
    }
    json_response(['ok' => true, 'unread' => notif_unread_count($user), 'notifications' => $out]);
}

json_response(['ok' => false, 'error' => 'Unknown action.'], 400);
