<?php

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/reservation-settings.php';
require_once __DIR__ . '/reservation-engine.php';

function get_staff_reservations(?string $date = null, ?string $status = null, string $search = ''): array {
    global $pdo;

    $sql = "
        SELECT r.*,
               t.table_number, t.table_type, t.capacity AS table_capacity,
               u.name AS customer_name, u.email AS customer_email
        FROM reservations r
        JOIN tables t ON t.id = r.table_id
        JOIN users  u ON u.id = r.user_id
        WHERE 1 = 1
    ";

    $params = [];

    if ($date !== null && $date !== '') {
        $sql .= " AND r.reservation_date = :date ";
        $params[':date'] = $date;
    }

    if ($status !== null && $status !== '' && $status !== 'all') {
        $sql .= " AND r.status = :status ";
        $params[':status'] = $status;
    }

    $sql .= reservation_search_clause($search, $params);

    $sql .= " ORDER BY r.reservation_date ASC, r.reservation_time ASC, r.id ASC ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function format_floor_res(array $r): array {
    return [
        'id'             => (int) $r['id'],
        'time'           => substr($r['reservation_time'], 0, 5),
        'end'            => substr($r['reservation_end'], 0, 5),
        'time_display'   => format_time_display($r['reservation_time']),
        'end_display'    => format_time_display($r['reservation_end']),
        'guest_count'    => (int) $r['guest_count'],
        'status'         => $r['status'],
        'customer_name'  => $r['customer_name'] ?? '',
        'customer_email' => $r['customer_email'] ?? '',
        'checked_in'     => ($r['status'] ?? '') === 'checked_in',
        'past_grace'     => isset($r['reservation_date'], $r['reservation_time']) && is_reservation_overdue($r),
        'special_requests' => (string) ($r['special_requests'] ?? ''),
    ];
}


function floor_display_status(string $physical, bool $physicalApplies, array $overlapping): string {
    if ($physicalApplies && ($physical === 'occupied' || $physical === 'cleaning')) {
        return $physical;
    }
    $hasConfirmed = false;
    $hasPending = false;
    foreach ($overlapping as $r) {
        $reservationStatus = strtolower(trim((string) ($r['status'] ?? '')));
        if ($reservationStatus === 'checked_in') {
            return 'occupied';
        }
        if ($reservationStatus === 'confirmed') $hasConfirmed = true;
        if ($reservationStatus === 'pending') $hasPending = true;
    }
    // A confirmed booking takes precedence if multiple reservations overlap in legacy data.
    if ($hasConfirmed) return 'reserved';
    if ($hasPending) return 'pending_approval';
    if ($physicalApplies && $physical === 'reserved') {
        return 'reserved';          
    }
    return 'available';
}


function floor_view_timestamp(string $date, ?string $time): int {
    $today = date('Y-m-d');
    if ($time !== null && $time !== '') {
        $ts = strtotime($date . ' ' . normalize_time($time));
        if ($ts !== false) {
            return $ts;
        }
    }
    if ($date === $today) {
        return time();
    }
    $ts = strtotime($date . ' ' . get_opening_time());
    return $ts !== false ? $ts : time();
}

