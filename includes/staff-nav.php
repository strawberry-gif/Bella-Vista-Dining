<?php
$currentStaffPage = basename($_SERVER['PHP_SELF']);
$staffUser = current_user();
$staffBrandName = brand_name();
require_once __DIR__ . '/messaging.php';
require_once __DIR__ . '/ordering.php';
$staffReadyCount = count_ready_orders_today();
require_once __DIR__ . '/mx-navs.php';
mx_nav_staff((int) $staffReadyCount);
