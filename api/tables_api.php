<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/TableService.php';

$action = $_GET['action'] ?? 'list';

if ($action === 'list') {
    ensure_guest_session();
    require_role(['student_staff', 'guest', 'kitchen', 'admin'], true);
    $mode = TableService::getServiceMode();
    if (is_admin() || is_kitchen()) {
        json_response(['ok' => true, 'service_mode' => $mode, 'tables' => TableService::listTablesWithOrders()]);
    }
    json_response(['ok' => true, 'service_mode' => $mode, 'tables' => TableService::getCustomerSelectableTables()]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}
require_api_csrf();
$data = read_json_input();

if ($action === 'select_table') {
    ensure_guest_session();
    require_role(['student_staff', 'guest', 'admin'], true);
    if (!TableService::allowsTableSelection()) {
        json_response(['ok' => false, 'error' => 'Table selection is only available in Table Service or Hybrid mode.'], 400);
    }
    $tid = (int)($data['table_id'] ?? 0);
    if ($tid === 0) {
        unset($_SESSION['selected_table_id'], $_SESSION['selected_table_number'], $_SESSION['selected_table_qr']);
        json_response(['ok' => true, 'cleared' => true]);
    }
    $res = TableService::bindSelectedTableId($tid);
    if ($res['ok']) {
        $_SESSION['preferred_service_mode'] = 'table_service';
    }
    json_response($res, $res['ok'] ? 200 : 400);
}

if ($action === 'set_customer_mode') {
    ensure_guest_session();
    require_role(['student_staff', 'guest', 'admin'], true);
    if (TableService::getServiceMode() !== 'both') {
        json_response(['ok' => false, 'error' => 'Customer mode switching is only available when Table + Self-Service is enabled.'], 400);
    }
    $pref = $data['service_mode'] ?? '';
    if (!in_array($pref, ['table_service', 'self_service'], true)) {
        json_response(['ok' => false, 'error' => 'Invalid service preference.'], 400);
    }
    $_SESSION['preferred_service_mode'] = $pref;
    if ($pref === 'self_service') {
        unset($_SESSION['selected_table_id'], $_SESSION['selected_table_number'], $_SESSION['selected_table_qr']);
    }
    json_response(['ok' => true, 'preferred_service_mode' => $pref]);
}

// All mutating management actions require Admin
require_role(['admin'], true);
$uid = current_user_id();

if ($action === 'set_service_mode') {
    $mode = $data['service_mode'] ?? '';
    $res = TableService::setServiceMode($mode, $uid);
    json_response($res, $res['ok'] ? 200 : 400);
}

if ($action === 'save_table') {
    $id = (int)($data['id'] ?? 0);
    $tableNum = strtoupper(trim($data['table_number'] ?? ''));
    $capacity = max(1, min(20, (int)($data['capacity'] ?? 4)));
    $isActive = !empty($data['is_active']) ? 1 : 0;

    if ($tableNum === '') {
        json_response(['ok' => false, 'error' => 'Table number is required (e.g. T01).'], 400);
    }

    $dup = db_fetch_one("SELECT id FROM canteen_tables WHERE UPPER(table_number) = ? AND id != ?", [$tableNum, $id]);
    if ($dup) {
        json_response(['ok' => false, 'error' => "Table number $tableNum already exists."], 400);
    }

    if ($id > 0) {
        $existing = db_fetch_one("SELECT * FROM canteen_tables WHERE id = ?", [$id]);
        if (!$existing) {
            json_response(['ok' => false, 'error' => 'Table not found.'], 404);
        }
        $activeOrders = (int)(db_fetch_one("SELECT COUNT(*) AS c FROM orders WHERE table_id = ? AND order_status IN ('pending','confirmed','accepted','preparing','ready')", [$id])['c'] ?? 0);
        if ($isActive === 0 && $activeOrders > 0) {
            json_response(['ok' => false, 'error' => "Cannot disable $tableNum while $activeOrders active order(s) are open."], 400);
        }
        $newStatus = $isActive === 0 ? 'disabled' : ($activeOrders > 0 ? 'occupied' : 'available');
        db_execute("UPDATE canteen_tables SET table_number = ?, capacity = ?, is_active = ?, status = ? WHERE id = ?", [$tableNum, $capacity, $isActive, $newStatus, $id]);
        audit_log($uid, 'admin', 'update_table', 'canteen_tables', $id, "Updated $tableNum (cap=$capacity, active=$isActive)");
        json_response(['ok' => true, 'table_id' => $id]);
    } else {
        $qr = TableService::generateQrToken($tableNum);
        $status = $isActive === 1 ? 'available' : 'disabled';
        db_execute("INSERT INTO canteen_tables (table_number, capacity, qr_code, status, is_active) VALUES (?, ?, ?, ?, ?)", [$tableNum, $capacity, $qr, $status, $isActive]);
        $newId = (int)db()->lastInsertId();
        audit_log($uid, 'admin', 'create_table', 'canteen_tables', $newId, "Created table $tableNum");
        json_response(['ok' => true, 'table_id' => $newId]);
    }
}

if ($action === 'toggle_table') {
    $id = (int)($data['id'] ?? 0);
    $op = $data['op'] ?? 'toggle_active';
    $t = db_fetch_one("SELECT * FROM canteen_tables WHERE id = ?", [$id]);
    if (!$t) json_response(['ok' => false, 'error' => 'Table not found.'], 404);

    $activeOrders = (int)(db_fetch_one("SELECT COUNT(*) AS c FROM orders WHERE table_id = ? AND order_status IN ('pending','confirmed','accepted','preparing','ready')", [$id])['c'] ?? 0);

    if ($op === 'mark_available') {
        if ($activeOrders > 0) {
            json_response(['ok' => false, 'error' => "Table {$t['table_number']} still has $activeOrders pending/preparing/ready order(s). Serve or complete them first."], 400);
        }
        db_execute("UPDATE canteen_tables SET status = 'available', is_active = 1 WHERE id = ?", [$id]);
        audit_log($uid, 'admin', 'free_table', 'canteen_tables', $id, "Marked {$t['table_number']} available");
        json_response(['ok' => true]);
    }

    $nextActive = (int)$t['is_active'] === 1 ? 0 : 1;
    if ($nextActive === 0 && $activeOrders > 0) {
        json_response(['ok' => false, 'error' => "Cannot disable {$t['table_number']} while it has active orders."], 400);
    }
    $nextStatus = $nextActive === 0 ? 'disabled' : ($activeOrders > 0 ? 'occupied' : 'available');
    db_execute("UPDATE canteen_tables SET is_active = ?, status = ? WHERE id = ?", [$nextActive, $nextStatus, $id]);
    audit_log($uid, 'admin', 'toggle_table', 'canteen_tables', $id, "Set {$t['table_number']} active=$nextActive");
    json_response(['ok' => true]);
}

if ($action === 'regenerate_qr') {
    $id = (int)($data['id'] ?? 0);
    $t = db_fetch_one("SELECT * FROM canteen_tables WHERE id = ?", [$id]);
    if (!$t) json_response(['ok' => false, 'error' => 'Table not found.'], 404);
    $newQr = TableService::generateQrToken($t['table_number']);
    db_execute("UPDATE canteen_tables SET qr_code = ? WHERE id = ?", [$newQr, $id]);
    audit_log($uid, 'admin', 'regenerate_table_qr', 'canteen_tables', $id, "Regenerated QR for {$t['table_number']}");
    json_response(['ok' => true, 'qr_code' => $newQr]);
}

if ($action === 'delete_table') {
    $id = (int)($data['id'] ?? 0);
    $activeOrders = (int)(db_fetch_one("SELECT COUNT(*) AS c FROM orders WHERE table_id = ? AND order_status IN ('pending','confirmed','accepted','preparing','ready')", [$id])['c'] ?? 0);
    if ($activeOrders > 0) {
        json_response(['ok' => false, 'error' => "Cannot delete table: $activeOrders active order(s) are assigned to it."], 400);
    }
    db_execute("DELETE FROM canteen_tables WHERE id = ?", [$id]);
    audit_log($uid, 'admin', 'delete_table', 'canteen_tables', $id, "Deleted table #$id");
    json_response(['ok' => true]);
}

json_response(['ok' => false, 'error' => 'Unknown table action'], 400);