function get_floor_plan_data(string $date, ?string $time = null): array {
    global $pdo;

    $tables = $pdo->query("
        SELECT id, table_number, table_type, capacity, status, position_x, position_y
        FROM tables
        WHERE is_active = 1
        ORDER BY table_number ASC
    ")->fetchAll();

    $stmt = $pdo->prepare("
        SELECT r.id, r.table_id, r.reservation_date, r.reservation_time, r.reservation_end,
               r.guest_count, r.status, r.special_requests,
               u.name AS customer_name, u.email AS customer_email
        FROM reservations r
        JOIN users u ON u.id = r.user_id
        WHERE r.reservation_date = ?
          AND r.status IN ('pending', 'confirmed', 'checked_in')
        ORDER BY r.reservation_time ASC, r.id ASC
    ");
    $stmt->execute([$date]);
    $rows = $stmt->fetchAll();

    $byTable = [];
    foreach ($rows as $r) {
        $byTable[(int) $r['table_id']][] = $r;
    }

    $at              = floor_view_timestamp($date, $time);
    $isToday         = $date === date('Y-m-d');
    $physicalApplies = $isToday && abs($at - time()) <= 15 * 60;
    $earlySecs       = get_checkin_early_minutes() * 60;
    $requests        = $isToday ? table_requests_active_by_table() : [];

    $payload = [];

    foreach ($tables as $t) {
        $tid  = (int) $t['id'];
        $list = $byTable[$tid] ?? [];

        $current = null;
        $next    = null;
        $overdue = null;
        $overlap = [];

        foreach ($list as $r) {
            $startTs = strtotime($r['reservation_date'] . ' ' . $r['reservation_time']);
            $endTs   = strtotime($r['reservation_date'] . ' ' . $r['reservation_end']);

            if ($r['status'] === 'checked_in') {
                if (!$current) $current = $r;
                if ($startTs - $earlySecs <= $at && $at < max($endTs, $isToday ? time() : $endTs)) {
                    $overlap[] = $r;
                }
                continue;
            }

            if ($startTs <= $at && $at < $endTs) {
                if (!$current) $current = $r;
                $overlap[] = $r;
                continue;
            }

            if ($startTs - $earlySecs <= $at && $at < $startTs) {
                $overlap[] = $r;            
            }

            if ($endTs <= $at && in_array($r['status'], ['pending', 'confirmed'], true)) {
                if (!$overdue) $overdue = $r;
                continue;
            }

            if ($startTs > $at && !$next) {
                $next = $r;
            }
        }

        $display = floor_display_status((string) $t['status'], $physicalApplies, $overlap);

        $payload[] = [
            'id'              => $tid,
            'table_number'    => $t['table_number'],
            'table_type'      => $t['table_type'],
            'capacity'        => (int) $t['capacity'],
            'status'          => $display,
            'physical_status' => $t['status'],
            'position_x'      => (float) $t['position_x'],
            'position_y'      => (float) $t['position_y'],
            'current'         => $current ? format_floor_res($current) : null,
            'next'            => $next    ? format_floor_res($next)    : null,
            'overdue'         => $overdue ? format_floor_res($overdue) : null,
            'today'           => array_map('format_floor_res', $list),
            'requests'        => $requests[$tid] ?? [],
        ];
    }

    return $payload;
}

function get_floor_stats(array $tables): array {
    $stats = [
        'total'      => count($tables),
        'available'  => 0,
        'reserved'   => 0,
        'occupied'   => 0,
        'cleaning'   => 0,
        'with_today' => 0,
    ];

    foreach ($tables as $t) {
        if (isset($stats[$t['status']])) {
            $stats[$t['status']]++;
        }
        if (!empty($t['today'])) {
            $stats['with_today']++;
        }
    }

    return $stats;
}


function reservation_search_clause(string $q, array &$params): string {
    $q = trim($q);
    if ($q === '') {
        return '';
    }

    $like = '%' . $q . '%';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;

    $sql = ' AND (u.name LIKE :q1 OR u.email LIKE :q2 OR t.table_number LIKE :q3';
    if (ctype_digit($q)) {
        $params[':qid'] = (int) $q;
        $sql .= ' OR r.id = :qid';
    }

    return $sql . ') ';
}

function search_reservations(array $f, int $limit = 25, int $offset = 0): array {
    global $pdo;

    $valid = ['pending', 'confirmed', 'checked_in', 'completed', 'cancelled', 'rejected', 'no_show'];
    $dateRe = '/^\d{4}-\d{2}-\d{2}$/';

    $params = [];
    $where  = ' WHERE 1 = 1 ';

    $status = (string) ($f['status'] ?? '');
    if (in_array($status, $valid, true)) {
        $where .= ' AND r.status = :status ';
        $params[':status'] = $status;
    }

    $from = (string) ($f['date_from'] ?? '');
    if (preg_match($dateRe, $from)) {
        $where .= ' AND r.reservation_date >= :date_from ';
        $params[':date_from'] = $from;
    }

    $to = (string) ($f['date_to'] ?? '');
    if (preg_match($dateRe, $to)) {
        $where .= ' AND r.reservation_date <= :date_to ';
        $params[':date_to'] = $to;
    }

    $where .= reservation_search_clause((string) ($f['q'] ?? ''), $params);

    $dir    = (($f['order'] ?? 'asc') === 'desc') ? 'DESC' : 'ASC';
    $limit  = max(1, min(200, $limit));
    $offset = max(0, $offset);

    $from_sql = " FROM reservations r
                  JOIN tables t ON t.id = r.table_id
                  JOIN users  u ON u.id = r.user_id " . $where;

    $cnt = $pdo->prepare("SELECT COUNT(*) " . $from_sql);
    $cnt->execute($params);
    $total = (int) $cnt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT r.*, t.table_number, t.table_type, t.capacity AS table_capacity,
               u.name AS customer_name, u.email AS customer_email "
        . $from_sql . "
        ORDER BY r.reservation_date {$dir}, r.reservation_time {$dir}, r.id {$dir}
        LIMIT {$limit} OFFSET {$offset}
    ");
    $stmt->execute($params);

    return ['rows' => $stmt->fetchAll(), 'total' => $total];
}
