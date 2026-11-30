<?php


const THEME_COOKIE = 'bellavista-theme';

function theme_valid($value): bool {
    return $value === 'dark' || $value === 'light';
}

function theme_cookie_value(): string {
    $c = $_COOKIE[THEME_COOKIE] ?? 'light';
    return theme_valid($c) ? $c : 'light';
}

function theme_set_cookie(string $theme): void {
    if (!theme_valid($theme) || headers_sent()) {
        return;
    }
    setcookie(THEME_COOKIE, $theme, [
        'expires'  => time() + 31536000,
        'path'     => '/',
        'samesite' => 'Lax',
    ]);
    $_COOKIE[THEME_COOKIE] = $theme;
}


function user_theme_preference(int $userId): ?string {
    global $pdo;
    try {
        $stmt = $pdo->prepare('SELECT theme_preference FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $v = $stmt->fetchColumn();
        return theme_valid($v) ? (string) $v : null;
    } catch (Throwable $e) {
        return null;
    }
}

function user_save_theme(int $userId, string $theme): bool {
    global $pdo;
    if (!theme_valid($theme)) {
        return false;
    }
    try {
        $stmt = $pdo->prepare('UPDATE users SET theme_preference = ? WHERE id = ?');
        $stmt->execute([$theme, $userId]);
        return true;
    } catch (Throwable $e) {
        return false;
    }
}


function theme_for_request(): string {
    static $theme = null;
    if ($theme !== null) {
        return $theme;
    }
    $theme = theme_cookie_value();
    if (function_exists('current_user')) {
        $u = current_user();
        if ($u) {
            $saved = user_theme_preference((int) $u['id']);
            if ($saved !== null) {
                $theme = $saved;
            }
        }
    }
    return $theme;
}
