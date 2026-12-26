<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed');
}

app_verify_csrf();
$pdo = app_database();
$admin = app_require_admin($pdo);
$requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT);
$action = $_POST['action'] ?? '';
$adminNote = trim((string) ($_POST['admin_note'] ?? ''));

if ($requestId === false || $requestId === null || $requestId < 1 || !in_array($action, ['approve', 'reject', 'fulfill'], true) || strlen($adminNote) > 500) {
    app_set_flash('error', 'ข้อมูลการดำเนินการไม่ถูกต้อง');
    app_redirect('admin/index.php');
}

try {
    $pdo->beginTransaction();
    $statement = $pdo->prepare(
        'SELECT rr.status, rr.reward_id, i.available_quantity
         FROM redemption_requests rr
         LEFT JOIN reward_inventory i ON i.reward_id = rr.reward_id
         WHERE rr.id = :id
         FOR UPDATE'
    );
    $statement->execute(['id' => $requestId]);
    $request = $statement->fetch();

    if (!$request) {
        $pdo->rollBack();
        app_set_flash('error', 'ไม่พบคำขอแลกนี้');
        app_redirect('admin/index.php');
    }

    $expectedStatus = $action === 'fulfill' ? 'approved' : 'pending';
    if ($request['status'] !== $expectedStatus) {
        $pdo->rollBack();
        app_set_flash('error', 'สถานะคำขอเปลี่ยนไปแล้ว กรุณาตรวจสอบรายการอีกครั้ง');
        app_redirect('admin/index.php');
    }

    if ($action === 'reject') {
        if ($request['available_quantity'] !== null) {
            $restoreStock = $pdo->prepare(
                'UPDATE reward_inventory SET available_quantity = available_quantity + 1 WHERE reward_id = :reward_id'
            );
            $restoreStock->execute(['reward_id' => $request['reward_id']]);
        }
        $update = $pdo->prepare(
            "UPDATE redemption_requests
             SET status = 'rejected', reviewed_by = :admin_id, admin_note = :admin_note
             WHERE id = :id"
        );
        $update->execute(['admin_id' => $admin['id'], 'admin_note' => $adminNote === '' ? null : $adminNote, 'id' => $requestId]);
    } elseif ($action === 'approve') {
        $update = $pdo->prepare(
            "UPDATE redemption_requests
             SET status = 'approved', reviewed_by = :admin_id, approved_at = NOW(), admin_note = :admin_note
             WHERE id = :id"
        );
        $update->execute(['admin_id' => $admin['id'], 'admin_note' => $adminNote === '' ? null : $adminNote, 'id' => $requestId]);
    } else {
        $update = $pdo->prepare(
            "UPDATE redemption_requests
             SET status = 'fulfilled', fulfilled_at = NOW()
             WHERE id = :id"
        );
        $update->execute(['id' => $requestId]);
    }

    $pdo->commit();
    app_set_flash('success', $action === 'approve' ? 'อนุมัติคำขอเรียบร้อยแล้ว' : ($action === 'reject' ? 'ปฏิเสธคำขอและคืนสต็อกแล้ว' : 'บันทึกการรับของรางวัลแล้ว'));
    app_redirect('admin/index.php');
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}
