<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/OrderService.php';
require_once __DIR__ . '/../services/NotificationService.php';

require_role(['admin'], true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}
require_api_csrf();

$action = $_GET['action'] ?? '';
$uid = current_user_id();
$data = str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') ? read_json_input() : $_POST;

if ($action === 'save_food') {
    $id = (int)($data['id'] ?? 0);
    $name = trim($data['name'] ?? '');
    $catId = (int)($data['category_id'] ?? 0);
    $normPrice = (float)($data['normal_price'] ?? 0);
    $studPrice = (float)($data['student_price'] ?? 0);
    $stock = max(0, (int)($data['stock_qty'] ?? 0));
    $prepTime = max(1, (int)($data['prep_time_min'] ?? 5));
    $complexity = max(1, min(3, (int)($data['complexity_score'] ?? 2)));
    $isVeg = isset($data['is_veg']) ? (int)$data['is_veg'] : 1;
    $isAvail = ($stock > 0 && !empty($data['is_available'])) ? 1 : ($stock > 0 ? 1 : 0);
    if (isset($data['is_available']) && (int)$data['is_available'] === 0) $isAvail = 0;
    $isSpecial = !empty($data['is_todays_special']) ? 1 : 0;
    $isBest = !empty($data['is_bestseller']) ? 1 : 0;
    $seasonTag = $data['season_tag'] ?? 'all';
    $desc = trim($data['description'] ?? '');

    if ($name === '' || $catId <= 0 || $normPrice <= 0) {
        json_response(['ok' => false, 'error' => 'Please enter valid dish name, category, and normal price.'], 400);
    }

    $imagePath = null;
    if (!empty($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $up = validate_uploaded_image($_FILES['image'], 'food');
        if (!$up['ok']) {
            json_response(['ok' => false, 'error' => $up['error']], 400);
        }
        $imagePath = $up['path'];
    }

    if ($isSpecial === 1) {
        db_execute("UPDATE food_items SET is_todays_special = 0");
    }

    if ($id > 0) {
        $sql = "UPDATE food_items SET category_id=?, name=?, description=?, normal_price=?, student_price=?, stock_qty=?, prep_time_min=?, complexity_score=?, is_veg=?, season_tag=?, is_available=?, is_todays_special=?, is_bestseller=?"
             . ($imagePath ? ", image_path=?" : "") . " WHERE id=?";
        $params = [$catId, $name, $desc, $normPrice, $studPrice, $stock, $prepTime, $complexity, $isVeg, $seasonTag, $isAvail, $isSpecial, $isBest];
        if ($imagePath) $params[] = $imagePath;
        $params[] = $id;
        db_execute($sql, $params);
        $foodId = $id;
        audit_log($uid, 'admin', 'update_food', 'food_item', $foodId, "Updated $name");
    } else {
        $slug = slugify($name) . '-' . rand(10, 99);
        $img = $imagePath ?: 'assets/images/food/default.svg';
        db_execute(
            "INSERT INTO food_items (category_id, name, slug, description, image_path, normal_price, student_price, stock_qty, prep_time_min, complexity_score, is_veg, season_tag, is_available, is_todays_special, is_bestseller)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$catId, $name, $slug, $desc, $img, $normPrice, $studPrice, $stock, $prepTime, $complexity, $isVeg, $seasonTag, $isAvail, $isSpecial, $isBest]
        );
        $foodId = (int)db()->lastInsertId();
        audit_log($uid, 'admin', 'create_food', 'food_item', $foodId, "Created $name");
    }

    json_response(['ok' => true, 'food_id' => $foodId]);
}

if ($action === 'delete_food') {
    $id = (int)($data['id'] ?? 0);
    // Do not delete historical order records: soft-disable if referenced in order_items
    $used = db_fetch_one("SELECT COUNT(*) AS c FROM order_items WHERE food_item_id = ?", [$id]);
    if ((int)($used['c'] ?? 0) > 0) {
        db_execute("UPDATE food_items SET is_available = 0, stock_qty = 0, is_todays_special = 0 WHERE id = ?", [$id]);
        audit_log($uid, 'admin', 'archive_food', 'food_item', $id, 'Marked unavailable (has order history)');
        json_response(['ok' => true, 'message' => 'Item has order history, so it was marked Unavailable/Sold Out to preserve historical records.']);
    } else {
        db_execute("DELETE FROM food_items WHERE id = ?", [$id]);
        audit_log($uid, 'admin', 'delete_food', 'food_item', $id, 'Deleted unused item');
        json_response(['ok' => true, 'message' => 'Item deleted.']);
    }
}

if ($action === 'set_todays_special') {
    $foodId = (int)($data['food_item_id'] ?? 0);
    db_execute("UPDATE food_items SET is_todays_special = 0");
    db_execute("UPDATE food_items SET is_todays_special = 1 WHERE id = ?", [$foodId]);
    audit_log($uid, 'admin', 'set_todays_special', 'food_item', $foodId, 'Admin override');
    json_response(['ok' => true]);
}

if ($action === 'save_recipe_item') {
    $foodId = (int)($data['food_item_id'] ?? 0);
    $ingId = (int)($data['ingredient_id'] ?? 0);
    $qty = (float)($data['quantity_required'] ?? 0);
    if ($foodId <= 0 || $ingId <= 0 || $qty <= 0) {
        json_response(['ok' => false, 'error' => 'Valid food, ingredient & quantity required.'], 400);
    }
    db_execute(
        "INSERT INTO food_ingredients (food_item_id, ingredient_id, quantity_required) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE quantity_required=VALUES(quantity_required)",
        [$foodId, $ingId, $qty]
    );
    json_response(['ok' => true]);
}

if ($action === 'save_weekly_menu') {
    $days = $data['days'] ?? [];
    foreach ($days as $day => $info) {
        $spId = (int)($info['special_food_id'] ?? 0);
        $notes = trim($info['notes'] ?? '');
        if ($spId <= 0) continue;
        db_execute(
            "INSERT INTO weekly_menu (day_of_week, special_food_id, notes) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE special_food_id=VALUES(special_food_id), notes=VALUES(notes)",
            [$day, $spId, $notes]
        );
    }
    audit_log($uid, 'admin', 'save_weekly_menu', 'weekly_menu', null, 'Updated weekly schedule');
    json_response(['ok' => true, 'message' => 'Weekly menu saved!']);
}

if ($action === 'save_category') {
    $name = trim($data['name'] ?? '');
    $icon = trim($data['icon'] ?? 'bi-grid');
    if ($name === '') json_response(['ok' => false, 'error' => 'Category name required'], 400);
    db_execute("INSERT INTO categories (name, slug, icon, display_order) VALUES (?, ?, ?, 10)", [$name, slugify($name), $icon]);
    json_response(['ok' => true]);
}

if ($action === 'order_action') {
    $orderId = (int)($data['order_id'] ?? 0);
    $op = $data['op'] ?? 'cancel';
    $reason = trim($data['reason'] ?? 'Processed by admin');
    $res = OrderService::cancelOrRefund($orderId, $uid, true, $reason, $op === 'refund');
    if ($res['ok']) {
        audit_log($uid, 'admin', 'order_' . $op, 'order', $orderId, $reason);
    }
    json_response($res, $res['ok'] ? 200 : 400);
}

if ($action === 'create_staff') {
    $name = trim($data['name'] ?? '');
    $email = strtolower(trim($data['email'] ?? ''));
    $pass = $data['password'] ?? '';
    $roleType = ($data['user_type'] ?? 'kitchen') === 'admin' ? 'admin' : 'kitchen';
    $roleId = $roleType === 'admin' ? 4 : 3;
    $dept = trim($data['department'] ?? 'Main Kitchen');
    $phone = trim($data['phone'] ?? '');
    $cid = strtoupper(trim($data['college_id'] ?? ('KIT-' . rand(200, 999))));

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 6) {
        json_response(['ok' => false, 'error' => 'Valid name, email & password (min 6 chars) required.'], 400);
    }
    if (db_fetch_one("SELECT id FROM users WHERE LOWER(email)=?", [$email])) {
        json_response(['ok' => false, 'error' => 'Email already exists.'], 400);
    }
    $hash = password_hash($pass, PASSWORD_BCRYPT);
    db_execute(
        "INSERT INTO users (role_id, user_type, name, email, password_hash, college_id, college_id_verified, phone, department, is_active)
         VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, 1)",
        [$roleId, $roleType, $name, $email, $hash, $cid, $phone ?: null, $dept]
    );
    audit_log($uid, 'admin', 'create_staff', 'user', (int)db()->lastInsertId(), "Created $roleType $email");
    json_response(['ok' => true]);
}

