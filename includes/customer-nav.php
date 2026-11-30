<?php
$currentCustomerPage = basename($_SERVER['PHP_SELF']);
$navBrandName = brand_name();
require_once __DIR__ . '/messaging.php';
require_once __DIR__ . '/customer-nav-items.php';
require_once __DIR__ . '/mx-navs.php';
mx_nav_customer();
