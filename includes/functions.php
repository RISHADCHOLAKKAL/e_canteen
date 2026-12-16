<?php
/**
 * Shared Utility, Formatting, Validation, Upload & Audit Helpers
 */

require_once __DIR__ . '/../config/database.php';

function e(?string $str): string {
    return htmlspecialchars((string)$str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money(float|string|null $amount): string {
    $val = (float)($amount ?? 0);
    $sym = get_setting('currency_symbol', 'Rs.');
    return $sym . number_format($val, $val == floor($val) ? 0 : 2);
}

function money_dec(float|string|null $amount): string {
    $val = (float)($amount ?? 0);
    $sym = get_setting('currency_symbol', 'Rs.');
    return $sym . number_format($val, 2);
}

function json_response(array $payload, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function read_json_input(): array {
    $raw = file_get_contents('php://input');
    if (!$raw) {
        return $_POST;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $_POST;
}

function client_ip(): string {
    return substr($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1', 0, 45);
}

function audit_log(?int $userId, ?string $roleSlug, string $action, ?string $entityType = null, ?int $entityId = null, string $details = ''): void {
    try {
        db_execute(
            "INSERT INTO notifications (record_kind, user_id, target_role, type, title, message, entity_type, entity_id, ip_address, is_read)
             VALUES ('audit', ?, ?, 'audit', ?, ?, ?, ?, ?, 1)",
            [$userId, $roleSlug, $action, $details, $entityType, $entityId, client_ip()]
        );
    } catch (Throwable $e) {
        // Non-fatal logging failure
    }
}

function flash_set(string $type, string $message): void {
    $_SESSION['flash_' . $type] = $message;
}

function flash_get(string $type): ?string {
    $key = 'flash_' . $type;
    if (!empty($_SESSION[$key])) {
        $msg = $_SESSION[$key];
        unset($_SESSION[$key]);
        return $msg;
    }
    return null;
}

function slugify(string $text): string {
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-') ?: ('item-' . time());
}

function generate_order_code(): string {
    $row = db_fetch_one("SELECT MAX(id) AS max_id FROM orders");
    $next = ((int)($row['max_id'] ?? 0)) + 1001;
    return '#EC' . $next;
}

function current_season(): string {
    $configured = get_setting('current_season', '');
    if (in_array($configured, ['winter', 'summer', 'monsoon', 'exam'], true)) {
        return $configured;
    }
    $m = (int)date('n');
    if (in_array($m, [11, 12, 1, 2], true)) return 'winter';
    if (in_array($m, [3, 4, 5], true)) return 'summer';
    return 'monsoon';
}

function resolve_todays_special_id(): ?int {
    $marked = db_fetch_one("SELECT id FROM food_items WHERE is_todays_special = 1 AND is_available = 1 LIMIT 1");
    if ($marked) {
        return (int)$marked['id'];
    }
    $dayName = date('l');
    $wm = db_fetch_one("SELECT setting_value FROM system_settings WHERE setting_key = ?", ['weekly_' . $dayName]);
    return $wm ? (int)$wm['setting_value'] : null;
}

function validate_uploaded_image(array $file, string $subDir = 'food'): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Upload failed or no file selected.'];
    }
    if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Image must be 2MB or smaller.'];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => 'Only JPG, PNG, or WEBP images are allowed.'];
    }
    $targetDir = ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $subDir;
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }
    $filename = bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
    $dest = $targetDir . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['ok' => false, 'error' => 'Failed to save uploaded image.'];
    }
    return ['ok' => true, 'path' => 'uploads/' . $subDir . '/' . $filename];
}

function order_status_badge_class(string $status): string {
    return match ($status) {
        'confirmed' => 'badge-status-confirmed',
        'accepted'  => 'badge-status-accepted',
        'preparing' => 'badge-status-preparing',
        'ready'     => 'badge-status-ready',
        'served'    => 'badge-status-collected',
        'collected' => 'badge-status-collected',
        'cancelled', 'rejected' => 'badge-status-cancelled',
        'refund_requested', 'refunded' => 'badge-status-refund',
        default => 'badge-status-pending',
    };
}

function order_status_label(string $status): string {
    return match ($status) {
        'pending'          => 'Pending',
        'confirmed'        => 'Confirmed',
        'accepted'         => 'Accepted',
        'preparing'        => 'Preparing',
        'ready'            => 'Ready',
        'served'           => 'Served',
        'collected'        => 'Collected',
        'cancelled'        => 'Cancelled',
        'rejected'         => 'Rejected',
        'refund_requested' => 'Refund Requested',
        'refunded'         => 'Refunded',
        default            => ucfirst($status),
    };
}

