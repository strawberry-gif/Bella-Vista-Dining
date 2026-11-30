<?php
// Public, read-only: tells the landing page whether today is fully booked. Returns no personal data.
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/availability-summary.php';

header('Cache-Control: no-store');
json_response(['ok' => true, 'fully_booked' => bv_today_fully_booked()]);
