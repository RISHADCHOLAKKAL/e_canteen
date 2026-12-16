-- ============================================================================
-- AI-POWERED E-CANTEEN MANAGEMENT SYSTEM (CONSOLIDATED 17-TABLE SCHEMA)
-- ============================================================================
-- Combines ecanteen_schema.sql + upgrade_tables_service_mode.sql +
-- upgrade_to_30_tables_5nf.sql into a single clean 17-table schema while
-- preserving 100% of features, relationships, and seed data.
--
-- CONSOLIDATED 17 TABLES:
--   1.  users                   (merged: users + roles)
--   2.  categories              (menu categories)
--   3.  food_items              (menu dishes, prices, stock, specials, ratings)
--   4.  ingredients             (raw ingredients, stock & expiry)
--   5.  food_ingredients        (dish-to-ingredient recipe mapping)
--   6.  inventory_transactions  (merged: inventory_transactions + wastage_records)
--   7.  canteen_tables          (dining tables & QR codes)
--   8.  orders                  (merged: orders + payments + order_status_history)
--   9.  order_items             (order line items & price snapshots)
--   10. coupons                 (promo & student/staff discount coupons)
--   11. combo_offers            (merged: combo_offers + combo_items via items_json)
--   12. favorites               (student/staff favorite dishes)
--   13. complaints              (merged: complaints + feedback + reviews)
--   14. notifications           (merged: notifications + audit_logs)
--   15. system_settings         (merged: system_settings + service_settings + weekly_menu)
--   16. ml_models               (merged: ml_models + ml_training_history)
--   17. ai_insights             (merged: demand_forecasts + sales_forecasts +
--                                        ai_recommendations + market_basket_rules)
--
-- DEMO CREDENTIALS (also available via Quick Fill on login.php):
--   Admin   : admin@ecanteen.edu          / Admin@123
--   Kitchen : ravi.kitchen@ecanteen.edu   / Kitchen@123
--             (also suresh.kitchen@, anita.kitchen@, mani.kitchen@ecanteen.edu)
--   Student : anu.student@ecanteen.edu    / Student@123
--             (also karthik.student@, priya.student@, nikhil.student@ecanteen.edu)
--   Staff   : meera.staff@ecanteen.edu    / Staff@123
--   Guest   : Enter any visitor name on the Guest tab (no password required)
--
-- Optional 45-Day Historical & ML Seeder:
--   php sql/seed_historical_data.php
-- ============================================================================

SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';
START TRANSACTION;
SET time_zone = '+05:30';
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `ecanteen` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `ecanteen`;

-- Drop legacy 30-table / partial tables cleanly before creating the 17 tables
DROP TABLE IF EXISTS
  `ai_recommendations`, `audit_logs`, `combo_items`, `demand_forecasts`,
  `inventory_logs`, `market_basket_rules`, `ml_training_history`,
  `order_status_history`, `payments`, `reviews`, `roles`,
  `sales_forecasts`, `service_settings`, `wastage_records`, `weekly_menu`,
  `ai_insights`, `ml_models`, `system_settings`, `notifications`,
  `complaints`, `favorites`, `combo_offers`, `coupons`, `order_items`,
  `orders`, `canteen_tables`, `inventory_transactions`, `food_ingredients`,
  `ingredients`, `food_items`, `categories`, `users`;

