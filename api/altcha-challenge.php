<?php

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/altcha.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

if (!altcha_enabled()) {
    http_response_code(503);
    echo json_encode(['error' => 'Verification is temporarily unavailable.']);
    exit;
}

if (!altcha_issue_allowed()) {
    session_write_close();
    http_response_code(429);
    header('Retry-After: 30');
    echo json_encode(['error' => 'Too many verification requests. Please wait a moment and try again.']);
    exit;
}

try {
    $challenge = altcha_issue_challenge();
    session_write_close();          
    echo json_encode($challenge, JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('[altcha] challenge failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Could not create a verification challenge.']);
}
