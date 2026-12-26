<?php
declare(strict_types=1);

/*
 * Render + TiDB Cloud connection.
 * TiDB Cloud public endpoints require TLS. The official PHP image installs
 * the ISRG Root X1 CA is installed in the image; DB_SSL_CA may override it.
 */
$host = trim((string) (getenv('DB_HOST') ?: ''));
$port = (int) (getenv('DB_PORT') ?: '4000');
$dbname = trim((string) (getenv('DB_NAME') ?: ''));
$user = trim((string) (getenv('DB_USER') ?: ''));
$pass = (string) (getenv('DB_PASS') ?: '');
$sslCa = trim((string) (getenv('DB_SSL_CA') ?: '/usr/local/share/ca-certificates/isrgrootx1.crt'));

if ($host === '' || $dbname === '' || $user === '' || $pass === '') {
    error_log('Database configuration incomplete: DB_HOST, DB_NAME, DB_USER and DB_PASS are required.');
    http_response_code(500);
    exit('Database configuration is incomplete. Check the DB_* environment variables in Render.');
}
if ($port < 1 || $port > 65535) {
    error_log('Database port is invalid.');
    http_response_code(500);
    exit('Database port is invalid. Check DB_PORT in Render.');
}
if (!extension_loaded('pdo_mysql')) {
    error_log('The pdo_mysql PHP extension is not installed.');
    http_response_code(500);
    exit('Database driver is unavailable. Please contact the store administrator.');
}
if (!defined('PDO::MYSQL_ATTR_SSL_CA') || !defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
    error_log('PDO MySQL TLS options are unavailable in this PHP build.');
    http_response_code(500);
    exit('Secure database connections are unavailable in this deployment.');
}
if ($sslCa === '' || !is_readable($sslCa)) {
    error_log('Database CA bundle is missing or unreadable: ' . $sslCa);
    http_response_code(500);
    exit('Database TLS certificate bundle is unavailable. Check DB_SSL_CA in Render.');
}

$dsn = sprintf(
    'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
    $host,
    $port,
    $dbname
);

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_TIMEOUT => 15,
    PDO::MYSQL_ATTR_SSL_CA => $sslCa,
    PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Database connection failed. Verify the TiDB host, port, database, username, password and TLS settings in Render.');
}
