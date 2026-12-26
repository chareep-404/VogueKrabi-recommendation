<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}

app_verify_csrf();
$pdo = app_database();
$member = app_require_member($pdo);
$productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);

if ($productId === false || $productId === null || $productId < 1) {
    http_response_code(400);
    exit('Invalid product');
}

$statement = $pdo->prepare(
    "INSERT INTO product_views (member_id, product_id, view_count)
     SELECT :member_id, p.id, 1
     FROM products p
     WHERE p.id = :product_id AND p.active = 1
     ON DUPLICATE KEY UPDATE
        view_count = view_count + 1,
        last_viewed_at = CURRENT_TIMESTAMP"
);
$statement->execute(['member_id' => $member['id'], 'product_id' => $productId]);

if ($statement->rowCount() === 0) {
    http_response_code(404);
    exit('Product not found');
}

http_response_code(204);
