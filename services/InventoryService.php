<?php
/**
 * Inventory, Ingredient Deduction & Wastage Service (5NF Schema)
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/NotificationService.php';

class InventoryService {
    /**
     * Deduct mapped ingredients for confirmed order items inside an active DB transaction.
     * Never allows ingredient stock to become negative.
     */
    public static function deductForOrder(PDO $pdo, int $orderId, array $orderItems, ?int $actorUserId = null): array {
        $warnings = [];
        $neededByIng = [];
        foreach ($orderItems as $item) {
            $foodId = (int)$item['food_item_id'];
            $qty = (int)$item['quantity'];
            $stmt = $pdo->prepare(
                "SELECT fi.ingredient_id, fi.quantity_required, ing.name, ing.unit, ing.min_stock_level
                 FROM food_ingredients fi
                 JOIN ingredients ing ON ing.id = fi.ingredient_id
                 WHERE fi.food_item_id = ?"
            );
            $stmt->execute([$foodId]);
            foreach ($stmt->fetchAll() as $rec) {
                $ingId = (int)$rec['ingredient_id'];
                if (!isset($neededByIng[$ingId])) {
                    $neededByIng[$ingId] = [
                        'name' => $rec['name'],
                        'unit' => $rec['unit'],
                        'min_stock_level' => (float)$rec['min_stock_level'],
                        'qty' => 0.0,
                    ];
                }
                $neededByIng[$ingId]['qty'] += ((float)$rec['quantity_required']) * $qty;
            }
        }

        foreach ($neededByIng as $ingId => $info) {
            $lockStmt = $pdo->prepare("SELECT id, current_stock FROM ingredients WHERE id = ? FOR UPDATE");
            $lockStmt->execute([$ingId]);
            $ing = $lockStmt->fetch();
            if (!$ing) {
                continue;
            }
            $current = (float)$ing['current_stock'];
            $deduct = $info['qty'];
            if ($current < $deduct) {
                $actualDeduct = max(0.0, $current);
                $newBalance = 0.0;
                $warnings[] = "Insufficient ingredient stock for {$info['name']} (needed {$deduct}{$info['unit']}, had {$current}{$info['unit']}).";
            } else {
                $actualDeduct = $deduct;
                $newBalance = round($current - $actualDeduct, 2);
            }

            if ($actualDeduct > 0) {
                $pdo->prepare("UPDATE ingredients SET current_stock = ? WHERE id = ?")->execute([$newBalance, $ingId]);
                $pdo->prepare(
                    "INSERT INTO inventory_transactions (ingredient_id, transaction_type, quantity_change, balance_after, reference_type, reference_id, notes, created_by)
                     VALUES (?, 'order_deduction', ?, ?, 'order', ?, ?, ?)"
                )->execute([
                    $ingId,
                    -$actualDeduct,
                    $newBalance,
                    $orderId,
                    "Auto-deducted for Order #$orderId",
                    $actorUserId
                ]);
            }

            if ($newBalance <= $info['min_stock_level']) {
                $msg = "{$info['name']} is low ({$newBalance}{$info['unit']} left; min {$info['min_stock_level']}{$info['unit']}).";
                $warnings[] = $msg;
                NotificationService::notifyRole('admin', 'low_stock', 'Low Ingredient Stock Alert', $msg, 'admin/inventory.php');
                NotificationService::notifyRole('kitchen', 'low_stock', 'Low Ingredient Stock Alert', $msg, 'kitchen/inventory.php');
            }
        }

        return $warnings;
    }

    /**
     * Adjust ingredient stock manually (stock_in, stock_out, adjustment, wastage, expired)
     */
    public static function adjustStock(int $ingredientId, string $type, float $qty, string $notes = '', ?string $expiryDate = null, ?int $userId = null): array {
        if ($qty <= 0) {
            return ['ok' => false, 'error' => 'Quantity must be greater than zero.'];
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $ing = $pdo->prepare("SELECT id, name, unit, min_stock_level, current_stock FROM ingredients WHERE id = ? FOR UPDATE");
            $ing->execute([$ingredientId]);
            $row = $ing->fetch();
            if (!$row) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Ingredient record not found.'];
            }

            $current = (float)$row['current_stock'];
            $isOut = in_array($type, ['stock_out', 'wastage', 'expired'], true);
            $delta = $isOut ? -$qty : $qty;
            $newBalance = round($current + $delta, 2);

            if ($newBalance < 0) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => "Insufficient stock for {$row['name']}. Current balance is {$current}{$row['unit']}."];
            }

            $updateSql = "UPDATE ingredients SET current_stock = ?" . ($type === 'stock_in' ? ", last_restocked_at = NOW()" : "") . ($expiryDate ? ", expiry_date = ?" : "") . " WHERE id = ?";
            $params = [$newBalance];
            if ($expiryDate) $params[] = $expiryDate;
            $params[] = $row['id'];
            $pdo->prepare($updateSql)->execute($params);

            $pdo->prepare(
                "INSERT INTO inventory_transactions (ingredient_id, transaction_type, quantity_change, balance_after, reference_type, notes, created_by)
                 VALUES (?, ?, ?, ?, 'manual', ?, ?)"
            )->execute([$ingredientId, $type, $delta, $newBalance, $notes ?: ucfirst(str_replace('_', ' ', $type)), $userId]);

            if ($newBalance <= (float)$row['min_stock_level']) {
                $msg = "{$row['name']} dropped to {$newBalance}{$row['unit']} (min {$row['min_stock_level']}{$row['unit']}).";
                NotificationService::notifyRole('admin', 'low_stock', 'Low Stock Warning', $msg, 'admin/inventory.php');
                NotificationService::notifyRole('kitchen', 'low_stock', 'Low Stock Warning', $msg, 'kitchen/inventory.php');
            }

            $pdo->commit();
            return ['ok' => true, 'new_balance' => $newBalance];
        } catch (Throwable $e) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Database error updating inventory: ' . $e->getMessage()];
        }
    }

    public static function getLowStockItems(): array {
        return db_fetch_all(
            "SELECT * FROM ingredients
             WHERE is_active = 1 AND current_stock <= min_stock_level
             ORDER BY (current_stock / GREATEST(min_stock_level, 1)) ASC"
        );
    }

    public static function getExpiringSoon(int $days = 5): array {
        return db_fetch_all(
            "SELECT name, unit, current_stock, expiry_date, DATEDIFF(expiry_date, CURDATE()) AS days_left
             FROM ingredients
             WHERE is_active = 1 AND expiry_date IS NOT NULL AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL ? DAY)
             ORDER BY expiry_date ASC",
            [$days]
        );
    }
}
