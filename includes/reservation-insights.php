<?php

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/reservation-settings.php';
require_once __DIR__ . '/reservation-engine.php';

function get_insights_range(): array {
    $dateTo   = get('date_to', date('Y-m-d'));
    $dateFrom = get('date_from', date('Y-m-d', strtotime($dateTo . ' -29 days')));

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $dateFrom = date('Y-m-d', strtotime('-29 days'));
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $dateTo = date('Y-m-d');
    }

    $fromTs = strtotime($dateFrom);
    $toTs   = strtotime($dateTo);

    if ($fromTs > $toTs) {
        $tmp      = $dateFrom;
        $dateFrom = $dateTo;
        $dateTo   = $tmp;
        $fromTs   = strtotime($dateFrom);
        $toTs     = strtotime($dateTo);
    }

    $days = (int) round(($toTs - $fromTs) / 86400) + 1;

    if ($days > 365) {
        $days     = 365;
        $dateFrom = date('Y-m-d', strtotime('-364 days', $toTs));
        $fromTs   = strtotime($dateFrom);
    }

    $prevTo   = date('Y-m-d', strtotime('-1 day', $fromTs));
    $prevFrom = date('Y-m-d', strtotime('-' . ($days - 1) . ' days', strtotime($prevTo)));

    return [
        'from'      => $dateFrom,
        'to'        => $dateTo,
        'days'      => $days,
        'prev_from' => $prevFrom,
        'prev_to'   => $prevTo,
    ];
}

function get_insights_kpis(string $from, string $to): array {
    global $pdo;

    $stmt = $pdo->prepare("
        SELECT
            COUNT(*)                                                                                   AS total,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END)                                       AS cancelled,
            SUM(CASE WHEN status = 'no_show'   THEN 1 ELSE 0 END)                                       AS no_show,
            SUM(CASE WHEN status IN ('pending','confirmed','checked_in','completed')
                     THEN guest_count ELSE 0 END)                                                       AS guests,
            SUM(CASE WHEN status IN ('pending','confirmed','checked_in','completed')
                     THEN 1 ELSE 0 END)                                                                 AS active_res
        FROM reservations
        WHERE reservation_date BETWEEN ? AND ?
    ");
    $stmt->execute([$from, $to]);
    $row = $stmt->fetch() ?: [];

    $total     = (int) ($row['total']     ?? 0);
    $cancelled = (int) ($row['cancelled'] ?? 0);
    $noShow    = (int) ($row['no_show']   ?? 0);
    $guests    = (int) ($row['guests']    ?? 0);
    $activeRes = (int) ($row['active_res'] ?? 0);

    return [
        'total'             => $total,
        'cancelled'         => $cancelled,
        'no_show'           => $noShow,
        'guests'            => $guests,
        'active_res'        => $activeRes,
        'avg_party_size'    => $activeRes > 0 ? round($guests / $activeRes, 1) : 0,
        'cancellation_rate' => $total > 0 ? round(($cancelled / $total) * 100, 1) : 0,
        'no_show_rate'      => $total > 0 ? round(($noShow / $total) * 100, 1) : 0,
    ];
}

