<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$pdo = app_database();
$admin = app_require_admin($pdo);
$csrfToken = app_csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'issue_activation') {
        $memberCode = trim((string) ($_POST['member_code'] ?? ''));
        $code = strtoupper(bin2hex(random_bytes(6)));
        try {
            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                'SELECT id, full_name, password_hash
                 FROM members
                 WHERE member_code = :member_code AND active = 1
                 FOR UPDATE'
            );
            $statement->execute(['member_code' => $memberCode]);
            $member = $statement->fetch();

            if (!$member || $member['password_hash'] !== null) {
                $pdo->rollBack();
                app_set_flash('error', 'ไม่พบสมาชิกที่ใช้งานได้ หรือสมาชิกตั้งรหัสผ่านแล้ว');
            } else {
                $invalidate = $pdo->prepare(
                    'UPDATE member_activation_codes
                     SET used_at = NOW()
                     WHERE member_id = :member_id AND used_at IS NULL'
                );
                $invalidate->execute(['member_id' => $member['id']]);
                $insert = $pdo->prepare(
                    'INSERT INTO member_activation_codes (member_id, code_hash, expires_at, created_by)
                     VALUES (:member_id, :code_hash, DATE_ADD(NOW(), INTERVAL 24 HOUR), :created_by)'
                );
                $insert->execute([
                    'member_id' => $member['id'],
                    'code_hash' => hash('sha256', $code),
                    'created_by' => $admin['id'],
                ]);
                $pdo->commit();
                app_set_flash('success', 'รหัสเปิดบัญชีสำหรับ ' . $member['full_name'] . ' คือ ' . $code . ' — แสดงครั้งนี้ครั้งเดียว และหมดอายุใน 24 ชั่วโมง');
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        app_redirect('admin/index.php');
    }

    if ($action === 'update_inventory') {
        $rewardId = filter_var($_POST['reward_id'] ?? null, FILTER_VALIDATE_INT);
        $quantityValue = trim((string) ($_POST['available_quantity'] ?? ''));
        if ($rewardId === false || $rewardId === null || $rewardId < 1 || ($quantityValue !== '' && (!ctype_digit($quantityValue) || (int) $quantityValue > 1000000))) {
            app_set_flash('error', 'ข้อมูลจำนวนของรางวัลไม่ถูกต้อง');
        } else {
            $quantity = $quantityValue === '' ? null : (int) $quantityValue;
            $update = $pdo->prepare('UPDATE reward_inventory SET available_quantity = :quantity WHERE reward_id = :reward_id');
            $update->execute(['quantity' => $quantity, 'reward_id' => $rewardId]);
            if ($update->rowCount() === 0) {
                $exists = $pdo->prepare('SELECT 1 FROM reward_inventory WHERE reward_id = :reward_id');
                $exists->execute(['reward_id' => $rewardId]);
                if (!$exists->fetchColumn()) {
                    app_set_flash('error', 'ไม่พบรายการสต็อกของรางวัล');
                    app_redirect('admin/index.php');
                }
            }
            app_set_flash('success', 'บันทึกจำนวนคงเหลือแล้ว');
        }

        app_redirect('admin/index.php');
    }

    http_response_code(400);
    exit('Invalid admin action');
}

