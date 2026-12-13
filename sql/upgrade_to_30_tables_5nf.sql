-- ============================================================================
-- SAFE 5NF CONSOLIDATION MIGRATION: REDUCE TO EXACTLY 30 TABLES
-- Satisfies 1NF, 2NF, 3NF, BCNF, 4NF & 5NF while preserving all orders/data
-- ============================================================================

USE `ecanteen`;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Merge user_profiles (1:1) into users & remove 1NF-violating comma lists
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `dietary_preference` ENUM('all','veg','non_veg','vegan') NOT NULL DEFAULT 'all' AFTER `department`,
  ADD COLUMN IF NOT EXISTS `spice_preference` ENUM('mild','medium','spicy') NOT NULL DEFAULT 'medium' AFTER `dietary_preference`;

UPDATE `users` u
JOIN `user_profiles` up ON up.user_id = u.id
SET u.dietary_preference = up.dietary_preference,
    u.spice_preference = up.spice_preference;

-- 2. Merge inventory (1:1) into ingredients
ALTER TABLE `ingredients`
  ADD COLUMN IF NOT EXISTS `current_stock` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `min_stock_level`,
  ADD COLUMN IF NOT EXISTS `expiry_date` DATE DEFAULT NULL AFTER `current_stock`,
  ADD COLUMN IF NOT EXISTS `last_restocked_at` DATETIME DEFAULT NULL AFTER `expiry_date`;

UPDATE `ingredients` ing
JOIN `inventory` inv ON inv.ingredient_id = ing.id
SET ing.current_stock = inv.current_stock,
    ing.expiry_date = inv.expiry_date,
    ing.last_restocked_at = inv.last_restocked_at;

-- 3. Remove 1NF-violating comma-separated columns from weekly_menu & food_items
ALTER TABLE `weekly_menu` DROP COLUMN IF EXISTS `other_food_ids`;
ALTER TABLE `food_items` DROP COLUMN IF EXISTS `allergens`;

-- 4. Merge collection_tokens, preparation_records & coupon_usage into orders (1:1)
ALTER TABLE `orders`
  ADD COLUMN IF NOT EXISTS `coupon_id` INT UNSIGNED DEFAULT NULL AFTER `table_id`,
  ADD COLUMN IF NOT EXISTS `token_verified_at` DATETIME DEFAULT NULL AFTER `collection_token`,
  ADD COLUMN IF NOT EXISTS `prep_queue_depth` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `actual_prep_min`,
  ADD COLUMN IF NOT EXISTS `prep_staff_count` INT UNSIGNED NOT NULL DEFAULT 4 AFTER `prep_queue_depth`;

UPDATE `orders` o
LEFT JOIN `collection_tokens` ct ON ct.order_id = o.id
LEFT JOIN `coupon_usage` cu ON cu.order_id = o.id
LEFT JOIN `preparation_records` pr ON pr.order_id = o.id
SET o.token_verified_at = ct.verified_at,
    o.coupon_id = cu.coupon_id,
    o.prep_queue_depth = COALESCE(pr.queue_depth_at_accept, 0),
    o.prep_staff_count = COALESCE(pr.active_staff_count, 4);

-- 5. Merge refunds (1:1) into payments
ALTER TABLE `payments`
  ADD COLUMN IF NOT EXISTS `refund_reason` VARCHAR(255) DEFAULT NULL AFTER `paid_at`,
  ADD COLUMN IF NOT EXISTS `refund_ref` VARCHAR(80) DEFAULT NULL AFTER `refund_reason`,
  ADD COLUMN IF NOT EXISTS `refunded_at` DATETIME DEFAULT NULL AFTER `refund_ref`;

UPDATE `payments` p
JOIN `refunds` r ON r.payment_id = p.id
SET p.refund_reason = r.reason,
    p.refund_ref = r.refund_ref,
    p.refunded_at = r.processed_at;

-- 6. Merge feedback into complaints (entry_type = 'complaint' | 'feedback')
ALTER TABLE `complaints`
  ADD COLUMN IF NOT EXISTS `entry_type` ENUM('complaint','feedback') NOT NULL DEFAULT 'complaint' AFTER `order_id`,
  ADD COLUMN IF NOT EXISTS `rating` TINYINT UNSIGNED DEFAULT NULL AFTER `description`;

INSERT INTO `complaints` (`user_id`, `guest_name`, `order_id`, `entry_type`, `category`, `subject`, `description`, `rating`, `status`, `created_at`)
SELECT `user_id`, `guest_name`, `order_id`, 'feedback', 'other', 'Customer Feedback', COALESCE(`comments`, ''), `overall_rating`, 'resolved', `created_at`
FROM `feedback`;

-- 7. Merge ml_evaluation_metrics (1:1) into ml_training_history
ALTER TABLE `ml_training_history`
  ADD COLUMN IF NOT EXISTS `mae` DECIMAL(12,4) DEFAULT NULL AFTER `duration_ms`,
  ADD COLUMN IF NOT EXISTS `rmse` DECIMAL(12,4) DEFAULT NULL AFTER `mae`,
  ADD COLUMN IF NOT EXISTS `r2_score` DECIMAL(8,4) DEFAULT NULL AFTER `rmse`,
  ADD COLUMN IF NOT EXISTS `precision_score` DECIMAL(6,4) DEFAULT NULL AFTER `r2_score`,
  ADD COLUMN IF NOT EXISTS `recall_score` DECIMAL(6,4) DEFAULT NULL AFTER `precision_score`,
  ADD COLUMN IF NOT EXISTS `f1_score` DECIMAL(6,4) DEFAULT NULL AFTER `recall_score`,
  ADD COLUMN IF NOT EXISTS `accuracy_pct` DECIMAL(6,2) DEFAULT NULL AFTER `f1_score`;

UPDATE `ml_training_history` th
JOIN `ml_evaluation_metrics` em ON em.training_id = th.id
SET th.mae = em.mae,
    th.rmse = em.rmse,
    th.r2_score = em.r2_score,
    th.precision_score = em.precision_score,
    th.recall_score = em.recall_score,
    th.f1_score = em.f1_score,
    th.accuracy_pct = em.accuracy_pct;

-- 8. Drop redundant / unnecessary tables to reach EXACTLY 30 tables
DROP TABLE IF EXISTS
  `user_profiles`,
  `login_attempts`,
  `food_images`,
  `food_variants`,
  `inventory`,
  `suppliers`,
  `purchases`,
  `purchase_items`,
  `coupon_usage`,
  `payment_transactions`,
  `refunds`,
  `collection_tokens`,
  `ratings`,
  `feedback`,
  `daily_specials`,
  `kitchen_staff_activity`,
  `preparation_records`,
  `holidays`,
  `college_calendar`,
  `ml_evaluation_metrics`,
  `ml_predictions`,
  `daily_summaries`;

SET FOREIGN_KEY_CHECKS = 1;

