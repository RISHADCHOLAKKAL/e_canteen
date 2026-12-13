<?php
/**
 * Table Management, QR Validation & Admin-Controlled Service Mode Service
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

class TableService {
    public static function getServiceMode(): string {
        try {
            $row = db_fetch_one("SELECT service_mode FROM service_settings WHERE id = 1");
            if ($row && in_array($row['service_mode'], ['table_service', 'self_service'], true)) {
                return $row['service_mode'];
            }
        } catch (Throwable $e) {
            // Fallback if table not yet migrated
        }
        return 'self_service';
    }

    public static function isTableService(): bool {
        return self::getServiceMode() === 'table_service';
    }

    public static function setServiceMode(string $mode, int $adminId): array {
        if (!in_array($mode, ['table_service', 'self_service'], true)) {
            return ['ok' => false, 'error' => 'Invalid service mode.'];
        }
        db_execute(
            "INSERT INTO service_settings (id, service_mode) VALUES (1, ?) ON DUPLICATE KEY UPDATE service_mode = VALUES(service_mode)",
            [$mode]
        );
        audit_log($adminId, 'admin', 'change_service_mode', 'service_settings', 1, 'Switched Canteen Service Mode to ' . $mode);
        return ['ok' => true, 'service_mode' => $mode];
    }

    public static function generateQrToken(string $tableNumber): string {
        $clean = preg_replace('/[^A-Z0-9]/', '', strtoupper($tableNumber)) ?: 'TBL';
        return 'TBL-' . $clean . '-' . strtoupper(bin2hex(random_bytes(4)));
    }

    public static function listTablesWithOrders(): array {
        $tables = db_fetch_all("SELECT * FROM canteen_tables ORDER BY table_number ASC");
        $activeOrders = db_fetch_all(
            "SELECT o.id, o.order_code, o.table_id, o.order_status, o.service_status, o.total_amount, o.created_at,
                    COALESCE(u.name, o.guest_name, 'Guest') AS customer_name
             FROM orders o
             LEFT JOIN users u ON u.id = o.user_id
             WHERE o.table_id IS NOT NULL
               AND (o.order_status IN ('pending','confirmed','accepted','preparing','ready')
                    OR (o.order_status IN ('served','collected') AND DATE(o.created_at) = CURDATE()))
             ORDER BY o.created_at DESC"
        );

        $byTableActive = [];
        $byTableCompleted = [];
        foreach ($activeOrders as $ord) {
            $tid = (int)$ord['table_id'];
            if (in_array($ord['order_status'], ['pending', 'confirmed', 'accepted', 'preparing', 'ready'], true)) {
                $byTableActive[$tid][] = $ord;
            } else {
                $byTableCompleted[$tid][] = $ord;
            }
        }

        foreach ($tables as &$t) {
            $tid = (int)$t['id'];
            $t['active_orders'] = $byTableActive[$tid] ?? [];
            $t['completed_today_orders'] = $byTableCompleted[$tid] ?? [];
            $t['pending_count'] = count($t['active_orders']);
            $t['completed_count'] = count($t['completed_today_orders']);
        }
        return $tables;
    }

    public static function getCustomerSelectableTables(): array {
        return db_fetch_all(
            "SELECT id, table_number, capacity, status FROM canteen_tables
             WHERE is_active = 1 AND status != 'disabled'
             ORDER BY table_number ASC"
        );
    }

    /**
     * Server-side validation of table_id (never trusts frontend blindly)
     */
    public static function validateActiveTableById(int $tableId): ?array {
        if ($tableId <= 0) return null;
        $t = db_fetch_one("SELECT * FROM canteen_tables WHERE id = ? AND is_active = 1 AND status != 'disabled'", [$tableId]);
        return $t ?: null;
    }

    /**
     * Server-side validation of scanned QR code token
     */
    public static function validateAndBindQr(string $qrCode): array {
        $qrCode = trim($qrCode);
        if ($qrCode === '') {
            return ['ok' => false, 'error' => 'Invalid or empty table QR code.'];
        }
        $t = db_fetch_one("SELECT * FROM canteen_tables WHERE qr_code = ?", [$qrCode]);
        if (!$t) {
            return ['ok' => false, 'error' => 'Invalid table QR code. Please scan an official canteen table QR.'];
        }
        if ((int)$t['is_active'] !== 1 || $t['status'] === 'disabled') {
            return ['ok' => false, 'error' => "Table {$t['table_number']} is currently disabled. Please choose another table."];
        }
        $_SESSION['selected_table_id'] = (int)$t['id'];
        $_SESSION['selected_table_number'] = $t['table_number'];
        $_SESSION['selected_table_qr'] = $t['qr_code'];
        return ['ok' => true, 'table' => $t];
    }

    public static function bindSelectedTableId(int $tableId): array {
        $t = self::validateActiveTableById($tableId);
        if (!$t) {
            return ['ok' => false, 'error' => 'Selected table is unavailable or disabled.'];
        }
        if ($t['status'] === 'occupied') {
            // Allow if already bound to current session, otherwise check if occupied
            $boundId = (int)($_SESSION['selected_table_id'] ?? 0);
            if ($boundId !== (int)$t['id']) {
                return ['ok' => false, 'error' => "Table {$t['table_number']} is currently occupied. Please select an available table."];
            }
        }
        $_SESSION['selected_table_id'] = (int)$t['id'];
        $_SESSION['selected_table_number'] = $t['table_number'];
        $_SESSION['selected_table_qr'] = $t['qr_code'];
        return ['ok' => true, 'table' => $t];
    }

    public static function getSessionTable(): ?array {
        $tid = (int)($_SESSION['selected_table_id'] ?? 0);
        if ($tid <= 0) return null;
        $t = self::validateActiveTableById($tid);
        if (!$t) {
            unset($_SESSION['selected_table_id'], $_SESSION['selected_table_number'], $_SESSION['selected_table_qr']);
            return null;
        }
        return $t;
    }

    /**
     * Automatically sync table status based on remaining active orders inside a transaction
     */
    public static function syncTableOccupancy(PDO $pdo, ?int $tableId): void {
        if (!$tableId) return;
        $tStmt = $pdo->prepare("SELECT id, is_active, status FROM canteen_tables WHERE id = ? FOR UPDATE");
        $tStmt->execute([$tableId]);
        $table = $tStmt->fetch();
        if (!$table || (int)$table['is_active'] !== 1 || $table['status'] === 'disabled') {
            return;
        }

        $cntStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM orders WHERE table_id = ? AND order_status IN ('pending','confirmed','accepted','preparing','ready')"
        );
        $cntStmt->execute([$tableId]);
        $activeCount = (int)$cntStmt->fetchColumn();

        $newStatus = $activeCount > 0 ? 'occupied' : 'available';
        $pdo->prepare("UPDATE canteen_tables SET status = ? WHERE id = ?")->execute([$newStatus, $tableId]);
    }
}

