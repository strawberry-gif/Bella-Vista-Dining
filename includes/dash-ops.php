<?php


require_once __DIR__ . '/dash-master.php';
require_once __DIR__ . '/dash-widgets.php';
require_once __DIR__ . '/operations-reports.php';


function mx_order_counts_today(): array {
    global $pdo;
    $c = ['pending' => 0, 'preparing' => 0, 'ready' => 0, 'served' => 0];
    $st = $pdo->prepare("SELECT o.status, COUNT(*) AS n FROM orders o JOIN reservations r ON r.id = o.reservation_id
                         WHERE r.reservation_date = ? AND o.status IN ('pending','preparing','ready','served') GROUP BY o.status");
    $st->execute([date('Y-m-d')]);
    foreach ($st->fetchAll() as $row) {
        $c[$row['status']] = (int) $row['n'];
    }
    return $c;
}


function mx_recent_reservation_events(int $limit = 5): array {
    global $pdo;
    $st = $pdo->prepare("SELECT l.action, l.created_at, t.table_number, u.name AS customer, r.guest_count
                         FROM reservation_logs l
                         JOIN reservations r ON r.id = l.reservation_id
                         JOIN tables t ON t.id = r.table_id
                         JOIN users u ON u.id = r.user_id
                         ORDER BY l.id DESC LIMIT " . (int) $limit);
    $st->execute();
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $out[] = [$r['customer'], ucfirst(str_replace('_', ' ', (string) $r['action'])) . ' · Table ' . $r['table_number'],
                  ['Reservation', (int) $r['guest_count'] . ' guests'], date('H:i', strtotime((string) $r['created_at']))];
    }
    return $out;
}


function mx_recent_orders(int $limit = 5): array {
    global $pdo;
    $st = $pdo->prepare("SELECT o.id, o.status, o.created_at, t.table_number
                         FROM orders o JOIN reservations r ON r.id = o.reservation_id JOIN tables t ON t.id = r.table_id
                         ORDER BY o.id DESC LIMIT " . (int) $limit);
    $st->execute();
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $out[] = ['Table ' . $r['table_number'], 'Order #' . (int) $r['id'], [ucfirst((string) $r['status']), 'Table ' . $r['table_number']], date('H:i', strtotime((string) $r['created_at']))];
    }
    return $out;
}


function mx_recent_activity(int $limit = 5): array {
    require_once __DIR__ . '/reservation-reports.php';
    $out = [];
    foreach (get_activity_logs_filtered([], $limit, 0) as $r) {
        $who = (string) ($r['user_name'] ?? 'System');
        $out[] = [$who, ucfirst(str_replace('_', ' ', (string) $r['action'])), [ucfirst((string) ($r['user_role'] ?? 'system')), (string) ($r['details'] ?? '')],
                  date('H:i', strtotime((string) $r['created_at']))];
    }
    return $out;
}


function mx_ops_dashboard(string $role): void {
    $user  = current_user();
    $week  = mx_week();
    $today = $week[6];
    $prev  = $week[5];
    $rep   = $today['rep'];
    $d     = date('Y-m-d');
    $b     = BASE_URL . '/' . $role . '/';
    $first = trim((string) explode(' ', trim((string) ($user['name'] ?? '')))[0]);
    $tc    = mx_table_counts();
    $tablesTotal = array_sum($tc);
    $occPct = $tablesTotal > 0 ? (int) round($tc['occupied'] / $tablesTotal * 100) : 0;
    $oc    = mx_order_counts_today();
    $alerts = dash_stock_alerts();
    $invUrl = dash_inventory_url($role);

    
    $pendingRes = mx_count("SELECT COUNT(*) FROM reservations WHERE status = 'pending' AND reservation_date >= ?", [$d]);
    $payAttn    = mx_count("SELECT COUNT(*) FROM payments WHERE status = 'pending_verification'");
    $requests   = mx_count("SELECT COUNT(*) FROM table_requests WHERE status = 'open'");
    $seated     = mx_count("SELECT COUNT(*) FROM reservations WHERE reservation_date = ? AND status = 'checked_in'", [$d]);

    
    if ($role === 'kitchen') {
        $msg = $oc['pending'] . ' pending, ' . $oc['preparing'] . ' preparing and ' . $oc['ready'] . ' ready orders right now.';
    } else {
        $msg = $rep['is_closed']
            ? 'The restaurant is closed today. Existing figures are shown below.'
            : $today['res'] . ' reservation' . ($today['res'] === 1 ? '' : 's') . ' for ' . $today['guests'] . ' guest' . ($today['guests'] === 1 ? '' : 's') . ' today.';
    }

    
    $focus = [];
    if ($role === 'admin' || $role === 'staff') {
        $focus[] = [$pendingRes . ' reservation' . ($pendingRes === 1 ? '' : 's') . ' awaiting confirmation', $b . 'reservations.php' . ($role === 'admin' ? '?status=pending' : '?view=upcoming&status=pending'), $pendingRes === 0];
    }
    if ($role !== 'kitchen') {
        $focus[] = [$payAttn . ' payment' . ($payAttn === 1 ? '' : 's') . ' to verify', $role === 'staff' ? $b . 'reservations.php' : $b . 'payments.php', $payAttn === 0];
    }
    if ($role === 'staff' || $role === 'kitchen' || $role === 'manager') {
        $focus[] = [($oc['ready']) . ' order' . ($oc['ready'] === 1 ? '' : 's') . ' ready to serve', $role === 'kitchen' ? $b . 'index.php' : $b . 'orders.php', $oc['ready'] === 0];
    }
    if ($role === 'kitchen') {
        $focus[] = [$oc['pending'] . ' new order' . ($oc['pending'] === 1 ? '' : 's') . ' to start', $b . 'index.php', $oc['pending'] === 0];
    }
    if ($role !== 'staff') {
        $focus[] = [count($alerts) . ' ingredient' . (count($alerts) === 1 ? '' : 's') . ' low or out of stock', $invUrl ? BASE_URL . '/' . $invUrl : null, count($alerts) === 0];
    }
    if ($role === 'staff' || $role === 'admin') {
        $focus[] = [$requests . ' open table request' . ($requests === 1 ? '' : 's'), ($role === 'staff' ? $b . 'floor-plan.php' : $b . 'tables.php'), $requests === 0];
    }

    
    $dRes = mx_delta((float) $today['res'], (float) $prev['res']);
    $dGue = mx_delta((float) $today['guests'], (float) $prev['guests']);
    if ($role === 'kitchen') {
        $stats = [
            ['&#9201;', $oc['pending'],   'Pending orders',   ['', 'Waiting to be started'], ''],
            ['&#9832;', $oc['preparing'], 'Preparing',        ['', 'On the pass'], '--sage'],
            ['&#10022;', $oc['ready'],    'Ready to serve',   [$oc['ready'] > 0 ? 'down' : '', $oc['ready'] > 0 ? 'Waiting for service' : 'Nothing waiting'], '--blush'],
        ];
    } elseif ($role === 'staff') {
        $stats = [
            ['&#127869;', $today['res'], "Today's reservations", $dRes, ''],
            ['&#128197;', $seated, 'Guests seated now', ['', 'Checked in today'], '--sage'],
            ['&#10022;', $occPct . '%', 'Tables occupied (right now)', ['', $tc['occupied'] . ' of ' . $tablesTotal . ' tables'], '--blush'],
        ];
    } else {
        $stats = [
            ['&#127869;', $today['res'], "Today's reservations", $dRes, ''],
            ['&#128197;', $today['guests'], 'Guests', $dGue, '--sage'],
            ['&#10022;', $occPct . '%', 'Tables occupied (right now)', ['', $tc['occupied'] . ' of ' . $tablesTotal . ' tables'], '--blush'],
        ];
    }

    
    $aov = $rep['orders_total'] > 0 ? $rep['ordered_total'] / $rep['orders_total'] : 0.0;
    $aovPrev = $prev['orders'] > 0 ? $prev['food'] / $prev['orders'] : 0.0;
    $aovDelta = mx_delta($aov, $aovPrev);

    
    $guestBars = array_map(static function ($x) { return [$x['label'], $x['long'], $x['guests']]; }, $week);
    $orderBars = array_map(static function ($x) { return [$x['label'], $x['long'], $x['orders']]; }, $week);
    $range = date('M j', strtotime($week[0]['date'])) . ' – ' . date('M j', strtotime($week[6]['date']));

    
    $ins = [];
    if ($role === 'admin' || $role === 'manager') {
        $gVals = array_column($week, 'guests');
        if (max($gVals) > 0) {
            $hi = array_search(max($gVals), $gVals, true);
            $ins[] = 'Busiest day for guests: ' . $week[$hi]['long'] . ' with ' . $week[$hi]['guests'] . ' guests.';
        }
        $rVals = array_column($week, 'res');
        if (max($rVals) > 0) {
            $hr = array_search(max($rVals), $rVals, true);
            $ins[] = 'Most reservations: ' . $week[$hr]['long'] . ' with ' . $week[$hr]['res'] . '.';
        }
        $dRev = mx_delta($today['paid'], $prev['paid']);
        $ins[] = 'Payments received today: ' . peso($today['paid']) . ' (' . ltrim(preg_replace('/^[^\p{L}\p{N}]+/u', '', $dRev[1])) . ').';
        $ins[] = 'Tables occupied right now: ' . $tc['occupied'] . ' of ' . $tablesTotal . ' (' . $occPct . '%).';
        if ($alerts) { $ins[] = count($alerts) . ' ingredient' . (count($alerts) === 1 ? ' is' : 's are') . ' at or below the minimum level.'; }
    } elseif ($role === 'staff') {
        if ($today['res'] > 0) { $ins[] = $today['res'] . ' reservation' . ($today['res'] === 1 ? '' : 's') . ' scheduled today.'; }
        if ($oc['ready'] > 0) { $ins[] = $oc['ready'] . ' food order' . ($oc['ready'] === 1 ? '' : 's') . ' ready for service.'; }
        if ($requests > 0) { $ins[] = $requests . ' open table request' . ($requests === 1 ? '' : 's') . ' need attention.'; }
        if ($payAttn > 0) { $ins[] = $payAttn . ' payment' . ($payAttn === 1 ? '' : 's') . ' waiting for verification.'; }
        if (!$ins) { $ins[] = 'No outstanding service items. Keep an eye on arrivals and table activity.'; }
    } elseif ($role === 'kitchen') {
        if ($oc['pending'] > 0) { $ins[] = $oc['pending'] . ' new order' . ($oc['pending'] === 1 ? '' : 's') . ' waiting to start.'; }
        if ($oc['preparing'] > 0) { $ins[] = $oc['preparing'] . ' order' . ($oc['preparing'] === 1 ? '' : 's') . ' currently being prepared.'; }
        if ($oc['ready'] > 0) { $ins[] = $oc['ready'] . ' order' . ($oc['ready'] === 1 ? '' : 's') . ' ready for pickup/service.'; }
        if ($alerts) { $ins[] = count($alerts) . ' ingredient' . (count($alerts) === 1 ? ' is' : 's are') . ' low or out of stock.'; }
        if (!$ins) { $ins[] = 'Kitchen queue is clear. No orders need attention right now.'; }
    }

    
    $sched = [];
    if ($role === 'kitchen') {
        $sched = [];
    } else {
        foreach ($rep['reservations'] as $r) {
            if (in_array($r['status'], ['cancelled', 'rejected'], true)) { continue; }
            $sched[] = [mx_hm((string) $r['reservation_time']), (string) $r['customer_name'], (int) $r['guest_count'] . ' guests · Table ' . $r['table_number'] . ' · ' . ucfirst(str_replace('_', ' ', (string) $r['status'])), ''];
            if (count($sched) >= 6) { break; }
        }
    }

    
    if ($role === 'admin') { $feed = mx_recent_activity(5); $feedTag = 'System log'; }
    elseif ($role === 'kitchen') { $feed = mx_recent_orders(5); $feedTag = 'Latest orders'; }
    else { $feed = mx_recent_reservation_events(5); $feedTag = 'Reservations'; }

    
    if ($role === 'kitchen') {
        $donut = [['Pending', $oc['pending'], '--mx-c1'], ['Preparing', $oc['preparing'], '--mx-c2'], ['Ready', $oc['ready'], '--mx-c3'], ['Served', $oc['served'], '--mx-c4']];
        $donutTitle = 'Order status'; $donutTag = $oc['pending'] + $oc['preparing'] + $oc['ready'] + $oc['served'] . ' orders'; $donutUnit = 'orders';
    } else {
        $donut = [['Occupied', $tc['occupied'], '--mx-c1'], ['Reserved', $tc['reserved'], '--mx-c2'], ['Available', $tc['available'], '--mx-c3'], ['Cleaning', $tc['cleaning'], '--mx-c4']];
        $donutTitle = 'Table status'; $donutTag = $tablesTotal . ' tables'; $donutUnit = 'tables';
    }

    
    $quick = [];
    if ($role === 'admin') {
        $quick = [['&#65291;', 'Reservations', $b . 'reservations.php'], ['&#9998;', 'Edit menu', $b . 'menu.php'], ['&#9707;', 'POS', $b . 'pos.php'], ['&#9993;', 'Messages', $b . 'messages.php'], ['&#9684;', 'Daily report', $b . 'daily-report.php']];
    } elseif ($role === 'manager') {
        $quick = [['&#9638;', 'Tables', $b . 'tables.php'], ['&#9776;', 'Orders', $b . 'orders.php'], ['&#9998;', 'Menu & prices', $b . 'menu.php'], ['&#8369;', 'Payments', $b . 'payments.php'], ['&#9993;', 'Messages', $b . 'messages.php']];
    } elseif ($role === 'staff') {
        $quick = [['&#65291;', 'Reservations', $b . 'reservations.php'], ['&#9638;', 'Floor plan', $b . 'floor-plan.php'], ['&#9707;', 'QR check-in', $b . 'check-in.php'], ['&#9776;', 'Food orders', $b . 'orders.php'], ['&#9993;', 'Messages', $b . 'messages.php']];
    } else {
        $quick = [['&#9776;', 'Order queue', $b . 'index.php'], ['&#9638;', 'Inventory', $b . 'inventory.php'], ['&#9993;', 'Messages', $b . 'messages.php']];
    }
    
    if ($role === 'staff' && ($user['role'] ?? '') !== 'staff') {
        $viewerRole = (string) ($user['role'] ?? '');
        $staffOnly = ['reservations.php', 'messages.php'];
        if ($viewerRole === 'manager') { $staffOnly = array_merge($staffOnly, ['floor-plan.php', 'check-in.php']); }
        $quick = array_values(array_filter($quick, static function ($q) use ($staffOnly) { return !in_array(basename((string) $q[2]), $staffOnly, true); }));
        foreach ($focus as $fi => $f) {
            if ($f[1] !== null && in_array(basename(parse_url((string) $f[1], PHP_URL_PATH) ?: ''), $staffOnly, true)) { $focus[$fi][1] = null; }
        }
    }
    ?>
<div class="mx-root">
<main class="mx-wrap">
<?php mx_filters(date('l, M j'), [], ''); ?>
<section class="mx-grid" aria-label="Dashboard">
<?php
    mx_hero($first !== '' ? $first : ucfirst($role), $msg);
    mx_focus($role === 'kitchen' ? "Kitchen focus" : "Tonight's focus", date('M j, Y'), $focus);
    mx_stats($stats);

    if ($role === 'admin' || $role === 'manager') {
        mx_big('Avg order value', 'per order', peso($aov), $rep['orders_total'] > 0 ? ($aovDelta[1] . ' · ' . (int) $rep['orders_total'] . ' order(s)') : 'No food orders yet today.');
    } elseif ($role === 'staff') {
        mx_big('Payments to verify', 'right now', (string) $payAttn, $payAttn > 0 ? 'Open Reservations to verify them.' : 'Nothing waiting for verification.');
    } else {
        mx_big('Ready to serve', 'right now', (string) $oc['ready'], $oc['ready'] > 0 ? 'Orders waiting for service.' : 'Nothing waiting.');
    }

    if ($role === 'kitchen') {
        mx_bars('Orders this week', $range, $orderBars, 'orders');
    } elseif ($role === 'admin' || $role === 'manager') {
        mx_bars('Guests this week', $range, $guestBars, 'guests');
    } else {
        mx_bars('Food orders this week', $range, $orderBars, 'orders');
    }

    if ($role === 'kitchen') {
        $queue = [];
        foreach (mx_recent_orders(6) as $q) { $queue[] = [$q[3], $q[1], $q[2][0] . ' · ' . $q[2][1], '']; }
        mx_schedule("Latest orders", $queue, ['Order queue', $b . 'index.php'], 'No orders yet.');
    } else {
        mx_schedule("Today's schedule", $sched, $role === 'manager' ? null : ['All reservations', $b . 'reservations.php'], 'No reservations scheduled today.');
    }

    if ($role === 'staff') {
        mx_notes(
            ['Heads up', $requests > 0 ? $requests . ' open table request' . ($requests === 1 ? ' needs' : 's need') . ' attention.' : ($oc['ready'] > 0 ? $oc['ready'] . ' order' . ($oc['ready'] === 1 ? ' is' : 's are') . ' ready for service.' : 'No service requests are waiting.'), [$requests > 0 ? 'Floor plan' : 'Food orders', $b . ($requests > 0 ? 'floor-plan.php' : 'orders.php')], false],
            ['Reminder', '"Stay attentive to arrivals, tables, and ready orders."', null, true]
        );
    } else {
        mx_notes(
            ['Heads up', $alerts ? (count($alerts) . ' ingredient' . (count($alerts) === 1 ? ' is' : 's are') . ' low or out of stock.') : 'Stock levels look healthy today.', $invUrl ? ['Inventory', BASE_URL . '/' . $invUrl] : null, false],
            ['Reminder', $role === 'kitchen' ? '"Prioritize pending tickets and keep the pass clear."' : '"Make every guest feel expected."', null, true]
        );
    }
    mx_quick($quick);
    mx_insights($range, $ins);

    if ($role === 'admin' || $role === 'manager') {
        $revDelta = mx_delta($today['paid'], $prev['paid']);
        mx_line('Total revenue', 'Today, ' . date('M j'), peso($today['paid']), $revDelta, array_column($week, 'paid'));
    } else {
        $ordersToday = $today['orders'];
        mx_line('Food orders', 'Today, ' . date('M j'), (string) $ordersToday, mx_delta((float) $today['orders'], (float) $prev['orders']), array_column($week, 'orders'));
    }
    mx_donut($donutTitle, $donutTag, $donut, $donutUnit);
    mx_feed('Recent activity', $feedTag, $feed);
?>
</section>
</main>
</div>
<?php
}
