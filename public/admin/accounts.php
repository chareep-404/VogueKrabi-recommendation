<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$pdo = app_database();
$admin = app_require_admin($pdo);
$csrfToken = app_csrf_token();

$renderPasswordField = static function (string $id, string $name, string $label, string $autocomplete, bool $minimumLength = false): void {
    ?>
    <label class="vg-field" for="<?= h($id) ?>"><?= h($label) ?></label>
    <div class="password-field">
        <input class="vg-input" id="<?= h($id) ?>" name="<?= h($name) ?>" type="password" autocomplete="<?= h($autocomplete) ?>" required maxlength="72"<?= $minimumLength ? ' minlength="8"' : '' ?>>
        <button class="password-toggle" type="button" data-password-toggle aria-controls="<?= h($id) ?>" aria-label="แสดงรหัสผ่าน" aria-pressed="false" title="แสดงรหัสผ่าน">
            <svg data-password-icon-show aria-hidden="true" viewBox="0 0 24 24"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
            <svg data-password-icon-hide aria-hidden="true" viewBox="0 0 24 24" hidden><path d="M3 3l18 18M10.6 10.6a2 2 0 0 0 2.8 2.8"/><path d="M9.9 5.2A10.5 10.5 0 0 1 12 5c6.5 0 10 7 10 7a15 15 0 0 1-3.1 3.8M6.2 6.2C3.5 8.1 2 12 2 12s3.5 7 10 7a10.7 10.7 0 0 0 4-.8"/></svg>
        </button>
    </div>
    <?php
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();

    $action = $_POST['action'] ?? '';
    if (is_string($action) && in_array($action, ['deactivate_account', 'restore_account'], true)) {
        $target = $_POST['target_account'] ?? '';
        if (!is_string($target) || preg_match('/^(member|admin):([1-9][0-9]*)$/D', $target, $matches) !== 1) {
            app_set_flash('error', 'บัญชีที่เลือกไม่ถูกต้อง');
            app_redirect('admin/accounts.php');
        }

        $targetType = $matches[1];
        $targetId = filter_var($matches[2], FILTER_VALIDATE_INT);
        if ($targetId === false || $targetId === null) {
            app_set_flash('error', 'บัญชีที่เลือกไม่ถูกต้อง');
            app_redirect('admin/accounts.php');
        }

        if ($action === 'deactivate_account' && $targetType === 'admin') {
            if ($targetId === (int) $admin['id']) {
                app_set_flash('error', 'ไม่สามารถปิดบัญชี Admin ที่กำลังใช้งานได้');
                app_redirect('admin/accounts.php');
            }

            $activeAdminCount = (int) $pdo->query('SELECT COUNT(*) FROM admin_users WHERE active = 1')->fetchColumn();
            if ($activeAdminCount <= 1) {
                app_set_flash('error', 'ต้องเหลือ Admin ที่เปิดใช้งานอย่างน้อย 1 บัญชี');
                app_redirect('admin/accounts.php');
            }
        }

        $table = $targetType === 'admin' ? 'admin_users' : 'members';
        $active = $action === 'restore_account' ? 1 : 0;
        $expectedActive = $active === 1 ? 0 : 1;
        $updateAccount = $pdo->prepare(
            "UPDATE {$table} SET active = :active WHERE id = :id AND active = :expected_active"
        );
        $updateAccount->execute([
            'active' => $active,
            'id' => $targetId,
            'expected_active' => $expectedActive,
        ]);
        if ($updateAccount->rowCount() !== 1) {
            app_set_flash('error', 'ไม่พบสถานะบัญชีที่ต้องการเปลี่ยน');
            app_redirect('admin/accounts.php');
        }

        app_set_flash('success', $active === 1 ? 'เปิดใช้งานบัญชีเรียบร้อยแล้ว' : 'ปิดบัญชีแล้ว โดยเก็บประวัติไว้');
        app_redirect('admin/accounts.php');
    }

    $currentPassword = $_POST['current_password'] ?? null;
    $newPassword = $_POST['new_password'] ?? null;
    $passwordConfirmation = $_POST['password_confirmation'] ?? null;

    if (!is_string($action) || !in_array($action, ['change_own_password', 'reset_account_password'], true)
        || !is_string($currentPassword) || !is_string($newPassword) || !is_string($passwordConfirmation)) {
        http_response_code(400);
        exit('Invalid account action');
    }

    if (mb_strlen($newPassword, 'UTF-8') < 8 || strlen($newPassword) > 72) {
        app_set_flash('error', 'รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษร และไม่เกิน 72 ไบต์');
        app_redirect('admin/accounts.php');
    }

    if (!hash_equals($newPassword, $passwordConfirmation)) {
        app_set_flash('error', 'รหัสผ่านใหม่และการยืนยันไม่ตรงกัน');
        app_redirect('admin/accounts.php');
    }

    $adminHashQuery = $pdo->prepare('SELECT password_hash FROM admin_users WHERE id = :id AND active = 1');
    $adminHashQuery->execute(['id' => $admin['id']]);
    $currentAdminHash = $adminHashQuery->fetchColumn();

    if (app_login_is_locked($pdo, 'admin', (string) $admin['username'])) {
        app_set_flash('error', 'ยืนยันรหัสไม่สำเร็จหลายครั้ง กรุณารอ 15 นาทีแล้วลองใหม่');
        app_redirect('admin/accounts.php');
    }

    if (!is_string($currentAdminHash) || !password_verify($currentPassword, $currentAdminHash)) {
        app_record_login_failure($pdo, 'admin', (string) $admin['username']);
        app_set_flash('error', 'รหัสผ่าน Admin ปัจจุบันไม่ถูกต้อง');
        app_redirect('admin/accounts.php');
    }

    $targetType = 'admin';
    $targetId = (int) $admin['id'];
    $targetLogin = (string) $admin['username'];
    $targetLabel = 'รหัสผ่าน Admin ของคุณ';

    if ($action === 'reset_account_password') {
        $target = $_POST['target_account'] ?? '';
        if (!is_string($target) || preg_match('/^(member|admin):([1-9][0-9]*)$/D', $target, $matches) !== 1) {
            app_set_flash('error', 'เลือกบัญชีที่ต้องการตั้งรหัสผ่านใหม่');
            app_redirect('admin/accounts.php');
        }

        $targetType = $matches[1];
        $targetId = filter_var($matches[2], FILTER_VALIDATE_INT);
        if ($targetId === false || $targetId === null) {
            app_set_flash('error', 'บัญชีที่เลือกไม่ถูกต้อง');
            app_redirect('admin/accounts.php');
        }

        if ($targetType === 'admin') {
            $targetQuery = $pdo->prepare(
                'SELECT username, display_name
                 FROM admin_users
                 WHERE id = :id AND active = 1'
            );
            $targetQuery->execute(['id' => $targetId]);
            $targetAccount = $targetQuery->fetch();
            if (!$targetAccount) {
                app_set_flash('error', 'ไม่พบ Admin ที่เปิดใช้งาน');
                app_redirect('admin/accounts.php');
            }
            $targetLogin = (string) $targetAccount['username'];
            $targetLabel = 'Admin ' . $targetAccount['display_name'] . ' (' . $targetLogin . ')';
        } else {
            $targetQuery = $pdo->prepare(
                'SELECT member_code, full_name
                 FROM members
                 WHERE id = :id AND active = 1'
            );
            $targetQuery->execute(['id' => $targetId]);
            $targetAccount = $targetQuery->fetch();
            if (!$targetAccount) {
                app_set_flash('error', 'ไม่พบสมาชิกที่เปิดใช้งาน');
                app_redirect('admin/accounts.php');
            }
            $targetLogin = (string) $targetAccount['member_code'];
            $targetLabel = 'สมาชิก ' . $targetAccount['full_name'] . ' (' . $targetLogin . ')';
        }
    }

    try {
        $pdo->beginTransaction();
        $table = $targetType === 'admin' ? 'admin_users' : 'members';
        $updatePassword = $pdo->prepare(
            "UPDATE {$table}
             SET password_hash = :password_hash
             WHERE id = :id AND active = 1"
        );
        $updatePassword->execute([
            'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
            'id' => $targetId,
        ]);

        if ($updatePassword->rowCount() !== 1) {
            $pdo->rollBack();
            app_set_flash('error', 'บัญชีไม่พร้อมใช้งานแล้ว กรุณาโหลดหน้าใหม่และลองอีกครั้ง');
            app_redirect('admin/accounts.php');
        }

        app_clear_login_failures($pdo, 'admin', (string) $admin['username']);
        app_clear_login_failures($pdo, $targetType, $targetLogin);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    if ($targetType === 'admin' && $targetId === (int) $admin['id']) {
        session_regenerate_id(true);
    }

    app_set_flash('success', 'เปลี่ยนรหัสผ่านสำเร็จ: ' . $targetLabel);
    app_redirect('admin/accounts.php');
}

$members = $pdo->query(
    'SELECT id, member_code, full_name, password_hash IS NOT NULL AS password_set
     FROM members
     WHERE active = 1
     ORDER BY full_name, member_code'
)->fetchAll();
$admins = $pdo->query(
    'SELECT id, username, display_name, password_hash IS NOT NULL AS password_set
     FROM admin_users
     WHERE active = 1
     ORDER BY display_name, username'
)->fetchAll();
$memberAccounts = $pdo->query(
    'SELECT id, member_code, full_name, active, password_hash IS NOT NULL AS password_set
     FROM members
     ORDER BY active DESC, full_name, member_code'
)->fetchAll();
$adminAccounts = $pdo->query(
    'SELECT id, username, display_name, active, password_hash IS NOT NULL AS password_set
     FROM admin_users
     ORDER BY active DESC, display_name, username'
)->fetchAll();
$activeAdminCount = count(array_filter($adminAccounts, static fn (array $account): bool => (int) $account['active'] === 1));
$flash = app_take_flash();

$pageTitle = 'บัญชีและรหัสผ่าน';
$pageKicker = 'ACCOUNT SECURITY';
$pageHeading = 'บัญชีและรหัสผ่าน';
$pageDescription = 'เปลี่ยนรหัส Admin หรือรีเซ็ตรหัสสมาชิกและ Admin คนอื่น พร้อมตรวจสอบสถานะการตั้งรหัส';
$adminPage = 'accounts';
require __DIR__ . '/_layout_header.php';
?>
        <section class="admin-section admin-section--grid admin-account-forms">
            <article class="admin-panel admin-card">
                <h2>เปลี่ยนรหัสผ่านของฉัน</h2>
                <p>ยืนยันรหัสปัจจุบันก่อนตั้งรหัสใหม่ รหัสใหม่ต้องมีอย่างน้อย 8 ตัวอักษร</p>
                <form method="post" class="account-form">
                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                    <input type="hidden" name="action" value="change_own_password">
                    <?php $renderPasswordField('self_current_password', 'current_password', 'รหัสผ่าน Admin ปัจจุบัน', 'current-password'); ?>
                    <?php $renderPasswordField('self_new_password', 'new_password', 'รหัสผ่านใหม่', 'new-password', true); ?>
                    <?php $renderPasswordField('self_password_confirmation', 'password_confirmation', 'ยืนยันรหัสผ่านใหม่', 'new-password', true); ?>
                    <button class="vg-btn vg-btn--primary" type="submit">บันทึกรหัสใหม่</button>
                </form>
            </article>

            <article class="admin-panel admin-card">
                <h2>ตั้งรหัสใหม่ให้บัญชี</h2>
                <p>ใช้กับสมาชิกหรือ Admin ที่เลือก และยืนยันรหัส Admin ปัจจุบันก่อนทุกครั้ง</p>
                <form method="post" class="account-form">
                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                    <input type="hidden" name="action" value="reset_account_password">
                    <label class="vg-field" for="target_account">บัญชีที่ต้องการตั้งรหัสใหม่</label>
                    <select class="vg-input" id="target_account" name="target_account" required>
                        <option value="">เลือกบัญชี</option>
                        <optgroup label="สมาชิก">
                            <?php foreach ($members as $member): ?>
                                <option value="member:<?= (int) $member['id'] ?>"><?= h($member['full_name']) ?> · <?= h($member['member_code']) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                        <optgroup label="Admin">
                            <?php foreach ($admins as $account): ?>
                                <option value="admin:<?= (int) $account['id'] ?>"><?= h($account['display_name']) ?> · <?= h($account['username']) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    </select>
                    <?php $renderPasswordField('reset_current_password', 'current_password', 'รหัสผ่าน Admin ปัจจุบัน', 'current-password'); ?>
                    <?php $renderPasswordField('reset_new_password', 'new_password', 'รหัสผ่านใหม่', 'new-password', true); ?>
                    <?php $renderPasswordField('reset_password_confirmation', 'password_confirmation', 'ยืนยันรหัสผ่านใหม่', 'new-password', true); ?>
                    <button class="vg-btn vg-btn--primary" type="submit">ตั้งรหัสใหม่ให้บัญชีนี้</button>
                </form>
            </article>
        </section>

        <section class="admin-section">
            <div class="admin-card-heading">
                <div>
                    <p class="admin-kicker">ACCOUNT STATUS</p>
                    <h2>สถานะบัญชี</h2>
                    <p>แสดงเฉพาะว่าบัญชีตั้งรหัสแล้วหรือยัง ไม่แสดงรหัสผ่านหรือ hash</p>
                </div>
            </div>
            <div class="table-scroll">
                <table class="admin-account-table">
                    <thead>
                        <tr><th>ประเภท</th><th>ชื่อบัญชี</th><th>รหัสบัญชี</th><th>สถานะรหัสผ่าน</th><th>สถานะบัญชี</th><th>จัดการ</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($adminAccounts as $account): ?>
                            <tr>
                                <td>Admin</td>
                                <td><?= h($account['display_name']) ?></td>
                                <td><?= h($account['username']) ?></td>
                                <td><span class="admin-account-status"><?= (int) $account['password_set'] === 1 ? 'ตั้งรหัสแล้ว' : 'ยังไม่ตั้งรหัส' ?></span></td>
                                <td><?= (int) $account['active'] === 1 ? 'เปิดใช้งาน' : 'ปิดใช้งาน' ?></td>
                                <td>
                                    <?php if ((int) $account['id'] === (int) $admin['id']): ?>
                                        บัญชีที่ใช้งาน
                                    <?php elseif ((int) $account['active'] === 1 && $activeAdminCount <= 1): ?>
                                        Admin หลัก
                                    <?php else: ?>
                                        <form method="post" class="admin-account-action-form"<?= (int) $account['active'] === 1 ? ' data-confirm="ยืนยันปิดบัญชี Admin นี้? ประวัติที่เกี่ยวข้องจะยังคงอยู่"' : ' data-confirm="ยืนยันเปิดใช้งานบัญชี Admin นี้?"' ?>>
                                            <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                            <input type="hidden" name="action" value="<?= (int) $account['active'] === 1 ? 'deactivate_account' : 'restore_account' ?>">
                                            <input type="hidden" name="target_account" value="admin:<?= (int) $account['id'] ?>">
                                            <button class="admin-button <?= (int) $account['active'] === 1 ? 'admin-button--danger' : 'admin-button--secondary' ?>" type="submit"><?= (int) $account['active'] === 1 ? 'ปิดบัญชี' : 'เปิดใช้งาน' ?></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php foreach ($memberAccounts as $member): ?>
                            <tr>
                                <td>สมาชิก</td>
                                <td><?= h($member['full_name']) ?></td>
                                <td><?= h($member['member_code']) ?></td>
                                <td><span class="admin-account-status<?= (int) $member['password_set'] === 1 ? '' : ' admin-account-status--pending' ?>"><?= (int) $member['password_set'] === 1 ? 'ตั้งรหัสแล้ว' : 'ยังไม่ตั้งรหัส' ?></span></td>
                                <td><?= (int) $member['active'] === 1 ? 'เปิดใช้งาน' : 'ปิดใช้งาน' ?></td>
                                <td>
                                    <form method="post" class="admin-account-action-form"<?= (int) $member['active'] === 1 ? ' data-confirm="ยืนยันปิดบัญชีสมาชิกนี้? ประวัติที่เกี่ยวข้องจะยังคงอยู่"' : ' data-confirm="ยืนยันเปิดใช้งานบัญชีสมาชิกนี้?"' ?>>
                                        <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                        <input type="hidden" name="action" value="<?= (int) $member['active'] === 1 ? 'deactivate_account' : 'restore_account' ?>">
                                        <input type="hidden" name="target_account" value="member:<?= (int) $member['id'] ?>">
                                        <button class="admin-button <?= (int) $member['active'] === 1 ? 'admin-button--danger' : 'admin-button--secondary' ?>" type="submit"><?= (int) $member['active'] === 1 ? 'ปิดบัญชี' : 'เปิดใช้งาน' ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
<?php require __DIR__ . '/_layout_footer.php'; ?>
