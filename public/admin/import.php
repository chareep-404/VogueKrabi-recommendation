<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
require_once dirname(__DIR__, 2) . '/app/MemberImportService.php';

$pdo = app_database();
$admin = app_require_admin($pdo);
$csrfToken = app_csrf_token();
$previewKey = 'pos_import_preview';
$flash = null;

$removePreview = static function () use ($previewKey): void {
    $preview = $_SESSION[$previewKey] ?? null;
    if (is_array($preview) && isset($preview['path']) && is_string($preview['path'])) {
        $expectedDirectory = realpath(sys_get_temp_dir());
        $actualDirectory = realpath(dirname($preview['path']));
        if ($expectedDirectory !== false && $actualDirectory === $expectedDirectory && is_file($preview['path'])) {
            unlink($preview['path']);
        }
    }
    unset($_SESSION[$previewKey]);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'preview') {
        $upload = $_FILES['pos_file'] ?? null;
        if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
            app_set_flash('error', 'เลือกไฟล์ POS ที่อัปโหลดได้สำเร็จก่อนดำเนินการ');
            app_redirect('admin/import.php');
        }

        if ((int) $upload['size'] < 1 || (int) $upload['size'] > 10 * 1024 * 1024) {
            app_set_flash('error', 'ไฟล์ต้องมีขนาดมากกว่า 0 และไม่เกิน 10 MB');
            app_redirect('admin/import.php');
        }

        $filename = basename((string) $upload['name']);
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!in_array($extension, ['txt', 'csv', 'xls', 'xlsx'], true)) {
            app_set_flash('error', 'รองรับเฉพาะไฟล์ .txt, .csv, .xls และ .xlsx');
            app_redirect('admin/import.php');
        }

        $service = new MemberImportService();
        $result = $service->parse($upload['tmp_name'], $extension);
        if ($result['errors'] !== []) {
            app_set_flash('error', implode(' / ', array_slice($result['errors'], 0, 5)));
            app_redirect('admin/import.php');
        }
        if ($result['rows'] === []) {
            app_set_flash('error', 'ไม่พบแถวสมาชิกที่นำเข้าได้');
            app_redirect('admin/import.php');
        }
        if (count($result['rows']) > 50000) {
            app_set_flash('error', 'ไฟล์มีข้อมูลเกิน 50,000 รายการต่อครั้ง');
            app_redirect('admin/import.php');
        }

        $removePreview();
        $previewPath = tempnam(sys_get_temp_dir(), 'vogue-pos-');
        if ($previewPath === false) {
            throw new RuntimeException('ไม่สามารถสร้างไฟล์ชั่วคราวสำหรับตรวจสอบข้อมูลได้');
        }
        $json = json_encode($result['rows'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (file_put_contents($previewPath, $json, LOCK_EX) === false) {
            unlink($previewPath);
            throw new RuntimeException('ไม่สามารถบันทึกข้อมูลตัวอย่างสำหรับนำเข้าได้');
        }
        $_SESSION[$previewKey] = [
            'path' => $previewPath,
            'filename' => $filename,
            'row_count' => count($result['rows']),
            'skipped_count' => $result['skipped'],
            'hash' => hash('sha256', $json),
        ];
        app_set_flash('success', 'อ่านข้อมูลสำเร็จ ตรวจสอบตัวอย่างและยืนยันก่อนนำเข้าฐานข้อมูล');
        app_redirect('admin/import.php');
    }

    if ($action === 'cancel') {
        $removePreview();
        app_set_flash('success', 'ยกเลิกไฟล์ตัวอย่างแล้ว');
        app_redirect('admin/import.php');
    }

    if ($action === 'import') {
        $preview = $_SESSION[$previewKey] ?? null;
        if (!is_array($preview) || !isset($preview['path'], $preview['hash'], $preview['row_count'])) {
            app_set_flash('error', 'ข้อมูลตัวอย่างหมดอายุ กรุณาอัปโหลดไฟล์ใหม่');
            app_redirect('admin/import.php');
        }

        $expectedDirectory = realpath(sys_get_temp_dir());
        $actualDirectory = realpath(dirname($preview['path']));
        if ($expectedDirectory === false || $actualDirectory !== $expectedDirectory || !is_file($preview['path'])) {
            $removePreview();
            app_set_flash('error', 'ไม่พบไฟล์ตัวอย่างสำหรับนำเข้า กรุณาอัปโหลดไฟล์ใหม่');
            app_redirect('admin/import.php');
        }
        $json = file_get_contents($preview['path']);
        if ($json === false || !hash_equals((string) $preview['hash'], hash('sha256', $json))) {
            $removePreview();
            app_set_flash('error', 'ข้อมูลตัวอย่างไม่สมบูรณ์ กรุณาอัปโหลดไฟล์ใหม่');
            app_redirect('admin/import.php');
        }
        $rows = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($rows) || count($rows) !== (int) $preview['row_count']) {
            $removePreview();
            app_set_flash('error', 'จำนวนข้อมูลตัวอย่างไม่ตรงกัน กรุณาอัปโหลดไฟล์ใหม่');
            app_redirect('admin/import.php');
        }

        $includesWebRedemptionsValue = $_POST['pos_includes_web_redemptions'] ?? null;
        if (!in_array($includesWebRedemptionsValue, ['0', '1'], true)) {
            app_set_flash('error', 'ระบุให้ชัดเจนว่าไฟล์ POS รวมรายการแลกผ่านเว็บไซต์ที่อนุมัติแล้วหรือไม่');
            app_redirect('admin/import.php');
        }
        $includesWebRedemptions = $includesWebRedemptionsValue === '1';
        try {
            $pdo->beginTransaction();
            $findMember = $pdo->prepare('SELECT id FROM members WHERE member_code = :member_code FOR UPDATE');
            $upsertMember = $pdo->prepare(
                'INSERT INTO members
                    (member_code, full_name, phone, carry_forward_points, total_sales, qualifying_sales,
                     period_points, pos_points_spent, points_balance, imported_at)
                 VALUES
                    (:member_code, :full_name, :phone, :carry_forward_points, :total_sales, :qualifying_sales,
                     :period_points, :pos_points_spent, :points_balance, NOW())
                 ON DUPLICATE KEY UPDATE
                    full_name = VALUES(full_name),
                    phone = VALUES(phone),
                    carry_forward_points = VALUES(carry_forward_points),
                    total_sales = VALUES(total_sales),
                    qualifying_sales = VALUES(qualifying_sales),
                    period_points = VALUES(period_points),
                    pos_points_spent = VALUES(pos_points_spent),
                    points_balance = VALUES(points_balance),
                    imported_at = NOW()'
            );
            $reconcileRedemptions = $pdo->prepare(
                "UPDATE redemption_requests
                 SET synced_to_pos = :synced
                 WHERE member_id = :member_id AND status IN ('approved', 'fulfilled')"
            );
            $createdCount = 0;
            $updatedCount = 0;

            foreach ($rows as $row) {
                $findMember->execute(['member_code' => $row['member_code']]);
                $memberId = $findMember->fetchColumn();
                $upsertMember->execute($row);
                if ($memberId === false) {
                    $createdCount++;
                    $memberId = (int) $pdo->lastInsertId();
                } else {
                    $updatedCount++;
                }
                $reconcileRedemptions->execute([
                    'synced' => $includesWebRedemptions ? 1 : 0,
                    'member_id' => $memberId,
                ]);
            }

            $batch = $pdo->prepare(
                'INSERT INTO member_import_batches
                    (source_filename, imported_by, total_rows, created_count, updated_count, skipped_count, pos_includes_web_redemptions)
                 VALUES
                    (:filename, :admin_id, :total_rows, :created_count, :updated_count, :skipped_count, :includes_redemptions)'
            );
            $batch->execute([
                'filename' => $preview['filename'],
                'admin_id' => $admin['id'],
                'total_rows' => (int) $preview['row_count'] + (int) $preview['skipped_count'],
                'created_count' => $createdCount,
                'updated_count' => $updatedCount,
                'skipped_count' => $preview['skipped_count'],
                'includes_redemptions' => $includesWebRedemptions ? 1 : 0,
            ]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        $removePreview();
        app_set_flash('success', "นำเข้าสำเร็จ {$createdCount} สมาชิกใหม่, อัปเดต {$updatedCount} รายการ, ข้าม {$preview['skipped_count']} แถวว่าง");
        app_redirect('admin/import.php');
    }

    http_response_code(400);
    exit('Invalid import action');
}

$preview = $_SESSION[$previewKey] ?? null;
$previewRows = [];
if (is_array($preview) && isset($preview['path']) && is_file($preview['path'])) {
    $previewJson = file_get_contents($preview['path']);
    if ($previewJson !== false && hash_equals((string) $preview['hash'], hash('sha256', $previewJson))) {
        $previewRows = json_decode($previewJson, true, 512, JSON_THROW_ON_ERROR);
    } else {
        $removePreview();
        $preview = null;
    }
}
$flash = app_take_flash();
?>
<?php
$pageTitle = 'นำเข้าข้อมูลสมาชิก POS';
$pageKicker = 'POS MEMBER DATA';
$pageHeading = 'นำเข้าข้อมูลสมาชิก';
$pageDescription = 'รองรับ TXT, CSV, XLS และ XLSX ขนาดไม่เกิน 10 MB';
$adminPage = 'import';
require __DIR__ . '/_layout_header.php';
?>
        <?php if (!is_array($preview)): ?>
            <section class="admin-panel admin-card">
                <h2>เลือกไฟล์ POS</h2>
                <p>ไฟล์ต้องมีหัวตาราง 9 คอลัมน์ตามแบบ POS ที่กำหนด ระบบจะแสดงตัวอย่างก่อนบันทึก</p>
                <form method="post" enctype="multipart/form-data" class="account-form">
                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                    <input type="hidden" name="action" value="preview">
                    <input type="hidden" name="MAX_FILE_SIZE" value="10485760">
                    <label class="vg-field" for="pos_file">ไฟล์สมาชิก</label>
                    <input class="vg-input" id="pos_file" name="pos_file" type="file" accept=".txt,.csv,.xls,.xlsx" required>
                    <button class="vg-btn vg-btn--primary" type="submit">อ่านและตรวจสอบไฟล์</button>
                </form>
            </section>
        <?php else: ?>
            <section class="admin-panel admin-card">
                <h2>ตัวอย่างไฟล์: <?= h($preview['filename']) ?></h2>
                <p>พบ <?= number_format((int) $preview['row_count']) ?> รายการสมาชิก และข้าม <?= number_format((int) $preview['skipped_count']) ?> แถวว่าง</p>
                <div class="table-scroll">
                    <table class="pos-preview-table">
                        <thead><tr><th>รหัสสมาชิก</th><th>ชื่อสมาชิก</th><th>เบอร์โทร</th><th>แต้มคงเหลือ</th></tr></thead>
                        <tbody>
                        <?php foreach (array_slice($previewRows, 0, 10) as $row): ?>
                            <tr><td><?= h($row['member_code']) ?></td><td><?= h($row['full_name']) ?></td><td><?= h($row['phone']) ?></td><td><?= number_format((float) $row['points_balance'], 2) ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <form method="post" class="account-form">
                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                    <input type="hidden" name="action" value="import">
                    <fieldset class="admin-import-reconciliation">
                        <legend>ไฟล์ POS นี้รวมรายการแลกผ่านเว็บไซต์ที่ Admin อนุมัติแล้วหรือไม่? <span aria-hidden="true">*</span></legend>
                        <label class="admin-import-check"><input type="radio" name="pos_includes_web_redemptions" value="1" required> รวมแล้ว</label>
                        <label class="admin-import-check"><input type="radio" name="pos_includes_web_redemptions" value="0" required> ไม่รวม</label>
                        <p class="account-footnote">เลือก “รวมแล้ว” เพื่อไม่ให้ระบบหักแต้มรายการแลกออนไลน์ซ้ำ</p>
                    </fieldset>
                    <div class="admin-import-actions">
                        <button class="vg-btn vg-btn--ghost" type="submit" name="action" value="cancel">ยกเลิกไฟล์ตัวอย่าง</button>
                        <button class="vg-btn vg-btn--primary" type="submit">ยืนยันนำเข้า</button>
                    </div>
                </form>
            </section>
        <?php endif; ?>
<?php require __DIR__ . '/_layout_footer.php'; ?>
