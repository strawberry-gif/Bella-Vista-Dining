<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';

require_any_role(['staff', 'admin']);
$user  = current_user();
$today = date('Y-m-d');

$base      = '../';
$pageTitle = 'Floor Plan';
$extraJs   = ['js/floor-plan.js'];
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/staff-nav.php';
?>

<?php include __DIR__ . '/../includes/floor-plan-app.php'; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
