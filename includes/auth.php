<?php

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/theme.php';

const SESSION_IDLE_TIMEOUT = 3600;
const LOGIN_MAX_ATTEMPTS   = 5;
const LOGIN_ATTEMPT_WINDOW = 15;

function current_user(): ?array {
    static $cache = false;

    if ($cache !== false) {
        return $cache;
    }

    if (empty($_SESSION['user_id'])) {
        
        
        return null;
    }

    $last = (int) ($_SESSION['last_activity'] ?? 0);
    if ($last > 0 && (time() - $last) > SESSION_IDLE_TIMEOUT) {
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_role'], $_SESSION['last_activity']);
        set_flash('warning', 'Your session expired. Please sign in again.');
        $cache = null;
        return null;
    }

    $_SESSION['last_activity'] = time();

    global $pdo;
    
    try {
        $stmt = $pdo->prepare(
            "SELECT id, first_name, last_name, name, email, contact_number, username,
                    role, is_active, created_at, UNIX_TIMESTAMP(password_changed_at) AS pw_changed_ts
               FROM users WHERE id = ?"
        );
        $stmt->execute([(int) $_SESSION['user_id']]);
    } catch (PDOException $e) {
        $stmt = $pdo->prepare(
            "SELECT id, first_name, last_name, name, email, contact_number, username,
                    role, is_active, created_at
               FROM users WHERE id = ?"
        );
        $stmt->execute([(int) $_SESSION['user_id']]);
    }
    $row = $stmt->fetch();

    if (!$row) {
        session_unset();
        session_destroy();
        $cache = null;
        return null;
    }

    if ((int) $row['is_active'] !== 1) {
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_role'], $_SESSION['last_activity']);
        set_flash('warning', 'Your account has been deactivated. Please contact an administrator.');
        $cache = null;
        return null;
    }

    
    $changedAt = (int) ($row['pw_changed_ts'] ?? 0);
    if ($changedAt > 0 && $changedAt > (int) ($_SESSION['login_at'] ?? 0)) {
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_role'], $_SESSION['last_activity'], $_SESSION['login_at']);
        set_flash('warning', 'Your password was changed. Please sign in again.');
        $cache = null;
        return null;
    }

    $cache = $row;
    
    if (($_SERVER['HTTP_X_BELLA_LIVE'] ?? '') === '1' && session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    return $row;
}

function is_logged_in(): bool {
    return current_user() !== null;
}

function has_role(string $role): bool {
    $u = current_user();
    return $u !== null && $u['role'] === $role;
}


function require_login(): void {
    if (!is_logged_in()) {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $uri = $_SERVER['REQUEST_URI'] ?? null;
            if (is_string($uri) && strpos($uri, BASE_URL . '/') === 0) {
                $_SESSION['intended'] = $uri;
            }
        }
        set_flash('warning', 'Please sign in to continue.');
        redirect(BASE_URL . '/?auth=signin');
    }
}

function require_role(string $role): void {
    require_login();
    $u = current_user();
    if ($u['role'] !== $role) {
        set_flash('error', 'You do not have access to that area.');
        redirect(BASE_URL . '/index.php');
    }
}


function require_any_role(array $roles): void {
    require_login();
    $u = current_user();
    if (!in_array($u['role'], $roles, true)) {
        set_flash('error', 'You do not have access to that area.');
        redirect(BASE_URL . '/index.php');
    }
}

function login_user(array $user): void {
    session_regenerate_id(true);

    $_SESSION['user_id']       = (int) $user['id'];
    $_SESSION['user_name']     = $user['name'];
    $_SESSION['user_role']     = $user['role'];
    $_SESSION['last_activity'] = time();
    $_SESSION['login_at']      = time();

    unset($_SESSION['csrf_token']);

    
    $saved = user_theme_preference((int) $user['id']);
    if ($saved !== null) {
        theme_set_cookie($saved);
    }
}

function logout_user(): void {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }

    session_destroy();
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_is_valid(): bool {
    $token = $_POST['csrf_token'] ?? '';

    return !empty($_SESSION['csrf_token'])
        && is_string($token)
        && hash_equals($_SESSION['csrf_token'], $token);
}

function verify_csrf(): void {
    if (!csrf_is_valid()) {
        http_response_code(419);
        exit('Your form session expired. Please go back and try again.');
    }
}


function verify_csrf_json(): void {
    if (!csrf_is_valid()) {
        json_response(['ok' => false, 'error' => 'Your session expired. Please reload the page.'], 419);
    }
}

function login_attempts_recent(string $email): int {
    global $pdo;

    $key = 'Failed login for: ' . strtolower(trim($email));

    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM activity_logs
        WHERE action = 'login_failed'
          AND details = :details
          AND created_at > NOW() - INTERVAL " . LOGIN_ATTEMPT_WINDOW . " MINUTE
    ");
    $stmt->execute([':details' => $key]);
    return (int) $stmt->fetchColumn();
}

function log_failed_login(string $email): void {
    $key = 'Failed login for: ' . strtolower(trim($email));
    log_activity('login_failed', $key, null);
}