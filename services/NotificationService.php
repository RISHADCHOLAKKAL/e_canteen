<?php
/**
 * Internal Notification Service
 */

require_once __DIR__ . '/../config/database.php';

class NotificationService {
    public static function notifyUser(int $userId, string $type, string $title, string $message, ?string $linkUrl = null): void {
        db_execute(
            "INSERT INTO notifications (record_kind, user_id, target_role, type, title, message, link_url) VALUES ('notification', ?, NULL, ?, ?, ?, ?)",
            [$userId, $type, $title, $message, $linkUrl]
        );
    }

    public static function notifyRole(string $role, string $type, string $title, string $message, ?string $linkUrl = null): void {
        db_execute(
            "INSERT INTO notifications (record_kind, user_id, target_role, type, title, message, link_url) VALUES ('notification', NULL, ?, ?, ?, ?, ?)",
            [$role, $type, $title, $message, $linkUrl]
        );
    }

    public static function getForCurrentUser(int $limit = 30): array {
        $uid = $_SESSION['user_id'] ?? null;
        $role = $_SESSION['auth_role'] ?? 'guest';
        $userType = $_SESSION['user_type'] ?? 'guest';

        if ($uid) {
            return db_fetch_all(
                "SELECT * FROM notifications
                 WHERE record_kind = 'notification' AND (user_id = ? OR target_role IN (?, ?, 'all'))
                 ORDER BY created_at DESC LIMIT ?",
                [(int)$uid, $role, $userType, $limit]
            );
        }
        return db_fetch_all(
            "SELECT * FROM notifications
             WHERE record_kind = 'notification' AND user_id IS NULL AND target_role IN ('guest', 'all')
             ORDER BY created_at DESC LIMIT ?",
            [$limit]
        );
    }

    public static function unreadCount(): int {
        $uid = $_SESSION['user_id'] ?? null;
        $role = $_SESSION['auth_role'] ?? 'guest';
        $userType = $_SESSION['user_type'] ?? 'guest';

        if ($uid) {
            $row = db_fetch_one(
                "SELECT COUNT(*) AS cnt FROM notifications
                 WHERE record_kind = 'notification' AND is_read = 0 AND (user_id = ? OR target_role IN (?, ?, 'all'))",
                [(int)$uid, $role, $userType]
            );
        } else {
            $row = db_fetch_one(
                "SELECT COUNT(*) AS cnt FROM notifications
                 WHERE record_kind = 'notification' AND is_read = 0 AND user_id IS NULL AND target_role IN ('guest', 'all')"
            );
        }
        return (int)($row['cnt'] ?? 0);
    }

    public static function markRead(int $notificationId): void {
        $uid = $_SESSION['user_id'] ?? null;
        if ($uid) {
            db_execute("UPDATE notifications SET is_read = 1 WHERE id = ? AND record_kind = 'notification' AND (user_id = ? OR user_id IS NULL)", [$notificationId, (int)$uid]);
        } else {
            db_execute("UPDATE notifications SET is_read = 1 WHERE id = ? AND record_kind = 'notification' AND user_id IS NULL", [$notificationId]);
        }
    }

    public static function markAllRead(): void {
        $uid = $_SESSION['user_id'] ?? null;
        $role = $_SESSION['auth_role'] ?? 'guest';
        $userType = $_SESSION['user_type'] ?? 'guest';
        if ($uid) {
            db_execute(
                "UPDATE notifications SET is_read = 1 WHERE record_kind = 'notification' AND is_read = 0 AND (user_id = ? OR target_role IN (?, ?, 'all'))",
                [(int)$uid, $role, $userType]
            );
        } else {
            db_execute(
                "UPDATE notifications SET is_read = 1 WHERE record_kind = 'notification' AND is_read = 0 AND user_id IS NULL AND target_role IN ('guest', 'all')"
            );
        }
    }
}

