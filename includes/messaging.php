<?php


require_once __DIR__ . '/functions.php';

const MSG_MAX_BODY          = 2000;
const MSG_MIN_BODY          = 2;
const MSG_MAX_SUBJECT       = 120;
const MSG_MIN_SUBJECT       = 3;
const MSG_RATE_PER_MINUTE   = 8;
const MSG_RATE_PER_HOUR     = 60;
const MSG_NEW_THREADS_HOUR  = 5;     

function msg_role_targets(string $role): array {
    $matrix = [
        'admin' => ['manager', 'staff', 'customer', 'kitchen'],
        'manager' => ['admin', 'staff', 'customer', 'kitchen'],
        'customer' => ['admin', 'manager'],
        'staff' => ['admin', 'manager', 'staff', 'kitchen'],
        'kitchen' => ['admin', 'manager', 'staff'],
    ];
    return $matrix[$role] ?? [];
}

function msg_roles_can_contact(string $senderRole, string $recipientRole): bool {
    return in_array($recipientRole, msg_role_targets($senderRole), true);
}


function msg_statuses(): array {
    return ['open' => 'Open', 'waiting' => 'Waiting', 'resolved' => 'Resolved', 'archived' => 'Archived'];
}




function msg_can_access(array $user, array $conv): bool {
    $uid  = (int) ($user['id'] ?? 0);
    $role = (string) ($user['role'] ?? '');
    if ($uid <= 0) {
        return false;
    }

    $kind     = (string) ($conv['kind'] ?? '');
    if ($kind === 'direct') {
        $p1 = (int) ($conv['participant_one_id'] ?? 0);
        $p2 = (int) ($conv['participant_two_id'] ?? 0);
        if ($uid !== $p1 && $uid !== $p2) return false;
        $peerRole = $uid === $p1 ? (string) ($conv['p2_role'] ?? '') : (string) ($conv['p1_role'] ?? '');
        return msg_roles_can_contact($role, $peerRole) && msg_roles_can_contact($peerRole, $role);
    }
    if ($role === 'admin') {
        return $kind === 'customer' ? (($conv['audience'] ?? '') === 'admin') : ($kind === 'internal' && ((int)($conv['created_by'] ?? 0) === $uid || (int)($conv['assigned_staff_id'] ?? 0) === $uid));
    }

    $customer = (int) ($conv['customer_id'] ?? 0);
    $assigned = (int) ($conv['assigned_staff_id'] ?? 0);
    $created  = (int) ($conv['created_by'] ?? 0);
    $audience = (string) ($conv['audience'] ?? '');
    $p1       = (int) ($conv['participant_one_id'] ?? 0);
    $p2       = (int) ($conv['participant_two_id'] ?? 0);

    if ($role === 'customer') {
        return $kind === 'customer' && $customer === $uid;
    }

    if ($role === 'manager') {
        if ($kind === 'internal') return $assigned === $uid || $created === $uid;
        if ($kind === 'customer') return $audience === 'manager';
        return false;
    }

    if ($role === 'staff' || $role === 'kitchen') {
        if ($kind === 'direct') {
            return $p1 === $uid || $p2 === $uid;
        }
        if ($kind === 'internal') {
            return $assigned === $uid || $created === $uid;
        }
        if ($kind === 'customer') {
            
            if ($role === 'kitchen') {
                return false;
            }
            return $audience === 'staff' || $assigned === $uid;
        }
    }

    return false;
}

function msg_can_reply(array $user, array $conv): bool {
    return msg_can_access($user, $conv) && ($conv['status'] ?? '') !== 'archived';
}


function msg_visibility_sql(array $user, string $a, array &$params): string {
    $uid  = (int) $user['id'];
    $role = (string) $user['role'];

    if ($role === 'admin') {
        $params[] = $uid; $params[] = $uid;
        return "(({$a}.kind = 'direct' AND ({$a}.participant_one_id = ? OR {$a}.participant_two_id = ?)) OR ({$a}.kind = 'customer' AND {$a}.audience = 'admin') OR ({$a}.kind = 'internal' AND ({$a}.created_by = {$uid} OR {$a}.assigned_staff_id = {$uid})))";
    }
    if ($role === 'customer') {
        $params[] = $uid; $params[] = $uid; $params[] = $uid;
        return "(({$a}.kind = 'direct' AND ({$a}.participant_one_id = ? OR {$a}.participant_two_id = ?)) OR ({$a}.kind = 'customer' AND {$a}.customer_id = ?))";
    }
    if ($role === 'manager') {
        $params[] = $uid; $params[] = $uid;
        return "(({$a}.kind = 'direct' AND ({$a}.participant_one_id = ? OR {$a}.participant_two_id = ?)) OR ({$a}.kind = 'customer' AND {$a}.audience = 'manager') OR ({$a}.kind = 'internal' AND ({$a}.created_by = {$uid} OR {$a}.assigned_staff_id = {$uid})))";
    }
    if ($role === 'staff') {
        $params[] = $uid;
        $params[] = $uid;
        $params[] = $uid;
        $params[] = $uid;
        $params[] = $uid;
        return "(({$a}.kind = 'direct' AND ({$a}.participant_one_id = ? OR {$a}.participant_two_id = ?))"
             . " OR ({$a}.kind = 'internal' AND ({$a}.assigned_staff_id = ? OR {$a}.created_by = ?))"
             . " OR ({$a}.kind = 'customer' AND {$a}.audience = 'staff' AND ({$a}.assigned_staff_id = ? OR {$a}.created_by = {$uid})))";
    }
    if ($role === 'kitchen') {
        $params[] = $uid;
        $params[] = $uid;
        $params[] = $uid;
        $params[] = $uid;
        return "(({$a}.kind = 'direct' AND ({$a}.participant_one_id = ? OR {$a}.participant_two_id = ?))"
             . " OR ({$a}.kind = 'internal' AND ({$a}.assigned_staff_id = ? OR {$a}.created_by = ?)))";
    }
    return '1 = 0';
}



