CREATE DATABASE IF NOT EXISTS `vogueKrabi_recommendation`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `vogueKrabi_recommendation`;

CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug` VARCHAR(80) NOT NULL,
    `name` VARCHAR(120) NOT NULL,
    `sort_order` INT NOT NULL DEFAULT 0,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_categories_slug` (`slug`),
    KEY `idx_categories_active_order` (`active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `homepage_slides` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `post_url` VARCHAR(1000) NOT NULL,
    `image_url` VARCHAR(2048) NOT NULL,
    `caption` VARCHAR(320) NOT NULL,
    `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_homepage_slides_active_order` (`active`, `sort_order`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `products` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(180) NOT NULL,
    `brand` VARCHAR(120) NOT NULL,
    `category_id` INT UNSIGNED NOT NULL,
    `price` DECIMAL(10,2) UNSIGNED NOT NULL,
    `badge` VARCHAR(60) NULL,
    `image_url` VARCHAR(1000) NOT NULL,
    `description` TEXT NOT NULL,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_products_active_category_order` (`active`, `category_id`, `sort_order`),
    CONSTRAINT `fk_products_category`
        FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reward_styles` (
    `slug` VARCHAR(32) NOT NULL,
    `name` VARCHAR(80) NOT NULL,
    `background_color` CHAR(7) NOT NULL,
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`slug`),
    UNIQUE KEY `uq_reward_styles_name` (`name`),
    KEY `idx_reward_styles_order` (`sort_order`, `name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `reward_styles` (`slug`, `name`, `background_color`, `sort_order`) VALUES
    ('rose', 'Rose', '#FDF1F2', 1),
    ('sand', 'Sand', '#FBF5E3', 2),
    ('olive', 'Olive', '#F3F0EC', 3);

CREATE TABLE IF NOT EXISTS `rewards` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(180) NOT NULL,
    `points_required` INT UNSIGNED NOT NULL,
    `detail` TEXT NOT NULL,
    `tone` VARCHAR(32) NOT NULL DEFAULT 'sand',
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_rewards_active_order` (`active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `rewards`
    MODIFY COLUMN `tone` VARCHAR(32) NOT NULL DEFAULT 'sand';

INSERT IGNORE INTO `categories` (`id`, `slug`, `name`, `sort_order`) VALUES
    (1, 'supermarket', 'ซูเปอร์มาร์เก็ต', 1),
    (2, 'beauty', 'ความงาม', 2),
    (3, 'fashion', 'แฟชั่น', 3),
    (4, 'home-lifestyle', 'บ้านและไลฟ์สไตล์', 4),
    (5, 'electronics', 'เครื่องใช้ไฟฟ้า', 5);

INSERT IGNORE INTO `products`
    (`id`, `name`, `brand`, `category_id`, `price`, `badge`, `image_url`, `description`, `sort_order`)
VALUES
    (1, 'กระเป๋าสะพาย Everyday', 'VOGUE SELECT', 3, 1290.00, 'มาใหม่', 'https://images.unsplash.com/photo-1548036328-c9fa89d128fa?auto=format&fit=crop&w=720&q=85', 'กระเป๋าดีไซน์เรียบ ใช้ได้ทุกวัน จุของจำเป็นได้ครบ', 1),
    (2, 'เซ็ตบำรุงผิว Daily Glow', 'BEAUTY PICKS', 2, 890.00, 'คัดสรรพิเศษ', 'https://images.unsplash.com/photo-1556228578-0d85b1a4d571?auto=format&fit=crop&w=720&q=85', 'ดูแลผิวในทุกวันด้วยผลิตภัณฑ์บำรุงผิวที่เลือกมาให้', 2),
    (3, 'หูฟังไร้สาย Sound Move', 'TECH & MORE', 5, 1590.00, NULL, 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?auto=format&fit=crop&w=720&q=85', 'ฟังเพลงและพอดแคสต์ได้สะดวกในทุกช่วงเวลา', 3),
    (4, 'แก้วเก็บอุณหภูมิ Daily Cup', 'VOGUE HOME', 4, 490.00, 'ยอดนิยม', 'https://images.unsplash.com/photo-1602143407151-7111542de6e8?auto=format&fit=crop&w=720&q=85', 'แก้วพกพาดีไซน์มินิมอล เหมาะกับวันที่ต้องเดินทาง', 4),
    (5, 'รองเท้าผ้าใบ Everyday Walk', 'VOGUE SELECT', 3, 1790.00, NULL, 'https://images.unsplash.com/photo-1542291026-7eec264c27ff?auto=format&fit=crop&w=720&q=85', 'รองเท้าสวมใส่สบาย สำหรับวันทำงานและวันพักผ่อน', 5),
    (6, 'น้ำหอมกลิ่น Coastal Bloom', 'BEAUTY PICKS', 2, 1190.00, NULL, 'https://images.unsplash.com/photo-1594035910387-fea47794261f?auto=format&fit=crop&w=720&q=85', 'กลิ่นหอมสดชื่นที่ได้แรงบันดาลใจจากวันสบายริมทะเล', 6),
    (7, 'ชุดจานเซรามิก Sunday Table', 'VOGUE HOME', 4, 750.00, NULL, 'https://images.unsplash.com/photo-1490312278390-ab64016e0aa9?auto=format&fit=crop&w=720&q=85', 'เติมบรรยากาศอบอุ่นให้ทุกมื้ออาหารที่บ้าน', 7),
    (8, 'ชุดของว่าง Krabi Snack Box', 'VOGUE MARKET', 1, 350.00, 'แนะนำ', 'https://images.unsplash.com/photo-1547592180-85f173990554?auto=format&fit=crop&w=720&q=85', 'รวมของว่างหลากรส สำหรับแบ่งปันในวันพิเศษ', 8);

INSERT IGNORE INTO `rewards`
    (`id`, `name`, `points_required`, `detail`, `tone`, `sort_order`)
VALUES
    (1, 'คูปองส่วนลด 100 บาท', 1000, 'ใช้เป็นส่วนลดตามเงื่อนไขที่ห้างกำหนด', 'rose', 1),
    (2, 'แก้วเก็บอุณหภูมิ', 2500, 'ของรางวัลสำหรับพกพาในทุกวัน', 'sand', 2),
    (3, 'คูปองส่วนลด 300 บาท', 3000, 'ใช้เป็นส่วนลดตามเงื่อนไขที่ห้างกำหนด', 'olive', 3);

CREATE TABLE IF NOT EXISTS `admin_users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(80) NOT NULL,
    `display_name` VARCHAR(160) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `last_login_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_admin_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `members` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `member_code` VARCHAR(32) NOT NULL,
    `full_name` VARCHAR(200) NOT NULL,
    `phone` VARCHAR(24) NOT NULL,
    `carry_forward_points` DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0,
    `total_sales` DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0,
    `qualifying_sales` DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0,
    `period_points` DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0,
    `pos_points_spent` DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0,
    `points_balance` DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0,
    `password_hash` VARCHAR(255) NULL,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `imported_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_members_member_code` (`member_code`),
    KEY `idx_members_phone` (`phone`),
    KEY `idx_members_name` (`full_name`),
    KEY `idx_members_active` (`active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `login_attempts` (
    `scope` ENUM('member', 'admin') NOT NULL,
    `identifier_hash` CHAR(64) NOT NULL,
    `failed_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `locked_until` DATETIME NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`scope`, `identifier_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `member_activation_codes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `member_id` INT UNSIGNED NOT NULL,
    `code_hash` CHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL,
    `created_by` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_member_activation_code_hash` (`code_hash`),
    KEY `idx_member_activation_member_expiry` (`member_id`, `expires_at`, `used_at`),
    CONSTRAINT `fk_activation_member`
        FOREIGN KEY (`member_id`) REFERENCES `members` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_activation_admin`
        FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `member_import_batches` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `source_filename` VARCHAR(255) NOT NULL,
    `imported_by` INT UNSIGNED NOT NULL,
    `total_rows` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `updated_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `skipped_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `pos_includes_web_redemptions` TINYINT(1) NOT NULL DEFAULT 0,
    `imported_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_member_imports_date` (`imported_at`),
    CONSTRAINT `fk_member_import_admin`
        FOREIGN KEY (`imported_by`) REFERENCES `admin_users` (`id`)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_views` (
    `member_id` INT UNSIGNED NOT NULL,
    `product_id` INT UNSIGNED NOT NULL,
    `view_count` INT UNSIGNED NOT NULL DEFAULT 1,
    `last_viewed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`member_id`, `product_id`),
    KEY `idx_product_views_product_member` (`product_id`, `member_id`),
    CONSTRAINT `fk_product_views_member`
        FOREIGN KEY (`member_id`) REFERENCES `members` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_product_views_product`
        FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reward_inventory` (
    `reward_id` INT UNSIGNED NOT NULL,
    `available_quantity` INT UNSIGNED NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`reward_id`),
    CONSTRAINT `fk_reward_inventory_reward`
        FOREIGN KEY (`reward_id`) REFERENCES `rewards` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `redemption_requests` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `public_code` VARCHAR(24) NOT NULL,
    `request_token` CHAR(64) NOT NULL,
    `member_id` INT UNSIGNED NOT NULL,
    `reward_id` INT UNSIGNED NOT NULL,
    `points_required` INT UNSIGNED NOT NULL,
    `status` ENUM('pending', 'approved', 'rejected', 'fulfilled', 'cancelled') NOT NULL DEFAULT 'pending',
    `synced_to_pos` TINYINT(1) NOT NULL DEFAULT 0,
    `reviewed_by` INT UNSIGNED NULL,
    `admin_note` VARCHAR(500) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `approved_at` DATETIME NULL,
    `fulfilled_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_redemption_public_code` (`public_code`),
    UNIQUE KEY `uq_redemption_request_token` (`request_token`),
    KEY `idx_redemptions_member_status` (`member_id`, `status`, `synced_to_pos`),
    KEY `idx_redemptions_admin_queue` (`status`, `created_at`),
    CONSTRAINT `fk_redemptions_member`
        FOREIGN KEY (`member_id`) REFERENCES `members` (`id`)
        ON DELETE RESTRICT,
    CONSTRAINT `fk_redemptions_reward`
        FOREIGN KEY (`reward_id`) REFERENCES `rewards` (`id`)
        ON DELETE RESTRICT,
    CONSTRAINT `fk_redemptions_admin`
        FOREIGN KEY (`reviewed_by`) REFERENCES `admin_users` (`id`)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `reward_inventory` (`reward_id`, `available_quantity`) VALUES
    (1, 50),
    (2, 20),
    (3, 30);
