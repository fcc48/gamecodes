<?php
// Database connection. Configure these values for your PostgreSQL installation.
$host = '192.168.1.10';
$dbname = 'gamekeys';
$user = 'dbuser';
$pass = 'dbpassword';

try {
    $conn = new PDO("pgsql:host=$host;dbname=$dbname", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    error_log('Database connection failed: ' . $e->getMessage());
    exit('Database connection failed. Check the server logs and database configuration.');
}

require_once __DIR__ . '/auth.php';

// Login must be reachable before authentication. All other pages that use the
// database connection (including the key manager and settings) require login.
$public_pages = ['login.php'];
$current_page = basename($_SERVER['SCRIPT_NAME'] ?? '');
if (!in_array($current_page, $public_pages, true)) {
    require_login();
}
