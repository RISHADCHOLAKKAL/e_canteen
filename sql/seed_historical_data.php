<?php
/**
 * Idempotent 45-Day Realistic Historical Seeder for E-Canteen & ML Training
 * Run via CLI: php sql/seed_historical_data.php
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../ml/MLManager.php';

$existingOrders = (int)(db_fetch_one("SELECT COUNT(*) AS c FROM orders")['c'] ?? 0);
if ($existingOrders >= 50) {
    echo "Database already contains $existingOrders orders. Skipping duplicate seeding.\n";
    exit(0);
}

$pdo = db();
$pdo->beginTransaction();

try {
    $foods = db_fetch_all("SELECT * FROM food_items");
    $foodById = [];
    foreach ($foods as $f) $foodById[(int)$f['id']] = $f;

    $studentIds = [6, 7, 8, 9, 10];
    $kitchenIds = [2, 3, 4, 5];
    $guestNames = ['Rahul', 'Sneha', 'Vikram', 'Deepa', 'Aravind'];
    $methods = ['upi_demo', 'card_demo', 'wallet_demo'];

    mt_srand(20261213); // Deterministic academic seed

    $orderSeq = 1001;
    // Generate 44 past days of realistic canteen order history
    for ($daysAgo = 44; $daysAgo >= 1; $daysAgo--) {
        $dateStr = date('Y-m-d', strtotime("-$daysAgo day"));
        $dow = (int)date('N', strtotime($dateStr)); // 1=Mon..7=Sun
        $isSunday = ($dow === 7);

        $ordersToday = $isSunday ? mt_rand(2, 3) : mt_rand(5, 8);
        $dailySoldByFood = [];
        $tokenSeq = 1;

        for ($k = 0; $k < $ordersToday; $k++) {
            // Peak hour distribution (12:00-13:59 heaviest, plus 10am & 4pm snack breaks)
            $hourPool = [9, 10, 10, 12, 12, 12, 13, 13, 13, 15, 16, 16];
            $hr = $hourPool[array_rand($hourPool)];
            $min = mt_rand(0, 59);
            $createdAt = sprintf('%s %02d:%02d:00', $dateStr, $hr, $min);

            $isGuest = (mt_rand(1, 100) <= 20);
            $uid = $isGuest ? null : $studentIds[array_rand($studentIds)];
            $gName = $isGuest ? $guestNames[array_rand($guestNames)] : null;
            $cRole = $isGuest ? 'guest' : ($uid === 7 ? 'staff' : 'student');

            // Realistic basket patterns (Tea+Samosa, Masala Dosa+Tea, Veg Meals+Lime Juice, Chicken Biriyani)
            $basket = [];
            $pattern = mt_rand(1, 100);
            if ($pattern <= 28) {
                $basket = [4 => mt_rand(1, 2), 5 => mt_rand(1, 2)]; // Tea + Samosa
            } elseif ($pattern <= 50) {
                $basket = [2 => 1, 4 => 1]; // Masala Dosa + Tea
            } elseif ($pattern <= 68) {
                $basket = [1 => 1, 6 => 1]; // Veg Meals + Lime Juice
            } elseif ($pattern <= 82) {
                $basket = [7 => 1, 15 => 1]; // Chicken Biriyani + Cold Coffee
            } else {
                $f1 = $foods[array_rand($foods)]['id'];
                $basket[(int)$f1] = mt_rand(1, 2);
                if (mt_rand(1, 100) <= 50) {
                    $f2 = $foods[array_rand($foods)]['id'];
                    $basket[(int)$f2] = 1;
                }
            }

            $subNorm = 0.0; $subRole = 0.0; $totalQty = 0; $compSum = 0;
            foreach ($basket as $fid => $qty) {
                $f = $foodById[$fid];
                $subNorm += (float)$f['normal_price'] * $qty;
                $subRole += ($cRole === 'guest' ? (float)$f['normal_price'] : (float)$f['student_price']) * $qty;
                $totalQty += $qty;
                $compSum += (int)$f['complexity_score'] * $qty;
            }
            $roleDisc = round($subNorm - $subRole, 2);
            $totalAmt = round($subRole, 2);

            // Simulate occasional failed payment / cancellation (higher for user 10 to give Model 8 real anomaly signal!)
            $isFail = ($uid === 10 && $k === 0 && $daysAgo % 7 === 0);
            $isCancel = (!$isFail && $uid === 10 && $k === 1 && $daysAgo % 9 === 0);

            $orderCode = '#EC' . ($orderSeq++);
            $kStaff = $kitchenIds[array_rand($kitchenIds)];
            $avgComp = round($compSum / max(1, $totalQty), 2);
            $qDepth = mt_rand(0, 5);
            $actualPrep = max(2, (int)round(2.0 + count($basket) * 0.8 + $totalQty * 0.7 + $avgComp * 1.1 + $qDepth * 0.6 + mt_rand(-1, 2)));
            $estPrep = max(2, $actualPrep + mt_rand(-1, 1));

            $payStatus = $isFail ? 'failed' : 'paid';
            $ordStatus = ($isFail || $isCancel) ? 'cancelled' : 'collected';
            $tok = $ordStatus === 'collected' ? ('T-' . str_pad((string)$tokenSeq++, 2, '0', STR_PAD_LEFT)) : null;

            $acceptTs = date('Y-m-d H:i:s', strtotime($createdAt) + 60);
            $readyTs = date('Y-m-d H:i:s', strtotime($acceptTs) + ($actualPrep * 60));
            $collTs = date('Y-m-d H:i:s', strtotime($readyTs) + 120);

            $payMethod = $methods[array_rand($methods)];
            $txRef = 'DEMO-SEED-' . ($orderSeq);
            $histJson = json_encode([
                ['from_status' => null, 'to_status' => 'pending', 'changed_by' => $uid, 'note' => 'Order created', 'created_at' => $createdAt],
                ['from_status' => 'pending', 'to_status' => $ordStatus, 'changed_by' => $kStaff, 'note' => $isFail ? 'Demo payment failed' : 'Seeded order', 'created_at' => $collTs],
            ]);

            $pdo->prepare(
                "INSERT INTO orders (order_code, user_id, guest_name, customer_role, subtotal_normal, role_discount_amount, total_amount, payment_status, payment_method, is_demo_mode, transaction_ref, paid_at, order_status, service_status, status_history_json, collection_token, estimated_prep_min, actual_prep_min, prep_queue_depth, prep_staff_count, kitchen_staff_id, accepted_at, preparing_at, ready_at, collected_at, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, 4, ?, ?, ?, ?, ?, ?)"
            )->execute([
                $orderCode, $uid, $gName, $cRole, $subNorm, $roleDisc, $totalAmt,
                $payStatus, $payMethod, $txRef, $isFail ? null : $createdAt,
                $ordStatus, $ordStatus === 'collected' ? 'collected' : 'cancelled', $histJson,
                $tok, $estPrep, $actualPrep, $qDepth, $kStaff,
                $acceptTs, $acceptTs, $readyTs, $collTs, $createdAt
            ]);
            $oid = (int)$pdo->lastInsertId();

            foreach ($basket as $fid => $qty) {
                $f = $foodById[$fid];
                $uNorm = (float)$f['normal_price'];
                $uDisc = $cRole === 'guest' ? $uNorm : (float)$f['student_price'];
                $pdo->prepare(
                    "INSERT INTO order_items (order_id, food_item_id, item_name, quantity, original_unit_price, discount_unit_price, final_unit_price, line_total)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                )->execute([$oid, $fid, $f['name'], $qty, $uNorm, $uDisc, $uDisc, round($uDisc * $qty, 2)]);

                if ($ordStatus === 'collected') {
                    $dailySoldByFood[$fid] = ($dailySoldByFood[$fid] ?? 0) + $qty;
                }
            }
        }

        // Record realistic daily wastage in unified inventory_transactions
        foreach ([1, 2, 4, 5, 6, 12] as $wfid) {
            $sold = $dailySoldByFood[$wfid] ?? 0;
            $extraBuffer = in_array($wfid, [12, 6], true) ? mt_rand(2, 5) : mt_rand(0, 2);
            $prep = max($sold, $sold + $extraBuffer);
            $unsold = $prep - $sold;
            $pct = $prep > 0 ? round(($unsold / $prep) * 100, 2) : 0.0;
            $loss = round($unsold * (float)$foodById[$wfid]['student_price'], 2);
            $pdo->prepare(
                "INSERT INTO inventory_transactions (food_item_id, record_date, transaction_type, quantity_change, balance_after, prepared_qty, sold_qty, unsold_qty, wastage_pct, estimated_loss, reference_type, notes)
                 VALUES (?, ?, 'daily_wastage', ?, 0, ?, ?, ?, ?, ?, 'wastage', 'End of day unsold')
                 ON DUPLICATE KEY UPDATE prepared_qty=VALUES(prepared_qty), sold_qty=VALUES(sold_qty), unsold_qty=VALUES(unsold_qty), wastage_pct=VALUES(wastage_pct), estimated_loss=VALUES(estimated_loss), quantity_change=VALUES(quantity_change)"
            )->execute([$wfid, $dateStr, -$unsold, $prep, $sold, $unsold, $pct, $loss]);
        }
    }

    // Seed 3 live orders for TODAY so Kitchen Dashboard & Admin Dashboard look alive immediately!
    $liveOrders = [
        ['code' => '#EC' . ($orderSeq++), 'uid' => 6, 'guest' => null, 'role' => 'student', 'status' => 'confirmed', 'tok' => null, 'items' => [[2, 1], [4, 1]]],
        ['code' => '#EC' . ($orderSeq++), 'uid' => null, 'guest' => 'Rahul', 'role' => 'guest', 'status' => 'preparing', 'tok' => null, 'items' => [[1, 1], [5, 1]]],
        ['code' => '#EC' . ($orderSeq++), 'uid' => 7, 'guest' => null, 'role' => 'staff', 'status' => 'ready', 'tok' => 'T-01', 'items' => [[1, 1], [2, 1], [3, 1]]],
    ];
    foreach ($liveOrders as $idx => $lo) {
        $subN = 0; $subR = 0;
        foreach ($lo['items'] as [$fid, $q]) {
            $f = $foodById[$fid];
            $subN += (float)$f['normal_price'] * $q;
            $subR += ($lo['role'] === 'guest' ? (float)$f['normal_price'] : (float)$f['student_price']) * $q;
        }
        $pdo->prepare(
            "INSERT INTO orders (order_code, user_id, guest_name, customer_role, subtotal_normal, role_discount_amount, total_amount, payment_status, payment_method, is_demo_mode, transaction_ref, paid_at, order_status, service_status, collection_token, estimated_prep_min, kitchen_staff_id, accepted_at, preparing_at, ready_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'paid', 'upi_demo', 1, ?, NOW(), ?, ?, ?, 5, ?, ?, ?, ?, NOW())"
        )->execute([
            $lo['code'], $lo['uid'], $lo['guest'], $lo['role'], $subN, round($subN - $subR, 2), round($subR, 2),
            'DEMO-LIVE-' . $lo['code'],
            $lo['status'], $lo['status'] === 'confirmed' ? 'pending' : $lo['status'],
            $lo['tok'], $lo['status'] !== 'confirmed' ? 2 : null,
            $lo['status'] !== 'confirmed' ? date('Y-m-d H:i:s', strtotime('-4 min')) : null,
            $lo['status'] !== 'confirmed' ? date('Y-m-d H:i:s', strtotime('-4 min')) : null,
            $lo['status'] === 'ready' ? date('Y-m-d H:i:s', strtotime('-1 min')) : null
        ]);
        $oid = (int)$pdo->lastInsertId();
        foreach ($lo['items'] as [$fid, $q]) {
            $f = $foodById[$fid];
            $uD = $lo['role'] === 'guest' ? (float)$f['normal_price'] : (float)$f['student_price'];
            $pdo->prepare("INSERT INTO order_items (order_id, food_item_id, item_name, quantity, original_unit_price, discount_unit_price, final_unit_price, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$oid, $fid, $f['name'], $q, $f['normal_price'], $uD, $uD, round($uD * $q, 2)]);
        }
    }

    // Seed sample reviews & feedback into unified complaints table
    $pdo->prepare("INSERT INTO complaints (entry_type, user_id, food_item_id, category, subject, description, rating, is_approved, status) VALUES ('review', 6, 2, 'food_quality', 'Dish Review', 'Crispy masala dosa with fresh coconut chutney!', 5, 1, 'resolved'), ('review', 7, 1, 'food_quality', 'Dish Review', 'Wholesome campus Veg Meals at great staff pricing.', 5, 1, 'resolved')")
        ->execute();
    $pdo->prepare("INSERT INTO complaints (entry_type, user_id, category, subject, description, rating, status) VALUES ('feedback', 6, 'service', 'Quality 5/5 · Speed 5/5 · Hygiene 5/5', 'Live token tracking saves so much break time!', 5, 'resolved')")
        ->execute();

    $pdo->commit();
    echo "Seeded 45 days of historical orders, wastage & live today orders!\n";

    // Now train all 6 ML models on the real database records
    $mlResults = MLManager::trainAll('auto', 1);
    echo "ML Initial Training Results:\n" . json_encode($mlResults, JSON_PRETTY_PRINT) . "\n";
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "Seeding error: " . $e->getMessage() . "\n");
    exit(1);
}

