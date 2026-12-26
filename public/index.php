<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

$facebookUrl = 'https://www.facebook.com/VOGUEKRABI?locale=th_TH';
$pdo = app_database();
$currentAdmin = app_admin($pdo);
$currentMember = $currentAdmin === null ? app_member($pdo) : null;
$memberPoints = $currentMember === null ? null : app_member_points($pdo, (int) $currentMember['id']);
$csrfToken = app_csrf_token();
$categories = array_merge(
    ['ทั้งหมด'],
    $pdo->query('SELECT name FROM categories WHERE active = 1 ORDER BY sort_order, name')->fetchAll(PDO::FETCH_COLUMN)
);
$products = $pdo->query(
    "SELECT p.id, p.name, p.brand, c.name AS category, p.price, COALESCE(p.badge, '') AS badge,
            p.image_url AS image, p.description
     FROM products p
     INNER JOIN categories c ON c.id = p.category_id
     WHERE p.active = 1 AND c.active = 1
     ORDER BY p.sort_order, p.id"
)->fetchAll(PDO::FETCH_ASSOC);
$slides = $pdo->query(
    'SELECT post_url, image_url, caption
     FROM homepage_slides
     WHERE active = 1
     ORDER BY sort_order, id'
)->fetchAll(PDO::FETCH_ASSOC);
$recommendations = [];
if ($currentMember !== null) {
    $recommendationQuery = $pdo->prepare(
        'SELECT p.id, p.name, p.brand, p.price, p.image_url AS image, c.name AS category
         FROM products p
         INNER JOIN categories c ON c.id = p.category_id
         LEFT JOIN (
             SELECT viewed.category_id, SUM(pv.view_count) AS category_score
             FROM product_views pv
             INNER JOIN products viewed ON viewed.id = pv.product_id
             WHERE pv.member_id = :member_id
             GROUP BY viewed.category_id
         ) interests ON interests.category_id = p.category_id
         LEFT JOIN (
             SELECT product_id, SUM(view_count) AS popularity
             FROM product_views
             GROUP BY product_id
         ) popular ON popular.product_id = p.id
         WHERE p.active = 1 AND c.active = 1
           AND NOT EXISTS (
               SELECT 1 FROM product_views own_view
               WHERE own_view.member_id = :member_id_again AND own_view.product_id = p.id
           )
         ORDER BY COALESCE(interests.category_score, 0) DESC,
                  COALESCE(popular.popularity, 0) DESC, p.sort_order, p.id
         LIMIT 4'
    );
    $recommendationQuery->execute([
        'member_id' => $currentMember['id'],
        'member_id_again' => $currentMember['id'],
    ]);
    $recommendations = $recommendationQuery->fetchAll(PDO::FETCH_ASSOC);
}
$rewards = $pdo->query(
    "SELECT r.id, r.name, r.points_required AS points, r.detail, r.tone,
            s.background_color, i.available_quantity
     FROM rewards r
     INNER JOIN reward_styles s ON s.slug = r.tone
     LEFT JOIN reward_inventory i ON i.reward_id = r.id
     WHERE r.active = 1
     ORDER BY r.sort_order, r.id"
)->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#b71c2b">
    <meta name="description" content="เลือกชมสินค้า รับคำแนะนำเฉพาะบุคคล และส่งคำขอแลกของรางวัลจากห้างสรรพสินค้าโวค กระบี่">
    <meta name="csrf-token" content="<?= h($csrfToken) ?>">
    <title>VOGUE Krabi — เลือกชมสินค้าและของรางวัล</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://images.unsplash.com">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/tokens.css">
    <link rel="stylesheet" href="css/components.css">
    <link rel="stylesheet" href="css/pages.css?v=homepage-slides-20261118-11">
    <link rel="stylesheet" href="css/accounts.css?v=20261118-2">
