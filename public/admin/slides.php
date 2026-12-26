<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
require_once dirname(__DIR__, 2) . '/app/HomepageSlideService.php';

$pdo = app_database();
$admin = app_require_admin($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete_slide') {
        $slideId = filter_var($_POST['slide_id'] ?? null, FILTER_VALIDATE_INT);
        if ($slideId === false || $slideId === null || $slideId < 1) {
            app_set_flash('error', 'สไลด์ที่ต้องการลบไม่ถูกต้อง');
            app_redirect('admin/slides.php');
        }

        $deleteSlide = $pdo->prepare('DELETE FROM homepage_slides WHERE id = :id');
        $deleteSlide->execute(['id' => $slideId]);
        if ($deleteSlide->rowCount() !== 1) {
            app_set_flash('error', 'ไม่พบสไลด์ที่ต้องการลบ');
            app_redirect('admin/slides.php');
        }

        app_set_flash('success', 'ลบสไลด์เรียบร้อยแล้ว');
        app_redirect('admin/slides.php');
    }

    if ($action === 'save_slide') {
        $slideId = filter_var($_POST['slide_id'] ?? 0, FILTER_VALIDATE_INT);
        $postUrl = trim((string) ($_POST['post_url'] ?? ''));
        $captionInput = trim((string) ($_POST['caption'] ?? ''));
        $sortOrderInput = trim((string) ($_POST['sort_order'] ?? ''));
        $active = ($_POST['active'] ?? '') === '1' ? 1 : 0;

        if ($slideId === false || $slideId < 0 || !app_is_facebook_post_url($postUrl)
            || mb_strlen($captionInput, 'UTF-8') > 320) {
            app_set_flash('error', 'กรุณาตรวจสอบลิงก์โพสต์ Facebook และข้อมูลสไลด์');
            app_redirect('admin/slides.php');
        }

        $existingSlide = null;
        if ($slideId > 0) {
            $findSlide = $pdo->prepare('SELECT id, post_url, image_url, caption, sort_order FROM homepage_slides WHERE id = :id');
            $findSlide->execute(['id' => $slideId]);
            $existingSlide = $findSlide->fetch();
            if (!$existingSlide) {
                app_set_flash('error', 'ไม่พบสไลด์ที่ต้องการแก้ไข');
                app_redirect('admin/slides.php');
            }
        }

        $duplicateSlide = $pdo->prepare(
            'SELECT 1 FROM homepage_slides WHERE post_url = :post_url AND id <> :id LIMIT 1'
        );
        $duplicateSlide->execute(['post_url' => $postUrl, 'id' => $slideId]);
        if ($duplicateSlide->fetchColumn()) {
            app_set_flash('error', 'ลิงก์โพสต์นี้มีอยู่ในรายการแล้ว');
            app_redirect('admin/slides.php');
        }

        if ($sortOrderInput === '') {
            $sortOrder = $existingSlide === null
                ? (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM homepage_slides')->fetchColumn()
                : (int) $existingSlide['sort_order'];
        } elseif (ctype_digit($sortOrderInput) && (int) $sortOrderInput <= 1000000) {
            $sortOrder = (int) $sortOrderInput;
        } else {
            app_set_flash('error', 'ลำดับสไลด์ต้องเป็นตัวเลขตั้งแต่ 0 ถึง 1,000,000');
            app_redirect('admin/slides.php');
        }

        $refreshPreview = ($_POST['refresh_preview'] ?? '') === '1';
        $shouldFetchPreview = $existingSlide === null
            || !hash_equals((string) $existingSlide['post_url'], $postUrl)
            || $refreshPreview;
        try {
            $preview = $shouldFetchPreview
                ? app_fetch_facebook_post_preview($postUrl)
                : [
                    'image_url' => $existingSlide['image_url'],
                    'caption' => 'ติดตามเรื่องราวและโปรโมชันล่าสุดจาก VOGUE KRABI',
                ];
        } catch (RuntimeException $exception) {
            app_set_flash('error', $exception->getMessage());
            app_redirect('admin/slides.php');
        }
            $caption = $captionInput !== ''
                ? $captionInput
                : $preview['caption'];

        if ($existingSlide === null) {
            $saveSlide = $pdo->prepare(
                'INSERT INTO homepage_slides (post_url, image_url, caption, sort_order, active)
                 VALUES (:post_url, :image_url, :caption, :sort_order, :active)'
            );
            $saveSlide->execute([
                'post_url' => $postUrl,
                'image_url' => $preview['image_url'],
                'caption' => $caption,
                'sort_order' => $sortOrder,
                'active' => $active,
            ]);
            app_set_flash('success', 'เพิ่มสไลด์หน้าแรกเรียบร้อยแล้ว');
        } else {
            $saveSlide = $pdo->prepare(
                'UPDATE homepage_slides
                 SET post_url = :post_url, image_url = :image_url, caption = :caption,
                     sort_order = :sort_order, active = :active
                 WHERE id = :id'
            );
            $saveSlide->execute([
                'post_url' => $postUrl,
                'image_url' => $preview['image_url'],
                'caption' => $caption,
                'sort_order' => $sortOrder,
                'active' => $active,
                'id' => $slideId,
            ]);
            app_set_flash('success', 'บันทึกการแก้ไขสไลด์แล้ว');
        }

        app_redirect('admin/slides.php');
    }

    http_response_code(400);
    exit('Invalid slide action');
}