if ($action === 'toggle_user') {
    $targetId = (int)($data['user_id'] ?? 0);
    $field = $data['field'] ?? 'is_active';
    if (!in_array($field, ['is_active', 'college_id_verified', 'is_flagged'], true)) {
        json_response(['ok' => false, 'error' => 'Invalid field'], 400);
    }
    if ($targetId === $uid && $field === 'is_active') {
        json_response(['ok' => false, 'error' => 'Cannot deactivate your own admin account.'], 400);
    }
    $val = !empty($data['value']) ? 1 : 0;
    db_execute("UPDATE users SET $field = ? WHERE id = ?", [$val, $targetId]);
    audit_log($uid, 'admin', "user_$field", 'user', $targetId, "Set $field=$val");
    json_response(['ok' => true]);
}

if ($action === 'save_coupon') {
    $code = strtoupper(trim($data['code'] ?? ''));
    $title = trim($data['title'] ?? '');
    $type = ($data['discount_type'] ?? 'flat') === 'percent' ? 'percent' : 'flat';
    $val = (float)($data['discount_value'] ?? 5);
    $minOrd = (float)($data['min_order_amount'] ?? 30);
    $studOnly = !empty($data['student_only']) ? 1 : 0;
    $days = max(1, (int)($data['valid_days'] ?? 30));
    if ($code === '' || $title === '') json_response(['ok' => false, 'error' => 'Code & title required'], 400);
    db_execute(
        "INSERT INTO coupons (code, title, discount_type, discount_value, min_order_amount, student_only, valid_from, valid_to, is_active)
         VALUES (?, ?, ?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ? DAY), 1)
         ON DUPLICATE KEY UPDATE title=VALUES(title), discount_type=VALUES(discount_type), discount_value=VALUES(discount_value), min_order_amount=VALUES(min_order_amount), student_only=VALUES(student_only), valid_to=VALUES(valid_to), is_active=1",
        [$code, $title, $type, $val, $minOrd, $studOnly, $days]
    );
    json_response(['ok' => true]);
}

