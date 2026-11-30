<?php
$currentMgrPage = basename($_SERVER['PHP_SELF']);
$mgrBrandName   = brand_name();
require_once __DIR__ . '/mx-navs.php';
mx_nav_manager();
