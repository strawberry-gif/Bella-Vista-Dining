<?php

if (!defined('BASE_URL')) {
    
    
    $bvBase = '/Bella_Vista_Dining_System';
    $bvDocRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    $bvRoot = realpath(__DIR__ . '/..');
    if ($bvDocRoot && $bvRoot) {
        $bvDocRoot = rtrim(str_replace('\\', '/', $bvDocRoot), '/');
        $bvRoot    = rtrim(str_replace('\\', '/', $bvRoot), '/');
        if ($bvDocRoot !== '' && strpos($bvRoot, $bvDocRoot) === 0) {
            $bvBase = substr($bvRoot, strlen($bvDocRoot));
        }
    }
    define('BASE_URL', rtrim($bvBase, '/'));
    unset($bvBase, $bvDocRoot, $bvRoot);
}

if (!defined('DEV_MODE')) {
    define('DEV_MODE', false);
}

error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('display_errors', DEV_MODE ? '1' : '0');


$DB_HOST = getenv('BV_DB_HOST') ?: '127.0.0.1';
$DB_NAME = getenv('BV_DB_NAME') ?: 'restaurant_db';
$DB_USER = getenv('BV_DB_USER') ?: 'root';
$DB_PASS = getenv('BV_DB_PASS') !== false ? (string) getenv('BV_DB_PASS') : '';
$DB_CHARSET = 'utf8mb4';

if (is_file(__DIR__ . '/database.local.php')) {
    require __DIR__ . '/database.local.php';   
}

if ($DB_PASS === '' && !in_array($DB_HOST, ['127.0.0.1', 'localhost', '::1'], true)) {
    error_log('Refusing to connect to a non-local database with an empty password.');
    http_response_code(500);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Refusing to connect to a non-local database with an empty password.\n");
        exit(1);
    }
    exit('Database configuration error. See config/database.local.example.php.');
}

$dsn = "mysql:host={$DB_HOST};dbname={$DB_NAME};charset={$DB_CHARSET}";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $DB_USER, $DB_PASS, $options);
    $pdo->exec("SET time_zone = '+08:00'");
} catch (PDOException $e) {
    error_log('DB connection failed: ' . $e->getMessage());
    http_response_code(500);

    $msg = 'Database connection failed. Please check config/database.php and that MySQL is running.';
    if (DEV_MODE) {
        $msg .= "\n\nPDO: " . $e->getMessage();
    }
    if (PHP_SAPI === 'cli') {
        
        fwrite(STDERR, $msg . "\n");
        exit(1);
    }
    exit($msg);
}

date_default_timezone_set('Asia/Manila');