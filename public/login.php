<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

$pdo = app_database();
$currentAdmin = app_admin($pdo);
$currentMember = app_member($pdo);
if ($currentAdmin !== null) {
    app_redirect('admin/index.php');
}
if ($currentMember !== null) {
    app_redirect('member.php');
}

$typeInput = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['account_type'] ?? '')
    : ($_GET['type'] ?? 'member');
if (!is_string($typeInput) || !in_array($typeInput, ['member', 'admin'], true)) {
    http_response_code(400);
    exit('ประเภทบัญชีไม่ถูกต้อง');
}
$accountType = $typeInput;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $password = (string) ($_POST['password'] ?? '');

    if ($accountType === 'admin') {
        $username = trim((string) ($_POST['username'] ?? ''));

        if ($username === '' || $password === '') {
            app_set_flash('error', 'กรอกชื่อผู้ใช้และรหัสผ่านให้ครบถ้วน');
        } elseif (app_login_is_locked($pdo, 'admin', $username)) {
            app_set_flash('error', 'ลองเข้าสู่ระบบไม่สำเร็จหลายครั้ง กรุณารอ 15 นาทีแล้วลองใหม่');
        } else {
            $statement = $pdo->prepare(
                'SELECT id, password_hash
                 FROM admin_users
                 WHERE username = :username AND active = 1'
            );
            $statement->execute(['username' => $username]);
            $admin = $statement->fetch();

            if ($admin && is_string($admin['password_hash']) && password_verify($password, $admin['password_hash'])) {
                app_clear_login_failures($pdo, 'admin', $username);
                session_regenerate_id(true);
                unset($_SESSION['member_id']);
                $_SESSION['admin_id'] = (int) $admin['id'];
                app_redirect('admin/index.php');
            }

            app_record_login_failure($pdo, 'admin', $username);
            app_set_flash('error', 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง');
        }
    } else {
        $memberCode = trim((string) ($_POST['member_code'] ?? ''));

        if ($memberCode === '' || $password === '') {
            app_set_flash('error', 'กรอกรหัสสมาชิกและรหัสผ่านให้ครบถ้วน');
        } elseif (app_login_is_locked($pdo, 'member', $memberCode)) {
            app_set_flash('error', 'ลองเข้าสู่ระบบไม่สำเร็จหลายครั้ง กรุณารอ 15 นาทีแล้วลองใหม่');
        } else {
            $statement = $pdo->prepare(
                'SELECT id, password_hash
                 FROM members
                 WHERE member_code = :member_code AND active = 1'
            );
            $statement->execute(['member_code' => $memberCode]);
            $member = $statement->fetch();

            if ($member && is_string($member['password_hash']) && password_verify($password, $member['password_hash'])) {
                app_clear_login_failures($pdo, 'member', $memberCode);
                session_regenerate_id(true);
                unset($_SESSION['admin_id']);
                $_SESSION['member_id'] = (int) $member['id'];
                app_redirect('member.php');
            }

            app_record_login_failure($pdo, 'member', $memberCode);
            app_set_flash('error', 'รหัสสมาชิกหรือรหัสผ่านไม่ถูกต้อง');
        }
    }

    app_redirect('login.php?type=' . $accountType);
}

$flash = app_take_flash();
$csrfToken = app_csrf_token();
$isAdminLogin = $accountType === 'admin';
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#211719">
    <title>เข้าสู่ระบบ<?= $isAdminLogin ? 'ผู้ดูแล' : 'สมาชิก' ?> — VOGUE Krabi</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://images.unsplash.com">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/tokens.css">
    <link rel="stylesheet" href="css/components.css">
    <link rel="stylesheet" href="css/pages.css?v=20261118-2">
    <link rel="stylesheet" href="css/accounts.css?v=20261118-2">