</head>
<body<?= $currentMember !== null ? ' data-member-session' : '' ?>>
    <a class="skip-link" href="#main-content">ข้ามไปยังเนื้อหาหลัก</a>

    <div class="announcement">
        <div class="vg-container announcement__inner">
            <p><span class="announcement__spark" aria-hidden="true">✦</span> VOGUE KRABI · ความสุขของทุกวัน อยู่ใกล้กว่าที่คิด</p>
            <span class="announcement__hours">เปิดทุกวัน 10:00–21:00 น.</span>
        </div>
    </div>

    <header class="site-header">
        <div class="vg-container header__main">
            <a class="brand" href="#top" aria-label="VOGUE Krabi กลับสู่หน้าแรก">
                <span class="brand__word">VOGUE<span class="brand__dot">.</span></span>
                <span class="brand__caption">DEPARTMENT STORE <span>KRABI</span></span>
            </a>

            <nav class="desktop-nav" aria-label="เมนูหลัก">
                <a href="#categories">หมวดหมู่สินค้า</a>
                <a href="#featured">สินค้าแนะนำ</a>
                <a href="#rewards">แต้มสะสม</a>
                <a href="#visit">ติดต่อเรา</a>
            </nav>

            <?php if ($currentMember !== null): ?>
                <div class="header-account">
                    <span class="header-account__greeting" title="<?= h($currentMember['full_name']) ?>">สวัสดี <?= h($currentMember['full_name']) ?></span>
                    <a class="vg-btn vg-btn--primary header__points" href="<?= h(app_url('member.php')) ?>">
                        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 2.75 14.4 8l5.5.7-4.1 3.8 1.1 5.5-4.9-2.8-4.9 2.8 1.1-5.5-4.1-3.8L9.6 8 12 2.75Z"/></svg>
                        แต้มของฉัน
                    </a>
                    <form method="post" action="<?= h(app_url('logout.php')) ?>">
                        <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                        <button class="vg-btn vg-btn--ghost header-account__logout" type="submit">ออกจากระบบ</button>
                    </form>
                </div>
            <?php elseif ($currentAdmin !== null): ?>
                <div class="header-account">
                    <span class="header-account__greeting" title="<?= h($currentAdmin['display_name']) ?>">สวัสดี <?= h($currentAdmin['display_name']) ?></span>
                    <a class="vg-btn vg-btn--primary header__points" href="<?= h(app_url('admin/index.php')) ?>">Admin</a>
                    <form method="post" action="<?= h(app_url('admin/logout.php')) ?>">
                        <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                        <button class="vg-btn vg-btn--ghost header-account__logout" type="submit">ออกจากระบบ</button>
                    </form>
                </div>
            <?php else: ?>
                <a class="vg-btn vg-btn--primary header__points" href="<?= h(app_url('login.php')) ?>">เข้าสู่ระบบ</a>
            <?php endif; ?>
            <button class="menu-toggle" type="button" aria-label="เปิดเมนู" aria-expanded="false" aria-controls="mobile-nav">
                <span></span><span></span><span></span>
            </button>
        </div>
        <nav class="mobile-nav" id="mobile-nav" aria-label="เมนูมือถือ" hidden>
            <a href="#categories">หมวดหมู่สินค้า</a>
            <a href="#featured">สินค้าแนะนำ</a>
            <a href="#rewards">แต้มสะสมและของรางวัล</a>
            <?php if ($currentMember !== null): ?>
                <span class="mobile-nav__greeting">สวัสดี <?= h($currentMember['full_name']) ?></span>
                <a href="<?= h(app_url('member.php')) ?>">แต้มของฉัน</a>
                <form method="post" action="<?= h(app_url('logout.php')) ?>">
                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                    <button class="mobile-nav__logout" type="submit">ออกจากระบบ</button>
                </form>
            <?php elseif ($currentAdmin !== null): ?>
                <span class="mobile-nav__greeting">สวัสดี <?= h($currentAdmin['display_name']) ?></span>
                <a href="<?= h(app_url('admin/index.php')) ?>">หน้า Admin</a>
                <form method="post" action="<?= h(app_url('admin/logout.php')) ?>">
                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                    <button class="mobile-nav__logout" type="submit">ออกจากระบบ</button>
                </form>
            <?php else: ?>
                <a href="<?= h(app_url('login.php')) ?>">เข้าสู่ระบบ</a>
            <?php endif; ?>
            <a href="#visit">ติดต่อเรา</a>
        </nav>
    </header>

    <main id="main-content">
        <?php if ($slides !== []): ?>
        <section class="promo-carousel vg-container" id="top" data-promo-carousel role="region" aria-roledescription="carousel" aria-label="ข่าวสารและโปรโมชันจาก VOGUE KRABI">
            <div class="promo-carousel__slides">
                <?php foreach ($slides as $index => $slide): ?>
                    <article
                        class="promo-carousel__slide"
                        data-carousel-slide
                        aria-roledescription="slide"
                        aria-label="<?= ($index + 1) ?> จาก <?= count($slides) ?>"
                        <?= $index === 0 ? '' : 'hidden' ?>
                    >
                        <div class="promo-carousel__copy">
                            <p class="eyebrow"><span class="eyebrow__line"></span> VOGUE KRABI · KRABI, THAILAND</p>
                            <h1>ข่าวสารจาก<br><span>VOGUE KRABI</span></h1>
                            <p class="promo-carousel__caption"><?= h($slide['caption']) ?></p>
                            <a class="vg-btn vg-btn--primary vg-btn--large" href="<?= h($slide['post_url']) ?>" target="_blank" rel="noopener noreferrer">
                                ดูโพสต์บน Facebook
                                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M7 17 17 7M7 7h10v10"/></svg>
                            </a>
                            <span class="promo-carousel__source">โพสต์จากเพจ VOGUE KRABI</span>
                        </div>
                        <a class="promo-carousel__visual" href="<?= h($slide['post_url']) ?>" target="_blank" rel="noopener noreferrer" aria-label="เปิดโพสต์ Facebook ของ VOGUE KRABI">
                            <img src="<?= h($slide['image_url']) ?>" alt="ภาพประกอบข่าวสารจาก VOGUE KRABI" loading="<?= $index === 0 ? 'eager' : 'lazy' ?>" referrerpolicy="no-referrer">
                        </a>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php if (count($slides) > 1): ?>
                <div class="promo-carousel__controls" aria-label="ควบคุมสไลด์">
                    <button class="promo-carousel__arrow" type="button" data-carousel-prev aria-label="สไลด์ก่อนหน้า">‹</button>
                    <div class="promo-carousel__dots" role="group" aria-label="เลือกสไลด์">
                        <?php foreach ($slides as $index => $_slide): ?>
                            <button
                                class="promo-carousel__dot<?= $index === 0 ? ' is-active' : '' ?>"
                                type="button"
                                data-carousel-dot="<?= $index ?>"
                                aria-label="ไปสไลด์ที่ <?= $index + 1 ?>"
                                <?= $index === 0 ? 'aria-current="true"' : '' ?>
                            ></button>
                        <?php endforeach; ?>
                    </div>
                    <button class="promo-carousel__arrow" type="button" data-carousel-next aria-label="สไลด์ถัดไป">›</button>
                </div>
            <?php endif; ?>
        </section>
        <?php else: ?>
        <section class="hero hero--brand vg-container" id="top" aria-labelledby="hero-title">
            <div class="hero__copy">
                <p class="eyebrow"><span class="eyebrow__line"></span> VOGUE KRABI · KRABI, THAILAND</p>
                <h1 id="hero-title">โวคกระบี่<br><span>ห้างของคนกระบี่</span></h1>
                <p class="hero__description">เลือกชมสินค้า สะสมแต้ม และแลกรางวัล พร้อมติดตามเรื่องราวจาก VOGUE KRABI</p>
                <div class="hero__actions">
                    <a class="vg-btn vg-btn--primary vg-btn--large" href="#featured">
                        เลือกชมสินค้า
                        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
                    </a>
                    <a class="hero__text-link" href="<?= h($facebookUrl) ?>" target="_blank" rel="noopener noreferrer">ติดตามข่าวสาร <span aria-hidden="true">↗</span></a>
                </div>
                <div class="hero__proof">
                    <span class="hero__proof-mark" aria-hidden="true">V</span>
                    <span>โวคกระบี่ · ห้างของคนกระบี่</span>
                </div>
            </div>
            <div class="hero__visual">
                <img
                    class="hero__image"
                    src="../img/vogue-krabi-background.jpg"
                    alt="ภาพฉลองครบรอบ 33 ปี ห้างโวคกระบี่"
                    fetchpriority="high"
                >
                <div class="hero__image-shade"></div>
                <div class="hero__location"><span class="hero__location-pin" aria-hidden="true">⌖</span> VOGUE KRABI · THAILAND</div>
                <div class="hero__loyalty-card">
                    <span class="loyalty-card__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24"><path d="m12 2 2.3 5.2 5.7.7-4.2 3.9 1.1 5.7-4.9-2.9-5 2.9 1.2-5.7L4 7.9l5.7-.7L12 2Z"/><path d="M6 20h12"/></svg>
                    </span>
                    <span class="loyalty-card__text"><strong>ทุก 25 บาท รับ 1 แต้ม</strong><small>สะสมความสุขได้ทุกวันที่โวค</small></span>
                    <span class="loyalty-card__arrow" aria-hidden="true">↗</span>
                </div>
                <span class="hero__image-caption">A little more VOGUE, in Krabi.</span>
            </div>
        </section>
        <?php endif; ?>

        <?php if ($currentMember !== null && $recommendations !== []): ?>
            <section class="recommendation-section vg-container" aria-labelledby="recommendation-title">
                <div class="section-heading">
                    <div>
                        <p class="eyebrow">PERSONAL PICKS · VOGUE MEMBER</p>
                        <h2 id="recommendation-title">คัดมาให้คุณ <?= h($currentMember['full_name']) ?></h2>
                        <p class="section-heading__description">แนะนำจากหมวดที่คุณสนใจ และสินค้าแนะนำจากสมาชิก</p>
                    </div>
                </div>
                <div class="recommendation-grid">
                    <?php foreach ($recommendations as $recommendation): ?>
                        <article class="recommendation-card">
                            <img src="<?= h($recommendation['image']) ?>" alt="<?= h($recommendation['name']) ?>" loading="lazy">
                            <div>
                                <p><?= h($recommendation['category']) ?> · <?= h($recommendation['brand']) ?></p>
                                <h3><?= h($recommendation['name']) ?></h3>
                                <strong>฿<?= number_format((float) $recommendation['price']) ?></strong>
                                <button class="text-link" type="button" data-recommended-product="<?= (int) $recommendation['id'] ?>">ดูรายละเอียด <span aria-hidden="true">↗</span></button>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <section class="category-section" id="categories" aria-labelledby="category-title">
            <div class="vg-container">
                <div class="section-heading section-heading--compact">
                    <div>
                        <p class="eyebrow">FIND YOUR EVERYDAY FAVOURITES</p>
                        <h2 id="category-title">เลือกชมตามหมวดหมู่</h2>
                    </div>
                    <p class="section-heading__aside">มีครบทั้งของใช้ ของฝาก และไอเดียดี ๆ<br>เลือกสิ่งที่ชอบได้เลย</p>
                </div>
                <div class="category-list">
                    <a class="category-tile category-tile--beauty" href="#featured" data-category-link="ความงาม">
                        <span class="category-tile__art" aria-hidden="true"><span class="category-art__bottle"></span><span class="category-art__leaf"></span></span>
                        <span class="category-tile__label">ความงาม <span aria-hidden="true">↗</span></span>
                    </a>
                    <a class="category-tile category-tile--fashion" href="#featured" data-category-link="แฟชั่น">
                        <span class="category-tile__art" aria-hidden="true"><span class="category-art__bag"></span><span class="category-art__handle"></span></span>
                        <span class="category-tile__label">แฟชั่น <span aria-hidden="true">↗</span></span>
                    </a>
                    <a class="category-tile category-tile--home" href="#featured" data-category-link="บ้านและไลฟ์สไตล์">
                        <span class="category-tile__art" aria-hidden="true"><span class="category-art__vase"></span><span class="category-art__flower"></span></span>
                        <span class="category-tile__label">บ้านและไลฟ์สไตล์ <span aria-hidden="true">↗</span></span>
                    </a>
                    <a class="category-tile category-tile--tech" href="#featured" data-category-link="เครื่องใช้ไฟฟ้า">
                        <span class="category-tile__art" aria-hidden="true"><span class="category-art__device"></span><span class="category-art__device-dot"></span></span>
                        <span class="category-tile__label">เครื่องใช้ไฟฟ้า <span aria-hidden="true">↗</span></span>
                    </a>
                    <a class="category-tile category-tile--market" href="#featured" data-category-link="ซูเปอร์มาร์เก็ต">
                        <span class="category-tile__art" aria-hidden="true"><span class="category-art__fruit"></span><span class="category-art__fruit-leaf"></span></span>
                        <span class="category-tile__label">ซูเปอร์มาร์เก็ต <span aria-hidden="true">↗</span></span>
                    </a>
                </div>
            </div>
        </section>

        <section class="product-section vg-container" id="featured" aria-labelledby="product-title">
            <div class="section-heading">
                <div>
                    <p class="eyebrow">THOUGHTFULLY PICKED FOR YOU</p>
                    <h2 id="product-title">ของน่าแวะชม</h2>
                    <p class="section-heading__description">ไอเท็มดี ๆ ที่เราอยากชวนให้คุณมาค้นพบด้วยตัวเอง</p>
                </div>
                <a class="text-link section-heading__link" href="#visit">ดูสินค้าที่ห้าง <span aria-hidden="true">↗</span></a>
            </div>

            <div class="catalog-toolbar">
                <div class="catalog-toolbar__filters" role="group" aria-label="กรองสินค้าตามหมวดหมู่">
                    <?php foreach ($categories as $index => $category): ?>
                        <button class="filter-chip<?= $index === 0 ? ' is-active' : '' ?>" type="button" data-filter="<?= h($category) ?>" aria-pressed="<?= $index === 0 ? 'true' : 'false' ?>">
                            <?= h($category) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
                <div class="catalog-toolbar__tools">
                    <label class="search-box">
                        <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/></svg>
                        <span class="sr-only">ค้นหาสินค้า</span>
                        <input id="product-search" type="search" placeholder="ค้นหาสินค้า" autocomplete="off">
                        <button class="search-box__clear" type="button" aria-label="ล้างคำค้น" hidden>×</button>
                    </label>
                    <label class="sort-select">
                        <span class="sr-only">เรียงสินค้า</span>
                        <select id="product-sort">
                            <option value="featured">เรียงตามแนะนำ</option>
                            <option value="price-low">ราคาต่ำไปสูง</option>
                            <option value="price-high">ราคาสูงไปต่ำ</option>
                            <option value="points-high">แต้มที่ได้รับมากที่สุด</option>
                        </select>
                    </label>
                </div>
            </div>

            <p class="catalog-count" id="catalog-count" aria-live="polite"></p>
            <div class="product-grid" id="product-grid">
                <?php foreach ($products as $product): ?>
                    <?php $points = (int) floor((float) $product['price'] / 25); ?>
                    <article
                        class="vg-product-card"
                        data-product-card
                        data-product-id="<?= (int) $product['id'] ?>"
                        data-name="<?= h($product['name']) ?>"
                        data-brand="<?= h($product['brand']) ?>"
                        data-category="<?= h($product['category']) ?>"
                        data-description="<?= h($product['description']) ?>"
                        data-price="<?= $product['price'] ?>"
                        data-points="<?= $points ?>"
                    >
                        <div class="vg-product-card__media">
                            <img src="<?= h($product['image']) ?>" alt="<?= h($product['name']) ?>" loading="lazy">
                            <?php if ($product['badge'] !== ''): ?>
                                <span class="product-badge"><?= h($product['badge']) ?></span>
                            <?php endif; ?>
                            <span class="product-card__view" aria-hidden="true">ดูรายละเอียด <span>↗</span></span>
                        </div>
                        <div class="vg-product-card__body">
                            <p class="vg-product-card__brand"><?= h($product['brand']) ?></p>
                            <h3><?= h($product['name']) ?></h3>
                            <p class="vg-product-card__category"><?= h($product['category']) ?></p>
                            <div class="vg-product-card__bottom">
                                <span class="vg-product-card__price">฿<?= number_format((float) $product['price']) ?></span>
                                <span class="vg-points-chip">ได้ <?= number_format($points) ?> แต้ม</span>
                            </div>
                            <button
                                class="product-detail-button"
                                type="button"
                                data-product-detail
                                data-description="<?= h($product['description']) ?>"
                                data-image="<?= h($product['image']) ?>"
                                data-alt="<?= h($product['name']) ?>"
                                aria-label="ดูรายละเอียด <?= h($product['name']) ?>"
                            >ดูรายละเอียด <span aria-hidden="true">↗</span></button>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <div class="vg-empty" id="product-empty" hidden>
                <span class="vg-empty__mark" aria-hidden="true">⌕</span>
                <h3>ไม่พบสินค้าที่ตรงกับคำค้น</h3>
                <p>ลองใช้คำที่สั้นลง ตรวจการสะกด หรือเลือกดูตามหมวดหมู่</p>
                <button class="vg-btn vg-btn--ghost" id="clear-filters" type="button">ล้างตัวกรอง</button>
            </div>
            <p class="demo-note"><span aria-hidden="true">ⓘ</span> รายการสินค้า ราคา และแต้มบนหน้านี้เป็นข้อมูลตัวอย่าง กรุณาตรวจสอบข้อมูลจริงที่ห้างก่อนเข้ารับบริการ</p>
        </section>

        <section class="loyalty-section" id="rewards" aria-labelledby="rewards-title">
            <div class="vg-container loyalty-layout">
                <div class="loyalty-copy">
                    <p class="eyebrow eyebrow--light">A LITTLE THANK YOU, FOR EVERY VISIT</p>
                    <h2 id="rewards-title">ทุกการแวะมา<br>มีความหมายมากขึ้น</h2>
                    <p>สะสมแต้มจากการซื้อสินค้า แล้วเลือกของรางวัลที่ใช่สำหรับคุณ</p>
                    <div class="loyalty-rate">
                        <span class="loyalty-rate__number">25<span>฿</span></span>
                        <span class="loyalty-rate__equals" aria-hidden="true">=</span>
                        <span class="loyalty-rate__number">1<span>แต้ม</span></span>
                        <span class="loyalty-rate__caption">คิดจากยอดซื้อสุทธิ<br>ปัดเศษลง</span>
                    </div>
                    <a class="vg-btn vg-btn--gold vg-btn--large" href="#reward-list">เลือกดูของรางวัล <span aria-hidden="true">↘</span></a>
                </div>
                <div class="loyalty-visual" aria-hidden="true">
                    <div class="loyalty-visual__sun"></div>
                    <div class="loyalty-visual__ring"></div>
                    <div class="loyalty-visual__card">
                        <span class="loyalty-visual__wordmark">VOGUE<span>.</span></span>
                        <span class="loyalty-visual__card-caption">A LITTLE MORE REWARDING</span>
                        <span class="loyalty-visual__card-star">✳</span>
                        <span class="loyalty-visual__card-footer">KRABI · MEMBER PRIVILEGES</span>
                    </div>
                    <span class="loyalty-visual__flower loyalty-visual__flower--one">✳</span>
                    <span class="loyalty-visual__flower loyalty-visual__flower--two">✳</span>
                </div>
            </div>
        </section>

        <section class="rewards-section vg-container" id="reward-list" aria-labelledby="reward-list-title">
            <div class="section-heading">
                <div>
                    <p class="eyebrow">A LITTLE SOMETHING FOR YOU</p>
                    <h2 id="reward-list-title">ของรางวัลแลกแต้ม</h2>
                    <p class="section-heading__description">เลือกของรางวัลที่สนใจ ส่งคำขอแลกแต้ม แล้วรอเจ้าหน้าที่ตรวจสอบ</p>
                </div>
                <span class="reward-section__badge"><span aria-hidden="true">✦</span> สิทธิพิเศษสำหรับสมาชิก</span>
            </div>
            <div class="reward-grid">
                <?php foreach ($rewards as $reward): ?>
                    <article class="vg-reward-card vg-reward-card--<?= h($reward['tone']) ?>" style="--reward-style-background: <?= h($reward['background_color']) ?>;">
                        <div class="reward-art" aria-hidden="true">
                            <?php if (str_contains($reward['name'], 'คูปอง')): ?>
                                <span class="reward-art__coupon"><span>VOGUE</span><strong>฿<?= str_contains($reward['name'], '300') ? '300' : '100' ?></strong><small>REWARD COUPON</small></span>
                            <?php else: ?>
                                <span class="reward-art__cup"><span class="reward-art__cup-lid"></span><span class="reward-art__cup-logo">V.</span><span class="reward-art__cup-handle"></span></span>
                            <?php endif; ?>
                        </div>
                        <div class="reward-card__content">
                            <p class="reward-card__eyebrow">VOGUE MEMBER REWARD</p>
                            <h3><?= h($reward['name']) ?></h3>
                            <p><?= h($reward['detail']) ?></p>
                            <div class="reward-card__footer">
                                <span class="reward-card__points"><strong><?= number_format((int) $reward['points']) ?></strong> แต้ม</span>
                                <?php if ($currentMember !== null && ($reward['available_quantity'] === null || (int) $reward['available_quantity'] > 0)): ?>
                                    <button
                                        class="vg-btn vg-btn--dark reward-request-button"
                                        type="button"
                                        data-open-redemption
                                        data-reward-id="<?= (int) $reward['id'] ?>"
                                        data-reward-name="<?= h($reward['name']) ?>"
                                        data-reward-points="<?= (int) $reward['points'] ?>"
                                    >แลกแต้ม <span aria-hidden="true">↗</span></button>
                                <?php elseif ($currentMember === null): ?>
                                    <a class="vg-btn vg-btn--dark reward-request-button" href="<?= h(app_url('login.php')) ?>">เข้าสู่ระบบเพื่อแลก <span aria-hidden="true">↗</span></a>
                                <?php else: ?>
                                    <button class="vg-btn vg-btn--dark reward-request-button" type="button" disabled>ของรางวัลหมดชั่วคราว</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <p class="reward-disclaimer">ส่งคำขอแลกได้เมื่อเข้าสู่ระบบ ระบบจะกันแต้มไว้ระหว่างรอ Admin อนุมัติ และรับของรางวัลที่เคาน์เตอร์บริการลูกค้า ชั้น 1 รายการและจำนวนคงเหลือขึ้นอยู่กับข้อมูลจริง</p>
        </section>

        <section class="visit-section" id="visit" aria-labelledby="visit-title">
            <div class="vg-container visit-layout">
                <div class="visit-copy">
                    <p class="eyebrow">COME SAY HELLO</p>
                    <h2 id="visit-title">แล้วพบกัน<br>ที่โวค กระบี่</h2>
                    <p>แวะมาเลือกชมสินค้าและสัมผัสบรรยากาศด้วยตัวเอง เรารอให้คุณมาเจอสิ่งที่ชอบ</p>
                    <a class="vg-btn vg-btn--primary vg-btn--large" href="<?= h($facebookUrl) ?>" target="_blank" rel="noopener noreferrer">
                        ติดต่อโวค กระบี่
                        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M7 17 17 7M7 7h10v10"/></svg>
                    </a>
                </div>
                <div class="visit-details">
                    <div class="visit-detail">
                        <span class="visit-detail__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                        </span>
                        <div><h3>ที่อยู่</h3><p>76/1 ถนนมหาราช ตำบลปากน้ำ<br>อำเภอเมืองกระบี่ จังหวัดกระบี่ 81000</p></div>
                    </div>
                    <div class="visit-detail">
                        <span class="visit-detail__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                        </span>
                        <div><h3>เวลาเปิดให้บริการ</h3><p>เปิดทุกวัน เวลา 10:00–21:00 น.</p></div>
                    </div>
                    <div class="visit-details__note"><span aria-hidden="true">✦</span> แวะมาใช้เวลาสบาย ๆ ในแบบของคุณ</div>
                </div>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="vg-container footer__main">
            <a class="brand brand--footer" href="#top" aria-label="VOGUE Krabi กลับสู่หน้าแรก">
                <span class="brand__word">VOGUE<span class="brand__dot">.</span></span>
                <span class="brand__caption">DEPARTMENT STORE <span>KRABI</span></span>
            </a>
            <p>ห้างสรรพสินค้าโวค กระบี่<br>ความสุขของทุกวัน อยู่ใกล้กว่าที่คิด</p>
            <div class="footer__links">
                <a href="#featured">เลือกชมสินค้า</a>
                <a href="#rewards">แต้มสะสม</a>
                <a href="<?= h($facebookUrl) ?>" target="_blank" rel="noopener noreferrer">Facebook โวค กระบี่ ↗</a>
            </div>
        </div>
        <div class="vg-container footer__bottom">
            <span>© <?= date('Y') ?> VOGUE KRABI</span>
            <span>แลกแต้มได้เมื่อเข้าสู่ระบบและรอการอนุมัติจากเจ้าหน้าที่</span>
        </div>
    </footer>

    <dialog class="vg-dialog" id="product-dialog" aria-labelledby="product-dialog-title">
        <form method="dialog"><button class="dialog-close" aria-label="ปิดรายละเอียด">×</button></form>
        <div class="product-dialog__layout">
            <img class="product-dialog__image" id="detail-image" alt="">
            <div class="product-dialog__copy">
                <p class="eyebrow">VOGUE KRABI · PRODUCT</p>
                <p class="product-dialog__brand" id="detail-brand"></p>
                <h2 id="product-dialog-title"></h2>
                <p class="product-dialog__description" id="detail-description"></p>
                <div class="product-dialog__meta"><span id="detail-price"></span><span id="detail-points"></span></div>
                <p class="product-dialog__note">สินค้านี้จำหน่ายที่ห้างสรรพสินค้าโวค กระบี่ ไม่มีการสั่งซื้อผ่านเว็บไซต์</p>
                <a class="vg-btn vg-btn--primary" href="#visit" id="product-dialog-visit">สอบถามที่ห้าง <span aria-hidden="true">↗</span></a>
            </div>
        </div>
    </dialog>

    <?php if ($currentMember !== null): ?>
    <dialog class="vg-dialog vg-dialog--reward" id="redemption-dialog" aria-labelledby="redemption-dialog-title">
        <form method="dialog"><button class="dialog-close" aria-label="ปิดหน้าต่าง">×</button></form>
        <div class="reward-dialog__mark" aria-hidden="true">✦</div>
        <p class="eyebrow">VOGUE MEMBER REWARD</p>
        <h2 id="redemption-dialog-title">ยืนยันส่งคำขอแลกแต้ม</h2>
        <p class="reward-dialog__intro">คำขอจะรอเจ้าหน้าที่ตรวจสอบและกันแต้มไว้ก่อน เมื่ออนุมัติแล้วนำรหัสรับของรางวัลไปติดต่อที่เคาน์เตอร์บริการลูกค้า ชั้น 1</p>
        <div class="reward-dialog__summary">
            <span>ของรางวัล</span><strong id="redemption-dialog-name"></strong>
            <span>แต้มที่ใช้แลก</span><strong><span id="reward-dialog-points"></span> แต้ม</strong>
            <span>แต้มที่ใช้ได้ตอนนี้</span><strong><?= number_format((int) floor($memberPoints['available'])) ?> แต้ม</strong>
        </div>
        <form method="post" action="<?= h(app_url('redeem.php')) ?>" class="redemption-confirm-form">
            <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
            <input type="hidden" name="reward_id" id="redemption-reward-id" value="">
            <input type="hidden" name="request_token" value="">
            <p class="reward-dialog__notice">แต้มจะถูกกันไว้จนกว่าเจ้าหน้าที่จะอนุมัติหรือปฏิเสธคำขอ</p>
            <div class="reward-dialog__actions">
                <button class="vg-btn vg-btn--ghost" type="button" data-close-redemption>กลับไปเลือก</button>
                <button class="vg-btn vg-btn--primary" type="submit">ยืนยันส่งคำขอ</button>
            </div>
        </form>
    </dialog>
    <?php endif; ?>

    <script src="js/app.js?v=homepage-slides-20261118" defer></script>
</body>
</html>
