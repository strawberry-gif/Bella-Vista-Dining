<?php

function customer_nav_items(string $page): array {
    $bookingPages = ['reservations.php', 'reservation-details.php'];
    return [
        ['label' => 'Home',        'url' => BASE_URL . '/customer/home.php',         'active' => $page === 'home.php'],
        ['label' => 'Menu',        'url' => BASE_URL . '/customer/menu.php',         'active' => $page === 'menu.php'],
        ['label' => 'Reserve',     'url' => BASE_URL . '/customer/reservation.php',  'active' => $page === 'reservation.php'],
        ['label' => 'My Bookings', 'url' => BASE_URL . '/customer/reservations.php', 'active' => in_array($page, $bookingPages, true)],
        ['label' => 'Orders',      'url' => BASE_URL . '/customer/orders.php',       'active' => $page === 'orders.php'],
        ['label' => 'Bills',       'url' => BASE_URL . '/customer/bills.php',        'active' => $page === 'bills.php'],
        ['label' => 'Messages',    'url' => BASE_URL . '/customer/messages.php',     'active' => in_array($page, ['messages.php', 'contact.php'], true), 'badge' => true],
        ['label' => 'Profile',     'url' => BASE_URL . '/customer/profile.php',      'active' => $page === 'profile.php'],
    ];
}