-- ----------------------------------------------------------------------------
-- 1. users (includes role_slug merged from roles)
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_slug` ENUM('student_staff','guest','kitchen','admin') NOT NULL DEFAULT 'student_staff',
  `user_type` ENUM('student','staff','guest','kitchen','admin') NOT NULL DEFAULT 'student',
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `password_hash` VARCHAR(255) DEFAULT NULL,
  `college_id` VARCHAR(50) DEFAULT NULL,
  `college_id_verified` TINYINT(1) NOT NULL DEFAULT 0,
  `phone` VARCHAR(20) DEFAULT NULL,
  `department` VARCHAR(100) DEFAULT NULL,
  `dietary_preference` ENUM('all','veg','non_veg','vegan') NOT NULL DEFAULT 'all',
  `spice_preference` ENUM('mild','medium','spicy') NOT NULL DEFAULT 'medium',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `is_flagged` TINYINT(1) NOT NULL DEFAULT 0,
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_users_email` (`email`),
  UNIQUE KEY `uk_users_college_id` (`college_id`),
  KEY `idx_users_role` (`role_slug`),
  KEY `idx_users_type` (`user_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. categories
-- ----------------------------------------------------------------------------
CREATE TABLE `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `parent_id` INT UNSIGNED DEFAULT NULL,
  `name` VARCHAR(80) NOT NULL,
  `slug` VARCHAR(80) NOT NULL,
  `icon` VARCHAR(64) DEFAULT 'bi-grid',
  `description` VARCHAR(255) DEFAULT NULL,
  `display_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cat_slug` (`slug`),
  KEY `idx_cat_parent` (`parent_id`),
  CONSTRAINT `fk_cat_parent` FOREIGN KEY (`parent_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. food_items
-- ----------------------------------------------------------------------------
CREATE TABLE `food_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NOT NULL,
  `subcategory` VARCHAR(80) DEFAULT NULL,
  `name` VARCHAR(120) NOT NULL,
  `slug` VARCHAR(130) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `image_path` VARCHAR(255) NOT NULL DEFAULT 'assets/images/food/default.svg',
  `normal_price` DECIMAL(10,2) NOT NULL,
  `student_price` DECIMAL(10,2) NOT NULL,
  `stock_qty` INT NOT NULL DEFAULT 0,
  `min_stock_alert` INT NOT NULL DEFAULT 5,
  `prep_time_min` INT NOT NULL DEFAULT 5,
  `complexity_score` TINYINT UNSIGNED NOT NULL DEFAULT 2 COMMENT '1=Quick, 2=Normal, 3=Complex',
  `is_veg` TINYINT(1) NOT NULL DEFAULT 1,
  `season_tag` ENUM('all','summer','winter','monsoon','exam') NOT NULL DEFAULT 'all',
  `available_from` TIME DEFAULT '07:30:00',
  `available_to` TIME DEFAULT '19:30:00',
  `is_available` TINYINT(1) NOT NULL DEFAULT 1,
  `is_todays_special` TINYINT(1) NOT NULL DEFAULT 0,
  `is_weekly_special` TINYINT(1) NOT NULL DEFAULT 0,
  `is_bestseller` TINYINT(1) NOT NULL DEFAULT 0,
  `popularity_score` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
  `avg_rating` DECIMAL(3,2) NOT NULL DEFAULT 0.00,
  `rating_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_food_slug` (`slug`),
  KEY `idx_food_cat` (`category_id`),
  KEY `idx_food_avail` (`is_available`,`stock_qty`),
  KEY `idx_food_special` (`is_todays_special`),
  CONSTRAINT `fk_food_cat` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. ingredients
-- ----------------------------------------------------------------------------
CREATE TABLE `ingredients` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `unit` ENUM('g','kg','ml','l','pcs') NOT NULL DEFAULT 'g',
  `cost_per_unit` DECIMAL(10,4) NOT NULL DEFAULT 0.0000,
  `min_stock_level` DECIMAL(12,2) NOT NULL DEFAULT 100.00,
  `current_stock` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `expiry_date` DATE DEFAULT NULL,
  `last_restocked_at` DATETIME DEFAULT NULL,
  `expiry_alert_days` INT NOT NULL DEFAULT 5,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ingredient_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. food_ingredients
-- ----------------------------------------------------------------------------
CREATE TABLE `food_ingredients` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `food_item_id` INT UNSIGNED NOT NULL,
  `ingredient_id` INT UNSIGNED NOT NULL,
  `quantity_required` DECIMAL(10,2) NOT NULL COMMENT 'In ingredient base unit',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_food_ing` (`food_item_id`,`ingredient_id`),
  KEY `idx_fi_ing` (`ingredient_id`),
  CONSTRAINT `fk_fi_food` FOREIGN KEY (`food_item_id`) REFERENCES `food_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fi_ing` FOREIGN KEY (`ingredient_id`) REFERENCES `ingredients` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. inventory_transactions (includes daily food wastage merged from wastage_records)
-- ----------------------------------------------------------------------------
CREATE TABLE `inventory_transactions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ingredient_id` INT UNSIGNED DEFAULT NULL,
  `food_item_id` INT UNSIGNED DEFAULT NULL,
  `record_date` DATE DEFAULT NULL,
  `transaction_type` ENUM('stock_in','stock_out','order_deduction','wastage','adjustment','expired','daily_wastage') NOT NULL,
  `quantity_change` DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Positive for in, negative for out',
  `balance_after` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `prepared_qty` INT UNSIGNED DEFAULT NULL,
  `sold_qty` INT UNSIGNED DEFAULT NULL,
  `unsold_qty` INT UNSIGNED DEFAULT NULL,
  `wastage_pct` DECIMAL(5,2) DEFAULT NULL,
  `estimated_loss` DECIMAL(10,2) DEFAULT NULL,
  `reference_type` VARCHAR(40) DEFAULT NULL COMMENT 'order, purchase, manual, wastage',
  `reference_id` BIGINT UNSIGNED DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_inv_waste_date_food` (`record_date`, `food_item_id`),
  KEY `idx_inv_tx_ing` (`ingredient_id`,`created_at`),
  KEY `idx_inv_tx_food` (`food_item_id`,`record_date`),
  KEY `idx_inv_tx_type` (`transaction_type`),
  KEY `fk_inv_tx_user` (`created_by`),
  CONSTRAINT `fk_inv_tx_ing` FOREIGN KEY (`ingredient_id`) REFERENCES `ingredients` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_inv_tx_food` FOREIGN KEY (`food_item_id`) REFERENCES `food_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_inv_tx_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. canteen_tables
-- ----------------------------------------------------------------------------
CREATE TABLE `canteen_tables` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `table_number` VARCHAR(20) NOT NULL,
  `capacity` TINYINT UNSIGNED NOT NULL DEFAULT 4,
  `qr_code` VARCHAR(64) NOT NULL,
  `status` ENUM('available','occupied','disabled') NOT NULL DEFAULT 'available',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ct_table_number` (`table_number`),
  UNIQUE KEY `uk_ct_qr_code` (`qr_code`),
  KEY `idx_ct_status` (`status`,`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. orders (includes payments & status_history_json)
-- ----------------------------------------------------------------------------
CREATE TABLE `orders` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_code` VARCHAR(24) NOT NULL COMMENT 'e.g. #EC1024',
  `user_id` INT UNSIGNED DEFAULT NULL,
  `guest_name` VARCHAR(100) DEFAULT NULL,
  `customer_role` ENUM('student','staff','guest') NOT NULL DEFAULT 'student',
  `service_mode` ENUM('table_service','self_service') NOT NULL DEFAULT 'self_service',
  `table_id` INT UNSIGNED DEFAULT NULL,
  `coupon_id` INT UNSIGNED DEFAULT NULL,
  `idempotency_key` VARCHAR(64) DEFAULT NULL,
  `subtotal_normal` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `role_discount_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `combo_discount_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `coupon_discount_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `tax_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `total_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `payment_status` ENUM('pending','paid','failed','refund_requested','refunded') NOT NULL DEFAULT 'pending',
  `payment_method` ENUM('upi_demo','card_demo','wallet_demo','cash_counter') NOT NULL DEFAULT 'upi_demo',
  `is_demo_mode` TINYINT(1) NOT NULL DEFAULT 1,
  `transaction_ref` VARCHAR(80) DEFAULT NULL,
  `gateway_payload` TEXT DEFAULT NULL,
  `paid_at` DATETIME DEFAULT NULL,
  `refund_reason` VARCHAR(255) DEFAULT NULL,
  `refund_ref` VARCHAR(80) DEFAULT NULL,
  `refunded_at` DATETIME DEFAULT NULL,
  `order_status` ENUM('pending','confirmed','accepted','preparing','ready','served','collected','cancelled','rejected','refund_requested','refunded') NOT NULL DEFAULT 'pending',
  `service_status` ENUM('pending','preparing','ready','served','collected','cancelled') NOT NULL DEFAULT 'pending',
  `status_history_json` LONGTEXT DEFAULT NULL,
  `collection_token` VARCHAR(16) DEFAULT NULL,
  `token_verified_at` DATETIME DEFAULT NULL,
  `estimated_prep_min` INT DEFAULT NULL,
  `actual_prep_min` INT DEFAULT NULL,
  `prep_queue_depth` INT UNSIGNED NOT NULL DEFAULT 0,
  `prep_staff_count` INT UNSIGNED NOT NULL DEFAULT 4,
  `kitchen_staff_id` INT UNSIGNED DEFAULT NULL,
  `counter_number` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `priority_level` ENUM('normal','high') NOT NULL DEFAULT 'normal',
  `cancellation_reason` VARCHAR(255) DEFAULT NULL,
  `rejection_reason` VARCHAR(255) DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `accepted_at` DATETIME DEFAULT NULL,
  `preparing_at` DATETIME DEFAULT NULL,
  `ready_at` DATETIME DEFAULT NULL,
  `collected_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_order_code` (`order_code`),
  UNIQUE KEY `uk_order_idempotency` (`idempotency_key`),
  UNIQUE KEY `uk_orders_txref` (`transaction_ref`),
  KEY `idx_orders_user` (`user_id`,`created_at`),
  KEY `idx_orders_status` (`order_status`,`created_at`),
  KEY `idx_orders_payment` (`payment_status`),
  KEY `idx_orders_token` (`collection_token`),
  KEY `idx_orders_kitchen` (`kitchen_staff_id`),
  KEY `idx_orders_table_service` (`table_id`,`service_mode`,`order_status`),
  CONSTRAINT `fk_orders_kitchen` FOREIGN KEY (`kitchen_staff_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_orders_table` FOREIGN KEY (`table_id`) REFERENCES `canteen_tables` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. order_items
-- ----------------------------------------------------------------------------
CREATE TABLE `order_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` BIGINT UNSIGNED NOT NULL,
  `food_item_id` INT UNSIGNED NOT NULL,
  `variant_id` INT UNSIGNED DEFAULT NULL,
  `item_name` VARCHAR(120) NOT NULL COMMENT 'Historical snapshot',
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `original_unit_price` DECIMAL(10,2) NOT NULL,
  `discount_unit_price` DECIMAL(10,2) NOT NULL,
  `final_unit_price` DECIMAL(10,2) NOT NULL,
  `line_total` DECIMAL(10,2) NOT NULL,
  `combo_id` INT UNSIGNED DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_oi_order` (`order_id`),
  KEY `idx_oi_food` (`food_item_id`),
  CONSTRAINT `fk_oi_food` FOREIGN KEY (`food_item_id`) REFERENCES `food_items` (`id`),
  CONSTRAINT `fk_oi_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. coupons
-- ----------------------------------------------------------------------------
CREATE TABLE `coupons` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(40) NOT NULL,
  `title` VARCHAR(100) NOT NULL,
  `discount_type` ENUM('flat','percent') NOT NULL DEFAULT 'flat',
  `discount_value` DECIMAL(10,2) NOT NULL,
  `min_order_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `max_discount` DECIMAL(10,2) DEFAULT NULL,
  `student_only` TINYINT(1) NOT NULL DEFAULT 1,
  `usage_limit` INT UNSIGNED DEFAULT NULL,
  `used_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `valid_from` DATETIME NOT NULL,
  `valid_to` DATETIME NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_coupon_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. combo_offers (includes items_json merged from combo_items)
-- ----------------------------------------------------------------------------
CREATE TABLE `combo_offers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `items_json` TEXT NOT NULL COMMENT 'JSON array of {food_item_id, quantity}',
  `original_total` DECIMAL(10,2) NOT NULL,
  `combo_price` DECIMAL(10,2) NOT NULL,
  `discount_amount` DECIMAL(10,2) NOT NULL,
  `source` ENUM('admin','ai_apriori') NOT NULL DEFAULT 'admin',
  `support_pct` DECIMAL(6,2) DEFAULT NULL,
  `confidence_pct` DECIMAL(6,2) DEFAULT NULL,
  `lift_score` DECIMAL(6,2) DEFAULT NULL,
  `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `approved_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_combo_status` (`status`,`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. favorites
-- ----------------------------------------------------------------------------
CREATE TABLE `favorites` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `food_item_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_fav_user_food` (`user_id`,`food_item_id`),
  KEY `fk_fav_food` (`food_item_id`),
  CONSTRAINT `fk_fav_food` FOREIGN KEY (`food_item_id`) REFERENCES `food_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fav_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 13. complaints (includes complaints + feedback + dish reviews)
-- ----------------------------------------------------------------------------
CREATE TABLE `complaints` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `guest_name` VARCHAR(100) DEFAULT NULL,
  `order_id` BIGINT UNSIGNED DEFAULT NULL,
  `food_item_id` INT UNSIGNED DEFAULT NULL,
  `entry_type` ENUM('complaint','feedback','review') NOT NULL DEFAULT 'complaint',
  `category` ENUM('food_quality','hygiene','delay','billing_refund','staff_behavior','app_issue','service','other') NOT NULL DEFAULT 'other',
  `subject` VARCHAR(150) NOT NULL,
  `description` TEXT NOT NULL,
  `rating` TINYINT UNSIGNED DEFAULT NULL,
  `is_approved` TINYINT(1) NOT NULL DEFAULT 1,
  `status` ENUM('open','in_review','resolved','closed') NOT NULL DEFAULT 'open',
  `admin_response` TEXT DEFAULT NULL,
  `responded_by` INT UNSIGNED DEFAULT NULL,
  `responded_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_comp_status` (`entry_type`,`status`,`created_at`),
  KEY `idx_comp_food` (`food_item_id`,`is_approved`,`created_at`),
  KEY `fk_comp_user` (`user_id`),
  KEY `fk_comp_order` (`order_id`),
  CONSTRAINT `fk_comp_food` FOREIGN KEY (`food_item_id`) REFERENCES `food_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_comp_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_comp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 14. notifications (includes notifications + audit_logs)
-- ----------------------------------------------------------------------------
CREATE TABLE `notifications` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `record_kind` ENUM('notification','audit') NOT NULL DEFAULT 'notification',
  `user_id` INT UNSIGNED DEFAULT NULL COMMENT 'NULL = role broadcast',
  `target_role` VARCHAR(32) DEFAULT NULL COMMENT 'all,student,staff,guest,kitchen,admin or role_slug',
  `type` VARCHAR(40) NOT NULL DEFAULT 'system',
  `title` VARCHAR(140) NOT NULL,
  `message` TEXT NOT NULL,
  `link_url` VARCHAR(255) DEFAULT NULL,
  `entity_type` VARCHAR(60) DEFAULT NULL,
  `entity_id` BIGINT UNSIGNED DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notif_user` (`record_kind`,`user_id`,`is_read`,`created_at`),
  KEY `idx_notif_role` (`record_kind`,`target_role`,`is_read`,`created_at`),
  KEY `idx_notif_audit` (`record_kind`,`title`,`created_at`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 15. system_settings (includes general settings, service_mode & weekly_menu)
-- ----------------------------------------------------------------------------
CREATE TABLE `system_settings` (
  `setting_key` VARCHAR(80) NOT NULL,
  `setting_value` TEXT NOT NULL,
  `setting_group` VARCHAR(40) NOT NULL DEFAULT 'general',
  `description` VARCHAR(255) DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`),
  KEY `idx_settings_group` (`setting_group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 16. ml_models (includes latest metrics & training_history_json)
-- ----------------------------------------------------------------------------
CREATE TABLE `ml_models` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `model_key` VARCHAR(64) NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `algorithm` VARCHAR(120) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `version` VARCHAR(24) NOT NULL DEFAULT '1.0.0',
  `min_records_required` INT UNSIGNED NOT NULL DEFAULT 30,
  `current_records_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `records_used` INT UNSIGNED NOT NULL DEFAULT 0,
  `train_rows` INT UNSIGNED NOT NULL DEFAULT 0,
  `test_rows` INT UNSIGNED NOT NULL DEFAULT 0,
  `duration_ms` INT UNSIGNED NOT NULL DEFAULT 0,
  `mae` DECIMAL(12,4) DEFAULT NULL,
  `rmse` DECIMAL(12,4) DEFAULT NULL,
  `r2_score` DECIMAL(8,4) DEFAULT NULL,
  `precision_score` DECIMAL(6,4) DEFAULT NULL,
  `recall_score` DECIMAL(6,4) DEFAULT NULL,
  `f1_score` DECIMAL(6,4) DEFAULT NULL,
  `accuracy_pct` DECIMAL(6,2) DEFAULT NULL,
  `is_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `status` ENUM('not_trained','insufficient_data','ready','training','error') NOT NULL DEFAULT 'not_trained',
  `last_trained_at` DATETIME DEFAULT NULL,
  `params_json` LONGTEXT DEFAULT NULL,
  `training_history_json` LONGTEXT DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ml_model_key` (`model_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 17. ai_insights (unified: demand_forecasts, sales_forecasts, recommendations, market_basket)
-- ----------------------------------------------------------------------------
CREATE TABLE `ai_insights` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `insight_type` ENUM('demand_forecast','sales_forecast','recommendation','market_basket') NOT NULL,
  `model_id` INT UNSIGNED DEFAULT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `food_item_id` INT UNSIGNED DEFAULT NULL,
  `related_food_id` INT UNSIGNED DEFAULT NULL,
  `forecast_date` DATE DEFAULT NULL,
  `sub_type` VARCHAR(40) DEFAULT NULL,
  `score` DECIMAL(8,4) DEFAULT NULL,
  `pred_qty` INT UNSIGNED DEFAULT NULL,
  `pred_7d_qty` INT UNSIGNED DEFAULT NULL,
  `pred_30d_qty` INT UNSIGNED DEFAULT NULL,
  `pred_revenue` DECIMAL(12,2) DEFAULT NULL,
  `pred_7d_revenue` DECIMAL(12,2) DEFAULT NULL,
  `pred_30d_revenue` DECIMAL(12,2) DEFAULT NULL,
  `demand_tier` ENUM('high','medium','low') DEFAULT NULL,
  `recommended_prep_qty` INT UNSIGNED DEFAULT NULL,
  `predicted_wastage_pct` DECIMAL(5,2) DEFAULT NULL,
  `peak_hour_window` VARCHAR(40) DEFAULT NULL,
  `pair_count` INT UNSIGNED DEFAULT NULL,
  `support` DECIMAL(6,4) DEFAULT NULL,
  `confidence` DECIMAL(6,4) DEFAULT NULL,
  `lift` DECIMAL(8,4) DEFAULT NULL,
  `suggested_combo_price` DECIMAL(10,2) DEFAULT NULL,
  `suggested_discount` DECIMAL(10,2) DEFAULT NULL,
  `admin_status` ENUM('pending','approved','rejected') DEFAULT 'pending',
  `combo_offer_id` INT UNSIGNED DEFAULT NULL,
  `note` VARCHAR(180) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ai_demand` (`insight_type`, `food_item_id`, `forecast_date`),
  UNIQUE KEY `uk_ai_basket` (`insight_type`, `food_item_id`, `related_food_id`),
  KEY `idx_ai_user` (`insight_type`, `user_id`, `sub_type`, `score`),
  KEY `idx_ai_date` (`insight_type`, `forecast_date`),
  CONSTRAINT `fk_ai_model` FOREIGN KEY (`model_id`) REFERENCES `ml_models` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ai_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ai_food` FOREIGN KEY (`food_item_id`) REFERENCES `food_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ai_rel_food` FOREIGN KEY (`related_food_id`) REFERENCES `food_items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- INITIAL SEED DATA (100% PRESERVED FROM ORIGINAL 30-TABLE SCHEMA)
-- ============================================================================

INSERT INTO `users` (`id`, `role_slug`, `user_type`, `name`, `email`, `password_hash`, `college_id`, `college_id_verified`, `phone`, `department`, `dietary_preference`, `spice_preference`, `is_active`) VALUES
(1,  'admin',         'admin',   'Dr. Arjun Menon', 'admin@ecanteen.edu',          '$2y$10$ejOzHkEim/aN0oqZwzPDnee8hPr2VRMXqNcEunFNbiXLC1ezQgdH6', 'ADM-001',  1, '9847001001', 'Administration',        'all', 'medium', 1),
(2,  'kitchen',       'kitchen', 'Ravi Kumar',      'ravi.kitchen@ecanteen.edu',   '$2y$10$ME5IEuIEGQbN8/a9wijGe.hSJh1bfTCsGT06qm/FMmO0.JS.m64/C', 'KIT-101',  1, '9847002001', 'Main Kitchen Counter 1','all', 'medium', 1),
(3,  'kitchen',       'kitchen', 'Suresh Nair',     'suresh.kitchen@ecanteen.edu', '$2y$10$ME5IEuIEGQbN8/a9wijGe.hSJh1bfTCsGT06qm/FMmO0.JS.m64/C', 'KIT-102',  1, '9847002002', 'Main Kitchen Counter 2','all', 'medium', 1),
(4,  'kitchen',       'kitchen', 'Anita Devi',      'anita.kitchen@ecanteen.edu',  '$2y$10$ME5IEuIEGQbN8/a9wijGe.hSJh1bfTCsGT06qm/FMmO0.JS.m64/C', 'KIT-103',  1, '9847002003', 'Beverages & Snacks',    'all', 'medium', 1),
(5,  'kitchen',       'kitchen', 'Mani Raj',        'mani.kitchen@ecanteen.edu',   '$2y$10$ME5IEuIEGQbN8/a9wijGe.hSJh1bfTCsGT06qm/FMmO0.JS.m64/C', 'KIT-104',  1, '9847002004', 'Express Counter',       'all', 'medium', 1),
(6,  'student_staff', 'student', 'Anu Krishna',     'anu.student@ecanteen.edu',    '$2y$10$zvCUU27Z2FHYhZOJMgFcw.0zzx2BhLhzsLrpQv3TenyT86OwVu5rq', 'BCA24015', 1, '9895112233', 'BCA Final Year',        'veg', 'medium', 1),
(7,  'student_staff', 'staff',   'Meera Thomas',    'meera.staff@ecanteen.edu',    '$2y$10$lBioEHo0i0L2my..VtuJX.wXl1gYsx.CwjhAS0CWvOOTJtYFtOxwy', 'STF-204',  1, '9895112244', 'Computer Science Dept', 'all', 'mild',   1),
(8,  'student_staff', 'student', 'Karthik Varma',   'karthik.student@ecanteen.edu','$2y$10$zvCUU27Z2FHYhZOJMgFcw.0zzx2BhLhzsLrpQv3TenyT86OwVu5rq', 'BCA24022', 1, '9895112255', 'BCA Final Year',        'all', 'spicy',  1),
(9,  'student_staff', 'student', 'Priya Lakshmi',   'priya.student@ecanteen.edu',  '$2y$10$zvCUU27Z2FHYhZOJMgFcw.0zzx2BhLhzsLrpQv3TenyT86OwVu5rq', 'BCOM2508', 1, '9895112266', 'Commerce',              'veg', 'medium', 1),
(10, 'student_staff', 'student', 'Nikhil Mathew',   'nikhil.student@ecanteen.edu', '$2y$10$zvCUU27Z2FHYhZOJMgFcw.0zzx2BhLhzsLrpQv3TenyT86OwVu5rq', 'MCA2510',  0, '9895112277', 'MCA',                   'all', 'medium', 1);

INSERT INTO `categories` (`id`, `name`, `slug`, `icon`, `description`, `display_order`, `is_active`) VALUES
(1, 'Meals',    'meals',    'bi-egg-fried', 'Wholesome campus lunches, biriyanis & rice platters', 1, 1),
(2, 'Snacks',   'snacks',   'bi-cup-hot',   'Freshly made dosas, parottas, cutlets & crispy snacks', 2, 1),
(3, 'Drinks',   'drinks',   'bi-cup-straw', 'Hot tea, filter coffee, fresh juices & coolers', 3, 1),
(4, 'Desserts', 'desserts', 'bi-cake2',     'Sweet treats, gulab jamun, payasam & bakery bites', 4, 1);

INSERT INTO `food_items` (`id`, `category_id`, `subcategory`, `name`, `slug`, `description`, `image_path`, `normal_price`, `student_price`, `stock_qty`, `min_stock_alert`, `prep_time_min`, `complexity_score`, `is_veg`, `season_tag`, `is_available`, `is_todays_special`, `is_weekly_special`, `is_bestseller`, `popularity_score`, `avg_rating`, `rating_count`) VALUES
(1,  1, 'Thali',           'Veg Meals',         'veg-meals',         'Steamed Kerala rice served with sambar, avial, thoran, pickle, papadam & curd.', 'assets/images/food/veg_meals.svg',        60.00, 50.00, 35, 8,  5, 2, 1, 'all',     1, 1, 1, 1, 95.00, 4.80, 42),
(2,  2, 'South Indian',    'Masala Dosa',       'masala-dosa',       'Crispy golden fermented crepe stuffed with spiced potato masala, sambar & coconut chutney.', 'assets/images/food/masala_dosa.svg',      35.00, 30.00, 28, 6,  6, 2, 1, 'all',     1, 0, 0, 1, 98.00, 4.90, 56),
(3,  2, 'Breads & Curry',  'Parotta & Curry',   'parotta-curry',     'Two flaky layered Malabar parottas paired with rich vegetable kurma curry.', 'assets/images/food/parotta_curry.svg',    45.00, 40.00, 22, 5,  6, 2, 1, 'all',     1, 0, 0, 1, 86.00, 4.65, 31),
(4,  3, 'Hot Beverages',   'Tea',               'tea',               'Freshly brewed aromatic campus masala chai with cardamom and milk.', 'assets/images/food/tea.svg',              12.00, 10.00, 60, 12, 2, 1, 1, 'winter',  1, 0, 0, 1, 99.00, 4.85, 78),
(5,  2, 'Crispy Bites',    'Samosa',            'samosa',            'Crispy golden pastry triangles filled with spiced potatoes & green peas.', 'assets/images/food/samosa.svg',           15.00, 12.00, 40, 10, 2, 1, 1, 'winter',  1, 0, 0, 1, 92.00, 4.70, 48),
(6,  3, 'Fresh Juices',    'Lime Juice',        'lime-juice',        'Chilled refreshing fresh-squeezed lime cooler with a hint of mint.', 'assets/images/food/lime_juice.svg',       20.00, 15.00, 25, 6,  2, 1, 1, 'summer',  1, 0, 0, 0, 74.00, 4.55, 24),
(7,  1, 'Biriyani',        'Chicken Biriyani',  'chicken-biriyani',  'Fragrant basmati rice slow-cooked with marinated chicken, saffron & whole spices, served with raita.', 'assets/images/food/chicken_biriyani.svg', 95.00, 80.00, 20, 5,  8, 3, 0, 'all',     1, 0, 1, 1, 94.00, 4.88, 39),
(8,  1, 'Thali',           'Fish Curry Meals',  'fish-curry-meals',  'Traditional coastal rice meals with spicy tangy fish curry, stir-fry & papadam.', 'assets/images/food/fish_meals.svg',       85.00, 72.00, 18, 5,  7, 3, 0, 'monsoon', 1, 0, 1, 0, 79.00, 4.60, 19),
(9,  1, 'Indo-Chinese',    'Veg Fried Rice',    'veg-fried-rice',    'Wok-tossed basmati rice with crunchy garden vegetables, soy & spring onions.', 'assets/images/food/veg_fried_rice.svg',   65.00, 55.00, 24, 6,  7, 2, 1, 'all',     1, 0, 1, 0, 82.00, 4.50, 27),
(10, 1, 'Biriyani',        'Veg Biriyani',      'veg-biriyani',      'Aromatic spiced vegetable dum biriyani garnished with fried onions, served with raita.', 'assets/images/food/veg_biriyani.svg',     75.00, 62.00, 20, 5,  7, 3, 1, 'all',     1, 0, 1, 0, 80.00, 4.58, 22),
(11, 1, 'Indo-Chinese',    'Veg Noodles',       'veg-noodles',       'Stir-fried Hakka noodles loaded with bell peppers, cabbage, carrots & chili-garlic sauce.', 'assets/images/food/noodles.svg',          65.00, 55.00, 22, 5,  7, 2, 1, 'exam',    1, 0, 1, 0, 81.00, 4.52, 21),
(12, 2, 'Crispy Bites',    'Veg Cutlet',        'veg-cutlet',        'Breadcrumb-crusted mixed vegetable and beetroot patties served with tomato ketchup.', 'assets/images/food/veg_cutlet.svg',       18.00, 15.00, 30, 8,  3, 1, 1, 'winter',  1, 0, 0, 0, 70.00, 4.40, 18),
(13, 3, 'Soups & Hot',     'Hot Veg Soup',      'hot-veg-soup',      'Warm comforting sweet corn & mixed vegetable broth with freshly cracked pepper.', 'assets/images/food/veg_soup.svg',         30.00, 25.00, 20, 5,  4, 1, 1, 'winter',  1, 0, 0, 0, 76.00, 4.65, 16),
(14, 4, 'Sweets & Bakery', 'Chocolate Brownie', 'chocolate-brownie', 'Rich warm cocoa fudge brownie baked fresh for campus dessert cravings.', 'assets/images/food/brownie.svg',          35.00, 28.00, 18, 5,  2, 1, 1, 'exam',    1, 0, 0, 1, 88.00, 4.82, 29),
(15, 3, 'Cold Beverages',  'Cold Coffee',       'cold-coffee',       'Creamy iced espresso shake topped with cocoa dust — favorite during exam prep.', 'assets/images/food/cold_coffee.svg',      40.00, 32.00, 24, 6,  3, 1, 1, 'exam',    1, 0, 0, 1, 89.00, 4.78, 33);

INSERT INTO `ingredients` (`id`, `name`, `unit`, `cost_per_unit`, `min_stock_level`, `expiry_alert_days`, `current_stock`, `expiry_date`, `last_restocked_at`) VALUES
(1,  'Basmati & Matta Rice',   'g',   0.0650, 5000.00, 30, 25000.00, DATE_ADD(CURDATE(), INTERVAL 60 DAY),  NOW()),
(2,  'Fresh Mixed Vegetables', 'g',   0.0500, 3000.00, 3,  12000.00, DATE_ADD(CURDATE(), INTERVAL 4 DAY),   NOW()),
(3,  'Sunflower Cooking Oil',  'ml',  0.1400, 1500.00, 60, 8000.00,  DATE_ADD(CURDATE(), INTERVAL 90 DAY),  NOW()),
(4,  'Dosa Batter',            'ml',  0.0450, 2000.00, 2,  9000.00,  DATE_ADD(CURDATE(), INTERVAL 2 DAY),   NOW()),
(5,  'Wheat Flour / Maida',    'g',   0.0400, 2500.00, 30, 10000.00, DATE_ADD(CURDATE(), INTERVAL 45 DAY),  NOW()),
(6,  'Assam Tea Powder',       'g',   0.3500, 400.00,  90, 1800.00,  DATE_ADD(CURDATE(), INTERVAL 120 DAY), NOW()),
(7,  'Fresh Milk',             'ml',  0.0600, 2000.00, 2,  4500.00,  DATE_ADD(CURDATE(), INTERVAL 2 DAY),   NOW()),
(8,  'Sugar',                  'g',   0.0450, 1500.00, 90, 6000.00,  DATE_ADD(CURDATE(), INTERVAL 120 DAY), NOW()),
(9,  'Fresh Chicken',          'g',   0.2400, 1500.00, 2,  4200.00,  DATE_ADD(CURDATE(), INTERVAL 3 DAY),   NOW()),
(10, 'Fresh Fish',             'g',   0.2800, 1000.00, 2,  900.00,   DATE_ADD(CURDATE(), INTERVAL 2 DAY),   NOW()),
(11, 'Fresh Limes',            'pcs', 4.0000, 25.00,   4,  18.00,    DATE_ADD(CURDATE(), INTERVAL 5 DAY),   NOW()),
(12, 'Hakka Noodles Pack',     'g',   0.0800, 1200.00, 45, 4000.00,  DATE_ADD(CURDATE(), INTERVAL 60 DAY),  NOW()),
(13, 'Potato & Onion Masala',  'g',   0.0400, 2000.00, 5,  7500.00,  DATE_ADD(CURDATE(), INTERVAL 5 DAY),   NOW()),
(14, 'Coffee Powder & Cocoa',  'g',   0.5500, 300.00,  60, 240.00,   DATE_ADD(CURDATE(), INTERVAL 45 DAY),  NOW());

INSERT INTO `food_ingredients` (`food_item_id`, `ingredient_id`, `quantity_required`) VALUES
(1, 1, 100.00), (1, 2, 50.00),  (1, 3, 10.00),
(2, 4, 150.00), (2, 13, 60.00), (2, 3, 8.00),
(3, 5, 120.00), (3, 2, 60.00),  (3, 3, 15.00),
(4, 6, 4.00),   (4, 7, 80.00),  (4, 8, 10.00),
(5, 5, 45.00),  (5, 13, 50.00), (5, 3, 12.00),
(6, 11, 1.00),  (6, 8, 15.00),
(7, 1, 160.00), (7, 9, 140.00), (7, 3, 18.00),
(8, 1, 120.00), (8, 10, 120.00),(8, 3, 15.00),
(9, 1, 130.00), (9, 2, 70.00),  (9, 3, 12.00),
(10, 1, 150.00),(10, 2, 80.00), (10, 3, 15.00),
(11, 12, 120.00),(11, 2, 60.00),(11, 3, 12.00),
(12, 2, 40.00), (12, 13, 45.00),(12, 3, 10.00),
(13, 2, 65.00),
(14, 5, 40.00), (14, 8, 25.00), (14, 14, 15.00),
(15, 7, 150.00),(15, 8, 15.00), (15, 14, 8.00);

INSERT INTO `coupons` (`code`, `title`, `discount_type`, `discount_value`, `min_order_amount`, `max_discount`, `student_only`, `usage_limit`, `valid_from`, `valid_to`, `is_active`) VALUES
('CAMPUS10', 'Student Campus Saver Rs.10 Off', 'flat',    10.00, 50.00,  10.00, 1, 500,  DATE_SUB(NOW(), INTERVAL 30 DAY), DATE_ADD(NOW(), INTERVAL 90 DAY),  1),
('FRESH15',  '15% Off on Orders Above Rs.100', 'percent', 15.00, 100.00, 30.00, 1, 300,  DATE_SUB(NOW(), INTERVAL 15 DAY), DATE_ADD(NOW(), INTERVAL 60 DAY),  1),
('WELCOME5', 'Flat Rs.5 Off For Everyone',     'flat',    5.00,  30.00,  5.00,  0, 1000, DATE_SUB(NOW(), INTERVAL 30 DAY), DATE_ADD(NOW(), INTERVAL 180 DAY), 1);

INSERT INTO `combo_offers` (`id`, `name`, `description`, `items_json`, `original_total`, `combo_price`, `discount_amount`, `source`, `support_pct`, `confidence_pct`, `lift_score`, `status`, `is_active`, `approved_by`) VALUES
(1, 'Tea + Samosa', 'Classic evening campus combo — Hot Masala Tea paired with crispy Samosa.', '[{"food_item_id":4,"quantity":1},{"food_item_id":5,"quantity":1}]', 22.00, 17.00, 5.00, 'admin', 28.50, 68.00, 2.15, 'approved', 1, 1),
(2, 'Dosa + Tea',   'Quick breakfast combo — Crispy Masala Dosa with hot campus Tea.',         '[{"food_item_id":2,"quantity":1},{"food_item_id":4,"quantity":1}]', 40.00, 35.00, 5.00, 'admin', 22.00, 58.00, 1.85, 'approved', 1, 1);

INSERT INTO `favorites` (`user_id`, `food_item_id`) VALUES
(6, 1), (6, 2), (6, 4), (7, 1), (7, 4), (8, 7), (8, 2);

INSERT INTO `canteen_tables` (`id`, `table_number`, `capacity`, `qr_code`, `status`, `is_active`) VALUES
(1, 'T01', 2, 'TBL-T01-9A4F2C1E', 'available', 1),
(2, 'T02', 4, 'TBL-T02-7B8D3E2A', 'available', 1),
(3, 'T03', 4, 'TBL-T03-5C1E6A9B', 'available', 1),
(4, 'T04', 4, 'TBL-T04-3D2F8B4C', 'available', 1),
(5, 'T05', 6, 'TBL-T05-6E9A1C7D', 'available', 1),
(6, 'T06', 4, 'TBL-T06-2F4B7D8E', 'available', 1),
(7, 'T07', 2, 'TBL-T07-8A3C5E1F', 'available', 1),
(8, 'T08', 6, 'TBL-T08-4B7D9F2A', 'disabled',  0);

INSERT INTO `ml_models` (`id`, `model_key`, `name`, `algorithm`, `description`, `version`, `min_records_required`, `is_enabled`, `status`) VALUES
(1, 'demand_prediction',    'Food Demand Prediction',      'Ridge Regression + Day-of-Week & Seasonal Time-Series',        'Predicts tomorrow, 7-day, and 30-day item demand using historical orders, weekday, month, and seasonal features.', '1.0.0', 30, 1, 'not_trained'),
(2, 'food_recommendation',  'Food Recommendation Engine',  'Hybrid Item-Item Collaborative Filtering + Content-Based Scoring', 'Recommends foods using user purchase history, item co-occurrence cosine similarity, dietary preference, and current season.', '1.0.0', 20, 1, 'not_trained'),
(3, 'market_basket',        'Market Basket Analysis',      'Apriori Association Rule Mining (Support, Confidence, Lift)',  'Discovers frequently co-ordered food pairs and generates combo discount proposals for admin approval.', '1.0.0', 25, 1, 'not_trained'),
(4, 'wastage_prediction',   'Food Wastage Prediction',     'Linear Regression + Unsold Ratio Forecasting',                 'Analyzes prepared vs sold vs unsold quantities and seasonal trends to predict wastage risk and recommend prep quantities.', '1.0.0', 20, 1, 'not_trained'),
(5, 'prep_time_prediction', 'Preparation Time Prediction', 'Multivariate Linear Regression (OLS)',                         'Estimates preparation minutes from item count, total quantity, complexity score, live kitchen queue depth, and staff count.', '1.0.0', 25, 1, 'not_trained'),
(7, 'sales_forecasting',    'Sales & Revenue Forecasting', 'Trend + Day-of-Week Seasonal Linear Forecasting',              'Forecasts tomorrow, 7-day, and 30-day revenue, order count, peak hours, and top-selling item.', '1.0.0', 14, 1, 'not_trained');

INSERT INTO `system_settings` (`setting_key`, `setting_value`, `setting_group`, `description`) VALUES
('canteen_name',            'ECanteen Smart Campus Kitchen', 'general',     'Display name of the college canteen'),
('canteen_tagline',         'Order Smart. Eat Fresh.',       'general',     'Hero tagline shown on login and customer portal'),
('currency_symbol',         'Rs.',                           'general',     'Currency prefix used across menus and receipts'),
('tax_rate_percent',        '0',                             'billing',     'Optional GST/tax percentage applied at checkout (0 for subsidized campus canteen)'),
('demo_payment_mode',       '1',                             'payment',     'Always keep 1 for academic demo payment mode'),
('auto_deduct_ingredients', '1',                             'inventory',   'Automatically deduct mapped ingredients on confirmed order'),
('auto_sold_out',           '1',                             'inventory',   'Automatically mark items sold out when stock reaches 0'),
('auto_retrain_ml',         '1',                             'ml',          'Allow scheduled cron retraining of enabled ML models'),
('current_season',          'winter',                        'ml',          'Active campus season (winter, summer, monsoon, exam)'),
('canteen_open_time',       '08:00',                         'general',     'Opening time'),
('canteen_close_time',      '19:30',                         'general',     'Closing time'),
('service_mode',            'self_service',                  'service',     'Active service mode: table_service, self_service, or both'),
('weekly_Monday',           '1',                             'weekly_menu', 'Classic Kerala Veg Meals Monday'),
('weekly_Tuesday',          '7',                             'weekly_menu', 'Tuesday Chicken Biriyani Special'),
('weekly_Wednesday',        '8',                             'weekly_menu', 'Midweek Coastal Fish Curry Meals'),
('weekly_Thursday',         '9',                             'weekly_menu', 'Indo-Chinese Veg Fried Rice Thursday'),
('weekly_Friday',           '10',                            'weekly_menu', 'Friday Aromatic Veg Dum Biriyani'),
('weekly_Saturday',         '11',                            'weekly_menu', 'Weekend Noodles & Snacks Special'),
('weekly_Sunday',           '1',                             'weekly_menu', 'Sunday Light Canteen Menu');

SET FOREIGN_KEY_CHECKS = 1;
COMMIT;
