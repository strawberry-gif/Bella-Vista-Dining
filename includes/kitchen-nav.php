<?php
require_once __DIR__ . '/messaging.php';
$kitchenBrandName = brand_name();
$kitchenPage = basename($_SERVER['PHP_SELF']);
require_once __DIR__ . '/mx-navs.php';
mx_nav_kitchen();
