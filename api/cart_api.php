<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/OrderService.php';

if (is_guest()) {
    json_response(['ok' => false, 'auth_required' => true, 'error' => 'Please sign in or register to add items and place orders.'], 403);
}
require_role(['student_staff', 'admin', 'kitchen'], true);

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$action = $_GET['action'] ?? 'get';
$isStudentStaff = is_student_or_staff();

function build_cart_response(): array {
    $cart = $_SESSION['cart'] ?? [];
    $couponCode = $_SESSION['cart_coupon'] ?? null;
    $cartItems = [];
    foreach ($cart as $fid => $qty) {
        if ((int)$qty > 0) {
            $cartItems[] = ['food_item_id' => (int)$fid, 'quantity' => (int)$qty];
        }
    }
    if (empty($cartItems)) {
        return [
            'ok' => true,
            'empty' => true,
            'cart' => new stdClass(),
            'total_qty' => 0,
            'total_amount' => 0,
            'subtotal_normal' => 0,
            'role_discount' => 0,
            'combo_discount' => 0,
            'coupon_discount' => 0,
            'tax_amount' => 0,
            'items' => [],
            'applied_combos' => [],
            'coupon_code' => $couponCode,
            'estimated_prep_min' => 0,
        ];
    }
    $summary = OrderService::calculateSummary($cartItems, [], is_student_or_staff(), $couponCode);
    if (!$summary['ok']) {
        return $summary;
    }
    $cartMap = [];
    foreach ($summary['items'] as $it) {
        $cartMap[(string)$it['food_item_id']] = (int)$it['quantity'];
    }
    $summary['empty'] = false;
    $summary['cart'] = $cartMap;
    $summary['coupon_code'] = !empty($summary['coupon']) ? $summary['coupon']['code'] : null;
    return $summary;
}

if ($action === 'get') {
    json_response(build_cart_response());
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}
require_api_csrf();
$data = read_json_input();

if ($action === 'update') {
    $foodId = (int)($data['food_item_id'] ?? 0);
    $delta = isset($data['delta']) ? (int)$data['delta'] : null;
    $setQty = isset($data['quantity']) ? (int)$data['quantity'] : null;

    $food = db_fetch_one("SELECT id, name, stock_qty, is_available FROM food_items WHERE id = ?", [$foodId]);
    if (!$food) {
        json_response(['ok' => false, 'error' => 'Food item not found.'], 404);
    }

    $current = (int)($_SESSION['cart'][$foodId] ?? 0);
    $next = $setQty !== null ? $setQty : ($current + ($delta ?? 0));
    $next = max(0, $next);

    if ($next > 0) {
        if ((int)$food['is_available'] !== 1 || (int)$food['stock_qty'] <= 0) {
            unset($_SESSION['cart'][$foodId]);
            json_response(['ok' => false, 'error' => "{$food['name']} is currently sold out."]);
        }
        if ($next > (int)$food['stock_qty']) {
            $next = (int)$food['stock_qty'];
            $_SESSION['cart'][$foodId] = $next;
            $resp = build_cart_response();
            $resp['warning'] = "Only {$food['stock_qty']} left for {$food['name']}.";
            json_response($resp);
        }
        $_SESSION['cart'][$foodId] = $next;
    } else {
        unset($_SESSION['cart'][$foodId]);
    }
    json_response(build_cart_response());
}

if ($action === 'add_combo') {
    $comboId = (int)($data['combo_id'] ?? 0);
    $combo = db_fetch_one("SELECT * FROM combo_offers WHERE id = ? AND status = 'approved' AND is_active = 1", [$comboId]);
    if (!$combo) {
        json_response(['ok' => false, 'error' => 'Combo offer is not available.'], 404);
    }
    $rawItems = json_decode($combo['items_json'] ?? '[]', true);
    if (!is_array($rawItems) || empty($rawItems)) {
        json_response(['ok' => false, 'error' => 'Combo items are not configured.'], 400);
    }
    $foodIds = array_map(fn($x) => (int)($x['food_item_id'] ?? 0), $rawItems);
    $placeholders = implode(',', array_fill(0, count($foodIds), '?'));
    $foods = db_fetch_all("SELECT id, name, stock_qty, is_available FROM food_items WHERE id IN ($placeholders)", $foodIds);
    $foodMap = [];
    foreach ($foods as $f) $foodMap[(int)$f['id']] = $f;

    $cItems = [];
    foreach ($rawItems as $ri) {
        $fid = (int)($ri['food_item_id'] ?? 0);
        $qty = max(1, (int)($ri['quantity'] ?? 1));
        if (!isset($foodMap[$fid])) continue;
        $f = $foodMap[$fid];
        $need = (int)($_SESSION['cart'][$fid] ?? 0) + $qty;
        if ((int)$f['is_available'] !== 1 || (int)$f['stock_qty'] < $need) {
            json_response(['ok' => false, 'error' => "{$f['name']} does not have enough stock for this combo."]);
        }
        $cItems[] = ['food_item_id' => $fid, 'quantity' => $qty];
    }
    foreach ($cItems as $ci) {
        $_SESSION['cart'][$ci['food_item_id']] = (int)($_SESSION['cart'][$ci['food_item_id']] ?? 0) + (int)$ci['quantity'];
    }
    $resp = build_cart_response();
    $resp['message'] = "Combo '{$combo['name']}' added to cart!";
    json_response($resp);
}

if ($action === 'apply_coupon') {
    $code = strtoupper(trim($data['coupon_code'] ?? ''));
    if ($code === '') {
        unset($_SESSION['cart_coupon']);
        json_response(build_cart_response());
    }
    $_SESSION['cart_coupon'] = $code;
    $resp = build_cart_response();
    if (!empty($resp['coupon_error'])) {
        unset($_SESSION['cart_coupon']);
        json_response(['ok' => false, 'error' => $resp['coupon_error']]);
    }
    $resp['message'] = "Coupon $code applied!";
    json_response($resp);
}

if ($action === 'clear') {
    $_SESSION['cart'] = [];
    unset($_SESSION['cart_coupon']);
    json_response(build_cart_response());
}

json_response(['ok' => false, 'error' => 'Unknown cart action'], 400);

