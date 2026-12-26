<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (!function_exists('h')) {
    function h(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

function app_url(string $path = ''): string
{
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $publicPosition = strpos($scriptName, '/public/');
    $basePath = $publicPosition === false ? '' : substr($scriptName, 0, $publicPosition) . '/public';

    return $basePath . ($path === '' ? '/' : '/' . ltrim($path, '/'));
}

function app_redirect(string $path): never
{
    header('Location: ' . app_url($path));
    exit;
}

function app_database(): PDO
{
    static $pdo;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    try {
        $pdo = require __DIR__ . '/config/database.php';
        return $pdo;
    } catch (PDOException $exception) {
        error_log('VOGUE database connection failed: ' . $exception->getMessage());
        http_response_code(503);
        ?>
        <!doctype html>
        <html lang="th">
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>เชื่อมต่อฐานข้อมูลไม่ได้ — VOGUE Krabi</title>
            <link rel="stylesheet" href="<?= h(app_url('css/tokens.css')) ?>">
            <link rel="stylesheet" href="<?= h(app_url('css/components.css')) ?>">
            <link rel="stylesheet" href="<?= h(app_url('css/pages.css')) ?>">
        </head>
        <body>
            <main class="db-error vg-container">
                <p class="eyebrow">VOGUE KRABI</p>
                <h1>ยังเชื่อมต่อฐานข้อมูลไม่ได้</h1>
                <p>ตรวจว่า MySQL กำลังทำงาน และตรวจการตั้งค่าใน XAMPP ก่อนลองอีกครั้ง</p>
                <a href="<?= h(app_url()) ?>">ลองใหม่</a>
            </main>
        </body>
        </html>
        <?php
        exit;
    }
}

function app_csrf_token(): string
{
    if (!isset($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['_csrf_token'];
}

function app_verify_csrf(): void
{
    $submitted = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $expected = $_SESSION['_csrf_token'] ?? '';

    if (!is_string($submitted) || !is_string($expected) || $expected === '' || !hash_equals($expected, $submitted)) {
        http_response_code(400);
        exit('ฟอร์มหมดอายุ กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง');
    }
}

function app_set_flash(string $type, string $message): void
{
    $_SESSION['_flash'] = ['type' => $type, 'message' => $message];
}

function app_take_flash(): ?array
{
    $flash = $_SESSION['_flash'] ?? null;
    unset($_SESSION['_flash']);

    return is_array($flash) ? $flash : null;
}

function app_render_flash(?array $flash): void
{
    if ($flash === null || !isset($flash['message'], $flash['type'])) {
        return;
    }

    $isError = $flash['type'] === 'error';
    ?>
    <div class="system-alert<?= $isError ? ' system-alert--error' : ' system-alert--success' ?>" role="<?= $isError ? 'alert' : 'status' ?>">
        <?= h($flash['message']) ?>
    </div>
    <?php
}

function app_member(PDO $pdo): ?array
{
    $memberId = filter_var($_SESSION['member_id'] ?? null, FILTER_VALIDATE_INT);
    if ($memberId === false || $memberId === null) {
        return null;
    }

    $statement = $pdo->prepare(
        'SELECT id, member_code, full_name, phone, points_balance, imported_at
         FROM members
         WHERE id = :id AND active = 1'
    );
    $statement->execute(['id' => $memberId]);
    $member = $statement->fetch();

    if (!$member) {
        unset($_SESSION['member_id']);
        return null;
    }

    return $member;
}

function app_require_member(PDO $pdo): array
{
    $member = app_member($pdo);
    if ($member === null) {
        app_set_flash('error', 'กรุณาเข้าสู่ระบบสมาชิกก่อนใช้งาน');
        app_redirect('login.php');
    }

    return $member;
}

function app_admin(PDO $pdo): ?array
{
    $adminId = filter_var($_SESSION['admin_id'] ?? null, FILTER_VALIDATE_INT);
    if ($adminId === false || $adminId === null) {
        return null;
    }

    $statement = $pdo->prepare(
        'SELECT id, username, display_name
         FROM admin_users
         WHERE id = :id AND active = 1'
    );
    $statement->execute(['id' => $adminId]);
    $admin = $statement->fetch();

    if (!$admin) {
        unset($_SESSION['admin_id']);
        return null;
    }

    return $admin;
}

function app_require_admin(PDO $pdo): array
{
    $admin = app_admin($pdo);
    if ($admin === null) {
        app_redirect('admin/login.php');
    }

    return $admin;
}

function app_login_is_locked(PDO $pdo, string $scope, string $identifier): bool
{
    $hash = hash('sha256', mb_strtolower(trim($identifier), 'UTF-8'));
    $statement = $pdo->prepare(
        'SELECT locked_until FROM login_attempts
         WHERE scope = :scope AND identifier_hash = :identifier_hash'
    );
    $statement->execute(['scope' => $scope, 'identifier_hash' => $hash]);
    $lockedUntil = $statement->fetchColumn();

    if (!$lockedUntil) {
        return false;
    }

    if (strtotime((string) $lockedUntil) > time()) {
        return true;
    }

    $delete = $pdo->prepare(
        'DELETE FROM login_attempts
         WHERE scope = :scope AND identifier_hash = :identifier_hash'
    );
    $delete->execute(['scope' => $scope, 'identifier_hash' => $hash]);

    return false;
}

function app_record_login_failure(PDO $pdo, string $scope, string $identifier): void
{
    $hash = hash('sha256', mb_strtolower(trim($identifier), 'UTF-8'));
    $statement = $pdo->prepare(
        'SELECT failed_attempts FROM login_attempts
         WHERE scope = :scope AND identifier_hash = :identifier_hash'
    );
    $statement->execute(['scope' => $scope, 'identifier_hash' => $hash]);
    $previous = $statement->fetchColumn();
    $attempts = $previous === false ? 1 : (int) $previous + 1;
    $lockedUntil = $attempts >= 5 ? date('Y-m-d H:i:s', time() + 900) : null;

    $upsert = $pdo->prepare(
        'INSERT INTO login_attempts (scope, identifier_hash, failed_attempts, locked_until)
         VALUES (:scope, :identifier_hash, :failed_attempts, :locked_until)
         ON DUPLICATE KEY UPDATE
            failed_attempts = VALUES(failed_attempts),
            locked_until = VALUES(locked_until)'
    );
    $upsert->execute([
        'scope' => $scope,
        'identifier_hash' => $hash,
        'failed_attempts' => $attempts,
        'locked_until' => $lockedUntil,
    ]);
}

function app_clear_login_failures(PDO $pdo, string $scope, string $identifier): void
{
    $statement = $pdo->prepare(
        'DELETE FROM login_attempts
         WHERE scope = :scope AND identifier_hash = :identifier_hash'
    );
    $statement->execute([
        'scope' => $scope,
        'identifier_hash' => hash('sha256', mb_strtolower(trim($identifier), 'UTF-8')),
    ]);
}

function app_member_points(PDO $pdo, int $memberId): array
{
    $statement = $pdo->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN status = 'pending' THEN points_required ELSE 0 END), 0) AS held_points,
            COALESCE(SUM(CASE WHEN status IN ('approved', 'fulfilled') AND synced_to_pos = 0 THEN points_required ELSE 0 END), 0) AS web_spent_points
         FROM redemption_requests
         WHERE member_id = :member_id"
    );
    $statement->execute(['member_id' => $memberId]);
    $reserved = $statement->fetch();
    $memberStatement = $pdo->prepare('SELECT points_balance FROM members WHERE id = :id');
    $memberStatement->execute(['id' => $memberId]);
    $basePoints = (float) $memberStatement->fetchColumn();
    $heldPoints = (float) $reserved['held_points'];
    $spentPoints = (float) $reserved['web_spent_points'];

    return [
        'available' => max(0, $basePoints - $heldPoints - $spentPoints),
        'held' => $heldPoints,
        'web_spent' => $spentPoints,
        'pos_balance' => $basePoints,
    ];
}