$pendingCount = (int) $pdo->query("SELECT COUNT(*) FROM redemption_requests WHERE status = 'pending'")->fetchColumn();
$dashboardStats = $pdo->query(
    'SELECT
        (SELECT COALESCE(SUM(total_sales), 0) FROM members WHERE active = 1) AS total_sales,
        (SELECT COUNT(*) FROM members WHERE active = 1) AS active_members,
        (SELECT COUNT(*) FROM members WHERE active = 1 AND password_hash IS NULL) AS activation_ready,
        (SELECT COUNT(*) FROM redemption_requests) AS redemption_count,
        (SELECT COUNT(*) FROM rewards WHERE active = 1) AS active_rewards,
        (SELECT COUNT(*) FROM products WHERE active = 1) AS active_products'
)->fetch();
$rewards = $pdo->query(
    'SELECT r.id, r.name, r.points_required, i.available_quantity
     FROM rewards r
     LEFT JOIN reward_inventory i ON i.reward_id = r.id
     WHERE r.active = 1
     ORDER BY r.sort_order, r.id'
)->fetchAll();
$recentRequests = $pdo->query(
    'SELECT rr.id, rr.public_code, rr.points_required, rr.status, rr.created_at,
            m.member_code, m.full_name, r.name AS reward_name
     FROM redemption_requests rr
     INNER JOIN members m ON m.id = rr.member_id
     INNER JOIN rewards r ON r.id = rr.reward_id
     ORDER BY CASE WHEN rr.status = "pending" THEN 0 ELSE 1 END, rr.created_at DESC
     LIMIT 30'
)->fetchAll();
$flash = app_take_flash();
$statusLabels = [
    'pending' => 'รอตรวจสอบ',
    'approved' => 'อนุมัติแล้ว',
    'rejected' => 'ไม่อนุมัติ',
    'fulfilled' => 'รับของแล้ว',
    'cancelled' => 'ยกเลิก',
];
?>
<?php
$pageTitle = 'Dashboard';
$pageKicker = 'ADMIN OVERVIEW';
$pageHeading = 'Dashboard';
$pageDescription = 'ภาพรวมระบบสมาชิก แต้มสะสม และของรางวัล';
$adminPage = 'dashboard';
require __DIR__ . '/_layout_header.php';
?>
                <div class="admin-page-actions">
                    <a class="admin-button admin-button--secondary" href="<?= h(app_url('admin/import.php')) ?>">นำเข้าข้อมูล POS</a>
                    <a class="admin-button admin-button--primary" href="<?= h(app_url('admin/catalog.php')) ?>">จัดการสินค้า</a>
                </div>

                <section class="admin-stat-grid" aria-label="สถิติระบบ">
                    <article class="admin-stat-card">
                        <span class="admin-stat-icon admin-stat-icon--blue" aria-hidden="true">฿</span>
                        <p>ยอดขายสะสมจาก POS</p>
                        <strong>฿<?= number_format((float) $dashboardStats['total_sales'], 2) ?></strong>
                        <small>รวมจากข้อมูลสมาชิกที่นำเข้า</small>
                    </article>
                    <article class="admin-stat-card">
                        <span class="admin-stat-icon admin-stat-icon--green" aria-hidden="true">♙</span>
                        <p>สมาชิกในระบบ</p>
                        <strong><?= number_format((int) $dashboardStats['active_members']) ?></strong>
                        <small><?= number_format((int) $dashboardStats['activation_ready']) ?> รายยังไม่ตั้งรหัสผ่าน</small>
                    </article>
                    <article class="admin-stat-card">
                        <span class="admin-stat-icon admin-stat-icon--purple" aria-hidden="true">◇</span>
                        <p>คำขอแลกของรางวัล</p>
                        <strong><?= number_format((int) $dashboardStats['redemption_count']) ?></strong>
                        <small>รอตรวจสอบ <?= number_format($pendingCount) ?> รายการ</small>
                    </article>
                    <article class="admin-stat-card">
                        <span class="admin-stat-icon admin-stat-icon--orange" aria-hidden="true">▦</span>
                        <p>สินค้า / ของรางวัลที่เปิดใช้งาน</p>
                        <strong><?= number_format((int) $dashboardStats['active_products']) ?> <small>สินค้า</small></strong>
                        <small><?= number_format((int) $dashboardStats['active_rewards']) ?> รายการของรางวัล</small>
                    </article>
                </section>

                <div class="admin-main-grid">
                    <section id="redemptions" class="admin-card admin-activity">
                        <div class="admin-card-heading">
                            <div><p class="admin-kicker">REDEMPTIONS</p><h2>คำขอแลกล่าสุด</h2></div>
                            <span class="admin-pill"><?= number_format($pendingCount) ?> รอตรวจสอบ</span>
                        </div>
                        <?php if ($recentRequests === []): ?>
                            <p class="admin-empty">ยังไม่มีคำขอแลกของรางวัล</p>
                        <?php else: ?>
                            <div class="admin-request-list">
                                <?php foreach ($recentRequests as $request): ?>
                                    <article class="admin-request">
                                        <span class="admin-activity-icon" aria-hidden="true"><?= $request['status'] === 'pending' ? '◇' : '✓' ?></span>
                                        <div class="admin-request__details">
                                            <span class="redemption-status redemption-status--<?= h($request['status']) ?>"><?= h($statusLabels[$request['status']] ?? $request['status']) ?></span>
                                            <h3><?= h($request['reward_name']) ?> · <?= number_format((int) $request['points_required']) ?> แต้ม</h3>
                                            <p><?= h($request['full_name']) ?> (<?= h($request['member_code']) ?>) · รหัส <?= h($request['public_code']) ?></p>
                                            <?php if ($request['status'] === 'approved'): ?><p class="redemption-pickup">รับของที่เคาน์เตอร์บริการลูกค้า ชั้น 1</p><?php endif; ?>
                                        </div>
                                        <time datetime="<?= h(date(DATE_ATOM, strtotime($request['created_at']))) ?>"><?= h(date('d/m/Y H:i', strtotime($request['created_at']))) ?></time>
                                        <?php if (in_array($request['status'], ['pending', 'approved'], true)): ?>
                                            <form class="admin-request__actions" method="post" action="<?= h(app_url('admin/redemption_action.php')) ?>">
                                                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                                <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                                                <?php if ($request['status'] === 'pending'): ?>
                                                    <input name="admin_note" type="text" maxlength="500" placeholder="หมายเหตุ (กรณีไม่อนุมัติ)" aria-label="หมายเหตุสำหรับคำขอ <?= h($request['public_code']) ?>">
                                                    <button class="admin-button admin-button--primary" name="action" value="approve" type="submit">อนุมัติ</button>
                                                    <button class="admin-button admin-button--secondary" name="action" value="reject" type="submit">ไม่อนุมัติ</button>
                                                <?php else: ?>
                                                    <button class="admin-button admin-button--primary" name="action" value="fulfill" type="submit">ยืนยันรับของแล้ว</button>
                                                <?php endif; ?>
                                            </form>
                                        <?php endif; ?>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                    <aside class="admin-side-stack">
                        <section class="admin-card">
                            <div class="admin-card-heading"><div><p class="admin-kicker">QUICK STATS</p><h2>สรุปด่วน</h2></div></div>
                            <div class="admin-quick-stats">
                                <div><span>รออนุมัติคำขอแลก</span><strong><?= number_format($pendingCount) ?></strong></div>
                                <div><span>สมาชิกที่ยังไม่เปิดบัญชี</span><strong><?= number_format((int) $dashboardStats['activation_ready']) ?></strong></div>
                                <div><span>สินค้าในหน้าเว็บไซต์</span><strong><?= number_format((int) $dashboardStats['active_products']) ?></strong></div>
                            </div>
                        </section>
                        <section class="admin-card admin-shortcuts">
                            <div class="admin-card-heading"><div><p class="admin-kicker">QUICK ACTIONS</p><h2>ทางลัด</h2></div></div>
                            <a href="#members">+ ออกรหัสเปิดบัญชีสมาชิก</a>
                            <a href="<?= h(app_url('admin/import.php')) ?>">↑ นำเข้าข้อมูลสมาชิก POS</a>
                            <a href="<?= h(app_url('admin/catalog.php')) ?>">▦ แก้ไขสินค้าและของรางวัล</a>
                        </section>
                    </aside>
                </div>

                <section class="admin-bottom-grid">
                    <div id="members" class="admin-card admin-panel">
                        <p class="admin-kicker">MEMBER ACCESS</p>
                        <h2>ออกรหัสเปิดบัญชี</h2>
                        <p>รหัสใช้ได้ครั้งเดียวและหมดอายุใน 24 ชั่วโมง ส่งรหัสให้สมาชิกโดยตรง</p>
                        <form method="post" class="account-form">
                            <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                            <input type="hidden" name="action" value="issue_activation">
                            <label class="vg-field" for="activation-member-code">รหัสสมาชิกจาก POS</label>
                            <input class="vg-input" id="activation-member-code" name="member_code" type="text" maxlength="32" required>
                            <button class="admin-button admin-button--primary" type="submit">สร้างรหัสครั้งเดียว</button>
                        </form>
                    </div>
                    <div id="inventory" class="admin-card admin-panel">
                        <p class="admin-kicker">REWARD INVENTORY</p>
                        <h2>จำนวนของรางวัล</h2>
                        <div class="admin-inventory-list">
                            <?php foreach ($rewards as $reward): ?>
                                <form method="post" class="admin-inventory-row">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                    <input type="hidden" name="action" value="update_inventory">
                                    <input type="hidden" name="reward_id" value="<?= (int) $reward['id'] ?>">
                                    <label for="quantity-<?= (int) $reward['id'] ?>"><?= h($reward['name']) ?><small><?= number_format((int) $reward['points_required']) ?> แต้ม</small></label>
                                    <input id="quantity-<?= (int) $reward['id'] ?>" name="available_quantity" type="number" min="0" max="1000000" value="<?= $reward['available_quantity'] === null ? '' : (int) $reward['available_quantity'] ?>" placeholder="ไม่จำกัด" aria-label="จำนวนคงเหลือ <?= h($reward['name']) ?>">
                                    <button class="admin-button admin-button--secondary" type="submit">บันทึก</button>
                                </form>
                            <?php endforeach; ?>
                        </div>
                        <p class="admin-footnote">ปล่อยจำนวนว่างไว้เพื่อกำหนดเป็นไม่จำกัด</p>
                    </div>
                </section>
<?php require __DIR__ . '/_layout_footer.php'; ?>
