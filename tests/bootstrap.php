<?php
/**
 * Test bootstrap: loads the application code without starting a session
 * or sending headers, so the domain functions can be called directly.
 */
declare(strict_types=1);

if (getenv('DB_NAME') === false || getenv('DB_NAME') === 'deu_room_booking') {
    // Never run destructive tests against the real database.
    putenv('DB_NAME=deu_room_booking_test');
}

$root = dirname(__DIR__);
if (is_file($root . '/vendor/autoload.php')) {
    require $root . '/vendor/autoload.php';
}

require $root . '/config/config.php';
date_default_timezone_set(APP_TIMEZONE);

// Create the test database if needed. Unit tests still run without MySQL.
try {
    $server = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', DB_HOST, DB_PORT), DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $server->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', DB_NAME) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    define('TEST_DB_ERROR', null);
} catch (PDOException $e) {
    define('TEST_DB_ERROR', $e->getMessage());
}

require $root . '/includes/helpers.php';
require $root . '/includes/db.php';
require $root . '/includes/booking.php';
require $root . '/includes/ui.php';
require $root . '/includes/auth.php';
require $root . '/includes/admin.php';
require __DIR__ . '/DatabaseTestCase.php';
