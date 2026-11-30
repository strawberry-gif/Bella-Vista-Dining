<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';

require_role('manager');
$payRole = 'manager';
$payScript = 'manager';
require __DIR__ . '/../includes/payments-page.php';
