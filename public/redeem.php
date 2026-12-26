<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed');
}

app_verify_csrf();
$pdo = app_database();
$member = app_require_member($pdo);
$rewardId = filter_var($_POST['reward_id'] ?? null, FILTER_VALIDATE_INT);
$requestToken = $_POST['request_token'] ?? '';

if ($rewardId === false || $rewardId === null || $rewardId < 1 || !is_string($requestToken) || !preg_match('/^[a-f0-9]{64}$/', $requestToken)) {
    app_set_flash('error', 'ข้อมูลคำขอไม่ถูกต้อง กรุณาลองใหม่');
    app_redirect('');
}

try {
    $pdo->beginTransaction();
    $memberLock = $pdo->prepare('SELECT points_balance FROM members WHERE id = :id AND active = 1 FOR UPDATE');
    $memberLock->execute(['id' => $member['id']]);
    $basePoints = $memberLock->fetchColumn();
    if ($basePoints === false) {
        $pdo->rollBack();
        app_set_flash('error', 'ไม่พบบัญชีสมาชิกที่ใช้งานได้');
        app_redirect('login.php');
    }

    $duplicate = $pdo->prepare('SELECT public_code FROM redemption_requests WHERE request_token = :token');
    $duplicate->execute(['token' => $requestToken]);
    $existingCode = $duplicate->fetchColumn();
    if ($existingCode !== false) {
        $pdo->commit();
        app_set_flash('success', 'คำขอแลกของรางวัลของคุณได้รับการบันทึกแล้ว');
        app_redirect('member.php');
    }

    $rewardQuery = $pdo->prepare(
        'SELECT r.name, r.points_required, i.available_quantity
         FROM rewards r
         LEFT JOIN reward_inventory i ON i.reward_id = r.id
         WHERE r.id = :id AND r.active = 1
         FOR UPDATE'
    );
    $rewardQuery->execute(['id' => $rewardId]);
    $reward = $rewardQuery->fetch();
    if (!$reward) {
        $pdo->rollBack();
        app_set_flash('error', 'ไม่พบของรางวัลนี้หรือไม่เปิดให้แลกแล้ว');
        app_redirect('');
    }

    if ($reward['available_quantity'] !== null && (int) $reward['available_quantity'] < 1) {
        $pdo->rollBack();
        app_set_flash('error', 'ของรางวัลหมดชั่วคราว กรุณาเลือกใหม่ภายหลัง');
        app_redirect('');
    }

    $reservedQuery = $pdo->prepare(
        "SELECT COALESCE(SUM(CASE WHEN status = 'pending' THEN points_required ELSE 0 END), 0) AS held_points,
                COALESCE(SUM(CASE WHEN status IN ('approved', 'fulfilled') AND synced_to_pos = 0 THEN points_required ELSE 0 END), 0) AS web_spent_points
         FROM redemption_requests
         WHERE member_id = :member_id"
    );
    $reservedQuery->execute(['member_id' => $member['id']]);
    $reserved = $reservedQuery->fetch();
    $availablePoints = max(
        0,
        (float) $basePoints - (float) $reserved['held_points'] - (float) $reserved['web_spent_points']
    );
    $cost = (int) $reward['points_required'];
    if ($availablePoints < $cost) {
        $pdo->rollBack();
        app_set_flash('error', 'แต้มที่ใช้ได้ไม่เพียงพอสำหรับแลกรางวัลนี้');
        app_redirect('');
    }

    if ($reward['available_quantity'] !== null) {
        $updateInventory = $pdo->prepare(
            'UPDATE reward_inventory
             SET available_quantity = available_quantity - 1
             WHERE reward_id = :reward_id AND available_quantity > 0'
        );
        $updateInventory->execute(['reward_id' => $rewardId]);
        if ($updateInventory->rowCount() !== 1) {
            $pdo->rollBack();
            app_set_flash('error', 'ของรางวัลหมดชั่วคราว กรุณาเลือกใหม่ภายหลัง');
            app_redirect('');
        }
    }

    $insert = $pdo->prepare(
        "INSERT INTO redemption_requests
            (public_code, request_token, member_id, reward_id, points_required, status)
         VALUES (:public_code, :request_token, :member_id, :reward_id, :points_required, 'pending')"
    );
    $insert->execute([
        'public_code' => strtoupper(bin2hex(random_bytes(6))),
        'request_token' => $requestToken,
        'member_id' => $member['id'],
        'reward_id' => $rewardId,
        'points_required' => $cost,
    ]);

    $pdo->commit();
    app_set_flash('success', 'ส่งคำขอแลกเรียบร้อยแล้ว แต้มถูกกันไว้ระหว่างรอเจ้าหน้าที่ตรวจสอบ');
    app_redirect('member.php');
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}
