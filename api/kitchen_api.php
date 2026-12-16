<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/OrderService.php';
require_once __DIR__ . '/../services/InventoryService.php';
require_once __DIR__ . '/../services/TableService.php';

require_role(['kitchen', 'admin'], true);

$action = $_GET['action'] ?? 'board';

if ($action === 'board') {
    $orders = db_fetch_all(
        "SELECT o.*, COALESCE(u.name, o.guest_name, 'Guest') AS customer_name, ct.table_number
         FROM orders o
         LEFT JOIN users u ON u.id = o.user_id
         LEFT JOIN canteen_tables ct ON ct.id = o.table_id
         WHERE o.order_status IN ('confirmed','accepted','preparing','ready')
            OR (o.order_status IN ('served','collected','cancelled','rejected') AND DATE(o.updated_at) = CURDATE())
         ORDER BY o.priority_level DESC, o.created_at ASC"
    );

    $orderIds = array_map(fn($o) => (int)$o['id'], $orders);
    $itemsByOrder = [];
    if (!empty($orderIds)) {
        $in = implode(',', $orderIds);
        foreach (db_fetch_all("SELECT * FROM order_items WHERE order_id IN ($in)") as $oi) {
            $itemsByOrder[(int)$oi['order_id']][] = $oi;
        }
    }

    $newOrders = [];
    $preparingOrders = [];
    $readyOrders = [];
    $completedToday = [];
    $cancelledToday = [];
    $delayedCount = 0;

    foreach ($orders as $o) {
        $oid = (int)$o['id'];
        $o['items'] = $itemsByOrder[$oid] ?? [];
        $o['time_label'] = date('h:i A', strtotime($o['created_at']));
        $o['elapsed_min'] = max(0, (int)floor((time() - strtotime($o['preparing_at'] ?: $o['created_at'])) / 60));
        $o['is_delayed'] = ($o['order_status'] === 'preparing' && $o['estimated_prep_min'] && $o['elapsed_min'] > (int)$o['estimated_prep_min']);

        if ($o['order_status'] === 'confirmed') {
            $newOrders[] = $o;
        } elseif (in_array($o['order_status'], ['accepted', 'preparing'], true)) {
            if ($o['is_delayed']) $delayedCount++;
            $preparingOrders[] = $o;
        } elseif ($o['order_status'] === 'ready') {
            $readyOrders[] = $o;
        } elseif (in_array($o['order_status'], ['served', 'collected'], true)) {
            $completedToday[] = $o;
        } else {
            $cancelledToday[] = $o;
        }
    }

    $avgRow = db_fetch_one("SELECT ROUND(AVG(actual_prep_min), 1) AS avg_prep FROM orders WHERE actual_prep_min IS NOT NULL AND ready_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
    $avgPrep = (float)($avgRow['avg_prep'] ?? 5.0);
    $lowStock = InventoryService::getLowStockItems();
    $staffWorkload = db_fetch_all(
        "SELECT u.name, COUNT(o.id) AS active_count
         FROM users u
         LEFT JOIN orders o ON o.kitchen_staff_id = u.id AND o.order_status IN ('accepted','preparing','ready')
         WHERE u.role_slug = 'kitchen' AND u.is_active = 1
         GROUP BY u.id, u.name"
    );

    $serviceMode = TableService::getServiceMode();
    $tables = in_array($serviceMode, ['table_service', 'both'], true) ? TableService::listTablesWithOrders() : [];

    json_response([
        'ok' => true,
        'active_service_mode' => $serviceMode,
        'tables' => $tables,
        'new_orders' => $newOrders,
        'preparing_orders' => $preparingOrders,
        'ready_orders' => $readyOrders,
        'completed_today' => array_slice(array_reverse($completedToday), 0, 20),
        'cancelled_today' => array_slice(array_reverse($cancelledToday), 0, 10),
        'low_stock' => $lowStock,
        'staff_workload' => $staffWorkload,
        'stats' => [
            'new_count' => count($newOrders),
            'preparing_count' => count($preparingOrders),
            'ready_count' => count($readyOrders),
            'completed_count' => count($completedToday),
            'cancelled_count' => count($cancelledToday),
            'delayed_count' => $delayedCount,
            'avg_prep_min' => $avgPrep,
            'low_stock_count' => count($lowStock),
        ],
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}
require_api_csrf();
$data = read_json_input();
$orderId = (int)($data['order_id'] ?? 0);
$staffId = current_user_id() ?? 2;

if ($action === 'accept') {
    $res = OrderService::kitchenAcceptOrder($orderId, $staffId);
    json_response($res, $res['ok'] ? 200 : 400);
}

if ($action === 'reject') {
    $reason = trim($data['reason'] ?? 'Item unavailable');
    $res = OrderService::kitchenRejectOrder($orderId, $staffId, $reason);
    json_response($res, $res['ok'] ? 200 : 400);
}

if ($action === 'mark_ready') {
    $res = OrderService::kitchenMarkReady($orderId, $staffId);
    json_response($res, $res['ok'] ? 200 : 400);
}

if ($action === 'handed_over') {
    $token = isset($data['token']) ? trim((string)$data['token']) : null;
    $res = OrderService::kitchenMarkCollected($orderId, $staffId, $token);
    json_response($res, $res['ok'] ? 200 : 400);
}

if ($action === 'free_table') {
    $tableId = (int)($data['table_id'] ?? 0);
    $res = TableService::freeTableByKitchen($tableId, $staffId);
    json_response($res, $res['ok'] ? 200 : 400);
}

json_response(['ok' => false, 'error' => 'Unknown kitchen action'], 400);

