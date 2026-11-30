<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/messaging.php';

if (!is_logged_in()) {
    json_response(['ok' => false, 'error' => 'Please sign in.'], 401);
}
$user = current_user();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' && session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

function api_message_row(array $m): array {
    return [
        'id'          => (int) $m['id'],
        'sender_id'   => $m['sender_id'] !== null ? (int) $m['sender_id'] : null,
        'sender_name' => $m['sender_role'] === 'system' ? 'System' : ($m['sender_name'] ?? 'Former user'),
        'role'        => $m['sender_role'],
        'role_label'  => msg_role_label($m['sender_role']),
        'body'        => $m['body'],
        'created_at'  => $m['created_at'],
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_json();
    $action = post('action');
    $cid    = (int) post('conversation_id');

    if ($action === 'send') {
        $r = bv_msg_send($user, $cid, post('body'));
        if (empty($r['ok'])) json_response($r, 422);
        $conv = msg_get_conversation($user, $cid);
        json_response(['ok' => true, 'message_id' => $r['message_id'], 'status' => $conv['status'] ?? null]);
    }
    if ($action === 'mark_read') {
        if (!msg_get_conversation($user, $cid)) json_response(['ok' => false, 'error' => 'Conversation not found.'], 404);
        msg_mark_read($cid, (int) $user['id']);
        json_response(['ok' => true]);
    }
    if ($action === 'status') {
        $r = msg_set_status($user, $cid, post('status'));
        json_response($r, !empty($r['ok']) ? 200 : 422);
    }
    if ($action === 'assign') {
        $sid = post('staff_id') === '' ? null : (int) post('staff_id');
        $r = msg_assign($user, $cid, $sid);
        json_response($r, !empty($r['ok']) ? 200 : 422);
    }
    if ($action === 'escalate') {
        $r = msg_escalate($user, $cid, post('reason'));
        json_response($r, !empty($r['ok']) ? 200 : 422);
    }
    json_response(['ok' => false, 'error' => 'Unknown action.'], 400);
}

$action = get('action', 'unread');

if ($action === 'unread') {
    json_response(['ok' => true, 'unread' => msg_unread_total($user)]);
}

if ($action === 'list') {
    $rows = msg_list_conversations($user, [
        'status' => get('status'), 'q' => get('q'), 'unread' => get('unread') === '1', 'box' => get('box'),
    ], 60, 0);
    $out = [];
    foreach ($rows as $c) {
        $out[] = [
            'id' => (int) $c['id'], 'subject' => $c['subject'], 'kind' => $c['kind'], 'status' => $c['status'],
            'escalated' => (int) $c['escalated'] === 1, 'unread' => (int) $c['unread_count'],
            'customer_name' => $c['customer_name'], 'staff_name' => $c['staff_name'],
            'snippet' => msg_snippet($c['last_body']), 'last_message_at' => $c['last_message_at'],
        ];
    }
    json_response(['ok' => true, 'conversations' => $out]);
}

if ($action === 'thread') {
    $cid  = (int) get('id');
    $conv = msg_get_conversation($user, $cid);
    if (!$conv) {
        json_response(['ok' => false, 'error' => 'Conversation not found.'], 404);
    }
    $after = max(0, (int) get('after'));
    $rows  = msg_get_messages($cid, $after);
    $msgs  = array_map('api_message_row', $rows);
    
    
    $seenId = $after;
    foreach ($rows as $r) { $seenId = max($seenId, (int) $r['id']); }
    msg_mark_read($cid, (int) $user['id'], $seenId);
    json_response([
        'ok' => true, 'status' => $conv['status'], 'messages' => $msgs,
        'seen_upto' => msg_other_side_read_upto($conv, $user),
    ]);
}

json_response(['ok' => false, 'error' => 'Unknown action.'], 400);
