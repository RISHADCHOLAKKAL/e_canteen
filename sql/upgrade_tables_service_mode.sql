-- ============================================================================
-- SAFE SCHEMA UPGRADE: TABLE MANAGEMENT, ADMIN SERVICE MODE & CLEANUP
-- Preserves all existing historical orders, users, menu & inventory records
-- ============================================================================

USE `ecanteen`;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Create canteen_tables
CREATE TABLE IF NOT EXISTS `canteen_tables` (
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
  KEY `idx_ct_status` (`status`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed initial canteen tables (T01..T08) idempotently
INSERT IGNORE INTO `canteen_tables` (`id`, `table_number`, `capacity`, `qr_code`, `status`, `is_active`) VALUES
(1, 'T01', 2, 'TBL-T01-9A4F2C1E', 'available', 1),
(2, 'T02', 4, 'TBL-T02-7B8D3E2A', 'available', 1),
(3, 'T03', 4, 'TBL-T03-5C1E6A9B', 'available', 1),
(4, 'T04', 4, 'TBL-T04-3D2F8B4C', 'available', 1),
(5, 'T05', 6, 'TBL-T05-6E9A1C7D', 'available', 1),
(6, 'T06', 4, 'TBL-T06-2F4B7D8E', 'available', 1),
(7, 'T07', 2, 'TBL-T07-8A3C5E1F', 'available', 1),
(8, 'T08', 6, 'TBL-T08-4B7D9F2A', 'disabled', 0);

-- 2. Create service_settings
CREATE TABLE IF NOT EXISTS `service_settings` (
  `id` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `service_mode` ENUM('table_service','self_service') NOT NULL DEFAULT 'self_service',
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `service_settings` (`id`, `service_mode`) VALUES (1, 'self_service');

-- 3. Safely extend orders table with service_mode, table_id, service_status & 'served' order_status
ALTER TABLE `orders`
  MODIFY COLUMN `order_status` ENUM('pending','confirmed','accepted','preparing','ready','served','collected','cancelled','rejected','refund_requested','refunded') NOT NULL DEFAULT 'pending';

-- Add columns if missing (MariaDB 10.4 supports ADD COLUMN IF NOT EXISTS)
ALTER TABLE `orders`
  ADD COLUMN IF NOT EXISTS `service_mode` ENUM('table_service','self_service') NOT NULL DEFAULT 'self_service' AFTER `customer_role`,
  ADD COLUMN IF NOT EXISTS `table_id` INT UNSIGNED NULL DEFAULT NULL AFTER `service_mode`,
  ADD COLUMN IF NOT EXISTS `service_status` ENUM('pending','preparing','ready','served','collected','cancelled') NOT NULL DEFAULT 'pending' AFTER `order_status`;

-- Add index and foreign key safely
ALTER TABLE `orders`
  ADD INDEX IF NOT EXISTS `idx_orders_table_service` (`table_id`, `service_mode`, `order_status`);

-- Drop existing fk if re-running, then add clean FK
SET @fk_exists := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA='ecanteen' AND TABLE_NAME='orders' AND CONSTRAINT_NAME='fk_orders_table');
SET @sql_fk := IF(@fk_exists = 0, 'ALTER TABLE `orders` ADD CONSTRAINT `fk_orders_table` FOREIGN KEY (`table_id`) REFERENCES `canteen_tables`(`id`) ON DELETE SET NULL ON UPDATE CASCADE', 'SELECT 1');
PREPARE stmt_fk FROM @sql_fk;
EXECUTE stmt_fk;
DEALLOCATE PREPARE stmt_fk;

-- Sync service_status on existing historical orders without altering historical order amounts or statuses
UPDATE `orders` SET `service_status` = CASE
  WHEN `order_status` = 'collected' THEN 'collected'
  WHEN `order_status` = 'served' THEN 'served'
  WHEN `order_status` = 'ready' THEN 'ready'
  WHEN `order_status` IN ('accepted','preparing') THEN 'preparing'
  WHEN `order_status` IN ('cancelled','rejected','refunded') THEN 'cancelled'
  ELSE 'pending'
END;

-- 4. Clean up unnecessary bloat tables & overcomplicated ML/setting entries
DROP TABLE IF EXISTS `customer_activity`;
DROP TABLE IF EXISTS `loyalty_points`;
DROP TABLE IF EXISTS `support_tickets`;
DROP TABLE IF EXISTS `anomaly_alerts`;

DELETE FROM `ml_models` WHERE `model_key` IN ('customer_behavior', 'anomaly_detection');
DELETE FROM `ai_recommendations` WHERE `rec_type` = 'repeat_pattern';
DELETE FROM `system_settings` WHERE `setting_key` = 'loyalty_points_per_10rs';

SET FOREIGN_KEY_CHECKS = 1;