function get_insights_volume(string $from, string $to): array {
    global $pdo;

    $stmt = $pdo->prepare("
        SELECT reservation_date, COUNT(*) AS total
        FROM reservations
        WHERE reservation_date BETWEEN ? AND ?
        GROUP BY reservation_date
        ORDER BY reservation_date ASC
    ");
    $stmt->execute([$from, $to]);
    $rows = $stmt->fetchAll();

    $byDate = [];
    $cur = strtotime($from);
    $end = strtotime($to);
    while ($cur <= $end) {
        $byDate[date('Y-m-d', $cur)] = 0;
        $cur = strtotime('+1 day', $cur);
    }
    foreach ($rows as $r) {
        $byDate[$r['reservation_date']] = (int) $r['total'];
    }
    return $byDate;
}

function get_insights_hour_buckets(string $from, string $to): array {
    global $pdo;

    $stmt = $pdo->prepare("
        SELECT
            HOUR(reservation_time) AS hr,
            IF(MINUTE(reservation_time) >= 30, 30, 0) AS min_bucket,
            COUNT(*) AS total
        FROM reservations
        WHERE reservation_date BETWEEN ? AND ?
          AND status IN ('pending','confirmed','checked_in','completed')
        GROUP BY HOUR(reservation_time), IF(MINUTE(reservation_time) >= 30, 30, 0)
    ");
    $stmt->execute([$from, $to]);

    $found = [];
    while ($row = $stmt->fetch()) {
        $key = sprintf('%02d:%02d', (int) $row['hr'], (int) $row['min_bucket']);
        $found[$key] = (int) $row['total'];
    }

    $openMin  = time_to_minutes(get_opening_time());
    $closeMin = time_to_minutes(get_closing_time());
    $dur      = get_reservation_duration();

    $slots = [];
    for ($m = $openMin; $m + $dur <= $closeMin; $m += 30) {
        $key = substr(minutes_to_time($m), 0, 5);
        $slots[$key] = $found[$key] ?? 0;
    }
    return $slots;
}

function get_insights_weekdays(string $from, string $to): array {
    global $pdo;

    $stmt = $pdo->prepare("
        SELECT reservation_date
        FROM reservations
        WHERE reservation_date BETWEEN ? AND ?
          AND status IN ('pending','confirmed','checked_in','completed')
    ");
    $stmt->execute([$from, $to]);

    $buckets = array_fill(0, 7, 0);
    while ($row = $stmt->fetch()) {
        $dow = (int) date('w', strtotime($row['reservation_date']));
        $buckets[$dow]++;
    }
    return $buckets;
}

function get_insights_tables(string $from, string $to, int $limit = 10): array {
    global $pdo;

    $stmt = $pdo->prepare("
        SELECT t.id, t.table_number, t.table_type, t.capacity,
               COUNT(r.id) AS reservations
        FROM tables t
        LEFT JOIN reservations r
            ON r.table_id = t.id
           AND r.reservation_date BETWEEN ? AND ?
           AND r.status IN ('pending','confirmed','checked_in','completed')
        WHERE t.is_active = 1
        GROUP BY t.id, t.table_number, t.table_type, t.capacity
        ORDER BY reservations DESC, t.table_number ASC
        LIMIT {$limit}
    ");
    $stmt->execute([$from, $to]);
    return $stmt->fetchAll();
}

function get_insights_table_types(string $from, string $to): array {
    global $pdo;

    $stmt = $pdo->prepare("
        SELECT t.table_type, COUNT(r.id) AS reservations
        FROM tables t
        LEFT JOIN reservations r
            ON r.table_id = t.id
           AND r.reservation_date BETWEEN ? AND ?
           AND r.status IN ('pending','confirmed','checked_in','completed')
        WHERE t.is_active = 1
        GROUP BY t.table_type
    ");
    $stmt->execute([$from, $to]);

    $out = ['standard' => 0, 'family' => 0, 'vip' => 0];
    while ($row = $stmt->fetch()) {
        if (isset($out[$row['table_type']])) {
            $out[$row['table_type']] = (int) $row['reservations'];
        }
    }
    return $out;
}

function get_insights_most_reserved_type(array $types): ?string {
    $max    = 0;
    $winner = null;

    foreach ($types as $type => $count) {
        if ($count > $max) {
            $max    = (int) $count;
            $winner = $type;
        }
    }

    return $winner;
}

function get_insights_status(string $from, string $to): array {
    global $pdo;

    $stmt = $pdo->prepare("
        SELECT status, COUNT(*) AS total
        FROM reservations
        WHERE reservation_date BETWEEN ? AND ?
        GROUP BY status
    ");
    $stmt->execute([$from, $to]);

    $out = [
        'pending'    => 0,
        'confirmed'  => 0,
        'checked_in' => 0,
        'completed'  => 0,
        'cancelled'  => 0,
        'rejected'   => 0,
        'no_show'    => 0,
    ];
    while ($row = $stmt->fetch()) {
        if (isset($out[$row['status']])) {
            $out[$row['status']] = (int) $row['total'];
        }
    }
    return $out;
}

function get_insights_observations(array $kpis, array $prev, array $weekdays, array $hours, array $tables, array $types = []): array {
    $dowNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    $obs = [];

    if ($kpis['total'] === 0) {
        $obs[] = 'No reservations in this period yet. Book some and check back.';
        return $obs;
    }

    if (!empty($weekdays)) {
        $max = max($weekdays);
        if ($max > 0) {
            $idx = array_search($max, $weekdays, true);
            $obs[] = $dowNames[$idx] . ' is the busiest day with ' . $max . ' reservation' . ($max === 1 ? '' : 's') . '.';
        }
    }

    if (!empty($hours)) {
        $max = max($hours);
        if ($max > 0) {
            $peak = array_search($max, $hours, true);
            $obs[] = format_time_display($peak . ':00') . ' is the peak booking time (' . $max . ' booking' . ($max === 1 ? '' : 's') . ').';
        }
    }

    if (!empty($types)) {
        $winner = get_insights_most_reserved_type($types);
        $sum    = array_sum($types);
        if ($winner !== null && $sum > 0) {
            $pct = round(($types[$winner] / $sum) * 100);
            $obs[] = ucfirst($winner) . ' is the most booked table type ('
                   . $types[$winner] . ' of ' . $sum . ' · ' . $pct . '%).';
        }
    }

    if (!empty($tables) && (int) $tables[0]['reservations'] > 0) {
        $counts    = array_map(function ($t) { return (int) $t['reservations']; }, $tables);
        $topCount  = $counts[0];
        $avgCount  = array_sum($counts) / max(1, count($counts));

        if ($topCount >= $avgCount * 1.25 || count($counts) <= 3) {
            $top = $tables[0];
            $obs[] = 'Table ' . $top['table_number'] . ' has the highest utilization ('
                   . $topCount . ' booking' . ($topCount === 1 ? '' : 's') . ').';
        }
    }

    if ($prev['total'] >= 3) {
        $delta = $kpis['cancellation_rate'] - $prev['cancellation_rate'];
        if (abs($delta) >= 5) {
            $obs[] = 'Cancellation rate ' . ($delta > 0 ? 'increased' : 'decreased')
                   . ' to ' . $kpis['cancellation_rate'] . '% (was '
                   . $prev['cancellation_rate'] . '% in the previous period).';
        }
    }

    if ($prev['avg_party_size'] > 0 && abs($kpis['avg_party_size'] - $prev['avg_party_size']) >= 0.3) {
        $delta = round($kpis['avg_party_size'] - $prev['avg_party_size'], 1);
        $obs[] = 'Average party size is ' . $kpis['avg_party_size'] . ' guests ('
               . ($delta > 0 ? '+' : '') . $delta . ' vs the previous period).';
    }

    if ($kpis['no_show_rate'] >= 10) {
        $obs[] = 'No-show rate is ' . $kpis['no_show_rate'] . '% — consider sending reminders before the slot.';
    }

    if (empty($obs)) {
        $obs[] = 'Quiet period — no standout patterns to report yet.';
    }

    return $obs;
}

function kpi_delta($current, $previous, string $metric): array {
    $cur  = (float) $current;
    $prev = (float) $previous;

    if ($prev <= 0 && $cur <= 0) {
        return ['pct' => 0, 'dir' => 'flat', 'tone' => 'neutral', 'show' => false];
    }
    if ($prev <= 0) {
        return ['pct' => 0, 'dir' => 'up', 'tone' => 'good', 'show' => true];
    }

    $delta = $cur - $prev;
    $pct   = round(abs($delta) / $prev * 100, 1);

    $dir = 'flat';
    if (abs($delta) < 0.05) {
        $dir = 'flat';
    } elseif ($delta > 0) {
        $dir = 'up';
    } else {
        $dir = 'down';
    }

    $positive = ['total', 'guests', 'avg_party_size'];
    $negative = ['cancellation_rate', 'no_show_rate'];

    $tone = 'neutral';
    if (in_array($metric, $positive, true)) {
        $tone = $dir === 'up' ? 'good' : ($dir === 'down' ? 'bad' : 'neutral');
    } elseif (in_array($metric, $negative, true)) {
        $tone = $dir === 'down' ? 'good' : ($dir === 'up' ? 'bad' : 'neutral');
    }

    return ['pct' => $pct, 'dir' => $dir, 'tone' => $tone, 'show' => true];
}


function get_insights_revenue(string $from, string $to): array {
    global $pdo;

    $st = $pdo->prepare("
        SELECT COALESCE(SUM(o.subtotal), 0) AS sales, COUNT(*) AS orders
        FROM orders o
        JOIN reservations r ON r.id = o.reservation_id
        WHERE r.reservation_date BETWEEN ? AND ? AND o.status <> 'cancelled'
    ");
    $st->execute([$from, $to]);
    $food = $st->fetch() ?: ['sales' => 0, 'orders' => 0];

    $st = $pdo->prepare("
        SELECT r.reservation_date AS d, SUM(o.subtotal) AS sales
        FROM orders o
        JOIN reservations r ON r.id = o.reservation_id
        WHERE r.reservation_date BETWEEN ? AND ? AND o.status <> 'cancelled'
        GROUP BY r.reservation_date
        ORDER BY sales DESC, r.reservation_date ASC
        LIMIT 1
    ");
    $st->execute([$from, $to]);
    $best = $st->fetch() ?: null;

    $st = $pdo->prepare("
        SELECT
            COALESCE(SUM(CASE WHEN status IN ('pending','confirmed','checked_in','completed') THEN reservation_fee ELSE 0 END), 0) AS fees_booked,
            COALESCE(SUM(CASE WHEN fee_forfeited = 1 THEN reservation_fee ELSE 0 END), 0) AS fees_forfeited
        FROM reservations
        WHERE reservation_date BETWEEN ? AND ?
    ");
    $st->execute([$from, $to]);
    $fees = $st->fetch() ?: ['fees_booked' => 0, 'fees_forfeited' => 0];

    $st = $pdo->prepare("
        SELECT p.method, p.status, COUNT(*) AS n, COALESCE(SUM(p.amount), 0) AS total
        FROM payments p
        JOIN reservations r ON r.id = p.reservation_id
        WHERE r.reservation_date BETWEEN ? AND ?
        GROUP BY p.method, p.status
        ORDER BY p.method ASC, p.status ASC
    ");
    $st->execute([$from, $to]);
    $payments = $st->fetchAll();

    $collected = 0.0;
    $awaiting  = 0.0;
    foreach ($payments as $p) {
        if ($p['status'] === 'paid') {
            $collected += (float) $p['total'];
        } elseif (in_array($p['status'], ['pending', 'pending_verification'], true)) {
            $awaiting += (float) $p['total'];
        }
    }

    $days = max(1, (int) round((strtotime($to) - strtotime($from)) / 86400) + 1);

    return [
        'food_sales'     => round((float) $food['sales'], 2),
        'food_orders'    => (int) $food['orders'],
        'food_per_day'   => round((float) $food['sales'] / $days, 2),
        'best_day'       => $best ? ['date' => $best['d'], 'sales' => round((float) $best['sales'], 2)] : null,
        'fees_booked'    => round((float) $fees['fees_booked'], 2),
        'fees_forfeited' => round((float) $fees['fees_forfeited'], 2),
        'collected'      => round($collected, 2),
        'awaiting'       => round($awaiting, 2),
        'payments'       => $payments,
    ];
}