$csrfToken = app_csrf_token();
$slides = $pdo->query(
    'SELECT id, post_url, image_url, caption, sort_order, active
     FROM homepage_slides
     ORDER BY sort_order, id'
)->fetchAll();
$activeSlideCount = count(array_filter($slides, static fn (array $slide): bool => (int) $slide['active'] === 1));
$nextSortOrder = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM homepage_slides')->fetchColumn();
$flash = app_take_flash();

$pageTitle = 'สไลด์หน้าแรก';
$pageKicker = 'HOMEPAGE SLIDER';
$pageHeading = 'สไลด์หน้าแรก';
$pageDescription = 'เพิ่มหรือแก้ไขลิงก์โพสต์ Facebook เพื่อแสดงภาพโปรโมชันบนหน้าเว็บไซต์';
$adminPage = 'slides';
require __DIR__ . '/_layout_header.php';
?>
        <section class="admin-panel admin-slide-panel" aria-labelledby="slide-create-title">
            <div class="admin-slide-heading">
                <div>
                    <p class="admin-kicker">ADD A SLIDE</p>
                    <h2 id="slide-create-title">เพิ่มสไลด์จากโพสต์ Facebook</h2>
                    <p>วางลิงก์โพสต์สาธารณะ ระบบจะดึงภาพตัวอย่างมาแสดง และเพิ่มข้อความสั้นเองได้</p>
                </div>
                <span class="admin-pill">แสดงอยู่ <?= number_format($activeSlideCount) ?> / <?= number_format(count($slides)) ?></span>
            </div>
            <form method="post" class="admin-slide-form">
                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                <input type="hidden" name="action" value="save_slide">
                <input type="hidden" name="slide_id" value="0">
                <label class="admin-slide-form__url">
                    ลิงก์โพสต์ Facebook
                    <input class="vg-input" type="url" name="post_url" maxlength="1000" required placeholder="https://www.facebook.com/share/p/.../">
                </label>
                <label class="admin-slide-form__caption">
                    ข้อความสั้นบนสไลด์ (ไม่บังคับ)
                    <input class="vg-input" type="text" name="caption" maxlength="320" placeholder="เช่น โปรโมชันพิเศษประจำเดือนนี้">
                </label>
                <label class="admin-slide-form__order">
                    ลำดับ
                    <input class="vg-input" type="number" name="sort_order" min="0" max="1000000" value="<?= $nextSortOrder ?>">
                </label>
                <label class="admin-toggle">
                    <input type="checkbox" name="active" value="1" checked>
                    แสดงบนหน้าแรก
                </label>
                <button class="vg-btn vg-btn--primary" type="submit">＋ เพิ่มสไลด์</button>
            </form>
            <p class="admin-slide-note">รองรับโพสต์สาธารณะจาก Facebook เท่านั้น หากภาพตัวอย่างหมดอายุ ให้เปิดรายการแล้วเลือกดึงภาพใหม่</p>
        </section>

        <section class="admin-section admin-slide-section" aria-labelledby="slide-list-title">
            <div class="admin-catalog-section-heading">
                <div>
                    <p class="eyebrow">CURRENT SLIDES</p>
                    <h2 id="slide-list-title">จัดการสไลด์</h2>
                    <p>เปลี่ยนลำดับ เปิด/ปิดการแสดง หรือแก้ลิงก์โพสต์ได้ทุกเมื่อ</p>
                </div>
            </div>

            <?php if ($slides === []): ?>
                <p class="admin-slide-empty">ยังไม่มีสไลด์ วางลิงก์โพสต์ Facebook ด้านบนเพื่อเพิ่มรายการแรก</p>
            <?php else: ?>
                <div class="admin-slide-list">
                    <?php foreach ($slides as $slide): ?>
                        <details class="admin-slide-item">
                            <summary>
                                <span class="admin-slide-thumb">
                                    <img src="<?= h($slide['image_url']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
                                </span>
                                <span class="admin-slide-summary">
                                    <strong><?= h($slide['caption']) ?></strong>
                                    <span><?= h($slide['post_url']) ?></span>
                                    <small>ลำดับ <?= (int) $slide['sort_order'] ?></small>
                                </span>
                                <span class="admin-catalog-status <?= $slide['active'] ? 'is-active' : 'is-inactive' ?>"><?= $slide['active'] ? 'แสดงบนหน้าแรก' : 'ปิดใช้งาน' ?></span>
                            </summary>
                            <form id="slide-edit-<?= (int) $slide['id'] ?>" method="post" class="admin-slide-form admin-slide-form--edit">
                                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                <input type="hidden" name="action" value="save_slide">
                                <input type="hidden" name="slide_id" value="<?= (int) $slide['id'] ?>">
                                <label class="admin-slide-form__url">
                                    ลิงก์โพสต์ Facebook
                                    <input class="vg-input" type="url" name="post_url" maxlength="1000" required value="<?= h($slide['post_url']) ?>">
                                </label>
                                <label class="admin-slide-form__caption">
                                    ข้อความสั้นบนสไลด์
                                    <input class="vg-input" type="text" name="caption" maxlength="320" value="<?= h($slide['caption']) ?>">
                                </label>
                                <label class="admin-slide-form__order">
                                    ลำดับ
                                    <input class="vg-input" type="number" name="sort_order" min="0" max="1000000" value="<?= (int) $slide['sort_order'] ?>">
                                </label>
                                <label class="admin-toggle">
                                    <input type="checkbox" name="active" value="1"<?= $slide['active'] ? ' checked' : '' ?>>
                                    แสดงบนหน้าแรก
                                </label>
                                <label class="admin-toggle admin-slide-refresh">
                                    <input type="checkbox" name="refresh_preview" value="1">
                                    ดึงภาพตัวอย่างใหม่
                                </label>
                            </form>
                            <div class="admin-item-actions">
                                <button class="vg-btn vg-btn--primary" type="submit" form="slide-edit-<?= (int) $slide['id'] ?>">บันทึกสไลด์</button>
                                <form method="post" class="admin-delete-form" data-confirm="ยืนยันลบสไลด์นี้หรือไม่?">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                    <input type="hidden" name="action" value="delete_slide">
                                    <input type="hidden" name="slide_id" value="<?= (int) $slide['id'] ?>">
                                    <button class="admin-button admin-button--danger" type="submit">ลบสไลด์</button>
                                </form>
                            </div>
                        </details>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
<?php require __DIR__ . '/_layout_footer.php'; ?>
