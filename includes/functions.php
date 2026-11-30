<?php

if (session_status() === PHP_SESSION_NONE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || (($_SERVER['SERVER_PORT'] ?? null) == 443)
          || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null) === 'https');

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');

    if ($https) {
        ini_set('session.cookie_secure', '1');
    }

    session_name('BELLAVISTASESS');
    session_start();
}

require_once __DIR__ . '/altcha.php';

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    send_security_headers();
}


function csp_nonce(): string {
    static $nonce = null;
    if ($nonce === null) {
        $nonce = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
    }
    return $nonce;
}

function nonce_attr(): string {
    return ' nonce="' . csp_nonce() . '"';
}

function send_security_headers(): void {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(self), microphone=(), geolocation=(), payment=()');
    header(
        "Content-Security-Policy: "
        . "default-src 'self'; "
        . "script-src 'self' 'nonce-" . csp_nonce() . "'; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
        . "img-src 'self' data:; "
        . "font-src 'self' https://fonts.gstatic.com; "
        . "media-src 'self'; "
        . "connect-src 'self'; "
        . "worker-src 'self'; "   
        . "frame-ancestors 'none'; "
        . "base-uri 'self'; "
        . "form-action 'self'"
    );
}

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csv_safe($value): string {
    $s = (string) $value;

    if ($s === '') {
        return $s;
    }

    $first = $s[0];
    if ($first === '=' || $first === '+' || $first === '-' || $first === '@'
        || $first === "\t" || $first === "\r") {
        return "'" . $s;
    }

    return $s;
}

function redirect(string $path): void {
    $path = str_replace(["\r", "\n", "\0"], '', $path);
    header('Location: ' . $path);
    exit;
}

function set_flash(string $type, string $message): void {
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array {
    
    if (($_SERVER['HTTP_X_BELLA_LIVE'] ?? '') === '1') {
        return [];
    }
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}


const DEFAULT_BRAND_NAME = 'Bella Vista';


const LEGACY_BRAND_NAMES = ['savoria', 'bella vista dining'];

function brand_name(): string {
    $name = trim((string) get_setting('restaurant_name', DEFAULT_BRAND_NAME));
    if ($name === '' || in_array(mb_strtolower($name), LEGACY_BRAND_NAMES, true)) {
        return DEFAULT_BRAND_NAME;
    }
    return $name;
}



function brand_logo_url(string $file, ?string $prefix = null): string {
    $v = @filemtime(__DIR__ . '/../assets/img/' . $file) ?: 1;
    return ($prefix ?? (BASE_URL . '/assets/img/')) . $file . '?v=' . $v;
}

function brand_setting_is_legacy(): bool {
    $name = trim((string) get_setting('restaurant_name', DEFAULT_BRAND_NAME));
    return $name === '' || in_array(mb_strtolower($name), LEGACY_BRAND_NAMES, true);
}

function get_setting(string $key, $default = null) {
    static $cache = null;

    if ($cache === null) {
        global $pdo;
        $cache = [];
        $rows = $pdo->query("SELECT setting_key, setting_value FROM settings")->fetchAll();
        foreach ($rows as $row) {
            $cache[$row['setting_key']] = $row['setting_value'];
        }
    }

    return $cache[$key] ?? $default;
}

function log_activity(string $action, ?string $details = null, ?int $userId = null): void {
    global $pdo;

    if ($userId === null && isset($_SESSION['user_id'])) {
        $userId = (int) $_SESSION['user_id'];
    }

    try {
        $stmt = $pdo->prepare(
            "INSERT INTO activity_logs (user_id, action, details) VALUES (:user_id, :action, :details)"
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':action'  => $action,
            ':details' => $details,
        ]);
    } catch (Throwable $e) {
        error_log('activity_log failed: ' . $e->getMessage());
    }
}

