<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Command line only.');
}
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/password-recovery.php';

$identifier = $argv[1] ?? '';
if ($identifier === '') {
    fwrite(STDERR, "Usage: php tools/reset-password-cli.php <username-or-email>\n");
    exit(1);
}
$user = recovery_find_user($identifier);
if (!$user) {
    fwrite(STDERR, "No such account.\n");
    exit(1);
}

function bv_prompt(string $label): string {
    fwrite(STDOUT, $label);
    $tty = DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec');
    if ($tty) { @shell_exec('stty -echo'); }
    $line = (string) fgets(STDIN);
    if ($tty) { @shell_exec('stty echo'); }
    fwrite(STDOUT, "\n");
    return rtrim($line, "\r\n");
}

fwrite(STDOUT, "Resetting the password for {$user['name']} ({$user['role']}).\n");
$new = bv_prompt('New password: ');
$err = recovery_password_error($new, bv_prompt('Confirm new password: '));
if ($err !== null) {
    fwrite(STDERR, $err . "\n");
    exit(1);
}
recovery_set_password((int) $user['id'], password_hash($new, PASSWORD_DEFAULT));
log_activity('password_reset_cli', 'Password reset from the command line', (int) $user['id']);
fwrite(STDOUT, "Done. Existing sign-ins for this account are signed out.\n");
