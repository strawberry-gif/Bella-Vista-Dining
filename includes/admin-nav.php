<?php
$currentAdminPage = basename($_SERVER['PHP_SELF']);
$adminBrandName = brand_name();
require_once __DIR__ . '/mx-navs.php';
mx_nav_admin();