function msg_clean_text(string $text): string {
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
    $text = preg_replace("/\n{4,}/", "\n\n\n", $text) ?? $text;
    return trim($text);
}

function msg_validate_body(string $body): ?string {
    $len = mb_strlen($body);
    if ($len < MSG_MIN_BODY) {
        return 'Please write a message.';
    }
    if ($len > MSG_MAX_BODY) {
        return 'Message is too long (max ' . MSG_MAX_BODY . ' characters).';
    }
    return null;
}

function msg_validate_subject(string $subject): ?string {
    $len = mb_strlen($subject);
    if ($len < MSG_MIN_SUBJECT) {
        return 'Please add a short subject (at least ' . MSG_MIN_SUBJECT . ' characters).';
    }
    if ($len > MSG_MAX_SUBJECT) {
        return 'Subject is too long (max ' . MSG_MAX_SUBJECT . ' characters).';
    }
    return null;
}


function msg_rate_limit_error(int $userId): ?string {
    global $pdo;

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE sender_id = ? AND created_at > (NOW() - INTERVAL 1 MINUTE)");
    $stmt->execute([$userId]);
    if ((int) $stmt->fetchColumn() >= MSG_RATE_PER_MINUTE) {
        return 'You are sending messages too quickly. Please wait a moment.';
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE sender_id = ? AND created_at > (NOW() - INTERVAL 1 HOUR)");
    $stmt->execute([$userId]);
    if ((int) $stmt->fetchColumn() >= MSG_RATE_PER_HOUR) {
        return 'Hourly message limit reached. Please try again later.';
    }

    return null;
}




function msg_get_conversation(array $user, int $id): ?array {
    global $pdo;

    $stmt = $pdo->prepare("
        SELECT c.*,
               cu.name  AS customer_name, cu.email AS customer_email,
               st.name  AS staff_name,
               p1.name  AS p1_name, p1.role AS p1_role, p1.email AS p1_email,
               p2.name  AS p2_name, p2.role AS p2_role, p2.email AS p2_email,
               r.reservation_date, r.reservation_time, r.status AS reservation_status,
               t.table_number
          FROM conversations c
          LEFT JOIN users cu        ON cu.id = c.customer_id
          LEFT JOIN users st        ON st.id = c.assigned_staff_id
          LEFT JOIN users p1        ON p1.id = c.participant_one_id
          LEFT JOIN users p2        ON p2.id = c.participant_two_id
          LEFT JOIN reservations r  ON r.id  = c.reservation_id
          LEFT JOIN tables t        ON t.id  = r.table_id
         WHERE c.id = ?
         LIMIT 1
    ");
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (!$row || !msg_can_access($user, $row)) {
        return null;
    }
    return $row;
}


function msg_list_conversations(array $user, array $f = [], int $limit = 60, int $offset = 0): array {
    global $pdo;

    $uid    = (int) $user['id'];
    $params = [$uid];                       
    $where  = [];

    $where[] = msg_visibility_sql($user, 'c', $params);

    $status = (string) ($f['status'] ?? '');
    if (isset(msg_statuses()[$status])) {
        $where[]  = 'c.status = ?';
        $params[] = $status;
    } else {
        $where[] = "c.status <> 'archived'";
    }

    $box = (string) ($f['box'] ?? '');
    if ($box === 'customer') {
        $where[]  = "c.kind = 'customer'";
    } elseif ($box === 'internal') {
        $where[]  = "c.kind IN ('internal','direct')";
    } elseif ($box === 'escalated') {
        $where[] = 'c.escalated = 1';
    } elseif ($box === 'mine' && $user['role'] !== 'customer') {
        $where[]  = 'c.assigned_staff_id = ?';
        $params[] = $uid;
    }

    $q = trim((string) ($f['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($q, 0, 80)) . '%';
        $where[] = "(c.subject LIKE ? OR cu.name LIKE ? OR cu.email LIKE ? OR st.name LIKE ?"
                 . " OR EXISTS (SELECT 1 FROM messages mq WHERE mq.conversation_id = c.id AND mq.body LIKE ?)"
                 . " OR CAST(c.reservation_id AS CHAR) = ?)";
        array_push($params, $like, $like, $like, $like, $like, ltrim($q, '#'));
    }

    $sql = "
        SELECT c.*,
               cu.name AS customer_name, st.name AS staff_name,
               p1.name AS p1_name, p1.role AS p1_role,
               p2.name AS p2_name, p2.role AS p2_role,
               (SELECT COUNT(*) FROM messages mu
                 WHERE mu.conversation_id = c.id
                   AND COALESCE(mu.sender_id, 0) <> ?
                   AND mu.sender_role <> 'system'
                   AND mu.id > COALESCE((SELECT cr.last_read_message_id FROM conversation_reads cr
                                          WHERE cr.conversation_id = c.id AND cr.user_id = {$uid}), 0)) AS unread_count,
               (SELECT ml.body FROM messages ml WHERE ml.conversation_id = c.id ORDER BY ml.id DESC LIMIT 1) AS last_body,
               (SELECT ml2.sender_role FROM messages ml2 WHERE ml2.conversation_id = c.id ORDER BY ml2.id DESC LIMIT 1) AS last_role
          FROM conversations c
          LEFT JOIN users cu ON cu.id = c.customer_id
          LEFT JOIN users st ON st.id = c.assigned_staff_id
          LEFT JOIN users p1 ON p1.id = c.participant_one_id
          LEFT JOIN users p2 ON p2.id = c.participant_two_id
         WHERE " . implode(' AND ', $where);

    if (!empty($f['unread'])) {
        $sql .= " HAVING unread_count > 0";
    }

    $sql .= " ORDER BY c.last_message_at DESC, c.id DESC LIMIT " . (int) $limit . " OFFSET " . (int) $offset;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}


function msg_unread_total(array $user): int {
    global $pdo;

    try {
        $uid    = (int) $user['id'];
        $params = [$uid];
        $vis    = msg_visibility_sql($user, 'c', $params);

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
              FROM messages m
              JOIN conversations c ON c.id = m.conversation_id
             WHERE COALESCE(m.sender_id, 0) <> ?
               AND m.sender_role <> 'system'
               AND c.status <> 'archived'
               AND m.id > COALESCE((SELECT cr.last_read_message_id FROM conversation_reads cr
                                     WHERE cr.conversation_id = c.id AND cr.user_id = {$uid}), 0)
               AND " . $vis);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}


function msg_get_messages(int $conversationId, int $afterId = 0, int $limit = 300): array {
    global $pdo;

    $stmt = $pdo->prepare("
        SELECT m.id, m.conversation_id, m.sender_id, m.sender_role, m.body, m.created_at,
               u.name AS sender_name
          FROM messages m
          LEFT JOIN users u ON u.id = m.sender_id
         WHERE m.conversation_id = ? AND m.id > ?
         ORDER BY m.id ASC
         LIMIT " . (int) $limit);
    $stmt->execute([$conversationId, $afterId]);
    return $stmt->fetchAll();
}

function msg_mark_read(int $conversationId, int $userId, ?int $upToId = null): void {
    global $pdo;

    
    
    
    if ($upToId === null) {
        $stmt = $pdo->prepare("SELECT COALESCE(MAX(id), 0) FROM messages WHERE conversation_id = ?");
        $stmt->execute([$conversationId]);
        $last = (int) $stmt->fetchColumn();
    } else {
        $last = max(0, $upToId);
    }

    if ($last > 0) {
        $up = $pdo->prepare("
            INSERT INTO conversation_reads (conversation_id, user_id, last_read_message_id)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE last_read_message_id = GREATEST(last_read_message_id, VALUES(last_read_message_id))
        ");
        $up->execute([$conversationId, $userId, $last]);
    }
}


function msg_other_side_read_upto(array $conv, array $user): int {
    global $pdo;

    if ($conv['kind'] === 'customer') {
        if ($user['role'] === 'customer') {
            
            $stmt = $pdo->prepare("SELECT COALESCE(MAX(last_read_message_id), 0) FROM conversation_reads WHERE conversation_id = ? AND user_id <> ?");
            $stmt->execute([(int) $conv['id'], (int) $user['id']]);
        } else {
            $stmt = $pdo->prepare("SELECT COALESCE(MAX(last_read_message_id), 0) FROM conversation_reads WHERE conversation_id = ? AND user_id = ?");
            $stmt->execute([(int) $conv['id'], (int) $conv['customer_id']]);
        }
        return (int) $stmt->fetchColumn();
    }

    $stmt = $pdo->prepare("SELECT COALESCE(MAX(last_read_message_id), 0) FROM conversation_reads WHERE conversation_id = ? AND user_id <> ?");
    $stmt->execute([(int) $conv['id'], (int) $user['id']]);
    return (int) $stmt->fetchColumn();
}



function msg_insert_message(int $conversationId, ?int $senderId, string $role, string $body): int {
    global $pdo;

    $stmt = $pdo->prepare("INSERT INTO messages (conversation_id, sender_id, sender_role, body) VALUES (?, ?, ?, ?)");
    $stmt->execute([$conversationId, $senderId, $role, $body]);
    return (int) $pdo->lastInsertId();
}


function msg_find_user_by_email(string $email, string $role): ?array {
    global $pdo;

    $stmt = $pdo->prepare("SELECT id, name, email, role FROM users WHERE email = ? AND role = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([strtolower(trim($email)), $role]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function msg_active_staff_list(): array {
    global $pdo;
    return $pdo->query("SELECT id, name FROM users WHERE role = 'staff' AND is_active = 1 ORDER BY name ASC")->fetchAll();
}


function msg_customer_reservations(int $customerId, int $limit = 20): array {
    global $pdo;

    $stmt = $pdo->prepare("
        SELECT r.id, r.reservation_date, r.reservation_time, r.status, t.table_number
          FROM reservations r JOIN tables t ON t.id = r.table_id
         WHERE r.user_id = ?
         ORDER BY r.reservation_date DESC, r.reservation_time DESC
         LIMIT " . (int) $limit);
    $stmt->execute([$customerId]);
    return $stmt->fetchAll();
}


function msg_validate_reservation_link(int $reservationId, int $customerId): ?int {
    global $pdo;

    if ($reservationId <= 0) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT id FROM reservations WHERE id = ? AND user_id = ? LIMIT 1");
    $stmt->execute([$reservationId, $customerId]);
    return $stmt->fetchColumn() ? $reservationId : null;
}


function msg_create_conversation(array $user, array $d): array {
    global $pdo;

    $uid  = (int) $user['id'];
    $role = (string) $user['role'];

    $subject = msg_clean_text((string) ($d['subject'] ?? ''));
    $body    = msg_clean_text((string) ($d['body'] ?? ''));

    if (($err = msg_validate_subject($subject)) !== null) return ['ok' => false, 'error' => $err];
    if (($err = msg_validate_body($body)) !== null)       return ['ok' => false, 'error' => $err];
    if (($err = msg_rate_limit_error($uid)) !== null)     return ['ok' => false, 'error' => $err];

    $kind = 'customer'; $customerId = null; $staffId = null; $audience = 'staff'; $reservationId = null;
    $p1 = null; $p2 = null;
    $reqRes = (int) ($d['reservation_id'] ?? 0);

    if ($role === 'customer') {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM conversations WHERE created_by = ? AND created_at > (NOW() - INTERVAL 1 HOUR)");
        $stmt->execute([$uid]);
        if ((int) $stmt->fetchColumn() >= MSG_NEW_THREADS_HOUR) {
            return ['ok' => false, 'error' => 'You have started several conversations recently. Please continue in an existing one or try again later.'];
        }
        $customerId = $uid;
        $to = (string) ($d['recipient_role'] ?? '');
        $rid = (int) ($d['recipient_id'] ?? 0);
        if (!msg_roles_can_contact('customer', $to)) return ['ok' => false, 'error' => 'Customers may contact Admin or Manager only.'];
        $chk = $pdo->prepare("SELECT id, role FROM users WHERE id = ? AND role = ? AND is_active = 1 LIMIT 1");
        $chk->execute([$rid, $to]);
        if (!$chk->fetch()) return ['ok' => false, 'error' => 'Please select a specific Admin or Manager recipient.'];
        $kind = 'direct'; $audience = $to; $p1 = $uid; $p2 = $rid; $staffId = null;
        if ($reqRes > 0) {
            $reservationId = msg_validate_reservation_link($reqRes, $customerId);
            if ($reservationId === null) return ['ok' => false, 'error' => 'That booking is not on your account.'];
        }

    } elseif (in_array($role, ['admin', 'manager', 'staff', 'kitchen'], true)) {
        $to = (string) ($d['to'] ?? 'customer');

        if ($to === 'customer') {
            if (!msg_roles_can_contact($role, 'customer')) {
                return ['ok' => false, 'error' => 'Your role cannot message customers directly.'];
            }
            $cid = (int) ($d['customer_id'] ?? 0);
            $chk = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'customer' AND is_active = 1");
            $chk->execute([$cid]);
            if (!$chk->fetchColumn()) return ['ok' => false, 'error' => 'Customer not found.'];
            $customerId = $cid;
            $audience = 'customer';
            $kind = 'direct'; $p1 = $uid; $p2 = $cid; $staffId = null;
            if ($reqRes > 0) {
                $reservationId = msg_validate_reservation_link($reqRes, $customerId);
                if ($reservationId === null) return ['ok' => false, 'error' => 'That booking does not belong to this customer.'];
            }

        } elseif (in_array($to, ['admin', 'manager', 'staff', 'kitchen'], true)) {
            if (!msg_roles_can_contact($role, $to)) return ['ok' => false, 'error' => 'Messaging this role is not permitted for your account.'];
            $rid = (int) ($d['recipient_id'] ?? 0);

            if ($rid === $uid) {
                return ['ok' => false, 'error' => 'Choose another recipient.'];
            }
            $chk = $pdo->prepare("SELECT id, role FROM users WHERE id = ? AND role = ? AND is_active = 1 LIMIT 1");
            $chk->execute([$rid, $to]);
            if (!$chk->fetch()) {
                return ['ok' => false, 'error' => 'That recipient is not available.'];
            }

            $kind     = 'direct';
            $audience = $to;
            $p1       = $uid;
            $p2       = $rid;
            
            $staffId  = in_array($role, ['staff', 'kitchen'], true) ? $uid
                      : (in_array($to, ['staff', 'kitchen'], true) ? $rid : null);

        } else {
            return ['ok' => false, 'error' => 'Choose who the message is for.'];
        }
    } else {
        return ['ok' => false, 'error' => 'Not allowed.'];
    }

    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare("
            INSERT INTO conversations (kind, subject, customer_id, assigned_staff_id, audience, status,
                                       reservation_id, escalated, created_by,
                                       participant_one_id, participant_two_id)
            VALUES (?, ?, ?, ?, ?, 'open', ?, 0, ?, ?, ?)
        ");
        $ins->execute([$kind, $subject, $customerId, $staffId, $audience, $reservationId, $uid, $p1, $p2]);
        $convId = (int) $pdo->lastInsertId();

        $mid = msg_insert_message($convId, $uid, $role, $body);

        
        if ($role !== 'customer') {
            $pdo->prepare("UPDATE conversations SET status = 'waiting' WHERE id = ?")->execute([$convId]);
        }

        $pdo->prepare("
            INSERT INTO conversation_reads (conversation_id, user_id, last_read_message_id) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE last_read_message_id = VALUES(last_read_message_id)
        ")->execute([$convId, $uid, $mid]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('msg_create_conversation failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not send your message. Please try again.'];
    }

    msg_notify_conversation($convId, $uid, $subject, $body, $kind, $p2, $audience, $mid);

    log_activity('message_thread_created', 'Conversation #' . $convId . ' (' . $kind . ')', $uid);
    return ['ok' => true, 'id' => $convId];
}


function msg_notify_conversation(int $convId, int $senderId, string $subject, string $body, string $kind, ?int $recipientId, string $audience, int $messageId = 0): void {
    try {
        require_once __DIR__ . '/notifications.php';

        $sender = ['id' => $senderId];
        $st = $GLOBALS['pdo']->prepare("SELECT id, name, role FROM users WHERE id = ?");
        $st->execute([$senderId]);
        $sender = $st->fetch() ?: $sender;
        $senderName = (string) ($sender['name'] ?? 'Someone');

        $title = 'New message from ' . $senderName;
        $text  = mb_substr($subject . ' — ' . msg_snippet($body, 180), 0, 300);
        $link  = msg_page_url((string) ($sender['role'] ?? 'staff')) . '?c=' . $convId;

        if ($kind === 'direct' && $recipientId !== null) {
            $st = $GLOBALS['pdo']->prepare("SELECT role FROM users WHERE id = ?");
            $st->execute([$recipientId]);
            $rrole = (string) $st->fetchColumn();
            $targetLink = msg_page_url($rrole) . '?c=' . $convId;
            notify_user(
                $recipientId, $rrole, 'message_new', $title, $text, $targetLink,
                'conversation', $convId, 'message:' . $convId . ':new:' . $messageId
            );
            return;
        }

        
        if (($sender['role'] ?? '') !== 'customer') {
            $st = $GLOBALS['pdo']->prepare("SELECT customer_id FROM conversations WHERE id = ?");
            $st->execute([$convId]);
            $cid = (int) $st->fetchColumn();
            if ($cid > 0 && $cid !== $senderId) {
                notify_user(
                    $cid, 'customer', 'message_new', $title, $text,
                    BASE_URL . '/customer/messages.php?c=' . $convId,
                    'conversation', $convId, 'message:' . $convId . ':new:' . $messageId . ':' . $cid
                );
            }
        }

        
        $roles = $audience === 'admin'
            ? ['admin']
            : ($audience === 'manager' ? ['manager', 'admin'] : ['staff', 'manager', 'admin']);

        
        $pdo = $GLOBALS['pdo'];
        $in  = implode(',', array_fill(0, count($roles), '?'));
        $st  = $pdo->prepare("SELECT id, role FROM users WHERE is_active = 1 AND role IN ({$in})");
        $st->execute($roles);
        foreach ($st->fetchAll() as $u) {
            if ((int) $u['id'] === $senderId) {
                continue;
            }
            notify_user(
                (int) $u['id'], (string) $u['role'], 'message_new', $title, $text,
                msg_page_url((string) $u['role']) . '?c=' . $convId,
                'conversation', $convId, 'message:' . $convId . ':new:' . $messageId . ':' . (int) $u['id']
            );
        }
    } catch (Throwable $e) {
        error_log('msg_notify_conversation failed: ' . $e->getMessage());
    }
}


function msg_notify_reply(array $conv, array $user, int $convId, string $body, int $messageId = 0): void {
    try {
        require_once __DIR__ . '/notifications.php';

        $title = 'New message from ' . (string) ($user['name'] ?? 'Someone');
        $text  = mb_substr(msg_snippet($body, 180), 0, 300);
        $kind  = (string) ($conv['kind'] ?? '');

        if ($kind === 'direct') {
            $peerId = (int) ($conv['participant_one_id'] ?? 0) === (int) $user['id']
                ? (int) ($conv['participant_two_id'] ?? 0)
                : (int) ($conv['participant_one_id'] ?? 0);
            if ($peerId <= 0 || $peerId === (int) $user['id']) {
                return;
            }
            $st = $GLOBALS['pdo']->prepare("SELECT role FROM users WHERE id = ?");
            $st->execute([$peerId]);
            $pprole = (string) $st->fetchColumn();
            notify_user(
                $peerId, $pprole, 'message_new', $title, $text,
                msg_page_url($pprole) . '?c=' . $convId,
                'conversation', $convId, 'message:' . $convId . ':reply:' . $messageId
            );
            return;
        }

        if ($kind === 'internal') {
            
            $recipients = [];
            if (in_array((string) $user['role'], ['admin', 'manager'], true)) {
                $assigned = (int) ($conv['assigned_staff_id'] ?? 0);
                $created  = (int) ($conv['created_by'] ?? 0);
                $id = $assigned > 0 ? $assigned : $created;
                if ($id > 0) {
                    $recipients[] = $id;
                }
            } else {
                $pdo = $GLOBALS['pdo'];
                $rows = $pdo->query("SELECT id, role FROM users WHERE is_active = 1 AND role IN ('admin','manager')")->fetchAll();
                foreach ($rows as $r) {
                    $recipients[] = (int) $r['id'];
                }
            }
            foreach (array_unique($recipients) as $rid) {
                if ($rid === (int) $user['id']) continue;
                $st = $GLOBALS['pdo']->prepare("SELECT role FROM users WHERE id = ?");
                $st->execute([$rid]);
                $rrole = (string) $st->fetchColumn();
                if ($rrole === '') continue;
                notify_user(
                    $rid, $rrole, 'message_new', $title, $text,
                    msg_page_url($rrole) . '?c=' . $convId,
                    'conversation', $convId, 'message:' . $convId . ':reply:' . $messageId . ':' . $rid
                );
            }
            return;
        }

        
        if ((string) $user['role'] === 'customer') {
            $roles = ($conv['audience'] ?? 'staff') === 'admin'
                ? ['admin']
                : (($conv['audience'] ?? '') === 'manager' ? ['manager', 'admin'] : ['staff', 'manager', 'admin']);
            $pdo = $GLOBALS['pdo'];
            $in  = implode(',', array_fill(0, count($roles), '?'));
            $st  = $pdo->prepare("SELECT id, role FROM users WHERE is_active = 1 AND role IN ({$in})");
            $st->execute($roles);
            foreach ($st->fetchAll() as $u) {
                notify_user(
                    (int) $u['id'], (string) $u['role'], 'message_new', $title, $text,
                    msg_page_url((string) $u['role']) . '?c=' . $convId,
                    'conversation', $convId, 'message:' . $convId . ':reply:' . $messageId . ':' . (int) $u['id']
                );
            }
        } else {
            $cid = (int) ($conv['customer_id'] ?? 0);
            if ($cid > 0) {
                notify_user(
                    $cid, 'customer', 'message_new', $title, $text,
                    BASE_URL . '/customer/messages.php?c=' . $convId,
                    'conversation', $convId, 'message:' . $convId . ':reply:' . $messageId
                );
            }
        }
    } catch (Throwable $e) {
        error_log('msg_notify_reply failed: ' . $e->getMessage());
    }
}


function bv_msg_send(array $user, int $conversationId, string $body): array {
    global $pdo;

    $uid  = (int) $user['id'];
    $role = (string) $user['role'];
    $body = msg_clean_text($body);

    if (($err = msg_validate_body($body)) !== null)   return ['ok' => false, 'error' => $err];
    if (($err = msg_rate_limit_error($uid)) !== null) return ['ok' => false, 'error' => $err];

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT * FROM conversations WHERE id = ? FOR UPDATE");
        $stmt->execute([$conversationId]);
        $conv = $stmt->fetch();

        // The locked row is SELECT * from conversations and therefore has participant IDs
        // but no role aliases. Direct-thread access checks need the participant roles.
        if ($conv && ($conv['kind'] ?? '') === 'direct') {
            $roleStmt = $pdo->prepare('SELECT id, role FROM users WHERE id IN (?, ?)');
            $roleStmt->execute([(int) ($conv['participant_one_id'] ?? 0), (int) ($conv['participant_two_id'] ?? 0)]);
            $participantRoles = [];
            foreach ($roleStmt->fetchAll() as $participant) {
                $participantRoles[(int) $participant['id']] = (string) $participant['role'];
            }
            $conv['p1_role'] = $participantRoles[(int) ($conv['participant_one_id'] ?? 0)] ?? '';
            $conv['p2_role'] = $participantRoles[(int) ($conv['participant_two_id'] ?? 0)] ?? '';
        }

        if (!$conv || !msg_can_access($user, $conv)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Conversation not found.'];
        }
        if ($conv['status'] === 'archived') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'This conversation is archived. Reopen it before replying.'];
        }

        $mid = msg_insert_message($conversationId, $uid, $role, $body);

        
        if ($conv['kind'] === 'customer') {
            $newStatus = $role === 'customer' ? 'open' : 'waiting';
        } else {
            
            $newStatus = 'open';
        }

        $assignSql = '';
        $params    = [$newStatus];
        if ($role === 'staff' && $conv['kind'] === 'customer' && empty($conv['assigned_staff_id'])) {
            $assignSql = ', assigned_staff_id = ?';
            $params[]  = $uid;
        }
        $params[] = $conversationId;

        $pdo->prepare("UPDATE conversations SET status = ?, last_message_at = NOW()" . $assignSql . " WHERE id = ?")
            ->execute($params);

        $pdo->prepare("
            INSERT INTO conversation_reads (conversation_id, user_id, last_read_message_id) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE last_read_message_id = GREATEST(last_read_message_id, VALUES(last_read_message_id))
        ")->execute([$conversationId, $uid, $mid]);

        $pdo->commit();

        
        msg_notify_reply($conv, $user, $conversationId, $body, $mid);

        return ['ok' => true, 'message_id' => $mid];

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('bv_msg_send failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not send your message. Please try again.'];
    }
}


function msg_allowed_status_changes(array $user, array $conv): array {
    if (!msg_can_access($user, $conv)) {
        return [];
    }
    $role = $user['role'];
    if ($role === 'admin') {
        return array_values(array_diff(array_keys(msg_statuses()), [$conv['status']]));
    }
    if (in_array($role, ['staff', 'manager', 'kitchen'], true)) {
        return array_values(array_diff(['open', 'waiting', 'resolved'], [$conv['status']]));
    }
    if ($role === 'customer') {
        return $conv['status'] === 'resolved' || $conv['status'] === 'archived' ? [] : ['resolved'];
    }
    return [];
}

function msg_system_note(int $conversationId, string $text, ?int $actorId = null): void {
    $mid = msg_insert_message($conversationId, null, 'system', $text);
    
    if ($actorId !== null && $actorId > 0) {
        msg_mark_read($conversationId, $actorId, $mid);
    }
}

function msg_set_status(array $user, int $conversationId, string $status): array {
    global $pdo;

    if (!isset(msg_statuses()[$status])) {
        return ['ok' => false, 'error' => 'Unknown status.'];
    }

    $conv = msg_get_conversation($user, $conversationId);
    if (!$conv) {
        return ['ok' => false, 'error' => 'Conversation not found.'];
    }
    if (!in_array($status, msg_allowed_status_changes($user, $conv), true)) {
        return ['ok' => false, 'error' => 'You cannot set that status.'];
    }

    $pdo->prepare("UPDATE conversations SET status = ? WHERE id = ?")->execute([$status, $conversationId]);
    msg_system_note($conversationId, $user['name'] . ' marked this conversation ' . $status . '.', (int) $user['id']);
    log_activity('message_status', 'Conversation #' . $conversationId . ' -> ' . $status, (int) $user['id']);
    return ['ok' => true];
}


function msg_assign(array $user, int $conversationId, ?int $staffId): array {
    global $pdo;

    $conv = msg_get_conversation($user, $conversationId);
    if (!$conv || $conv['kind'] !== 'customer') {
        return ['ok' => false, 'error' => 'Conversation not found.'];
    }
    if ($user['role'] === 'customer' || $user['role'] === 'kitchen') {
        return ['ok' => false, 'error' => 'Not allowed.'];
    }

    if ($user['role'] === 'staff') {
        $mine = (int) $conv['assigned_staff_id'] === (int) $user['id'];
        if ($staffId !== (int) $user['id'] && !($staffId === null && $mine)) {
            return ['ok' => false, 'error' => 'Staff can only assign a conversation to themselves.'];
        }
    }

    $name = 'nobody';
    if ($staffId !== null) {
        $chk = $pdo->prepare("SELECT name FROM users WHERE id = ? AND role = 'staff' AND is_active = 1");
        $chk->execute([$staffId]);
        $name = $chk->fetchColumn();
        if (!$name) {
            return ['ok' => false, 'error' => 'Choose an active staff member.'];
        }
    }

    $pdo->prepare("UPDATE conversations SET assigned_staff_id = ? WHERE id = ?")->execute([$staffId, $conversationId]);
    msg_system_note($conversationId, $user['name'] . ' assigned this conversation to ' . $name . '.', (int) $user['id']);
    log_activity('message_assign', 'Conversation #' . $conversationId . ' -> ' . $name, (int) $user['id']);
    return ['ok' => true];
}


function msg_escalate(array $user, int $conversationId, string $reason = ''): array {
    global $pdo;

    if (!in_array($user['role'], ['staff', 'kitchen'], true)) {
        return ['ok' => false, 'error' => 'Only staff or kitchen can escalate to management.'];
    }
    $conv = msg_get_conversation($user, $conversationId);
    if (!$conv || $conv['kind'] !== 'customer') {
        return ['ok' => false, 'error' => 'Conversation not found.'];
    }
    if ((int) $conv['escalated'] === 1) {
        return ['ok' => false, 'error' => 'This conversation is already escalated.'];
    }

    $reason = mb_substr(msg_clean_text($reason), 0, 300);

    $pdo->beginTransaction();
    try {
        $pdo->prepare("
            UPDATE conversations
               SET audience = 'admin', escalated = 1, status = 'open',
                   assigned_staff_id = COALESCE(assigned_staff_id, ?), last_message_at = NOW()
             WHERE id = ?
        ")->execute([(int) $user['id'], $conversationId]);

        msg_system_note($conversationId, $user['name'] . ' escalated this conversation to an administrator.'
            . ($reason !== '' ? ' Note: ' . $reason : ''), (int) $user['id']);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('msg_escalate failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not escalate. Please try again.'];
    }

    log_activity('message_escalate', 'Conversation #' . $conversationId, (int) $user['id']);

    
    try {
        require_once __DIR__ . '/notifications.php';
        $st = $pdo->query("SELECT id, role FROM users WHERE is_active = 1 AND role = 'admin'");
        foreach ($st->fetchAll() as $a) {
            if ((int) $a['id'] === (int) $user['id']) continue;
            notify_user(
                (int) $a['id'], (string) $a['role'], 'message_escalated',
                'Conversation escalated by ' . (string) $user['name'],
                mb_substr((string) $conv['subject'] . ($reason !== '' ? ' — ' . $reason : ''), 0, 300),
                msg_page_url((string) $a['role']) . '?c=' . $conversationId,
                'conversation', $conversationId, 'message:' . $conversationId . ':escalated:' . (int) $a['id']
            );
        }
    } catch (Throwable $e) {
        error_log('msg_escalate notify failed: ' . $e->getMessage());
    }
    return ['ok' => true];
}



function msg_role_label(string $role): string {
    return [
        'customer' => 'Customer', 'staff' => 'Staff', 'admin' => 'Admin',
        'manager' => 'Manager', 'kitchen' => 'Kitchen', 'system' => 'System',
    ][$role] ?? ucfirst($role);
}


function msg_peer(array $conv, array $user): array {
    $uid  = (int) $user['id'];
    $role = (string) $user['role'];
    $kind = (string) ($conv['kind'] ?? '');

    if ($kind === 'direct') {
        $isOne = (int) ($conv['participant_one_id'] ?? 0) === $uid;
        $name  = $isOne ? ($conv['p2_name'] ?? '') : ($conv['p1_name'] ?? '');
        $prole = $isOne ? ($conv['p2_role'] ?? '') : ($conv['p1_role'] ?? '');
        $pid   = $isOne ? (int) ($conv['participant_two_id'] ?? 0) : (int) ($conv['participant_one_id'] ?? 0);
        return ['id' => $pid, 'name' => $name !== '' ? $name : 'Former user', 'role' => $prole !== '' ? $prole : 'staff'];
    }

    if ($kind === 'internal') {
        if (in_array($role, ['admin', 'manager'], true)) {
            return ['id' => (int) ($conv['assigned_staff_id'] ?? 0), 'name' => $conv['staff_name'] ?: 'Team member', 'role' => 'staff'];
        }
        return ['id' => (int) ($conv['created_by'] ?? 0), 'name' => 'Management', 'role' => 'admin'];
    }

    
    if ($role === 'customer') {
        $isAdmin = ($conv['audience'] ?? '') === 'admin';
        $isMgr   = ($conv['audience'] ?? '') === 'manager';
        return [
            'id'   => (int) ($conv['assigned_staff_id'] ?? 0),
            'name' => $conv['staff_name'] ?: ($isAdmin ? 'Management' : ($isMgr ? 'Manager' : 'Bella Vista team')),
            'role' => $conv['staff_name'] ? 'staff' : ($isAdmin ? 'admin' : ($isMgr ? 'manager' : 'staff')),
        ];
    }

    return ['id' => (int) ($conv['customer_id'] ?? 0), 'name' => $conv['customer_name'] ?? 'Customer', 'role' => 'customer'];
}


function msg_recipients_by_role(array $excludeUser): array {
    global $pdo;
    $roles = msg_role_targets((string) ($excludeUser['role'] ?? ''));
    if (!$roles) return [];
    $in = implode(',', array_fill(0, count($roles), '?'));
    $stmt = $pdo->prepare("SELECT id, name, role FROM users WHERE is_active = 1 AND role IN ({$in}) AND id <> ? ORDER BY role ASC, name ASC");
    $stmt->execute(array_merge($roles, [(int) $excludeUser['id']]));
    $out = [];
    foreach ($stmt->fetchAll() as $row) $out[$row['role']][] = $row;
    return $out;
}


function msg_initials(?string $name): string {
    $parts = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (!$parts) {
        return '?';
    }
    $first = mb_substr($parts[0], 0, 1);
    $last  = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1) : '';
    return mb_strtoupper($first . $last);
}


function msg_avatar_html(?string $name, string $role, string $size = ''): string {
    $role = in_array($role, ['customer', 'staff', 'admin', 'manager', 'kitchen', 'system'], true) ? $role : 'staff';
    return '<span class="msg-avatar role-' . e($role) . ($size !== '' ? ' msg-avatar-' . e($size) : '') . '" aria-hidden="true">'
         . e(msg_initials($name)) . '</span>';
}

function msg_snippet(?string $text, int $len = 90): string {
    $text = trim(preg_replace('/\s+/u', ' ', (string) $text) ?? '');
    return mb_strlen($text) > $len ? mb_substr($text, 0, $len - 1) . '…' : $text;
}

function msg_page_url(string $role): string {
    $dir = ['customer' => 'customer', 'staff' => 'staff', 'admin' => 'admin', 'manager' => 'manager', 'kitchen' => 'kitchen'][$role] ?? 'customer';
    return BASE_URL . '/' . $dir . '/messages.php';
}


function msg_nav_badge_html(string $extraClass = ''): string {
    $u = current_user();
    $n = $u ? msg_unread_total($u) : 0;
    return '<span class="msg-badge' . ($extraClass !== '' ? ' ' . e($extraClass) : '') . '" data-msg-badge' . ($n > 0 ? '' : ' hidden') . ' aria-label="unread messages">'
         . ($n > 99 ? '99+' : (int) $n) . '</span>';
}
