<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/InventoryService.php';

require_role(['admin'], true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}
require_api_csrf();
$data = read_json_input();
$action = $_GET['action'] ?? '';
$uid = current_user_id();

if ($action === 'add_ingredient') {
    $name = trim($data['name'] ?? '');
    $unit = $data['unit'] ?? 'g';
    $cost = (float)($data['cost_per_unit'] ?? 0);
    $minStock = (float)($data['min_stock_level'] ?? 100);
    $initialStock = max(0.0, (float)($data['initial_stock'] ?? 0));
    $expiry = !empty($data['expiry_date']) ? $data['expiry_date'] : null;

    if ($name === '') {
        json_response(['ok' => false, 'error' => 'Ingredient name is required.'], 400);
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO ingredients (name, unit, cost_per_unit, min_stock_level, current_stock, expiry_date, last_restocked_at) VALUES (?, ?, ?, ?, ?, ?, NOW())")
            ->execute([$name, $unit, $cost, $minStock, $initialStock, $expiry]);
        $ingId = (int)$pdo->lastInsertId();
        if ($initialStock > 0) {
            $pdo->prepare("INSERT INTO inventory_transactions (ingredient_id, transaction_type, quantity_change, balance_after, reference_type, notes, created_by) VALUES (?, 'stock_in', ?, ?, 'manual', 'Initial ingredient stock', ?)")
                ->execute([$ingId, $initialStock, $initialStock, $uid]);
        }
        $pdo->commit();
        audit_log($uid, 'admin', 'add_ingredient', 'ingredient', $ingId, "Added $name");
        json_response(['ok' => true, 'ingredient_id' => $ingId]);
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Could not add ingredient: ' . $e->getMessage()], 400);
    }
}

if ($action === 'adjust_stock') {
    $ingId = (int)($data['ingredient_id'] ?? 0);
    $type = $data['transaction_type'] ?? 'stock_in';
    $qty = (float)($data['quantity'] ?? 0);
    $notes = trim($data['notes'] ?? '');
    $expiry = !empty($data['expiry_date']) ? $data['expiry_date'] : null;
    $res = InventoryService::adjustStock($ingId, $type, $qty, $notes, $expiry, $uid);
    if ($res['ok']) {
        audit_log($uid, 'admin', 'inventory_adjust', 'ingredient', $ingId, "$type qty=$qty");
    }
    json_response($res, $res['ok'] ? 200 : 400);
}

if ($action === 'record_wastage') {
    $foodId = (int)($data['food_item_id'] ?? 0);
    $date = $data['record_date'] ?? date('Y-m-d');
    $prepared = max(0, (int)($data['prepared_qty'] ?? 0));
    $sold = max(0, (int)($data['sold_qty'] ?? 0));
    $unsold = max(0, $prepared - $sold);
    $reason = trim($data['reason'] ?? 'End of day unsold');

    $food = db_fetch_one("SELECT student_price FROM food_items WHERE id = ?", [$foodId]);
    if (!$food) {
        json_response(['ok' => false, 'error' => 'Food item not found.'], 404);
    }
    $pct = $prepared > 0 ? round(($unsold / $prepared) * 100, 2) : 0.0;
    $loss = round($unsold * (float)$food['student_price'], 2);

    db_execute(
        "INSERT INTO inventory_transactions (food_item_id, record_date, transaction_type, quantity_change, balance_after, prepared_qty, sold_qty, unsold_qty, wastage_pct, estimated_loss, reference_type, notes, created_by)
         VALUES (?, ?, 'daily_wastage', ?, 0, ?, ?, ?, ?, ?, 'wastage', ?, ?)
         ON DUPLICATE KEY UPDATE prepared_qty=VALUES(prepared_qty), sold_qty=VALUES(sold_qty), unsold_qty=VALUES(unsold_qty), wastage_pct=VALUES(wastage_pct), estimated_loss=VALUES(estimated_loss), quantity_change=VALUES(quantity_change), notes=VALUES(notes)",
        [$foodId, $date, -$unsold, $prepared, $sold, $unsold, $pct, $loss, $reason, $uid]
    );
    audit_log($uid, 'admin', 'record_wastage', 'food_item', $foodId, "Date $date unsold=$unsold");
    json_response(['ok' => true]);
}

json_response(['ok' => false, 'error' => 'Unknown inventory action'], 400);

