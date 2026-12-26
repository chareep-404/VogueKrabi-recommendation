<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

$pdo = app_database();
$admin = app_require_admin($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete_product') {
        $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
        if ($productId === false || $productId === null || $productId < 1) {
            app_set_flash('error', 'สินค้าที่ต้องการลบไม่ถูกต้อง');
            app_redirect('admin/catalog.php');
        }

        $deleteProduct = $pdo->prepare('DELETE FROM products WHERE id = :id');
        $deleteProduct->execute(['id' => $productId]);
        if ($deleteProduct->rowCount() !== 1) {
            app_set_flash('error', 'ไม่พบสินค้าที่ต้องการลบ');
            app_redirect('admin/catalog.php');
        }

        app_set_flash('success', 'ลบสินค้าเรียบร้อยแล้ว');
        app_redirect('admin/catalog.php#products');
    }

    if ($action === 'delete_reward') {
        $rewardId = filter_var($_POST['reward_id'] ?? null, FILTER_VALIDATE_INT);
        if ($rewardId === false || $rewardId === null || $rewardId < 1) {
            app_set_flash('error', 'ของรางวัลที่ต้องการลบไม่ถูกต้อง');
            app_redirect('admin/catalog.php#rewards');
        }

        $redemptionCount = $pdo->prepare('SELECT COUNT(*) FROM redemption_requests WHERE reward_id = :id');
        $redemptionCount->execute(['id' => $rewardId]);
        if ((int) $redemptionCount->fetchColumn() > 0) {
            app_set_flash('error', 'ลบของรางวัลนี้ไม่ได้ เนื่องจากมีประวัติการแลก ให้ปิดการแลกแทน');
            app_redirect('admin/catalog.php#rewards');
        }

        $deleteReward = $pdo->prepare('DELETE FROM rewards WHERE id = :id');
        $deleteReward->execute(['id' => $rewardId]);
        if ($deleteReward->rowCount() !== 1) {
            app_set_flash('error', 'ไม่พบของรางวัลที่ต้องการลบ');
            app_redirect('admin/catalog.php#rewards');
        }

        app_set_flash('success', 'ลบของรางวัลเรียบร้อยแล้ว');
        app_redirect('admin/catalog.php#rewards');
    }

    if ($action === 'add_category') {
        $categoryName = trim((string) ($_POST['name'] ?? ''));
        if ($categoryName === '' || mb_strlen($categoryName, 'UTF-8') > 120) {
            app_set_flash('error', 'ชื่อหมวดหมู่ต้องมีค่าและยาวไม่เกิน 120 ตัวอักษร');
            app_redirect('admin/catalog.php');
        }

        $duplicateCategory = $pdo->prepare('SELECT 1 FROM categories WHERE name = :name LIMIT 1');
        $duplicateCategory->execute(['name' => $categoryName]);
        if ($duplicateCategory->fetchColumn()) {
            app_set_flash('error', 'มีหมวดหมู่นี้อยู่แล้ว');
            app_redirect('admin/catalog.php');
        }

        $sortOrder = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM categories')->fetchColumn();
        $insertCategory = $pdo->prepare(
            'INSERT INTO categories (slug, name, sort_order, active)
             VALUES (:slug, :name, :sort_order, 1)'
        );
        $insertCategory->execute([
            'slug' => 'custom-' . bin2hex(random_bytes(6)),
            'name' => $categoryName,
            'sort_order' => $sortOrder,
        ]);
        app_set_flash('success', 'เพิ่มหมวดหมู่เรียบร้อยแล้ว');
        app_redirect('admin/catalog.php');
    }

    if ($action === 'add_reward_style') {
        $styleName = trim((string) ($_POST['name'] ?? ''));
        $backgroundColor = strtoupper(trim((string) ($_POST['background_color'] ?? '')));
        if ($styleName === '' || mb_strlen($styleName, 'UTF-8') > 80
            || preg_match('/^#[0-9A-F]{6}$/D', $backgroundColor) !== 1) {
            app_set_flash('error', 'ชื่อรูปแบบต้องมีค่าไม่เกิน 80 ตัวอักษร และเลือกสีพื้นหลังให้ถูกต้อง');
            app_redirect('admin/catalog.php');
        }

        $duplicateStyle = $pdo->prepare('SELECT 1 FROM reward_styles WHERE name = :name LIMIT 1');
        $duplicateStyle->execute(['name' => $styleName]);
        if ($duplicateStyle->fetchColumn()) {
            app_set_flash('error', 'มีรูปแบบชื่อนี้อยู่แล้ว');
            app_redirect('admin/catalog.php');
        }

        $sortOrder = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM reward_styles')->fetchColumn();
        $insertStyle = $pdo->prepare(
            'INSERT INTO reward_styles (slug, name, background_color, sort_order)
             VALUES (:slug, :name, :background_color, :sort_order)'
        );
        $insertStyle->execute([
            'slug' => 'custom-' . bin2hex(random_bytes(6)),
            'name' => $styleName,
            'background_color' => $backgroundColor,
            'sort_order' => $sortOrder,
        ]);
        app_set_flash('success', 'เพิ่มรูปแบบของรางวัลเรียบร้อยแล้ว');
        app_redirect('admin/catalog.php');
    }

    if ($action === 'save_product') {
        $productId = filter_var($_POST['product_id'] ?? 0, FILTER_VALIDATE_INT);
        $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string) ($_POST['name'] ?? ''));
        $brand = trim((string) ($_POST['brand'] ?? ''));
        $priceInput = trim((string) ($_POST['price'] ?? ''));
        $badge = trim((string) ($_POST['badge'] ?? ''));
        $imageUrl = trim((string) ($_POST['image_url'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $active = ($_POST['active'] ?? '') === '1' ? 1 : 0;
        $urlScheme = strtolower((string) parse_url($imageUrl, PHP_URL_SCHEME));

        if ($productId === false || $productId < 0 || $categoryId === false || $categoryId === null || $categoryId < 1
            || $name === '' || mb_strlen($name, 'UTF-8') > 180
            || $brand === '' || mb_strlen($brand, 'UTF-8') > 120
            || !is_numeric($priceInput) || (float) $priceInput < 0 || (float) $priceInput > 99999999.99
            || mb_strlen($badge, 'UTF-8') > 60 || $description === '' || mb_strlen($description, 'UTF-8') > 10000
            || strlen($imageUrl) > 1000 || filter_var($imageUrl, FILTER_VALIDATE_URL) === false
            || !in_array($urlScheme, ['http', 'https'], true)) {
            app_set_flash('error', 'ข้อมูลสินค้าไม่ถูกต้อง ตรวจชื่อ แบรนด์ หมวดหมู่ ราคา รูปภาพ และรายละเอียด');
            app_redirect('admin/catalog.php');
        }

        $categoryExists = $pdo->prepare('SELECT 1 FROM categories WHERE id = :id AND active = 1');
        $categoryExists->execute(['id' => $categoryId]);
        if (!$categoryExists->fetchColumn()) {
            app_set_flash('error', 'เลือกหมวดหมู่ที่เปิดใช้งานอยู่');
            app_redirect('admin/catalog.php');
        }

        $parameters = [
            'name' => $name,
            'brand' => $brand,
            'category_id' => $categoryId,
            'price' => number_format((float) $priceInput, 2, '.', ''),
            'badge' => $badge === '' ? null : $badge,
            'image_url' => $imageUrl,
            'description' => $description,
            'active' => $active,
        ];
        if ($productId === 0) {
            $statement = $pdo->prepare(
                'INSERT INTO products
                    (name, brand, category_id, price, badge, image_url, description, active, sort_order)
                 VALUES
                    (:name, :brand, :category_id, :price, :badge, :image_url, :description, :active, 999)'
            );
            $statement->execute($parameters);
            app_set_flash('success', 'เพิ่มสินค้าเรียบร้อยแล้ว');
        } else {
            $parameters['id'] = $productId;
            $statement = $pdo->prepare(
                'UPDATE products
                 SET name = :name, brand = :brand, category_id = :category_id, price = :price,
                     badge = :badge, image_url = :image_url, description = :description, active = :active
                 WHERE id = :id'
            );
            $statement->execute($parameters);
            app_set_flash('success', 'บันทึกข้อมูลสินค้าแล้ว');
        }
        app_redirect('admin/catalog.php');
    }

    if ($action === 'save_reward') {
        $rewardId = filter_var($_POST['reward_id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string) ($_POST['name'] ?? ''));
        $points = filter_var($_POST['points_required'] ?? null, FILTER_VALIDATE_INT);
        $detail = trim((string) ($_POST['detail'] ?? ''));
        $tone = $_POST['tone'] ?? '';
        $active = ($_POST['active'] ?? '') === '1' ? 1 : 0;
        $quantityValue = trim((string) ($_POST['available_quantity'] ?? ''));
        if ($rewardId === false || $rewardId === null || $rewardId < 0 || $name === '' || mb_strlen($name, 'UTF-8') > 180
            || $points === false || $points === null || $points < 1 || $points > 4294967295
            || ($rewardId === 0 && $quantityValue !== '' && (!ctype_digit($quantityValue) || (int) $quantityValue > 1000000))
            || $detail === '' || mb_strlen($detail, 'UTF-8') > 5000
            || !is_string($tone) || preg_match('/^[a-z0-9-]{1,32}$/D', $tone) !== 1) {
            app_set_flash('error', 'ข้อมูลของรางวัลไม่ถูกต้อง');
            app_redirect('admin/catalog.php');
        }

        $styleExists = $pdo->prepare('SELECT 1 FROM reward_styles WHERE slug = :slug');
        $styleExists->execute(['slug' => $tone]);
        if (!$styleExists->fetchColumn()) {
            app_set_flash('error', 'เลือกรูปแบบของรางวัลที่มีอยู่');
            app_redirect('admin/catalog.php');
        }

        if ($rewardId === 0) {
            try {
                $pdo->beginTransaction();
                $insertReward = $pdo->prepare(
                    'INSERT INTO rewards (name, points_required, detail, tone, active, sort_order)
                     VALUES (:name, :points, :detail, :tone, :active, 999)'
                );
                $insertReward->execute([
                    'name' => $name,
                    'points' => $points,
                    'detail' => $detail,
                    'tone' => $tone,
                    'active' => $active,
                ]);
                $insertInventory = $pdo->prepare(
                    'INSERT INTO reward_inventory (reward_id, available_quantity)
                     VALUES (:reward_id, :quantity)'
                );
                $insertInventory->execute([
                    'reward_id' => (int) $pdo->lastInsertId(),
                    'quantity' => $quantityValue === '' ? null : (int) $quantityValue,
                ]);
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
            app_set_flash('success', 'เพิ่มของรางวัลเรียบร้อยแล้ว');
        } else {
            $statement = $pdo->prepare(
                'UPDATE rewards
                 SET name = :name, points_required = :points, detail = :detail, tone = :tone, active = :active
                 WHERE id = :id'
            );
            $statement->execute([
                'name' => $name,
                'points' => $points,
                'detail' => $detail,
                'tone' => $tone,
                'active' => $active,
                'id' => $rewardId,
            ]);
            app_set_flash('success', 'บันทึกข้อมูลของรางวัลแล้ว');
        }
        app_redirect('admin/catalog.php');
    }

    http_response_code(400);
    exit('Invalid catalog action');
}

$csrfToken = app_csrf_token();
$categories = $pdo->query('SELECT id, name FROM categories WHERE active = 1 ORDER BY sort_order, name')->fetchAll();
$rewardStyles = $pdo->query('SELECT slug, name, background_color FROM reward_styles ORDER BY sort_order, name')->fetchAll();
$products = $pdo->query(
    'SELECT p.id, p.name, p.brand, p.category_id, c.name AS category_name,
            p.price, p.badge, p.image_url, p.description, p.active
     FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     ORDER BY p.active DESC, p.sort_order, p.id'
)->fetchAll();
$rewards = $pdo->query(
    'SELECT r.id, r.name, r.points_required, r.detail, r.tone, r.active,
            s.name AS tone_name, s.background_color
     FROM rewards r
     INNER JOIN reward_styles s ON s.slug = r.tone
     ORDER BY r.sort_order, r.id'
)->fetchAll();
$activeProductCount = count(array_filter($products, static fn (array $product): bool => (int) $product['active'] === 1));
$activeRewardCount = count(array_filter($rewards, static fn (array $reward): bool => (int) $reward['active'] === 1));
$flash = app_take_flash();
?>
<?php
$pageTitle = 'สินค้าและของรางวัล';
$pageKicker = 'CATALOG MANAGEMENT';
$pageHeading = 'สินค้าและของรางวัล';
$pageDescription = 'ปรับข้อมูลที่แสดงบนหน้าเว็บไซต์ หรือปิดรายการที่ไม่ต้องการให้แสดง';
$adminPage = 'catalog';
require __DIR__ . '/_layout_header.php';
?>
        <nav class="admin-catalog-jump" aria-label="ส่วนในหน้าแค็ตตาล็อก">
            <a href="#products"><span>สินค้า</span><strong><?= number_format(count($products)) ?></strong></a>
            <a href="#rewards"><span>ของรางวัล</span><strong><?= number_format(count($rewards)) ?></strong></a>
        </nav>
        <section id="products" class="admin-section admin-catalog-section">
            <div class="admin-catalog-section-heading">
                <div>
                    <p class="eyebrow">PRODUCTS</p>
                    <h2>รายการสินค้า</h2>
                    <p>เปิดรายการเพื่อแก้ไขข้อมูล · แสดงอยู่ <?= number_format($activeProductCount) ?> จาก <?= number_format(count($products)) ?> รายการ</p>
                </div>
                <div class="admin-catalog-section-actions">
                    <button class="admin-button admin-button--secondary" type="button" data-open-details="category-create">＋ เพิ่มหมวดหมู่</button>
                    <button class="admin-button admin-button--primary" type="button" data-open-details="product-create">＋ เพิ่มสินค้า</button>
                </div>
            </div>
            <div class="admin-catalog-toolbar" data-catalog-controls="products">
                <label class="admin-catalog-search">
                    <span class="sr-only">ค้นหาสินค้า</span>
                    <input type="search" data-catalog-search placeholder="ค้นหาชื่อสินค้า แบรนด์ หรือหมวดหมู่">
                </label>
                <label>หมวดหมู่
                    <select data-catalog-category>
                        <option value="">ทุกหมวดหมู่</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= (int) $category['id'] ?>"><?= h($category['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>สถานะ
                    <select data-catalog-status>
                        <option value="">ทุกสถานะ</option>
                        <option value="1">แสดงบนเว็บไซต์</option>
                        <option value="0">ปิดใช้งาน</option>
                    </select>
                </label>
                <span class="admin-catalog-result" data-catalog-count aria-live="polite"></span>
            </div>
            <details id="category-create" class="admin-catalog-item admin-catalog-item--new">
                <summary><span class="admin-catalog-summary__content"><strong>เพิ่มหมวดหมู่ใหม่</strong><span class="admin-catalog-summary__meta">หมวดหมู่ใหม่จะปรากฏในตัวกรองและแบบฟอร์มสินค้า</span></span><span class="admin-catalog-status is-new">＋ เพิ่มรายการ</span></summary>
                <form method="post" class="admin-catalog-form admin-catalog-form--compact">
                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                    <input type="hidden" name="action" value="add_category">
                    <label class="admin-catalog-form__wide">ชื่อหมวดหมู่<input class="vg-input" name="name" maxlength="120" required></label>
                    <button class="vg-btn vg-btn--primary" type="submit">เพิ่มหมวดหมู่</button>
                </form>
            </details>
            <div class="admin-catalog-list" data-catalog-list="products">
                <?php foreach ($products as $product): ?>
                    <details class="admin-catalog-item" data-catalog-item
                        data-search="<?= h($product['name'] . ' ' . $product['brand'] . ' ' . ($product['category_name'] ?? '')) ?>"
                        data-category="<?= (int) $product['category_id'] ?>"
                        data-active="<?= (int) $product['active'] ?>">
                        <summary>
                            <span class="admin-catalog-summary__content">
                                <strong><?= h($product['name']) ?></strong>
                                <span class="admin-catalog-summary__meta"><?= h($product['brand']) ?> · <?= h((string) ($product['category_name'] ?? 'ไม่ระบุหมวดหมู่')) ?> · ฿<?= number_format((float) $product['price'], 2) ?></span>
                            </span>
                            <span class="admin-catalog-status <?= $product['active'] ? 'is-active' : 'is-inactive' ?>"><?= $product['active'] ? 'แสดงบนเว็บไซต์' : 'ปิดใช้งาน' ?></span>
                        </summary>
                        <form id="product-edit-<?= (int) $product['id'] ?>" method="post" class="admin-catalog-form admin-catalog-form--edit">
                            <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                            <input type="hidden" name="action" value="save_product">
                            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                            <label>ชื่อสินค้า<input class="vg-input" name="name" maxlength="180" required value="<?= h($product['name']) ?>"></label>
                            <label>แบรนด์<input class="vg-input" name="brand" maxlength="120" required value="<?= h($product['brand']) ?>"></label>
                            <label>หมวดหมู่<select class="vg-input" name="category_id" required><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>"<?= (int) $category['id'] === (int) $product['category_id'] ? ' selected' : '' ?>><?= h($category['name']) ?></option><?php endforeach; ?></select></label>
                            <label>ราคา (บาท)<input class="vg-input" name="price" type="number" min="0" max="99999999.99" step="0.01" required value="<?= h((string) $product['price']) ?>"></label>
                            <label>ป้ายสินค้า<input class="vg-input" name="badge" maxlength="60" value="<?= h((string) $product['badge']) ?>"></label>
                            <label class="admin-catalog-form__wide">URL รูปภาพ<input class="vg-input" name="image_url" type="url" maxlength="1000" required value="<?= h($product['image_url']) ?>"></label>
                            <label class="admin-catalog-form__wide">รายละเอียด<textarea class="vg-input" name="description" rows="3" maxlength="10000" required><?= h($product['description']) ?></textarea></label>
                            <label class="admin-toggle"><input type="checkbox" name="active" value="1"<?= $product['active'] ? ' checked' : '' ?>> แสดงสินค้านี้บนเว็บไซต์</label>
                        </form>
                        <div class="admin-item-actions">
                            <button class="vg-btn vg-btn--primary" type="submit" form="product-edit-<?= (int) $product['id'] ?>">บันทึกสินค้า</button>
                            <form method="post" class="admin-delete-form" data-confirm="ยืนยันลบสินค้านี้หรือไม่?">
                                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                <input type="hidden" name="action" value="delete_product">
                                <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                                <button class="admin-button admin-button--danger" type="submit">ลบสินค้า</button>
                            </form>
                        </div>
                    </details>
                <?php endforeach; ?>
            </div>
            <p class="admin-catalog-empty" data-catalog-empty="products" hidden>ไม่พบสินค้าที่ตรงกับการค้นหา</p>
            <details id="product-create" class="admin-catalog-item admin-catalog-item--new">
                <summary><span class="admin-catalog-summary__content"><strong>เพิ่มสินค้าใหม่</strong><span class="admin-catalog-summary__meta">กรอกข้อมูลเพื่อเพิ่มสินค้าในหน้าเว็บไซต์</span></span><span class="admin-catalog-status is-new">＋ เพิ่มรายการ</span></summary>
                <form method="post" class="admin-catalog-form">
                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                    <input type="hidden" name="action" value="save_product">
                    <input type="hidden" name="product_id" value="0">
                    <label>ชื่อสินค้า<input class="vg-input" name="name" maxlength="180" required></label>
                    <label>แบรนด์<input class="vg-input" name="brand" maxlength="120" required></label>
                    <label>หมวดหมู่<select class="vg-input" name="category_id" required><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>"><?= h($category['name']) ?></option><?php endforeach; ?></select></label>
                    <label>ราคา (บาท)<input class="vg-input" name="price" type="number" min="0" max="99999999.99" step="0.01" required></label>
                    <label>ป้ายสินค้า<input class="vg-input" name="badge" maxlength="60"></label>
                    <label class="admin-catalog-form__wide">URL รูปภาพ<input class="vg-input" name="image_url" type="url" maxlength="1000" required></label>
                    <label class="admin-catalog-form__wide">รายละเอียด<textarea class="vg-input" name="description" rows="3" maxlength="10000" required></textarea></label>
                    <label class="admin-toggle"><input type="checkbox" name="active" value="1" checked> แสดงสินค้านี้บนเว็บไซต์</label>
                    <button class="vg-btn vg-btn--primary" type="submit">เพิ่มสินค้า</button>
                </form>
            </details>
        </section>
        <section id="rewards" class="admin-section admin-catalog-section">
            <div class="admin-catalog-section-heading">
                <div>
                    <p class="eyebrow">REWARDS</p>
                    <h2>รายการของรางวัล</h2>
                    <p>เปิดรายการเพื่อแก้ไขแต้มและสถานะ · เปิดให้แลก <?= number_format($activeRewardCount) ?> จาก <?= number_format(count($rewards)) ?> รายการ</p>
                </div>
                <div class="admin-catalog-section-actions">
                    <button class="admin-button admin-button--secondary" type="button" data-open-details="reward-style-create">＋ เพิ่มรูปแบบ</button>
                    <button class="admin-button admin-button--primary" type="button" data-open-details="reward-create">＋ เพิ่มของรางวัล</button>
                </div>
            </div>
            <div class="admin-catalog-toolbar" data-catalog-controls="rewards">
                <label class="admin-catalog-search">
                    <span class="sr-only">ค้นหาของรางวัล</span>
                    <input type="search" data-catalog-search placeholder="ค้นหาชื่อของรางวัลหรือรายละเอียด">
                </label>
                <label>สถานะ
                    <select data-catalog-status>
                        <option value="">ทุกสถานะ</option>
                        <option value="1">เปิดให้แลก</option>
                        <option value="0">ปิดแลก</option>
                    </select>
                </label>
                <span class="admin-catalog-result" data-catalog-count aria-live="polite"></span>
            </div>
            <div class="admin-catalog-style-list" aria-label="รูปแบบของรางวัลที่มี">
                <?php foreach ($rewardStyles as $style): ?>
                    <span class="admin-catalog-style-chip"><span style="background-color: <?= h($style['background_color']) ?>;" aria-hidden="true"></span><?= h($style['name']) ?></span>
                <?php endforeach; ?>
            </div>
            <details id="reward-style-create" class="admin-catalog-item admin-catalog-item--new admin-catalog-create-style">
                <summary><span class="admin-catalog-summary__content"><strong>เพิ่มรูปแบบของรางวัล</strong><span class="admin-catalog-summary__meta">ตั้งชื่อรูปแบบและเลือกสีพื้นหลังของการ์ดรางวัล</span></span><span class="admin-catalog-status is-new">＋ เพิ่มรูปแบบ</span></summary>
                <form method="post" class="admin-catalog-form admin-catalog-form--compact">
                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                    <input type="hidden" name="action" value="add_reward_style">
                    <label>ชื่อรูปแบบ<input class="vg-input" name="name" maxlength="80" required placeholder="เช่น ลาเวนเดอร์"></label>
                    <label>สีพื้นหลัง<input class="vg-input admin-color-input" name="background_color" type="color" value="#FBF5E3" required></label>
                    <button class="vg-btn vg-btn--primary" type="submit">เพิ่มรูปแบบ</button>
                </form>
            </details>
            <div class="admin-catalog-list" data-catalog-list="rewards">
                <?php foreach ($rewards as $reward): ?>
                    <details class="admin-catalog-item" data-catalog-item
                        data-search="<?= h($reward['name'] . ' ' . $reward['detail']) ?>"
                        data-active="<?= (int) $reward['active'] ?>">
                        <summary>
                            <span class="admin-catalog-summary__content">
                                <strong><?= h($reward['name']) ?></strong>
                                <span class="admin-catalog-summary__meta">ใช้ <?= number_format((int) $reward['points_required']) ?> แต้ม · <?= h($reward['tone_name']) ?> · <?= h($reward['detail']) ?></span>
                            </span>
                            <span class="admin-catalog-status <?= $reward['active'] ? 'is-active' : 'is-inactive' ?>"><?= $reward['active'] ? 'เปิดให้แลก' : 'ปิดแลก' ?></span>
                        </summary>
                        <form id="reward-edit-<?= (int) $reward['id'] ?>" method="post" class="admin-catalog-form admin-catalog-form--edit">
                            <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                            <input type="hidden" name="action" value="save_reward">
                            <input type="hidden" name="reward_id" value="<?= (int) $reward['id'] ?>">
                            <label>ชื่อของรางวัล<input class="vg-input" name="name" maxlength="180" required value="<?= h($reward['name']) ?>"></label>
                            <label>แต้มที่ใช้<input class="vg-input" name="points_required" type="number" min="1" max="4294967295" required value="<?= (int) $reward['points_required'] ?>"></label>
                            <label>รูปแบบ<select class="vg-input" name="tone"><?php foreach ($rewardStyles as $style): ?><option value="<?= h($style['slug']) ?>"<?= $reward['tone'] === $style['slug'] ? ' selected' : '' ?>><?= h($style['name']) ?></option><?php endforeach; ?></select></label>
                            <label class="admin-catalog-form__wide">รายละเอียด<textarea class="vg-input" name="detail" rows="3" maxlength="5000" required><?= h($reward['detail']) ?></textarea></label>
                            <label class="admin-toggle"><input type="checkbox" name="active" value="1"<?= $reward['active'] ? ' checked' : '' ?>> เปิดให้แลก</label>
                        </form>
                        <div class="admin-item-actions">
                            <button class="vg-btn vg-btn--primary" type="submit" form="reward-edit-<?= (int) $reward['id'] ?>">บันทึกของรางวัล</button>
                            <form method="post" class="admin-delete-form" data-confirm="ยืนยันลบของรางวัลนี้หรือไม่?">
                                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                <input type="hidden" name="action" value="delete_reward">
                                <input type="hidden" name="reward_id" value="<?= (int) $reward['id'] ?>">
                                <button class="admin-button admin-button--danger" type="submit">ลบของรางวัล</button>
                            </form>
                        </div>
                    </details>
                <?php endforeach; ?>
            </div>
            <p class="admin-catalog-empty" data-catalog-empty="rewards" hidden>ไม่พบของรางวัลที่ตรงกับการค้นหา</p>
            <details id="reward-create" class="admin-catalog-item admin-catalog-item--new">
                <summary><span class="admin-catalog-summary__content"><strong>เพิ่มของรางวัลใหม่</strong><span class="admin-catalog-summary__meta">กำหนดชื่อ แต้มที่ใช้ รายละเอียด และจำนวนเริ่มต้น</span></span><span class="admin-catalog-status is-new">＋ เพิ่มรายการ</span></summary>
                <form method="post" class="admin-catalog-form">
                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                    <input type="hidden" name="action" value="save_reward">
                    <input type="hidden" name="reward_id" value="0">
                    <label>ชื่อของรางวัล<input class="vg-input" name="name" maxlength="180" required></label>
                    <label>แต้มที่ใช้<input class="vg-input" name="points_required" type="number" min="1" max="4294967295" required></label>
                    <label>รูปแบบ<select class="vg-input" name="tone"><?php foreach ($rewardStyles as $style): ?><option value="<?= h($style['slug']) ?>"<?= $style['slug'] === 'sand' ? ' selected' : '' ?>><?= h($style['name']) ?></option><?php endforeach; ?></select></label>
                    <label>จำนวนเริ่มต้น<input class="vg-input" name="available_quantity" type="number" min="0" max="1000000" value="0" placeholder="ไม่จำกัด"></label>
                    <label class="admin-catalog-form__wide">รายละเอียด<textarea class="vg-input" name="detail" rows="3" maxlength="5000" required></textarea></label>
                    <label class="admin-toggle"><input type="checkbox" name="active" value="1" checked> เปิดให้แลก</label>
                    <p class="admin-catalog-form__hint admin-catalog-form__wide">เริ่มต้น 0 ชิ้นเพื่อยังไม่เปิดแลกจนกว่าจะเติมสต็อก · เว้นว่างไว้หากไม่จำกัดจำนวน</p>
                    <button class="vg-btn vg-btn--primary" type="submit">เพิ่มของรางวัล</button>
                </form>
            </details>
        </section>
<?php require __DIR__ . '/_layout_footer.php'; ?>
