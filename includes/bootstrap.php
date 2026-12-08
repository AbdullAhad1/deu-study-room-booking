<?php
declare(strict_types=1);

require __DIR__ . '/../config/config.php';

date_default_timezone_set(APP_TIMEZONE);

if (APP_ENV === 'development') {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

session_name('deu_sr');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

require __DIR__ . '/helpers.php';
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/booking.php';
require __DIR__ . '/ui.php';

try {
    sync_booking_states(db());
} catch (PDOException $e) {
    http_response_code(503);
    $detail = APP_ENV === 'development' ? $e->getMessage() : null;
    require __DIR__ . '/../views/db_error.php';
    exit;
}
