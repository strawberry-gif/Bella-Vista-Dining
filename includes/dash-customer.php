<?php


require_once __DIR__ . '/dash-master.php';
require_once __DIR__ . '/notifications.php';

function mx_customer_dashboard(array $u, array $stats, array $glance, ?array $next): void {
    global $pdo;
    $uid  = (int) $u['id'];
    $b    = BASE_URL . '/customer/';
    $first = trim((string) explode(' ', trim((string) ($u['name'] ?? '')))[0]);

    
    $upcoming = [];
    $reservationStatus = ['upcoming' => 0, 'completed' => 0, 'closed' => 0];
    $orderStatus = ['pending' => 0, 'preparing' => 0, 'ready' => 0, 'served' => 0];
    try {
        $st = $pdo->prepare("SELECT r.id, r.reservation_date, r.reservation_time, r.guest_count, r.status, t.table_number
                             FROM reservations r LEFT JOIN tables t ON t.id = r.table_id
                             WHERE r.user_id = ? AND r.reservation_date >= CURDATE() AND r.status IN ('pending','confirmed','checked_in')
                             ORDER BY r.reservation_date ASC, r.reservation_time ASC LIMIT 5");
        $st->execute([$uid]);
        $upcoming = $st->fetchAll();

        $st = $pdo->prepare("SELECT status, COUNT(*) AS n FROM reservations WHERE user_id = ? GROUP BY status");
        $st->execute([$uid]);
        foreach ($st->fetchAll() as $row) {
            if (in_array($row['status'], ['pending', 'confirmed', 'checked_in'], true)) { $reservationStatus['upcoming'] += (int) $row['n']; }
            elseif ($row['status'] === 'completed') { $reservationStatus['completed'] += (int) $row['n']; }
            else { $reservationStatus['closed'] += (int) $row['n']; }
        }

        $st = $pdo->prepare("SELECT status, COUNT(*) AS n FROM orders WHERE user_id = ? AND status IN ('pending','preparing','ready','served') GROUP BY status");
        $st->execute([$uid]);
        foreach ($st->fetchAll() as $row) { $orderStatus[$row['status']] = (int) $row['n']; }
    } catch (Throwable $e) {
        error_log('[mx customer] ' . $e->getMessage());
    }

    
    if ($next) {
        $when = date('D, M j', strtotime((string) $next['reservation_date'])) . ' at ' . date('g:i A', strtotime((string) $next['reservation_time']));
        $msg  = 'Your next table: ' . $when . ($next['table_number'] ? ' · Table ' . $next['table_number'] : '') . ' for ' . (int) $next['guest_count'] . '.';
    } else {
        $msg = 'No upcoming reservation yet. Reserve a table whenever you are ready.';
    }
    $qrUrl = $next ? $b . 'reservation-details.php?id=' . (int) $next['id'] . '#qrcode' : $b . 'reservations.php';

    
    $focus = [];
    if ($next) {
        $focus[] = ['Confirm your booking', $b . 'reservation-details.php?id=' . (int) $next['id'], ($next['status'] ?? '') !== 'pending'];
        $focus[] = ['Show your QR pass at the door', $qrUrl, false];
    } else {
        $focus[] = ['Reserve a table', $b . 'reservation.php', false];
    }
    $focus[] = ['Order from the menu', $b . 'menu.php', $glance['active'] > 0];
    $focus[] = ['Settle your bill', $b . 'bills.php', (float) $glance['balance'] <= 0.0];
    $focus[] = [(int) $glance['unread'] . ' unread message' . ((int) $glance['unread'] === 1 ? '' : 's'), $b . 'messages.php', (int) $glance['unread'] === 0];

    
    $lastPay = $glance['last_pay']
        ? peso((float) $glance['last_pay']['amount']) . ' paid on ' . date('M j', strtotime((string) $glance['last_pay']['created_at'])) . '.'
        : 'No payments yet.';

    $sched = [];
    foreach ($upcoming as $r) {
        $sched[] = [date('M j', strtotime((string) $r['reservation_date'])) . ' ' . mx_hm((string) $r['reservation_time']),
                    'Table ' . ($r['table_number'] ?: '—'), (int) $r['guest_count'] . ' guests · ' . ucfirst(str_replace('_', ' ', (string) $r['status'])),
                    $b . 'reservation-details.php?id=' . (int) $r['id']];
    }

    $bars = [];
    foreach ($orderStatus as $k => $n) { $bars[] = [ucfirst($k), ucfirst($k), $n]; }

    $ins = [];
    if ($stats['upcoming'] > 0) { $ins[] = 'You have ' . (int) $stats['upcoming'] . ' upcoming reservation' . ((int) $stats['upcoming'] === 1 ? '' : 's') . '.'; }
    if ($stats['visits'] > 0)   { $ins[] = 'You have completed ' . (int) $stats['visits'] . ' visit' . ((int) $stats['visits'] === 1 ? '' : 's') . ' with us.'; }
    if ($stats['favorite'] !== '—') { $ins[] = 'Your most-booked table type: ' . $stats['favorite'] . '.'; }
    if ((float) $glance['balance'] > 0) { $ins[] = 'Outstanding balance: ' . peso((float) $glance['balance']) . '.'; }
    if ($glance['active'] > 0) { $ins[] = (int) $glance['active'] . ' food order' . ((int) $glance['active'] === 1 ? ' is' : 's are') . ' in progress.'; }

    $feed = [];
    try {
        foreach (notif_list($u, 4) as $n) {
            $feed[] = ['Bella Vista', (string) $n['title'], [ucfirst(str_replace('_', ' ', (string) ($n['type'] ?? 'update'))), mb_strimwidth((string) ($n['body'] ?? ''), 0, 60, '…')],
                       date('H:i', strtotime((string) $n['created_at']))];
        }
    } catch (Throwable $e) { error_log('[mx customer feed] ' . $e->getMessage()); }

    $latestLabel = ['pending' => 'Received', 'preparing' => 'In the kitchen', 'ready' => 'Ready'];
    ?>
<div class="mx-root">
<main class="mx-wrap">
<?php mx_filters(date('l, M j'), [], ''); ?>
<section class="mx-grid" aria-label="Your dashboard">
<?php
    mx_hero($first !== '' ? $first : 'Guest', $msg, 'See you<br>at the table.', 'assets/img/redesign/interior-2.jpg');
    mx_focus('Your visit', date('M j, Y'), $focus);
    mx_stats([
        ['&#127869;', (int) $stats['upcoming'], 'Upcoming reservations', ['', $next ? 'Next: ' . date('M j', strtotime((string) $next['reservation_date'])) : 'None booked'], ''],
        ['&#128197;', (int) $stats['visits'], 'Completed visits', ['', $stats['favorite'] !== '—' ? 'Favourite: ' . $stats['favorite'] : 'Your history'], '--sage'],
        ['&#10022;', (int) $glance['active'], 'Orders in progress', ['', $glance['latest'] ? ($latestLabel[$glance['latest']] ?? ucfirst($glance['latest'])) : 'None active'], '--blush'],
    ]);
    mx_big('Outstanding balance', 'all bookings', peso((float) $glance['balance']), $lastPay);
    mx_bars('Your orders', 'By status', $bars, 'orders');
    mx_schedule('Upcoming reservations', $sched, ['All bookings', $b . 'reservations.php'], 'No upcoming reservations.');
    mx_notes(['Last payment', $lastPay, ['Bills', $b . 'bills.php'], false], ['Reminder', '"Some experiences are worth entering slowly."', null, true]);
    mx_quick([['&#65291;', 'Reserve', $b . 'reservation.php'], ['&#127869;', 'Menu & cart', $b . 'menu.php'], ['&#9707;', 'QR pass', $qrUrl], ['&#9776;', 'Order tracking', $b . 'orders.php'], ['&#8369;', 'Bills & receipts', $b . 'bills.php']]);
    mx_insights('Your account', $ins);
    mx_donut('Your reservations', array_sum($reservationStatus) . ' total', [
        ['Upcoming', $reservationStatus['upcoming'], '--mx-c1'], ['Completed', $reservationStatus['completed'], '--mx-c2'], ['Cancelled / other', $reservationStatus['closed'], '--mx-c3'],
    ], 'bookings');
    mx_feed('Recent updates', 'Notifications', $feed, 'No notifications yet.');
?>
</section>
</main>
</div>
<?php
}
