<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/theme.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'POST only.'], 405);
}

verify_csrf_json();

$theme = post('theme');
if (!theme_valid($theme)) {
    json_response(['ok' => false, 'error' => 'Unknown theme.'], 422);
}

$user = current_user();
$saved = null;                      
if ($user) {
    $saved = user_save_theme((int) $user['id'], $theme);
}
theme_set_cookie($theme);

json_response(['ok' => true, 'theme' => $theme, 'stored' => $saved]);