function log_reservation_action(int $reservationId, string $action, ?string $notes = null): void {
    global $pdo;

    try {
        $stmt = $pdo->prepare(
            "INSERT INTO reservation_logs (reservation_id, action, performed_by, notes)
             VALUES (:rid, :action, :uid, :notes)"
        );
        $stmt->execute([
            ':rid'    => $reservationId,
            ':action' => $action,
            ':uid'    => $_SESSION['user_id'] ?? null,
            ':notes'  => $notes,
        ]);
    } catch (Throwable $e) {
        error_log('reservation_log failed: ' . $e->getMessage());
    }
}

function post(string $key, string $default = ''): string {
    return isset($_POST[$key]) ? trim((string)$_POST[$key]) : $default;
}

function get(string $key, string $default = ''): string {
    return isset($_GET[$key]) ? trim((string)$_GET[$key]) : $default;
}

function json_response($data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

function time_to_minutes(string $time): int {
    $parts = explode(':', $time);
    $h = (int)($parts[0] ?? 0);
    $m = (int)($parts[1] ?? 0);
    return $h * 60 + $m;
}

function minutes_to_time(int $minutes): string {
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    return sprintf('%02d:%02d:00', $h, $m);
}


function img_ver(string $rel): string {
    $file = __DIR__ . '/../assets/img/' . ltrim($rel, '/');
    return is_file($file) ? (string) filemtime($file) : '1';
}

function img_url(string $rel, string $base = ''): string {
    return $base . 'assets/img/' . ltrim($rel, '/') . '?v=' . img_ver($rel);
}


function menu_img_rel(?string $image, string $fallback): string {
    $image = trim((string) $image);
    if ($image !== '' && preg_match('/^[A-Za-z0-9._-]{1,100}\.(jpe?g|png|webp)$/i', $image)
        && is_file(__DIR__ . '/../assets/img/menu/' . $image)) {
        return 'menu/' . $image;
    }
    return $fallback;
}




function split_full_name(string $full): array {
    $full = trim(preg_replace('/\s+/u', ' ', $full) ?? '');
    if ($full === '') {
        return ['', ''];
    }
    $pos = mb_strpos($full, ' ');
    if ($pos === false) {
        return [$full, ''];
    }
    return [mb_substr($full, 0, $pos), trim(mb_substr($full, $pos + 1))];
}

function make_display_name(string $first, string $last): string {
    return trim($first . ' ' . $last);
}


function normalize_username(string $username): string {
    $username = strtolower(trim($username));
    return preg_match('/^[a-z0-9_]{3,30}$/', $username) ? $username : '';
}


function normalize_contact_number(string $number): string {
    $number = trim($number);
    $digits = preg_replace('/\D+/', '', $number) ?? '';
    if (strlen($digits) < 7 || strlen($digits) > 15) {
        return '';
    }
    return mb_substr($number, 0, 20);
}


function username_taken(string $username, ?int $exceptUserId = null): bool {
    global $pdo;
    $sql = "SELECT 1 FROM users WHERE username = ?";
    $params = [$username];
    if ($exceptUserId !== null) {
        $sql .= " AND id <> ?";
        $params[] = $exceptUserId;
    }
    $stmt = $pdo->prepare($sql . " LIMIT 1");
    $stmt->execute($params);
    return (bool) $stmt->fetchColumn();
}


function email_taken(string $email, ?int $exceptUserId = null): bool {
    global $pdo;
    $sql = "SELECT 1 FROM users WHERE LOWER(email) = LOWER(?)";
    $params = [$email];
    if ($exceptUserId !== null) {
        $sql .= " AND id <> ?";
        $params[] = $exceptUserId;
    }
    $stmt = $pdo->prepare($sql . " LIMIT 1");
    $stmt->execute($params);
    return (bool) $stmt->fetchColumn();
}


function dash_eyebrow(string $roleLabel): string {
    $u = function_exists('current_user') ? current_user() : null;
    $h = (int) date('G');
    $greeting = $h < 12 ? 'Good morning' : ($h < 18 ? 'Good afternoon' : 'Good evening');
    $first = $u ? trim((string) explode(' ', trim((string) ($u['name'] ?? '')))[0]) : '';
    return '<p class="dash-eyebrow">' . e($greeting . ($first !== '' ? ', ' . $first : '')) . ' &middot; ' . e($roleLabel) . '</p>';
}
