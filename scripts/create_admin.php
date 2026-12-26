<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$username = trim((string) getenv('ADMIN_USERNAME'));
$password = (string) getenv('ADMIN_PASSWORD');
$displayName = trim((string) (getenv('ADMIN_DISPLAY_NAME') ?: $username));

if (!preg_match('/^[A-Za-z0-9._-]{3,80}$/', $username)) {
    fwrite(STDERR, "ADMIN_USERNAME must be 3-80 characters using letters, numbers, dot, underscore, or hyphen.\n");
    exit(1);
}

if (mb_strlen($password, 'UTF-8') < 8 || strlen($password) > 72) {
    fwrite(STDERR, "ADMIN_PASSWORD must be at least 8 characters and no more than 72 bytes.\n");
    exit(1);
}

try {
    $pdo = app_database();
    $statement = $pdo->prepare(
        'INSERT INTO admin_users (username, display_name, password_hash)
         VALUES (:username, :display_name, :password_hash)'
    );
    $statement->execute([
        'username' => $username,
        'display_name' => $displayName,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
    ]);
    fwrite(STDOUT, "Admin account created: {$username}\n");
} catch (PDOException $exception) {
    if (($exception->errorInfo[1] ?? null) === 1062) {
        fwrite(STDERR, "That admin username already exists. Choose a different username.\n");
        exit(1);
    }

    throw $exception;
}
