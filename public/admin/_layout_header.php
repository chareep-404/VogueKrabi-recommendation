<?php
declare(strict_types=1);
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($pageTitle) ?> — VOGUE Krabi Admin</title>
    <link rel="stylesheet" href="../css/tokens.css">
    <link rel="stylesheet" href="../css/components.css">
    <link rel="stylesheet" href="../css/pages.css">
    <link rel="stylesheet" href="../css/accounts.css">
    <link rel="stylesheet" href="../css/admin-theme.css?v=homepage-slides-20261118-4">
</head>
<body class="admin-dashboard">
    <a class="admin-skip-link" href="#admin-main">ข้ามไปยังเนื้อหา</a>
    <div class="admin-layout">
        <aside class="admin-sidebar">
            <a class="admin-brand" href="<?= h(app_url('admin/index.php')) ?>">
                <span class="admin-brand__mark" aria-hidden="true">V</span>
                <span><strong>VOGUE KRABI</strong><small>ADMIN CONSOLE</small></span>
            </a>
            <p class="admin-nav-label">เมนูหลัก</p>
            <nav class="admin-nav" aria-label="เมนูผู้ดูแลระบบ">
                <a class="<?= $adminPage === 'dashboard' ? 'is-active' : '' ?>" href="<?= h(app_url('admin/index.php')) ?>"<?= $adminPage === 'dashboard' ? ' aria-current="page"' : '' ?>><span class="admin-nav__icon" aria-hidden="true">⌂</span>Dashboard</a>
                <a href="<?= h(app_url('admin/index.php')) ?>#redemptions"><span class="admin-nav__icon" aria-hidden="true">◇</span>คำขอแลกของรางวัล</a>
                <a class="<?= $adminPage === 'import' ? 'is-active' : '' ?>" href="<?= h(app_url('admin/import.php')) ?>"<?= $adminPage === 'import' ? ' aria-current="page"' : '' ?>><span class="admin-nav__icon" aria-hidden="true">⇧</span>นำเข้าข้อมูล POS</a>
                <a href="<?= h(app_url('admin/index.php')) ?>#members"><span class="admin-nav__icon" aria-hidden="true">♙</span>สมาชิกและรหัสเปิดบัญชี</a>
                <a class="<?= $adminPage === 'slides' ? 'is-active' : '' ?>" href="<?= h(app_url('admin/slides.php')) ?>"<?= $adminPage === 'slides' ? ' aria-current="page"' : '' ?>><span class="admin-nav__icon" aria-hidden="true">▣</span>สไลด์หน้าแรก</a>
                <a class="<?= $adminPage === 'catalog' ? 'is-active' : '' ?>" href="<?= h(app_url('admin/catalog.php')) ?>"<?= $adminPage === 'catalog' ? ' aria-current="page"' : '' ?>><span class="admin-nav__icon" aria-hidden="true">▦</span>สินค้าและของรางวัล</a>
                <a class="<?= $adminPage === 'accounts' ? 'is-active' : '' ?>" href="<?= h(app_url('admin/accounts.php')) ?>"<?= $adminPage === 'accounts' ? ' aria-current="page"' : '' ?>><span class="admin-nav__icon" aria-hidden="true">♙</span>บัญชีและรหัสผ่าน</a>
            </nav>
            <div class="admin-sidebar__bottom">
                <p class="admin-nav-label">บัญชีผู้ดูแล</p>
                <p class="admin-sidebar__user"><?= h($admin['display_name']) ?></p>
                <a class="admin-sidebar__site" href="<?= h(app_url()) ?>">↗ ดูหน้าเว็บไซต์</a>
                <form method="post" action="<?= h(app_url('admin/logout.php')) ?>">
                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                    <button class="admin-logout" type="submit">ออกจากระบบ</button>
                </form>
            </div>
        </aside>
        <div class="admin-content">
            <header class="admin-topbar">
                <span>VOGUE KRABI <span aria-hidden="true">/</span> ADMIN</span>
                <span class="admin-topbar__user"><?= h($admin['display_name']) ?><span class="admin-avatar" aria-hidden="true">V</span></span>
            </header>
            <main id="admin-main" class="admin-main">
                <?php app_render_flash($flash); ?>
                <section class="admin-page-heading">
                    <div>
                        <p class="admin-kicker"><?= h($pageKicker) ?></p>
                        <h1><?= h($pageHeading) ?></h1>
                        <p><?= h($pageDescription) ?></p>
                    </div>
                </section>
