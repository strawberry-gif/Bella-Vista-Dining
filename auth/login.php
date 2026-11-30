<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';


if (is_logged_in()) {
    $u = current_user();
    switch ($u['role']) {
        case 'customer': redirect(BASE_URL . '/customer/home.php');
        case 'staff':    redirect(BASE_URL . '/staff/index.php');
        case 'admin':    redirect(BASE_URL . '/admin/insights.php');
        case 'manager':  redirect(BASE_URL . '/manager/index.php');
        case 'kitchen':  redirect(BASE_URL . '/kitchen/index.php');
    }
    redirect(BASE_URL . '/');
}


if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . '/?auth=signin');
}


verify_csrf();


$email    = post('email');
$password = (string) ($_POST['password'] ?? '');
$errors   = [];

if ($email === '' || $password === '') {
    $errors[] = 'Please enter your email or username and password.';
} elseif (mb_strlen($email) > 150) {
    $errors[] = 'That login name is too long.';
} elseif (login_attempts_recent($email) >= LOGIN_MAX_ATTEMPTS) {
    $errors[] = 'Too many failed attempts. Please try again in '
              . LOGIN_ATTEMPT_WINDOW . ' minutes.';
} else {
    $stmt = $pdo->prepare(
        "SELECT id, name, email, password, role FROM users
          WHERE LOWER(email) = LOWER(?) OR LOWER(username) = LOWER(?)
          LIMIT 1"
    );
    $stmt->execute([$email, $email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        login_user($user);
        log_activity('login', 'Signed in: ' . $email, (int) $user['id']);

        
        $intended = $_SESSION['intended'] ?? null;
        unset($_SESSION['intended']);

        if (is_string($intended) && strpos($intended, BASE_URL . '/') === 0) {
            redirect($intended);
        }

        
        switch ($user['role']) {
            case 'customer': redirect(BASE_URL . '/customer/home.php');
            case 'staff':    redirect(BASE_URL . '/staff/index.php');
            case 'admin':    redirect(BASE_URL . '/admin/insights.php');
            case 'manager':  redirect(BASE_URL . '/manager/index.php');
            case 'kitchen':  redirect(BASE_URL . '/kitchen/index.php');
        }
        redirect(BASE_URL . '/');
    }

    log_failed_login($email);
    $errors[] = 'Incorrect email/username or password.';
}


foreach ($errors as $err) {
    set_flash('error', $err);
}

$_SESSION['auth_old_email'] = $email;

redirect(BASE_URL . '/?auth=signin');