<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/OrderService.php';

ensure_guest_session();
require_role(['student_staff', 'guest', 'admin'], true);

$action = $_GET['action'] ?? '';

if ($action === 'status') {
    $orderId = (int)($_GET['order_id'] ?? 0);
    $code = trim($_GET['code'] ?? '');
    if ($orderId > 0) {
        $order = db_fetch_one("SELECT o.*, ct.table_number FROM orders o LEFT JOIN canteen_tables ct ON ct.id = o.table_id WHERE o.id = ?", [$orderId]);
    } elseif ($code !== '') {
        $normCode = strtoupper($code);
        if (!str_starts_with($normCode, '#') && !str_starts_with($normCode, 'T-')) {
            $normCode = '#' . $normCode;
        }
        $order = db_fetch_one("SELECT o.*, ct.table_number FROM orders o LEFT JOIN canteen_tables ct ON ct.id = o.table_id WHERE UPPER(o.order_code) = ? OR UPPER(o.collection_token) = ? ORDER BY o.id DESC LIMIT 1", [$normCode, strtoupper($code)]);
    } else {
        json_response(['ok' => false, 'error' => 'Order ID or token required.'], 400);
    }

    if (!$order) {
        json_response(['ok' => false, 'error' => 'Order not found.'], 404);
    }

    // Access check: logged-in student/staff can see their own; guest can see session-owned or lookup by explicit order_code/token
    $uid = current_user_id();
    if (is_student_or_staff() && $order['user_id'] !== null && (int)$order['user_id'] !== $uid) {
        json_response(['ok' => false, 'error' => 'You do not have permission to view this order.'], 403);
    }

    $items = db_fetch_all("SELECT * FROM order_items WHERE order_id = ?", [$order['id']]);
    $history = json_decode($order['status_history_json'] ?? '[]', true);
    if (!is_array($history)) $history = [];
    $tokenRow = !empty($order['collection_token']) ? [
        'token_code' => $order['collection_token'],
        'verified_at' => $order['token_verified_at'] ?? null,
    ] : null;

    json_response([
        'ok' => true,
        'order' => $order,
        'items' => $items,
        'history' => $history,
        'token_data' => $tokenRow,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}
require_api_csrf();
$data = read_json_input();

if ($action === 'checkout') {
    $cart = $_SESSION['cart'] ?? [];
    $cartItems = [];
    foreach ($cart as $fid => $qty) {
        if ((int)$qty > 0) {
            $cartItems[] = ['food_item_id' => (int)$fid, 'quantity' => (int)$qty];
        }
    }
    if (empty($cartItems)) {
        json_response(['ok' => false, 'error' => 'Your cart is empty.'], 400);
    }

    $method = $data['payment_method'] ?? 'upi_demo';
    $couponCode = $_SESSION['cart_coupon'] ?? null;
    $idempotencyKey = trim($data['idempotency_key'] ?? '');
    $simulateFail = !empty($data['simulate_failure']);
    $notes = trim($data['notes'] ?? '');
    $tableId = (int)($data['table_id'] ?? 0);
    $reqServiceMode = trim($data['service_mode'] ?? '');
    if (is_guest()) {
        $gName = mb_substr(trim((string)($data['guest_name'] ?? '')), 0, 60);
        if ($gName !== '') {
            if (mb_strlen($gName) < 2) {
                json_response(['ok' => false, 'error' => 'Please enter a valid guest name (at least 2 characters).'], 400);
            }
            $_SESSION['user_name'] = $gName;
        } elseif (mb_strlen(trim((string)($_SESSION['user_name'] ?? ''))) < 2 || $_SESSION['user_name'] === 'Guest') {
            json_response(['ok' => false, 'error' => 'Please enter your name (at least 2 characters) to complete the guest order and payment.'], 400);
        }
    }

    $res = OrderService::createAndPayOrder($cartItems, $method, $couponCode, $idempotencyKey, $simulateFail, $notes, $tableId, $reqServiceMode);
    if ($res['ok']) {
        $_SESSION['cart'] = [];
        unset($_SESSION['cart_coupon']);
    }
    json_response($res, $res['ok'] ? 200 : 400);
}

if ($action === 'reorder') {
    if (!is_student_or_staff()) {
        json_response(['ok' => false, 'error' => 'Reorder is available for Students & Staff.'], 403);
    }
    $orderId = (int)($data['order_id'] ?? 0);
    $order = db_fetch_one("SELECT id, user_id FROM orders WHERE id = ?", [$orderId]);
    if (!$order || (int)$order['user_id'] !== current_user_id()) {
        json_response(['ok' => false, 'error' => 'Order not found.'], 404);
    }
    $items = db_fetch_all(
        "SELECT oi.food_item_id, oi.quantity, f.name, f.stock_qty, f.is_available
         FROM order_items oi JOIN food_items f ON f.id = oi.food_item_id WHERE oi.order_id = ?",
        [$orderId]
    );
    $added = 0;
    $skipped = [];
    foreach ($items as $it) {
        if ((int)$it['is_available'] !== 1 || (int)$it['stock_qty'] <= 0) {
            $skipped[] = $it['name'];
            continue;
        }
        $qty = min((int)$it['quantity'], (int)$it['stock_qty']);
        $_SESSION['cart'][$it['food_item_id']] = $qty;
        $added += $qty;
    }
    if ($added === 0) {
        json_response(['ok' => false, 'error' => 'None of the items from this order are currently in stock.']);
    }
    $msg = empty($skipped) ? 'Previous order items added to your cart!' : ('Added available items. Out of stock: ' . implode(', ', $skipped));
    json_response(['ok' => true, 'message' => $msg, 'redirect' => app_url('cart.php')]);
}

if ($action === 'cancel') {
    $orderId = (int)($data['order_id'] ?? 0);
    $reason = trim($data['reason'] ?? 'Cancelled by customer');
    $uid = current_user_id() ?? 0;
    if ($uid <= 0) {
        json_response(['ok' => false, 'error' => 'Please contact the counter to cancel a guest order.'], 403);
    }
    $res = OrderService::cancelOrRefund($orderId, $uid, is_admin(), $reason, false);
    json_response($res, $res['ok'] ? 200 : 400);
}

json_response(['ok' => false, 'error' => 'Unknown order action'], 400);