</head>
<body class="login-page">
    <main class="login-layout">
        <aside class="login-visual" role="img" aria-label="ภาพแบนเนอร์ฉลองครบรอบ 33 ปี ห้างโวคกระบี่"></aside>

        <section class="login-panel">
            <div class="login-panel__inner">
                <div class="login-panel__top">
                    <span>MEMBER &amp; ADMIN ACCESS</span>
                    <a href="<?= h(app_url()) ?>">← กลับหน้าแรก</a>
                </div>

                <section class="account-card login-card">
                    <p class="eyebrow">VOGUE KRABI · <?= $isAdminLogin ? 'ADMIN' : 'MEMBER' ?></p>
                    <h1><?= $isAdminLogin ? 'เข้าสู่ระบบผู้ดูแล' : 'ยินดีต้อนรับกลับ' ?></h1>
                    <p class="login-card__intro">
                        <?= $isAdminLogin
                            ? 'เข้าสู่ระบบด้วยบัญชีผู้ดูแลเพื่อจัดการข้อมูลของ VOGUE KRABI'
                            : 'เข้าสู่ระบบสมาชิกเพื่อเช็กแต้ม ดูประวัติ และแลกของรางวัล' ?>
                    </p>
                    <nav class="account-role-switch" aria-label="เลือกประเภทบัญชี">
                        <a class="account-role-switch__link<?= $isAdminLogin ? '' : ' is-active' ?>"
                           href="<?= h(app_url('login.php')) ?>"<?= $isAdminLogin ? '' : ' aria-current="page"' ?>>สมาชิก</a>
                        <a class="account-role-switch__link<?= $isAdminLogin ? ' is-active' : '' ?>"
                           href="<?= h(app_url('login.php?type=admin')) ?>"<?= $isAdminLogin ? ' aria-current="page"' : '' ?>>ผู้ดูแลระบบ</a>
                    </nav>
                    <?php app_render_flash($flash); ?>
                    <form method="post" class="account-form">
                        <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                        <input type="hidden" name="account_type" value="<?= h($accountType) ?>">
                        <?php if ($isAdminLogin): ?>
                            <label class="vg-field" for="username">ชื่อผู้ใช้</label>
                            <input class="vg-input" id="username" name="username" type="text" autocomplete="username" required maxlength="80">
                        <?php else: ?>
                            <label class="vg-field" for="member_code">รหัสสมาชิก</label>
                            <input class="vg-input" id="member_code" name="member_code" type="text" autocomplete="username" required maxlength="32">
                        <?php endif; ?>
                        <label class="vg-field" for="password">รหัสผ่าน</label>
                        <div class="password-field">
                            <input class="vg-input" id="password" name="password" type="password" autocomplete="current-password" required>
                            <button class="password-toggle" type="button" data-password-toggle aria-controls="password" aria-label="แสดงรหัสผ่าน" aria-pressed="false" title="แสดงรหัสผ่าน">
                                <svg data-password-icon-show aria-hidden="true" viewBox="0 0 24 24"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg data-password-icon-hide aria-hidden="true" viewBox="0 0 24 24" hidden><path d="M3 3l18 18M10.6 10.6a2 2 0 0 0 2.8 2.8"/><path d="M9.9 5.2A10.5 10.5 0 0 1 12 5c6.5 0 10 7 10 7a15 15 0 0 1-3.1 3.8M6.2 6.2C3.5 8.1 2 12 2 12s3.5 7 10 7a10.7 10.7 0 0 0 4-.8"/></svg>
                            </button>
                        </div>
                        <button class="vg-btn vg-btn--primary vg-btn--large" type="submit">เข้าสู่ระบบ</button>
                    </form>
                    <?php if (!$isAdminLogin): ?>
                        <p class="account-footnote">เพิ่งได้รับรหัสเปิดบัญชีจากเจ้าหน้าที่? <a href="<?= h(app_url('activate.php')) ?>">ตั้งรหัสผ่านครั้งแรก</a></p>
                    <?php endif; ?>
                </section>
            </div>
        </section>
    </main>
    <script src="<?= h(app_url('js/password-toggle.js')) ?>" defer></script>
</body>
</html>
