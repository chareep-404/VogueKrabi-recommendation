<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$username = trim((string) getenv('ADMIN_USERNAME'));
$password = (string) getenv('ADMIN_PASSWORD');

if (!preg_match('/^[A-Za-z0-9._-]{3,80}$/', $username)) {
    fwrite(STDERR, "ADMIN_USERNAME must be 3-80 characters using letters, numbers, dot, underscore, or hyphen.\n");
    exit(1);
}

if (mb_strlen($password, 'UTF-8') < 8 || strlen($password) > 72) {
    fwrite(STDERR, "ADMIN_PASSWORD must be at least 8 characters and no more than 72 bytes.\n");
    exit(1);
}

$pdo = app_database();
$statement = $pdo->prepare(
    'UPDATE admin_users
     SET password_hash = :password_hash
     WHERE username = :username'
);
$statement->execute([
    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
    'username' => $username,
]);

if ($statement->rowCount() !== 1) {
    fwrite(STDERR, "No admin account found with username: {$username}\n");
    exit(1);
}

app_clear_login_failures($pdo, 'admin', $username);
fwrite(STDOUT, "Admin password updated: {$username}\n");
