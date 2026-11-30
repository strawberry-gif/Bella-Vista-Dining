<?php

require_once __DIR__ . '/functions.php';

function get_report_rows(string $from, string $to, string $statusFilter = 'all'): array {
    global $pdo;

    $sql = "
        SELECT r.id, r.reservation_date, r.reservation_time, r.reservation_end,
               r.guest_count, r.reservation_fee, r.status, r.created_at,
               t.table_number, t.table_type, t.capacity AS table_capacity,
               u.name AS customer_name, u.email AS customer_email
        FROM reservations r
        JOIN tables t ON t.id = r.table_id
        JOIN users  u ON u.id = r.user_id
        WHERE r.reservation_date BETWEEN :from AND :to
    ";

    $params = [':from' => $from, ':to' => $to];

    if ($statusFilter !== 'all') {
        $sql .= " AND r.status = :status ";
        $params[':status'] = $statusFilter;
    }

    $sql .= " ORDER BY r.reservation_date ASC, r.reservation_time ASC, r.id ASC ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function get_report_summary(array $rows): array {
    $summary = [
        'total'      => count($rows),
        'pending'    => 0,
        'confirmed'  => 0,
        'checked_in' => 0,
        'completed'  => 0,
        'cancelled'  => 0,
        'rejected'   => 0,
        'no_show'    => 0,
        'guests'     => 0,
        'fees'       => 0.0,
    ];

    foreach ($rows as $r) {
        if (isset($summary[$r['status']])) $summary[$r['status']]++;

        if (in_array($r['status'], ['pending', 'confirmed', 'checked_in', 'completed'], true)) {
            $summary['guests'] += (int) $r['guest_count'];
            $summary['fees']   += (float) ($r['reservation_fee'] ?? 0);
        }
    }

    return $summary;
}

