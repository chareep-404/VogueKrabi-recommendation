<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

$pdo = app_database();
$member = app_require_member($pdo);
$points = app_member_points($pdo, (int) $member['id']);
$statement = $pdo->prepare(
    'SELECT rr.public_code, rr.points_required, rr.status, rr.admin_note, rr.created_at, rr.approved_at, r.name AS reward_name
     FROM redemption_requests rr
     INNER JOIN rewards r ON r.id = rr.reward_id
     WHERE rr.member_id = :member_id
     ORDER BY rr.created_at DESC
     LIMIT 20'
);
$statement->execute(['member_id' => $member['id']]);
$redemptions = $statement->fetchAll();
$flash = app_take_flash();
$csrfToken = app_csrf_token();
$statusLabels = [
    'pending' => 'รอตรวจสอบ',
    'approved' => 'อนุมัติแล้ว · รอรับของ',
    'rejected' => 'ไม่อนุมัติ',
    'fulfilled' => 'รับของแล้ว',
    'cancelled' => 'ยกเลิก',
];
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>แต้มและประวัติสมาชิก — VOGUE Krabi</title>
    <link rel="stylesheet" href="css/tokens.css">
    <link rel="stylesheet" href="css/components.css">
    <link rel="stylesheet" href="css/pages.css">
    <link rel="stylesheet" href="css/accounts.css">
</head>
<body>
    <main class="account-shell account-shell--wide vg-container">
        <header class="account-header">
            <a class="account-back" href="<?= h(app_url()) ?>">← หน้าแรก</a>
            <form method="post" action="<?= h(app_url('logout.php')) ?>">
                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                <button class="vg-btn vg-btn--ghost" type="submit">ออกจากระบบ</button>
            </form>
        </header>
        <section class="member-welcome">
            <p class="eyebrow">VOGUE KRABI · MEMBER</p>
            <h1>สวัสดี <?= h($member['full_name']) ?></h1>
            <p>รหัสสมาชิก <?= h($member['member_code']) ?></p>
            <p class="member-data-date">
                <?= $member['imported_at'] ? 'ข้อมูลอัปเดตล่าสุด ' . date('d/m/Y H:i', strtotime($member['imported_at'])) : 'ข้อมูลแต้มยังไม่เคยนำเข้าจาก POS' ?>
            </p>
        </section>
        <?php app_render_flash($flash); ?>
        <section class="member-points-card" aria-label="แต้มสะสมของคุณ">
            <div><span>แต้มที่ใช้แลกได้</span><strong><?= number_format((int) floor($points['available'])) ?></strong><small>แต้ม</small></div>
            <div><span>แต้มที่กันไว้</span><strong><?= number_format((int) floor($points['held'])) ?></strong><small>แต้ม · รออนุมัติ</small></div>
            <div><span>ยอดแต้มจาก POS</span><strong><?= number_format((int) floor($points['pos_balance'])) ?></strong><small>แต้ม</small></div>
        </section>
        <section class="member-history">
            <div class="member-history__heading">
                <div><p class="eyebrow">YOUR REWARDS</p><h2>ประวัติการแลก</h2></div>
                <a class="vg-btn vg-btn--primary" href="<?= h(app_url()) ?>#rewards">เลือกของรางวัล</a>
            </div>
            <?php if ($redemptions === []): ?>
                <p class="member-empty">ยังไม่มีประวัติคำขอแลกของรางวัล</p>
            <?php else: ?>
                <div class="member-history__list">
                    <?php foreach ($redemptions as $redemption): ?>
                        <article class="redemption-row">
                            <div>
                                <h3><?= h($redemption['reward_name']) ?></h3>
                                <p><?= $redemption['status'] === 'approved' || $redemption['status'] === 'fulfilled' ? 'รหัสรับของ ' : 'รหัสคำขอ ' ?><?= h($redemption['public_code']) ?> · <?= date('d/m/Y H:i', strtotime($redemption['created_at'])) ?></p>
                                <?php if ($redemption['status'] === 'approved'): ?>
                                    <p class="redemption-pickup">รับของที่เคาน์เตอร์บริการลูกค้า ชั้น 1</p>
                                <?php elseif ($redemption['status'] === 'rejected' && $redemption['admin_note'] !== null && $redemption['admin_note'] !== ''): ?>
                                    <p><?= h($redemption['admin_note']) ?></p>
                                <?php endif; ?>
                            </div>
                            <div class="redemption-row__meta">
                                <strong><?= number_format((int) $redemption['points_required']) ?> แต้ม</strong>
                                <span class="redemption-status redemption-status--<?= h($redemption['status']) ?>"><?= h($statusLabels[$redemption['status']] ?? 'ไม่ทราบสถานะ') ?></span>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
