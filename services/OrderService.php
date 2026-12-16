<?php
/**
 * Transactional Order, Demo Payment, Token & Lifecycle Service
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/InventoryService.php';
require_once __DIR__ . '/NotificationService.php';
require_once __DIR__ . '/TableService.php';

class OrderService {
    /**
     * Compute authoritative cart pricing from DB
     */
    public static function calculateSummary(array $cartItems, array $cartCombos, bool $isStudentStaff, ?string $couponCode = null): array {
        $itemsOut = [];
        $subtotalNormal = 0.0;
        $subtotalAfterRole = 0.0;
        $comboDiscount = 0.0;
        $maxPrep = 0;
        $totalQty = 0;
        $complexitySum = 0;

        // Index items by food_id => qty
        $qtyMap = [];
        foreach ($cartItems as $ci) {
            $fid = (int)($ci['food_item_id'] ?? 0);
            $qty = max(0, (int)($ci['quantity'] ?? 0));
            if ($fid > 0 && $qty > 0) {
                $qtyMap[$fid] = ($qtyMap[$fid] ?? 0) + $qty;
            }
        }

        if (empty($qtyMap)) {
            return [
                'ok' => false,
                'error' => 'Your cart is empty.',
                'items' => [],
                'subtotal_normal' => 0,
                'role_discount' => 0,
                'combo_discount' => 0,
                'coupon_discount' => 0,
                'tax_amount' => 0,
                'total_amount' => 0,
            ];
        }

        $placeholders = implode(',', array_fill(0, count($qtyMap), '?'));
        $foods = db_fetch_all("SELECT * FROM food_items WHERE id IN ($placeholders)", array_keys($qtyMap));
        $foodById = [];
        foreach ($foods as $f) {
            $foodById[(int)$f['id']] = $f;
        }

        foreach ($qtyMap as $fid => $qty) {
            if (!isset($foodById[$fid])) {
                return ['ok' => false, 'error' => "Food item #$fid no longer exists."];
            }
            $f = $foodById[$fid];
            if ((int)$f['is_available'] !== 1 || (int)$f['stock_qty'] <= 0) {
                return ['ok' => false, 'error' => "{$f['name']} is currently sold out or unavailable."];
            }
            if ($qty > (int)$f['stock_qty']) {
                return ['ok' => false, 'error' => "Only {$f['stock_qty']} left for {$f['name']}."];
            }

            $normUnit = (float)$f['normal_price'];
            $roleUnit = $isStudentStaff ? (float)$f['student_price'] : $normUnit;
            $lineNorm = round($normUnit * $qty, 2);
            $lineRole = round($roleUnit * $qty, 2);

            $subtotalNormal += $lineNorm;
            $subtotalAfterRole += $lineRole;
            $totalQty += $qty;
            $maxPrep = max($maxPrep, (int)$f['prep_time_min']);
            $complexitySum += ((int)$f['complexity_score']) * $qty;

            $itemsOut[] = [
                'food_item_id' => $fid,
                'name' => $f['name'],
                'image_path' => $f['image_path'],
                'quantity' => $qty,
                'stock_qty' => (int)$f['stock_qty'],
                'original_unit_price' => $normUnit,
                'discount_unit_price' => $roleUnit,
                'line_total' => $lineRole,
                'prep_time_min' => (int)$f['prep_time_min'],
                'complexity_score' => (int)$f['complexity_score'],
            ];
        }

        // Check approved combos applicable in cart
        $activeCombos = db_fetch_all(
            "SELECT co.* FROM combo_offers co WHERE co.status = 'approved' AND co.is_active = 1"
        );
        $remainingQty = $qtyMap;
        $appliedCombos = [];
        foreach ($activeCombos as $combo) {
            $cItems = json_decode($combo['items_json'] ?? '[]', true);
            if (!is_array($cItems) || empty($cItems)) continue;
            $times = PHP_INT_MAX;
            foreach ($cItems as $ci) {
                $need = (int)$ci['quantity'];
                $have = $remainingQty[(int)$ci['food_item_id']] ?? 0;
                $times = min($times, intdiv($have, $need));
            }
            if ($times > 0 && $times !== PHP_INT_MAX) {
                foreach ($cItems as $ci) {
                    $remainingQty[(int)$ci['food_item_id']] -= $times * (int)$ci['quantity'];
                }
                $save = round(((float)$combo['discount_amount']) * $times, 2);
                $comboDiscount += $save;
                $appliedCombos[] = [
                    'combo_id' => (int)$combo['id'],
                    'name' => $combo['name'],
                    'times' => $times,
                    'discount' => $save,
                ];
            }
        }

        $afterCombo = max(0.0, round($subtotalAfterRole - $comboDiscount, 2));

        // Coupon evaluation
        $couponDiscount = 0.0;
        $couponData = null;
        $couponError = null;
        if ($couponCode !== null && trim($couponCode) !== '') {
            $code = strtoupper(trim($couponCode));
            $c = db_fetch_one(
                "SELECT * FROM coupons WHERE UPPER(code) = ? AND is_active = 1 AND NOW() BETWEEN valid_from AND valid_to",
                [$code]
            );
            if (!$c) {
                $couponError = "Invalid or expired coupon code ($code).";
            } elseif ((int)$c['student_only'] === 1 && !$isStudentStaff) {
                $couponError = "Coupon $code is exclusive to Students & Staff.";
            } elseif ($c['usage_limit'] !== null && (int)$c['used_count'] >= (int)$c['usage_limit']) {
                $couponError = "Coupon $code usage limit has been reached.";
            } elseif ($afterCombo < (float)$c['min_order_amount']) {
                $couponError = "Minimum order of " . money($c['min_order_amount']) . " required for $code.";
            } else {
                if ($c['discount_type'] === 'percent') {
                    $disc = round($afterCombo * ((float)$c['discount_value'] / 100.0), 2);
                    if ($c['max_discount'] !== null) {
                        $disc = min($disc, (float)$c['max_discount']);
                    }
                } else {
                    $disc = (float)$c['discount_value'];
                }
                $couponDiscount = min($afterCombo, round($disc, 2));
                $couponData = $c;
            }
        }

        $taxable = max(0.0, round($afterCombo - $couponDiscount, 2));
        $taxRate = (float)get_setting('tax_rate_percent', '0');
        $taxAmount = round($taxable * ($taxRate / 100.0), 2);
        $totalAmount = round($taxable + $taxAmount, 2);
        $roleDiscount = round($subtotalNormal - $subtotalAfterRole, 2);

        // Estimate prep time using historical queue & complexity
        $estPrep = self::estimatePrepTime(count($itemsOut), $totalQty, $totalQty > 0 ? $complexitySum / $totalQty : 2.0, $maxPrep);

        return [
            'ok' => true,
            'items' => $itemsOut,
            'total_qty' => $totalQty,
            'subtotal_normal' => round($subtotalNormal, 2),
            'role_discount' => $roleDiscount,
            'combo_discount' => round($comboDiscount, 2),
            'applied_combos' => $appliedCombos,
            'coupon_discount' => round($couponDiscount, 2),
            'coupon' => $couponData,
            'coupon_error' => $couponError,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'total_amount' => $totalAmount,
            'estimated_prep_min' => $estPrep,
        ];
    }

    /**
     * Prep time estimator (uses trained ML model parameters if ready, else physics queue heuristic)
     */
    public static function estimatePrepTime(int $itemCount, int $totalQty, float $avgComplexity, int $baseMaxPrep = 5): int {
        $queueRow = db_fetch_one("SELECT COUNT(*) AS q FROM orders WHERE order_status IN ('confirmed','accepted','preparing')");
        $queueDepth = (int)($queueRow['q'] ?? 0);
        $staffRow = db_fetch_one("SELECT COUNT(*) AS s FROM users WHERE role_slug='kitchen' AND is_active=1");
        $staffCount = max(1, (int)($staffRow['s'] ?? 4));

        $mlModel = db_fetch_one("SELECT status, is_enabled, params_json FROM ml_models WHERE model_key = 'prep_time_prediction'");
        if ($mlModel && (int)$mlModel['is_enabled'] === 1 && $mlModel['status'] === 'ready' && !empty($mlModel['params_json'])) {
            $params = json_decode($mlModel['params_json'], true);
            if (!empty($params['weights']) && count($params['weights']) >= 6) {
                $w = $params['weights'];
                // [bias, item_count, total_qty, avg_complexity, queue_depth, staff_count]
                $pred = $w[0]
                    + $w[1] * $itemCount
                    + $w[2] * $totalQty
                    + $w[3] * $avgComplexity
                    + $w[4] * $queueDepth
                    + $w[5] * $staffCount;
                return max(2, min(45, (int)round($pred)));
            }
        }

        // Queue-aware baseline when ML model isn't trained yet
        $queuePenalty = ($queueDepth / $staffCount) * 2.2;
        return max(2, (int)round($baseMaxPrep + ($totalQty - 1) * 0.6 + $queuePenalty));
    }

    /**
     * Create order + process DEMO payment atomically with MySQL transaction & row locks
     */
    public static function createAndPayOrder(array $cartItems, string $paymentMethod, ?string $couponCode, ?string $idempotencyKey, bool $simulateFailure = false, string $notes = '', int $requestedTableId = 0, string $requestedServiceMode = ''): array {
        $allowedMethods = ['upi_demo', 'card_demo', 'wallet_demo', 'cash_counter'];
        if (!in_array($paymentMethod, $allowedMethods, true)) {
            $paymentMethod = 'upi_demo';
        }

        $isStudentStaff = is_student_or_staff();
        $userId = current_user_id();
        $guestName = $userId ? null : current_user_name();
        $customerRole = $userId ? (current_user_type() === 'staff' ? 'staff' : 'student') : 'guest';

        $globalMode = TableService::getServiceMode();
        if ($globalMode === 'both') {
            if (in_array($requestedServiceMode, ['table_service', 'self_service'], true)) {
                $serviceMode = $requestedServiceMode;
            } else {
                $serviceMode = TableService::getCustomerOrderMode();
            }
        } else {
            $serviceMode = $globalMode;
        }
        $validatedTable = null;
        $validatedTableId = null;

        if ($serviceMode === 'table_service') {
            $candidateTid = $requestedTableId > 0 ? $requestedTableId : (int)($_SESSION['selected_table_id'] ?? 0);
            $validatedTable = TableService::validateActiveTableById($candidateTid);
            if (!$validatedTable) {
                return ['ok' => false, 'error' => 'Please select an active table or scan a valid table QR code before ordering.'];
            }
            $validatedTableId = (int)$validatedTable['id'];
        }

        // Check duplicate submission via idempotency key
        if ($idempotencyKey) {
            $existing = db_fetch_one("SELECT id, order_code, order_status, payment_status FROM orders WHERE idempotency_key = ?", [$idempotencyKey]);
            if ($existing) {
                return [
                    'ok' => $existing['payment_status'] === 'paid',
                    'duplicate' => true,
                    'order_id' => (int)$existing['id'],
                    'order_code' => $existing['order_code'],
                    'error' => $existing['payment_status'] === 'failed' ? 'This payment attempt failed previously.' : null,
                ];
            }
        }

        $summary = self::calculateSummary($cartItems, [], $isStudentStaff, $couponCode);
        if (!$summary['ok']) {
            return $summary;
        }
        if (!empty($summary['coupon_error'])) {
            return ['ok' => false, 'error' => $summary['coupon_error']];
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            // Lock selected table inside transaction so two customers cannot double-book the same table
            if ($serviceMode === 'table_service' && $validatedTableId) {
                $tblLock = $pdo->prepare("SELECT id, table_number, status, is_active FROM canteen_tables WHERE id = ? FOR UPDATE");
                $tblLock->execute([$validatedTableId]);
                $freshTbl = $tblLock->fetch();
                if (!$freshTbl || (int)$freshTbl['is_active'] !== 1 || $freshTbl['status'] === 'disabled') {
                    $pdo->rollBack();
                    return ['ok' => false, 'error' => 'Selected table is unavailable or disabled.'];
                }
                if ($freshTbl['status'] === 'occupied') {
                    $pdo->rollBack();
                    unset($_SESSION['selected_table_id'], $_SESSION['selected_table_number'], $_SESSION['selected_table_qr']);
                    return ['ok' => false, 'error' => "Table {$freshTbl['table_number']} is currently occupied. Please choose a free table."];
                }
            }

            // Re-lock and verify stock inside transaction to prevent overselling under concurrency
            foreach ($summary['items'] as $item) {
                $lock = $pdo->prepare("SELECT id, name, stock_qty, is_available FROM food_items WHERE id = ? FOR UPDATE");
                $lock->execute([$item['food_item_id']]);
                $fresh = $lock->fetch();
                if (!$fresh || (int)$fresh['is_available'] !== 1 || (int)$fresh['stock_qty'] < (int)$item['quantity']) {
                    $pdo->rollBack();
                    return ['ok' => false, 'error' => ($fresh['name'] ?? 'Item') . ' just ran out of sufficient stock. Please review your cart.'];
                }
            }

            $orderCode = generate_order_code();
            $txRef = 'DEMO-TXN-' . strtoupper(bin2hex(random_bytes(5)));

            // Handle simulated demo payment failure safely
            if ($simulateFailure) {
                $failHist = json_encode([[
                    'from_status' => 'pending',
                    'to_status' => 'cancelled',
                    'changed_by' => $userId,
                    'note' => 'Demo payment failed',
                    'created_at' => date('Y-m-d H:i:s'),
                ]]);
                $pdo->prepare(
                    "INSERT INTO orders (order_code, user_id, guest_name, customer_role, idempotency_key, subtotal_normal, role_discount_amount, combo_discount_amount, coupon_discount_amount, tax_amount, total_amount, payment_status, payment_method, is_demo_mode, transaction_ref, gateway_payload, order_status, status_history_json, estimated_prep_min, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'failed', ?, 1, ?, ?, 'cancelled', ?, ?, ?)"
                )->execute([
                    $orderCode, $userId, $guestName, $customerRole, $idempotencyKey ?: null,
                    $summary['subtotal_normal'], $summary['role_discount'], $summary['combo_discount'],
                    $summary['coupon_discount'], $summary['tax_amount'], $summary['total_amount'],
                    $paymentMethod, $txRef, json_encode(['demo' => true, 'simulated_failure' => true]),
                    $failHist, $summary['estimated_prep_min'], $notes ?: 'Demo payment failed'
                ]);
                $orderId = (int)$pdo->lastInsertId();

                foreach ($summary['items'] as $it) {
                    $pdo->prepare(
                        "INSERT INTO order_items (order_id, food_item_id, item_name, quantity, original_unit_price, discount_unit_price, final_unit_price, line_total)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                    )->execute([
                        $orderId, $it['food_item_id'], $it['name'], $it['quantity'],
                        $it['original_unit_price'], $it['discount_unit_price'], $it['discount_unit_price'], $it['line_total']
                    ]);
                }

                if ($userId) {
                    NotificationService::notifyUser($userId, 'payment_failed', 'Demo Payment Failed', "Demo payment for order $orderCode failed. No amount was charged.", "cart.php");
                }
                $pdo->commit();
                return ['ok' => false, 'payment_failed' => true, 'order_id' => $orderId, 'order_code' => $orderCode, 'error' => 'Demo payment failed (simulated). Please retry with another method.'];
            }

            // Confirmed Order Creation (with embedded payment & status history)
            $couponId = !empty($summary['coupon']) ? (int)$summary['coupon']['id'] : null;
            $initHist = json_encode([
                ['from_status' => null, 'to_status' => 'pending', 'changed_by' => $userId, 'note' => 'Order created', 'created_at' => date('Y-m-d H:i:s')],
                ['from_status' => 'pending', 'to_status' => 'confirmed', 'changed_by' => $userId, 'note' => 'Demo payment verified', 'created_at' => date('Y-m-d H:i:s')],
            ]);
            $pdo->prepare(
                "INSERT INTO orders (order_code, user_id, guest_name, customer_role, service_mode, table_id, coupon_id, idempotency_key, subtotal_normal, role_discount_amount, combo_discount_amount, coupon_discount_amount, tax_amount, total_amount, payment_status, payment_method, is_demo_mode, transaction_ref, gateway_payload, paid_at, order_status, service_status, status_history_json, estimated_prep_min, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'paid', ?, 1, ?, ?, NOW(), 'confirmed', 'pending', ?, ?, ?)"
            )->execute([
                $orderCode, $userId, $guestName, $customerRole, $serviceMode, $validatedTableId, $couponId, $idempotencyKey ?: null,
                $summary['subtotal_normal'], $summary['role_discount'], $summary['combo_discount'],
                $summary['coupon_discount'], $summary['tax_amount'], $summary['total_amount'],
                $paymentMethod, $txRef, json_encode(['demo' => true, 'method' => $paymentMethod, 'payer_name' => $userId ? current_user_name() : $guestName]),
                $initHist, $summary['estimated_prep_min'], $notes ?: null
            ]);
            $orderId = (int)$pdo->lastInsertId();

            $autoSoldOut = get_setting('auto_sold_out', '1') === '1';
            foreach ($summary['items'] as $it) {
                $pdo->prepare(
                    "INSERT INTO order_items (order_id, food_item_id, item_name, quantity, original_unit_price, discount_unit_price, final_unit_price, line_total)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                )->execute([
                    $orderId, $it['food_item_id'], $it['name'], $it['quantity'],
                    $it['original_unit_price'], $it['discount_unit_price'], $it['discount_unit_price'], $it['line_total']
                ]);

                // Reduce food stock & auto mark sold out if 0
                $pdo->prepare(
                    "UPDATE food_items
                     SET stock_qty = stock_qty - ?,
                         popularity_score = popularity_score + ?,
                         is_available = CASE WHEN ? = 1 AND (stock_qty - ?) <= 0 THEN 0 ELSE is_available END
                     WHERE id = ?"
                )->execute([$it['quantity'], $it['quantity'] * 0.5, $autoSoldOut ? 1 : 0, $it['quantity'], $it['food_item_id']]);
            }

            // Occupy table if Table Service
            if ($serviceMode === 'table_service' && $validatedTableId) {
                $pdo->prepare("UPDATE canteen_tables SET status = 'occupied' WHERE id = ?")->execute([$validatedTableId]);
            }

            // Increment coupon usage count
            if (!empty($summary['coupon']) && $summary['coupon_discount'] > 0) {
                $pdo->prepare("UPDATE coupons SET used_count = used_count + 1 WHERE id = ?")->execute([(int)$summary['coupon']['id']]);
            }

            // Auto-deduct mapped ingredients
            $invWarnings = [];
            if (get_setting('auto_deduct_ingredients', '1') === '1') {
                $invWarnings = InventoryService::deductForOrder($pdo, $orderId, $summary['items'], $userId);
            }

            // Notifications
            $custLabel = $userId ? current_user_name() : ('Guest: ' . $guestName);
            $tblNote = $validatedTable ? " [Table {$validatedTable['table_number']}]" : " [Self-Service]";
            NotificationService::notifyRole('kitchen', 'order_new', "New Order $orderCode$tblNote", "$custLabel placed an order (" . $summary['total_qty'] . " items, " . money($summary['total_amount']) . ").", 'kitchen/index.php');
            if ($userId) {
                NotificationService::notifyUser($userId, 'payment_success', "Order $orderCode Confirmed", "Demo payment recorded. Kitchen will accept your order shortly.", "order_status.php?order_id=$orderId");
            }

            $pdo->commit();

            // Clear table selection from session once ordered so the occupied table isn't reused
            if ($serviceMode === 'table_service') {
                unset($_SESSION['selected_table_id'], $_SESSION['selected_table_number'], $_SESSION['selected_table_qr']);
            }

            // Remember latest order ID in session for guest tracking convenience
            $_SESSION['last_order_id'] = $orderId;
            $_SESSION['guest_order_ids'] = array_slice(array_unique(array_merge($_SESSION['guest_order_ids'] ?? [], [$orderId])), -10);

            return [
                'ok' => true,
                'order_id' => $orderId,
                'order_code' => $orderCode,
                'service_mode' => $serviceMode,
                'table_number' => $validatedTable['table_number'] ?? null,
                'transaction_ref' => $txRef,
                'total_amount' => $summary['total_amount'],
                'inventory_warnings' => $invWarnings,
            ];
        } catch (Throwable $e) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Order processing failed: ' . $e->getMessage()];
        }
    }

    /**
     * Kitchen accepts order -> records accepted & moves to preparing with estimated time
     */
    public static function kitchenAcceptOrder(int $orderId, int $kitchenStaffId): array {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? FOR UPDATE");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();
            if (!$order || $order['order_status'] !== 'confirmed') {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Order is not in Confirmed state.'];
            }

            $items = db_fetch_all(
                "SELECT oi.*, fi.complexity_score, fi.prep_time_min FROM order_items oi JOIN food_items fi ON fi.id = oi.food_item_id WHERE oi.order_id = ?",
                [$orderId]
            );
            $totalQty = 0; $compSum = 0; $maxPrep = 4;
            foreach ($items as $it) {
                $totalQty += (int)$it['quantity'];
                $compSum += ((int)$it['complexity_score']) * (int)$it['quantity'];
                $maxPrep = max($maxPrep, (int)$it['prep_time_min']);
            }
            $estMin = self::estimatePrepTime(count($items), $totalQty, $totalQty > 0 ? $compSum / $totalQty : 2.0, $maxPrep);

            $qDepth = (int)(db_fetch_one("SELECT COUNT(*) AS q FROM orders WHERE order_status IN ('confirmed','accepted','preparing') AND id != ?", [$orderId])['q'] ?? 0);
            $sCount = max(1, (int)(db_fetch_one("SELECT COUNT(*) AS s FROM users WHERE role_slug='kitchen' AND is_active=1")['s'] ?? 4));
            $hist = self::appendHistory($order['status_history_json'] ?? null, [
                ['from_status' => 'confirmed', 'to_status' => 'accepted', 'changed_by' => $kitchenStaffId, 'note' => 'Kitchen accepted order'],
                ['from_status' => 'accepted', 'to_status' => 'preparing', 'changed_by' => $kitchenStaffId, 'note' => "Preparation started (est. {$estMin} min)"],
            ]);
            $pdo->prepare(
                "UPDATE orders SET order_status = 'preparing', service_status = 'preparing', kitchen_staff_id = ?, estimated_prep_min = ?, prep_queue_depth = ?, prep_staff_count = ?, status_history_json = ?, accepted_at = NOW(), preparing_at = NOW() WHERE id = ?"
            )->execute([$kitchenStaffId, $estMin, $qDepth, $sCount, $hist, $orderId]);

            if ($order['user_id']) {
                NotificationService::notifyUser((int)$order['user_id'], 'order_preparing', "Preparing {$order['order_code']}", "Kitchen accepted your order! Estimated time: about {$estMin} min.", "order_status.php?order_id=$orderId");
            }

            $pdo->commit();
            return ['ok' => true, 'estimated_prep_min' => $estMin];
        } catch (Throwable $e) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Kitchen rejects order with reason -> restores food stock and initiates demo refund
     */
    public static function kitchenRejectOrder(int $orderId, int $kitchenStaffId, string $reason): array {
        $reason = trim($reason) ?: 'Unable to prepare at the moment';
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? FOR UPDATE");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();
            if (!$order || !in_array($order['order_status'], ['confirmed', 'accepted'], true)) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Only confirmed/accepted orders can be rejected.'];
            }

            $hist = self::appendHistory($order['status_history_json'] ?? null, [
                ['from_status' => $order['order_status'], 'to_status' => 'rejected', 'changed_by' => $kitchenStaffId, 'note' => $reason],
            ]);
            $pdo->prepare(
                "UPDATE orders SET order_status = 'rejected', service_status = 'cancelled', payment_status = 'refunded', kitchen_staff_id = ?, rejection_reason = ?, refund_reason = ?, refund_ref = ?, refunded_at = NOW(), status_history_json = ? WHERE id = ?"
            )->execute([$kitchenStaffId, $reason, "Kitchen rejected: $reason", 'DEMO-RFD-' . $orderId, $hist, $orderId]);
            if ($order['table_id']) {
                TableService::syncTableOccupancy($pdo, (int)$order['table_id']);
            }

            // Restore food item stock
            $items = db_fetch_all("SELECT food_item_id, quantity FROM order_items WHERE order_id = ?", [$orderId]);
            foreach ($items as $it) {
                $pdo->prepare("UPDATE food_items SET stock_qty = stock_qty + ?, is_available = 1 WHERE id = ?")
                    ->execute([$it['quantity'], $it['food_item_id']]);
            }

            if ($order['user_id']) {
                NotificationService::notifyUser((int)$order['user_id'], 'refund', "Order {$order['order_code']} Rejected", "Reason: $reason. Demo refund initiated.", "order_status.php?order_id=$orderId");
            }
            $pdo->commit();
            return ['ok' => true];
        } catch (Throwable $e) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Kitchen marks order Ready -> generates sequential token T-01..T-99 & records actual prep time for ML
     */
    public static function kitchenMarkReady(int $orderId, int $kitchenStaffId): array {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? FOR UPDATE");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();
            if (!$order || !in_array($order['order_status'], ['accepted', 'preparing'], true)) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Order is not in Preparing state.'];
            }

            $startTs = $order['preparing_at'] ? strtotime($order['preparing_at']) : strtotime($order['created_at']);
            $actualMin = max(1, (int)round((time() - $startTs) / 60));

            $isTableMode = ($order['service_mode'] === 'table_service');
            $tokenCode = null;
            if (!$isTableMode) {
                $seqStmt = $pdo->prepare(
                    "SELECT COALESCE(MAX(CAST(SUBSTRING(collection_token, 3) AS UNSIGNED)), 0) + 1
                     FROM orders WHERE DATE(ready_at) = CURDATE() AND collection_token LIKE 'T-%' FOR UPDATE"
                );
                $seqStmt->execute();
                $seq = (int)$seqStmt->fetchColumn();
                $tokenCode = 'T-' . str_pad((string)$seq, 2, '0', STR_PAD_LEFT);
            }

            $histNote = $isTableMode ? 'Ready for table service' : "Ready for collection with token $tokenCode";
            $hist = self::appendHistory($order['status_history_json'] ?? null, [
                ['from_status' => $order['order_status'], 'to_status' => 'ready', 'changed_by' => $kitchenStaffId, 'note' => $histNote],
            ]);
            $pdo->prepare(
                "UPDATE orders SET order_status = 'ready', service_status = 'ready', collection_token = ?, actual_prep_min = ?, status_history_json = ?, ready_at = NOW() WHERE id = ?"
            )->execute([$tokenCode, $actualMin, $hist, $orderId]);

            if ($order['user_id']) {
                $notifMsg = $isTableMode
                    ? "Your food is ready and will be served to your table shortly."
                    : "Collect it at the counter with token $tokenCode.";
                NotificationService::notifyUser((int)$order['user_id'], 'order_ready', "Your order {$order['order_code']} is Ready!", $notifMsg, "order_status.php?order_id=$orderId");
            }

            $pdo->commit();
            return ['ok' => true, 'token' => $tokenCode, 'actual_prep_min' => $actualMin];
        } catch (Throwable $e) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Kitchen marks order Served (Table Service) or verifies token & marks Collected (Self-Service)
     */
    public static function kitchenMarkCollected(int $orderId, int $kitchenStaffId, ?string $verifyToken = null): array {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? FOR UPDATE");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();
            if (!$order || $order['order_status'] !== 'ready') {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Order is not in Ready state.'];
            }

            $isTableMode = ($order['service_mode'] === 'table_service');

            if (!$isTableMode && $verifyToken !== null && trim($verifyToken) !== '') {
                if (strcasecmp(trim($verifyToken), (string)$order['collection_token']) !== 0) {
                    $pdo->rollBack();
                    return ['ok' => false, 'error' => 'Collection token mismatch. Expected ' . $order['collection_token']];
                }
            }

            $finalStatus = $isTableMode ? 'served' : 'collected';
            $note = $isTableMode ? 'Served at table' : 'Handed over at counter';
            $hist = self::appendHistory($order['status_history_json'] ?? null, [
                ['from_status' => 'ready', 'to_status' => $finalStatus, 'changed_by' => $kitchenStaffId, 'note' => $note],
            ]);
            $pdo->prepare(
                "UPDATE orders SET order_status = ?, service_status = ?, token_verified_at = IF(? = 0, NOW(), token_verified_at), status_history_json = ?, collected_at = NOW() WHERE id = ?"
            )->execute([$finalStatus, $finalStatus, $isTableMode ? 1 : 0, $hist, $orderId]);

            // Keep table occupied after 'served' while customer is dining; Kitchen frees it after cleaning plates!

            if ($order['user_id']) {
                $msg = $isTableMode ? "Your order {$order['order_code']} has been served. Enjoy your meal!" : "Enjoy your meal! Leave a quick rating anytime.";
                NotificationService::notifyUser((int)$order['user_id'], 'order_collected', "Order {$order['order_code']} " . ucfirst($finalStatus), $msg, "history.php");
            }

            $pdo->commit();
            return ['ok' => true, 'status' => $finalStatus];
        } catch (Throwable $e) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Customer cancel or Admin cancel / demo refund
     */
    public static function cancelOrRefund(int $orderId, int $actorId, bool $isAdminActor, string $reason, bool $asRefund = false): array {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? FOR UPDATE");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();
            if (!$order) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Order not found.'];
            }

            if (!$isAdminActor && (int)$order['user_id'] !== $actorId) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Unauthorized.'];
            }

            if (!$isAdminActor && !in_array($order['order_status'], ['pending', 'confirmed'], true)) {
                // Request refund if already preparing/ready
                $hist = self::appendHistory($order['status_history_json'] ?? null, [
                    ['from_status' => $order['order_status'], 'to_status' => 'refund_requested', 'changed_by' => $actorId, 'note' => $reason],
                ]);
                $pdo->prepare("UPDATE orders SET order_status = 'refund_requested', payment_status = 'refund_requested', cancellation_reason = ?, refund_reason = ?, status_history_json = ? WHERE id = ?")
                    ->execute([$reason, $reason, $hist, $orderId]);
                NotificationService::notifyRole('admin', 'refund', "Refund Requested: {$order['order_code']}", $reason, 'admin/orders.php');
                $pdo->commit();
                return ['ok' => true, 'status' => 'refund_requested'];
            }

            $newStatus = $asRefund ? 'refunded' : 'cancelled';
            $newPayStatus = ($order['payment_status'] === 'paid' || $asRefund) ? 'refunded' : $order['payment_status'];
            $hist = self::appendHistory($order['status_history_json'] ?? null, [
                ['from_status' => $order['order_status'], 'to_status' => $newStatus, 'changed_by' => $actorId, 'note' => $reason],
            ]);

            if ($newPayStatus === 'refunded') {
                $pdo->prepare("UPDATE orders SET order_status = ?, service_status = 'cancelled', payment_status = ?, cancellation_reason = ?, refund_reason = ?, refund_ref = ?, refunded_at = NOW(), status_history_json = ? WHERE id = ?")
                    ->execute([$newStatus, $newPayStatus, $reason, "Demo refund: $reason", 'DEMO-RFD-' . $orderId, $hist, $orderId]);
            } else {
                $pdo->prepare("UPDATE orders SET order_status = ?, service_status = 'cancelled', payment_status = ?, cancellation_reason = ?, status_history_json = ? WHERE id = ?")
                    ->execute([$newStatus, $newPayStatus, $reason, $hist, $orderId]);
            }
            if ($order['table_id']) {
                TableService::syncTableOccupancy($pdo, (int)$order['table_id']);
            }

            // Restore item stock if not collected
            if (in_array($order['order_status'], ['confirmed', 'accepted', 'preparing'], true)) {
                $items = db_fetch_all("SELECT food_item_id, quantity FROM order_items WHERE order_id = ?", [$orderId]);
                foreach ($items as $it) {
                    $pdo->prepare("UPDATE food_items SET stock_qty = stock_qty + ?, is_available = 1 WHERE id = ?")
                        ->execute([$it['quantity'], $it['food_item_id']]);
                }
            }

            if ($order['user_id']) {
                NotificationService::notifyUser((int)$order['user_id'], 'refund', "Order {$order['order_code']} " . ucfirst($newStatus), $reason, "order_status.php?order_id=$orderId");
            }
            $pdo->commit();
            return ['ok' => true, 'status' => $newStatus];
        } catch (Throwable $e) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    private static function appendHistory(?string $existingJson, array $newEntries): string {
        $arr = $existingJson ? json_decode($existingJson, true) : [];
        if (!is_array($arr)) $arr = [];
        $now = date('Y-m-d H:i:s');
        foreach ($newEntries as $ent) {
            $ent['created_at'] = $ent['created_at'] ?? $now;
            $arr[] = $ent;
        }
        return json_encode($arr);
    }
}

