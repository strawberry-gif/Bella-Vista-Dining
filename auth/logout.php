<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';


if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . '/');
}

verify_csrf();

if (is_logged_in()) {
    $u = current_user();
    log_activity('logout', 'Signed out', (int) $u['id']);
}

logout_user();


session_start();
set_flash('info', 'You have been signed out.');

redirect(BASE_URL . '/?auth=signin');