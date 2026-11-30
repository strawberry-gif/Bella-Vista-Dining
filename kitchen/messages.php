<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/messaging.php';

require_role('kitchen');

$msgNav = __DIR__ . '/../includes/kitchen-nav.php';
require __DIR__ . '/../includes/messages-page.php';
