<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/altcha.php';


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
    redirect(BASE_URL . '/?auth=signup');
}

verify_csrf();


$firstName = post('first_name');
$lastName  = post('last_name');
$email     = strtolower(post('email'));
$contact   = post('contact_number');
$username  = post('username');
$password  = (string) ($_POST['password'] ?? '');
$confirm   = (string) ($_POST['confirm_password'] ?? '');
$agreed    = !empty($_POST['terms']);


if ($firstName === '' && $lastName === '' && post('name') !== '') {
    [$firstName, $lastName] = split_full_name(post('name'));
}

$errors = [];

if ($firstName === '' || mb_strlen($firstName) < 2) {
    $errors[] = 'Please enter your first name.';
} elseif (mb_strlen($firstName) > 60) {
    $errors[] = 'First name is too long (max 60 characters).';
}
if ($lastName === '' || mb_strlen($lastName) < 2) {
    $errors[] = 'Please enter your last name.';
} elseif (mb_strlen($lastName) > 60) {
    $errors[] = 'Last name is too long (max 60 characters).';
}
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'Please enter a valid email address.';
} elseif (strlen($email) > 150) {
    $errors[] = 'Email is too long (max 150 characters).';
}
$contactClean = normalize_contact_number($contact);
if ($contact === '') {
    $errors[] = 'Please enter your contact number.';
} elseif ($contactClean === '') {
    $errors[] = 'Contact number must contain 7 to 15 digits.';
}
$usernameClean = normalize_username($username);
if ($username === '') {
    $errors[] = 'Please choose a username.';
} elseif ($usernameClean === '') {
    $errors[] = 'Username must be 3 to 30 characters: letters, numbers or underscore.';
}
if (strlen($password) < 8) {
    $errors[] = 'Password must be at least 8 characters.';
} elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
    $errors[] = 'Password must contain at least one letter and one number.';
}
if ($password !== $confirm) {
    $errors[] = 'Passwords do not match.';
}
if (!$agreed) {
    $errors[] = 'Please accept the terms and privacy notice to continue.';
}


if (empty($errors)) {
    $ip = altcha_client_ip();
    if (altcha_register_throttled($ip)) {
        $errors[] = 'Too many failed verification attempts. Please try again in ' . ALTCHA_FAIL_WINDOW . ' minutes.';
    } else {
        $captcha = altcha_verify((string) ($_POST['altcha'] ?? ''));
        if (!$captcha['ok']) {
            $errors[] = $captcha['message'];
            altcha_log_failure($ip, $captcha['code']);
        }
    }
}

if (empty($errors) && email_taken($email)) {
    $errors[] = 'That email is already registered. Try signing in instead.';
}
if (empty($errors) && username_taken($usernameClean)) {
    $errors[] = 'That username is already taken. Please choose another.';
}

if (empty($errors)) {
    $name = make_display_name($firstName, $lastName);
    $hash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare(
        "INSERT INTO users (first_name, last_name, name, email, contact_number, username, password, role)
         VALUES (?, ?, ?, ?, ?, ?, ?, 'customer')"
    );
    $stmt->execute([$firstName, $lastName, $name, $email, $contactClean, $usernameClean, $hash]);

    $newId = (int) $pdo->lastInsertId();
    log_activity('register', 'New customer account: ' . $email . ' (' . $usernameClean . ')', $newId);

    set_flash('success', 'Welcome to ' . brand_name() . '! You can sign in now.');
    $_SESSION['auth_old_email'] = $email;

    redirect(BASE_URL . '/?auth=signin');
}

foreach ($errors as $err) {
    set_flash('error', $err);
}

$_SESSION['auth_old_first_name'] = $firstName;
$_SESSION['auth_old_last_name']  = $lastName;
$_SESSION['auth_old_email']      = $email;
$_SESSION['auth_old_contact']    = $contact;
$_SESSION['auth_old_username']   = $username;
$_SESSION['auth_old_agreed']     = $agreed ? 1 : 0;

redirect(BASE_URL . '/?auth=signup');
