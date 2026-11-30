<?php

require_once __DIR__ . '/dash-master.php';
require_once __DIR__ . '/messaging.php';
require_once __DIR__ . '/notifications.php';
require_once __DIR__ . '/password-recovery.php';

function mx_bell_for(array $user): array {
    $n = 0;
    try { $n = (int) notif_unread_count($user); } catch (Throwable $e) { error_log('[mx bell] ' . $e->getMessage()); }
    return ['url' => BASE_URL . '/notifications.php', 'unread' => $n];
}


function mx_nav_render(string $home, array $tabs, ?array $search = null): void {
    $user = function_exists('current_user') ? current_user() : null;
    if (!$user) { return; }
    mx_top(['home' => $home, 'tabs' => $tabs, 'user' => $user, 'bell' => mx_bell_for($user), 'search' => $search], false);
}

function mx_nav_admin(): void {
    $b = BASE_URL . '/admin/';
    mx_nav_render($b . 'insights.php', [
        ['Insights',     $b . 'insights.php',     ['insights.php']],
        ['Reservations', $b . 'reservations.php', ['reservations.php']],
        ['Operations', [
            ['Tables',    $b . 'tables.php',    ['tables.php', 'table-qr.php']],
            ['Menu',      $b . 'menu.php',      'menu.php'],
            ['POS',       $b . 'pos.php',       'pos.php'],
            ['Inventory', $b . 'inventory.php', 'inventory.php'],
        ]],
        ['Finance', [
            ['Payments',     $b . 'payments.php',     'payments.php'],
            ['Daily report', $b . 'daily-report.php', 'daily-report.php'],
        ]],
        ['Analytics', [
            ['Reports',  $b . 'reports.php',      'reports.php'],
            ['Activity', $b . 'activity-log.php', 'activity-log.php'],
        ]],
        ['Administration', [
            ['Users',    $b . 'users.php',    'users.php'],
            ['Password recovery' . (($pr = recovery_pending_count()) > 0 ? ' (' . $pr . ')' : ''), $b . 'password-recovery.php', 'password-recovery.php'],
            ['Messages', $b . 'messages.php', 'messages.php'],
            ['Settings', $b . 'settings.php', 'settings.php'],
            ['My profile', $b . 'profile.php', 'profile.php'],
        ]],
    ], ['action' => $b . 'reservations.php', 'name' => 'q', 'placeholder' => 'Search reservations']);
}

function mx_nav_manager(): void {
    $b = BASE_URL . '/manager/';
    mx_nav_render($b . 'index.php', [
        ['Daily report', $b . 'index.php', ['index.php']],
        ['Reservations', $b . 'reservations.php', ['reservations.php', 'reservation-view.php']],
        ['Operations', [
            ['Tables',        $b . 'tables.php',    'tables.php'],
            ['Orders',        $b . 'orders.php',    'orders.php'],
            ['Menu & prices', $b . 'menu.php',      'menu.php'],
            ['Inventory',     $b . 'inventory.php', 'inventory.php'],
        ]],
        ['Payments', $b . 'payments.php', ['payments.php']],
        ['Reports',  $b . 'reports.php',  ['reports.php']],
        ['Messages', $b . 'messages.php', ['messages.php'], msg_nav_badge_html()],
        ['Profile',  $b . 'profile.php',  ['profile.php']],
    ]);
}

function mx_nav_staff(int $readyCount = 0): void {
    $b = BASE_URL . '/staff/';
    mx_nav_render($b . 'index.php', [
        ['Overview',     $b . 'index.php',        ['index.php']],
        ['Reservations', $b . 'reservations.php', ['reservations.php', 'reservation-view.php']],
        ['Service', [
            ['Floor plan',   $b . 'floor-plan.php', 'floor-plan.php'],
            ['QR check-in',  $b . 'check-in.php',   'check-in.php'],
            ['Food orders' . ($readyCount > 0 ? ' (' . $readyCount . ' ready)' : ''), $b . 'orders.php', 'orders.php'],
        ]],
        ['POS',      $b . 'pos.php',      ['pos.php']],
        ['Messages', $b . 'messages.php', ['messages.php'], msg_nav_badge_html()],
        ['Profile',  $b . 'profile.php',  ['profile.php']],
    ], ['action' => $b . 'reservations.php', 'name' => 'q', 'placeholder' => 'Search reservations']);
}

function mx_nav_kitchen(): void {
    $b = BASE_URL . '/kitchen/';
    mx_nav_render($b . 'index.php', [
        ['Order queue', $b . 'index.php',     ['index.php']],
        ['Inventory',   $b . 'inventory.php', ['inventory.php']],
        ['Messages',    $b . 'messages.php',  ['messages.php'], msg_nav_badge_html()],
        ['Profile',     $b . 'profile.php',   ['profile.php']],
    ]);
}

function mx_nav_customer(): void {
    $b = BASE_URL . '/customer/';
    mx_nav_render($b . 'home.php', [
        ['Home',    $b . 'home.php',        ['home.php']],
        ['Menu',    $b . 'menu.php',        ['menu.php']],
        ['Reserve', $b . 'reservation.php', ['reservation.php']],
        ['My Bookings', [
            ['Reservations',    $b . 'reservations.php', ['reservations.php', 'reservation-details.php']],
            ['Orders',          $b . 'orders.php',       'orders.php'],
            ['Bills & receipts', $b . 'bills.php',       'bills.php'],
        ]],
        ['Messages', $b . 'messages.php', ['messages.php', 'contact.php'], msg_nav_badge_html()],
        ['Profile',  $b . 'profile.php',  ['profile.php']],
    ]);
}
