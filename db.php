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


// Email verification columns. Existing customers remain verified; new registrations explicitly start unverified.
$usersColumns = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('email_verified', $usersColumns, true)) {
    $pdo->exec("ALTER TABLE users ADD COLUMN email_verified TINYINT(1) NOT NULL DEFAULT 1");
}
if (!in_array('email_verification_token_hash', $usersColumns, true)) {
    $pdo->exec("ALTER TABLE users ADD COLUMN email_verification_token_hash CHAR(64) NULL");
}
if (!in_array('email_verification_expires', $usersColumns, true)) {
    $pdo->exec("ALTER TABLE users ADD COLUMN email_verification_expires DATETIME NULL");
}
if (!in_array('password_reset_token_hash', $usersColumns, true)) {
    $pdo->exec("ALTER TABLE users ADD COLUMN password_reset_token_hash CHAR(64) NULL");
}
if (!in_array('password_reset_expires', $usersColumns, true)) {
    $pdo->exec("ALTER TABLE users ADD COLUMN password_reset_expires DATETIME NULL");
}

// Referral programme tables (safe to run on existing databases).
$pdo->exec("CREATE TABLE IF NOT EXISTS referral_codes (user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, code VARCHAR(20) NOT NULL UNIQUE, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_referral_code_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS referrals (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, inviter_id BIGINT UNSIGNED NOT NULL, invitee_id BIGINT UNSIGNED NOT NULL UNIQUE, referral_code VARCHAR(20) NOT NULL, status ENUM('pending','qualified') NOT NULL DEFAULT 'pending', qualified_order_id BIGINT UNSIGNED NULL UNIQUE, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, qualified_at TIMESTAMP NULL, CONSTRAINT fk_referral_inviter FOREIGN KEY(inviter_id) REFERENCES users(id), CONSTRAINT fk_referral_invitee FOREIGN KEY(invitee_id) REFERENCES users(id), INDEX(status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS referral_rewards (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, order_id BIGINT UNSIGNED NOT NULL, reward_type ENUM('inviter','new_customer') NOT NULL, amount_ngn DECIMAL(12,2) NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_referral_reward_order_type(order_id,reward_type), INDEX(user_id), CONSTRAINT fk_referral_reward_user FOREIGN KEY(user_id) REFERENCES users(id), CONSTRAINT fk_referral_reward_order FOREIGN KEY(order_id) REFERENCES orders(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// One-time conversion of the existing USD catalogue prices to NGN.
try {
    $rate = (float) (getenv('USD_TO_NGN_RATE') ?: '1500');
    $markup = max(0.0, (float) (getenv('DEFAULT_MARKUP_PERCENT') ?: '40'));
    if ($rate <= 0) { throw new RuntimeException('USD_TO_NGN_RATE must be greater than zero.'); }
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_migrations (migration_key VARCHAR(100) NOT NULL PRIMARY KEY, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)");
    $check = $pdo->prepare('SELECT migration_key FROM app_migrations WHERE migration_key=?');
    $check->execute(['catalogue_prices_ngn_1500_v1']);
    if (!$check->fetchColumn()) {
        $pdo->beginTransaction();
        $convert = $pdo->prepare('UPDATE products SET price=CEIL((supplier_cost * ? * (1 + ? / 100)) / 100) * 100');
        $convert->execute([$rate, $markup]);
        $mark = $pdo->prepare('INSERT INTO app_migrations(migration_key) VALUES(?)');
        $mark->execute(['catalogue_prices_ngn_1500_v1']);
        $pdo->commit();
    }
} catch (Throwable $migrationError) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('NGN catalogue price migration failed: ' . $migrationError->getMessage());
    http_response_code(500);
    exit('Store currency setup failed. Please contact the administrator.');
}
