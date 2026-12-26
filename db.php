<?php
declare(strict_types=1);

$host = getenv('DB_HOST') ?: '';
$port = getenv('DB_PORT') ?: '3306';
$dbname = getenv('DB_NAME') ?: '';
$user = getenv('DB_USER') ?: '';
$pass = getenv('DB_PASS') ?: '';
$sslCa = getenv('DB_SSL_CA') ?: '';

if (!$host || !$dbname || !$user) {
    http_response_code(500);
    exit('Database configuration is missing. Set DB_HOST, DB_NAME and DB_USER in Render.');
}

$dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

// TiDB Cloud public endpoints require TLS. When DB_SSL_CA points to the
// downloaded TiDB CA certificate, PDO verifies the server certificate.
// Without a CA path, TLS is still requested but certificate verification
// is disabled; configure DB_SSL_CA for production-grade verification.
if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
    $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = $sslCa !== '';
}
if (defined('PDO::MYSQL_ATTR_SSL_CA') && $sslCa !== '') {
    if (!is_readable($sslCa)) {
        http_response_code(500);
        exit('Database TLS CA file is not readable. Check DB_SSL_CA in Render.');
    }
    $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
}

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Database connection failed. Check DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS and TiDB TLS settings in Render.');
}
