<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

$pdo = app_database();
if (app_member($pdo) !== null) {
    app_redirect('member.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $activationCode = strtoupper(trim((string) ($_POST['activation_code'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirmation = (string) ($_POST['password_confirmation'] ?? '');

    if (preg_match('/^[A-F0-9]{12}$/', $activationCode) !== 1) {
        app_set_flash('error', 'กรอกรหัสเปิดบัญชี 12 ตัวที่ Admin ออกให้ ไม่ใช่รหัสสมาชิก');
    } elseif (mb_strlen($password, 'UTF-8') < 8 || strlen($password) > 72) {
        app_set_flash('error', 'รหัสผ่านต้องมีความยาวอย่างน้อย 8 ตัวอักษร');
    } elseif (!hash_equals($password, $passwordConfirmation)) {
        app_set_flash('error', 'รหัสผ่านและการยืนยันรหัสผ่านไม่ตรงกัน');
    } elseif (app_login_is_locked($pdo, 'member', 'activation:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'))) {
        app_set_flash('error', 'ลองเปิดบัญชีไม่สำเร็จหลายครั้ง กรุณารอ 15 นาทีแล้วลองใหม่');
    } else {
        $activationAttemptKey = 'activation:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        try {
            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                'SELECT ac.id AS activation_id, ac.member_id, m.password_hash
                 FROM member_activation_codes ac
                 INNER JOIN members m ON m.id = ac.member_id
                 WHERE ac.code_hash = :code_hash
                   AND ac.used_at IS NULL
                   AND ac.expires_at > NOW()
                   AND m.active = 1
                 FOR UPDATE'
            );
            $statement->execute(['code_hash' => hash('sha256', $activationCode)]);
            $activation = $statement->fetch();

            if (!$activation || $activation['password_hash'] !== null) {
                $pdo->rollBack();
                app_record_login_failure($pdo, 'member', $activationAttemptKey);
                app_set_flash('error', 'รหัสเปิดบัญชีไม่ถูกต้อง หมดอายุ หรือถูกใช้งานแล้ว');
            } else {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $updateMember = $pdo->prepare('UPDATE members SET password_hash = :password_hash WHERE id = :id');
                $updateMember->execute(['password_hash' => $passwordHash, 'id' => $activation['member_id']]);
                $updateCode = $pdo->prepare('UPDATE member_activation_codes SET used_at = NOW() WHERE id = :id');
                $updateCode->execute(['id' => $activation['activation_id']]);
                $pdo->commit();

                app_clear_login_failures($pdo, 'member', $activationAttemptKey);
                session_regenerate_id(true);
                $_SESSION['member_id'] = (int) $activation['member_id'];
                app_set_flash('success', 'ตั้งรหัสผ่านเรียบร้อยแล้ว');
                app_redirect('member.php');
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    app_redirect('activate.php');
}

$flash = app_take_flash();
$csrfToken = app_csrf_token();
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ตั้งรหัสผ่านสมาชิก — VOGUE Krabi</title>
    <link rel="stylesheet" href="css/tokens.css">
    <link rel="stylesheet" href="css/components.css">
    <link rel="stylesheet" href="css/pages.css">
    <link rel="stylesheet" href="css/accounts.css">
</head>
<body>
    <main class="account-shell vg-container">
        <a class="account-back" href="<?= h(app_url('login.php')) ?>">← กลับเข้าสู่ระบบ</a>
        <section class="account-card">
            <p class="eyebrow">VOGUE KRABI · MEMBER</p>
            <h1>เปิดใช้งานบัญชี</h1>
            <p class="account-intro">ใช้รหัสเปิดบัญชี 12 ตัวที่ได้รับจากเจ้าหน้าที่ (ไม่ใช่รหัสสมาชิก) ซึ่งใช้ได้ครั้งเดียวภายใน 24 ชั่วโมง</p>
            <?php app_render_flash($flash); ?>
            <form method="post" class="account-form">
                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                <label class="vg-field" for="activation_code">รหัสเปิดบัญชี 12 ตัว (ไม่ใช่รหัสสมาชิก)</label>
                <input class="vg-input" id="activation_code" name="activation_code" type="text" autocomplete="one-time-code" required maxlength="12">
                <label class="vg-field" for="password">รหัสผ่านใหม่ (อย่างน้อย 8 ตัวอักษร)</label>
                <div class="password-field">
                    <input class="vg-input" id="password" name="password" type="password" autocomplete="new-password" required minlength="8" maxlength="72">
                    <button class="password-toggle" type="button" data-password-toggle aria-controls="password" aria-label="แสดงรหัสผ่าน" aria-pressed="false" title="แสดงรหัสผ่าน">
                        <svg data-password-icon-show aria-hidden="true" viewBox="0 0 24 24"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg data-password-icon-hide aria-hidden="true" viewBox="0 0 24 24" hidden><path d="M3 3l18 18M10.6 10.6a2 2 0 0 0 2.8 2.8"/><path d="M9.9 5.2A10.5 10.5 0 0 1 12 5c6.5 0 10 7 10 7a15 15 0 0 1-3.1 3.8M6.2 6.2C3.5 8.1 2 12 2 12s3.5 7 10 7a10.7 10.7 0 0 0 4-.8"/></svg>
                    </button>
                </div>
                <label class="vg-field" for="password_confirmation">ยืนยันรหัสผ่าน</label>
                <div class="password-field">
                    <input class="vg-input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required minlength="8" maxlength="72">
                    <button class="password-toggle" type="button" data-password-toggle aria-controls="password_confirmation" aria-label="แสดงรหัสผ่าน" aria-pressed="false" title="แสดงรหัสผ่าน">
                        <svg data-password-icon-show aria-hidden="true" viewBox="0 0 24 24"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg data-password-icon-hide aria-hidden="true" viewBox="0 0 24 24" hidden><path d="M3 3l18 18M10.6 10.6a2 2 0 0 0 2.8 2.8"/><path d="M9.9 5.2A10.5 10.5 0 0 1 12 5c6.5 0 10 7 10 7a15 15 0 0 1-3.1 3.8M6.2 6.2C3.5 8.1 2 12 2 12s3.5 7 10 7a10.7 10.7 0 0 0 4-.8"/></svg>
                    </button>
                </div>
                <button class="vg-btn vg-btn--primary vg-btn--large" type="submit">เปิดใช้งานบัญชี</button>
            </form>
        </section>
    </main>
    <script src="<?= h(app_url('js/password-toggle.js')) ?>" defer></script>
</body>
</html>