if ($action === 'save_combo') {
    $name = trim($data['name'] ?? '');
    $f1 = (int)($data['food_1'] ?? 0);
    $f2 = (int)($data['food_2'] ?? 0);
    $disc = max(1.0, (float)($data['discount_amount'] ?? 5));
    if ($name === '' || $f1 <= 0 || $f2 <= 0 || $f1 === $f2) {
        json_response(['ok' => false, 'error' => 'Enter combo name and 2 distinct dishes.'], 400);
    }
    $p1 = (float)(db_fetch_one("SELECT student_price FROM food_items WHERE id=?", [$f1])['student_price'] ?? 0);
    $p2 = (float)(db_fetch_one("SELECT student_price FROM food_items WHERE id=?", [$f2])['student_price'] ?? 0);
    $orig = round($p1 + $p2, 2);
    $cPrice = max(5.0, round($orig - $disc, 2));
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO combo_offers (name, description, original_total, combo_price, discount_amount, source, status, is_active, approved_by) VALUES (?, 'Custom admin combo deal', ?, ?, ?, 'admin', 'approved', 1, ?)")
            ->execute([$name, $orig, $cPrice, $disc, $uid]);
        $cid = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO combo_items (combo_id, food_item_id, quantity) VALUES (?, ?, 1), (?, ?, 1)")
            ->execute([$cid, $f1, $cid, $f2]);
        $pdo->commit();
        json_response(['ok' => true]);
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => $e->getMessage()], 400);
    }
}

if ($action === 'respond_complaint') {
    $id = (int)($data['id'] ?? 0);
    $status = $data['status'] ?? 'resolved';
    $resp = trim($data['admin_response'] ?? '');
    db_execute("UPDATE complaints SET status=?, admin_response=?, responded_by=?, responded_at=NOW() WHERE id=?", [$status, $resp, $uid, $id]);
    $comp = db_fetch_one("SELECT user_id, subject FROM complaints WHERE id=?", [$id]);
    if ($comp && $comp['user_id']) {
        NotificationService::notifyUser((int)$comp['user_id'], 'system', "Complaint Updated: {$comp['subject']}", "Status: $status. $resp", 'support.php');
    }
    json_response(['ok' => true]);
}

if ($action === 'save_settings') {
    $allowedKeys = ['canteen_name','canteen_tagline','currency_symbol','tax_rate_percent','auto_deduct_ingredients','auto_sold_out','auto_retrain_ml','current_season','canteen_open_time','canteen_close_time'];
    foreach ($allowedKeys as $k) {
        if (isset($data[$k])) {
            db_execute("UPDATE system_settings SET setting_value = ? WHERE setting_key = ?", [trim((string)$data[$k]), $k]);
        }
    }
    audit_log($uid, 'admin', 'update_settings', 'system_settings', null, 'Updated system configuration');
    json_response(['ok' => true, 'message' => 'Settings saved!']);
}

if ($action === 'broadcast_offer') {
    $title = trim($data['title'] ?? '');
    $msg = trim($data['message'] ?? '');
    $role = $data['target_role'] ?? 'all';
    if ($title === '' || $msg === '') json_response(['ok' => false, 'error' => 'Title & message required'], 400);
    NotificationService::notifyRole($role, 'offer', $title, $msg, 'menu.php');
    json_response(['ok' => true]);
}

json_response(['ok' => false, 'error' => 'Unknown admin action'], 400);