function get_activity_logs_filtered(array $filters, int $limit = 50, int $offset = 0): array {
    global $pdo;

    $where  = [];
    $params = [];

    if (!empty($filters['date_from'])) {
        $where[] = "DATE(al.created_at) >= :date_from";
        $params[':date_from'] = $filters['date_from'];
    }
    if (!empty($filters['date_to'])) {
        $where[] = "DATE(al.created_at) <= :date_to";
        $params[':date_to'] = $filters['date_to'];
    }
    if (!empty($filters['action'])) {
        $where[] = "al.action = :action";
        $params[':action'] = $filters['action'];
    }
    if (!empty($filters['user_id'])) {
        $where[] = "al.user_id = :user_id";
        $params[':user_id'] = (int) $filters['user_id'];
    }
    if (!empty($filters['search'])) {
        $where[] = "(al.action LIKE :s1 OR al.details LIKE :s2)";
        $params[':s1'] = $params[':s2'] = '%' . $filters['search'] . '%';
    }

    $sql = "
        SELECT al.id, al.action, al.details, al.created_at,
               u.name AS user_name, u.email AS user_email, u.role AS user_role
        FROM activity_logs al
        LEFT JOIN users u ON u.id = al.user_id
    ";
    if ($where) $sql .= " WHERE " . implode(' AND ', $where);
    $sql .= " ORDER BY al.created_at DESC, al.id DESC LIMIT {$limit} OFFSET {$offset}";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function count_activity_logs_filtered(array $filters): int {
    global $pdo;

    $where  = [];
    $params = [];

    if (!empty($filters['date_from'])) { $where[] = "DATE(created_at) >= :date_from"; $params[':date_from'] = $filters['date_from']; }
    if (!empty($filters['date_to']))   { $where[] = "DATE(created_at) <= :date_to";   $params[':date_to']   = $filters['date_to']; }
    if (!empty($filters['action']))    { $where[] = "action = :action";               $params[':action']    = $filters['action']; }
    if (!empty($filters['user_id']))   { $where[] = "user_id = :user_id";             $params[':user_id']   = (int) $filters['user_id']; }
    if (!empty($filters['search']))    { $where[] = "(action LIKE :s1 OR details LIKE :s2)"; $params[':s1'] = $params[':s2'] = '%' . $filters['search'] . '%'; }

    $sql = "SELECT COUNT(*) FROM activity_logs";
    if ($where) $sql .= " WHERE " . implode(' AND ', $where);

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

function get_reservation_logs_filtered(array $filters, int $limit = 50, int $offset = 0): array {
    global $pdo;

    $where  = [];
    $params = [];

    if (!empty($filters['date_from'])) {
        $where[] = "DATE(rl.created_at) >= :date_from";
        $params[':date_from'] = $filters['date_from'];
    }
    if (!empty($filters['date_to'])) {
        $where[] = "DATE(rl.created_at) <= :date_to";
        $params[':date_to'] = $filters['date_to'];
    }
    if (!empty($filters['action'])) {
        $where[] = "rl.action = :action";
        $params[':action'] = $filters['action'];
    }
    if (!empty($filters['user_id'])) {
        $where[] = "rl.performed_by = :user_id";
        $params[':user_id'] = (int) $filters['user_id'];
    }
    if (!empty($filters['search'])) {
        $where[] = "(rl.action LIKE :s1 OR rl.notes LIKE :s2 OR u.name LIKE :s3)";
        $params[':s1'] = $params[':s2'] = $params[':s3'] = '%' . $filters['search'] . '%';
    }

    $sql = "
        SELECT rl.id, rl.reservation_id, rl.action, rl.notes, rl.created_at,
               u.name AS user_name, u.email AS user_email, u.role AS user_role,
               r.reservation_date, r.reservation_time, r.status AS reservation_status,
               t.table_number,
               cu.name AS customer_name
        FROM reservation_logs rl
        LEFT JOIN users u  ON u.id = rl.performed_by
        LEFT JOIN reservations r ON r.id = rl.reservation_id
        LEFT JOIN tables t ON t.id = r.table_id
        LEFT JOIN users cu ON cu.id = r.user_id
    ";
    if ($where) $sql .= " WHERE " . implode(' AND ', $where);
    $sql .= " ORDER BY rl.created_at DESC, rl.id DESC LIMIT {$limit} OFFSET {$offset}";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function count_reservation_logs_filtered(array $filters): int {
    global $pdo;

    $where  = [];
    $params = [];

    if (!empty($filters['date_from'])) { $where[] = "DATE(rl.created_at) >= :date_from"; $params[':date_from'] = $filters['date_from']; }
    if (!empty($filters['date_to']))   { $where[] = "DATE(rl.created_at) <= :date_to";   $params[':date_to']   = $filters['date_to']; }
    if (!empty($filters['action']))    { $where[] = "rl.action = :action";               $params[':action']    = $filters['action']; }
    if (!empty($filters['user_id']))   { $where[] = "rl.performed_by = :user_id";        $params[':user_id']   = (int) $filters['user_id']; }
    if (!empty($filters['search']))    { $where[] = "(rl.action LIKE :s1 OR rl.notes LIKE :s2 OR u.name LIKE :s3)"; $params[':s1'] = $params[':s2'] = $params[':s3'] = '%' . $filters['search'] . '%'; }

    $sql = "
        SELECT COUNT(*)
        FROM reservation_logs rl
        LEFT JOIN users u ON u.id = rl.performed_by
    ";
    if ($where) $sql .= " WHERE " . implode(' AND ', $where);

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

function get_all_settings(): array {
    global $pdo;

    $rows = $pdo->query("SELECT setting_key, setting_value, updated_at FROM settings ORDER BY setting_key ASC")->fetchAll();
    $out = [];
    foreach ($rows as $r) {
        $out[$r['setting_key']] = $r;
    }
    return $out;
}

function update_setting(string $key, string $value): bool {
    global $pdo;

    
    
    
    $upd = $pdo->prepare("
        INSERT INTO settings (setting_key, setting_value)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ");
    $upd->execute([$key, $value]);
    return true;
}