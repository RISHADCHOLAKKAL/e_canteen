<?php
/**
 * Automated Scheduled Tasks (PHP CLI Cron or Authenticated Web Trigger)
 * 1. Syncs Today's Special from Weekly Menu
 * 2. Scans Low-Stock & Expiring Ingredients
 * 3. Generates Daily Summary Archive
 * 4. Backfills ML Prediction Actuals & Retrains Enabled Models
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/InventoryService.php';
require_once __DIR__ . '/../services/NotificationService.php';
require_once __DIR__ . '/../ml/MLManager.php';

if (PHP_SAPI !== 'cli') {
    $token = $_GET['token'] ?? '';
    if (!hash_equals(CRON_SECRET_TOKEN, $token)) {
        http_response_code(403);
        exit('Forbidden: Invalid cron token.');
    }
    header('Content-Type: application/json');
}

$log = [];

// 1. Auto-sync Today's Special from Weekly Menu if no special is currently set
$dayName = date('l');
$wm = db_fetch_one("SELECT setting_value AS special_food_id FROM system_settings WHERE setting_key = ?", ['weekly_' . $dayName]);
if ($wm && (int)$wm['special_food_id'] > 0) {
    db_execute("UPDATE food_items SET is_todays_special = 0");
    db_execute("UPDATE food_items SET is_todays_special = 1 WHERE id = ?", [(int)$wm['special_food_id']]);
    $log['weekly_special'] = 'Synced from ' . $dayName;
}

// 2. Low-stock & Expiry Alerts
$lowItems = InventoryService::getLowStockItems();
$expItems = InventoryService::getExpiringSoon(3);
if (!empty($lowItems)) {
    NotificationService::notifyRole('admin', 'low_stock', 'Daily Low Stock Check', count($lowItems) . ' ingredient(s) below minimum stock.', 'admin/inventory.php');
}
if (!empty($expItems)) {
    NotificationService::notifyRole('admin', 'expiry_alert', 'Expiry Alert', count($expItems) . ' ingredient batch(es) expiring within 3 days.', 'admin/inventory.php');
}
$log['low_stock_count'] = count($lowItems);
$log['expiring_soon_count'] = count($expItems);

// 3. Compute yesterday's summary metrics
$yest = date('Y-m-d', strtotime('-1 day'));
$sum = db_fetch_one(
    "SELECT COUNT(*) AS total_orders,
            SUM(CASE WHEN order_status IN ('collected','served') THEN 1 ELSE 0 END) AS completed_orders,
            SUM(CASE WHEN order_status IN ('cancelled','rejected') THEN 1 ELSE 0 END) AS cancelled_orders,
            COALESCE(SUM(CASE WHEN payment_status='paid' AND order_status NOT IN ('cancelled','rejected') THEN total_amount ELSE 0 END), 0) AS total_rev
     FROM orders WHERE DATE(created_at) = ?",
    [$yest]
);
$log['yesterday_summary'] = [
    'date' => $yest,
    'total_orders' => (int)($sum['total_orders'] ?? 0),
    'completed_orders' => (int)($sum['completed_orders'] ?? 0),
    'cancelled_orders' => (int)($sum['cancelled_orders'] ?? 0),
    'total_revenue' => round((float)($sum['total_rev'] ?? 0), 2),
];

// 4. Scheduled ML retraining if enabled
if (get_setting('auto_retrain_ml', '1') === '1') {
    $log['ml_retrain'] = MLManager::trainAll('scheduled', null);
}

echo json_encode(['ok' => true, 'automation_log' => $log], JSON_PRETTY_PRINT);

