<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/NotificationService.php';

require_role(['student_staff', 'guest', 'admin', 'kitchen'], true);

$action = $_GET['action'] ?? '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}
require_api_csrf();
$data = read_json_input();
$uid = current_user_id();

if ($action === 'mark_notif_read') {
    $id = (int)($data['id'] ?? 0);
    if ($id > 0) NotificationService::markRead($id);
    json_response(['ok' => true, 'unread' => NotificationService::unreadCount()]);
}

if ($action === 'mark_all_notifs_read') {
    NotificationService::markAllRead();
    json_response(['ok' => true, 'unread' => 0]);
}

if ($action === 'update_profile') {
    if (!is_student_or_staff() || !$uid) {
        json_response(['ok' => false, 'error' => 'Only Students & Staff can edit profile.'], 403);
    }
    $name = trim($data['name'] ?? '');
    $phone = trim($data['phone'] ?? '');
    $dept = trim($data['department'] ?? '');
    $diet = $data['dietary_preference'] ?? 'all';
    $spice = $data['spice_preference'] ?? 'medium';

    if ($name !== '') {
        db_execute(
            "UPDATE users SET name = ?, phone = ?, department = ?, dietary_preference = ?, spice_preference = ? WHERE id = ?",
            [$name, $phone ?: null, $dept ?: null, $diet, $spice, $uid]
        );
        $_SESSION['user_name'] = $name;
    } else {
        db_execute("UPDATE users SET dietary_preference = ?, spice_preference = ? WHERE id = ?", [$diet, $spice, $uid]);
    }
    json_response(['ok' => true, 'message' => 'Profile & food preferences updated!']);
}

if ($action === 'submit_complaint') {
    $cat = $data['category'] ?? 'other';
    $subject = trim($data['subject'] ?? '');
    $desc = trim($data['description'] ?? '');
    $orderId = !empty($data['order_id']) ? (int)$data['order_id'] : null;
    if ($subject === '' || $desc === '') {
        json_response(['ok' => false, 'error' => 'Please enter both subject and details.'], 400);
    }
    $gName = $uid ? null : current_user_name();
    db_execute(
        "INSERT INTO complaints (user_id, guest_name, order_id, category, subject, description) VALUES (?, ?, ?, ?, ?, ?)",
        [$uid, $gName, $orderId, $cat, $subject, $desc]
    );
    NotificationService::notifyRole('admin', 'system', 'New Customer Complaint', "$subject ($cat)", 'admin/support.php');
    json_response(['ok' => true, 'message' => 'Complaint submitted. Admin will review it shortly.']);
}

if ($action === 'submit_feedback') {
    $orderId = !empty($data['order_id']) ? (int)$data['order_id'] : null;
    $foodQ = max(1, min(5, (int)($data['food_quality'] ?? 5)));
    $speed = max(1, min(5, (int)($data['service_speed'] ?? 5)));
    $clean = max(1, min(5, (int)($data['cleanliness'] ?? 5)));
    $overall = (int)round(($foodQ + $speed + $clean) / 3);
    $comments = trim($data['comments'] ?? '');
    $gName = $uid ? null : current_user_name();
    $summarySubj = "Quality {$foodQ}/5 · Speed {$speed}/5 · Hygiene {$clean}/5";
    db_execute(
        "INSERT INTO complaints (entry_type, user_id, guest_name, order_id, category, subject, description, rating, status) VALUES ('feedback', ?, ?, ?, 'service', ?, ?, ?, 'resolved')",
        [$uid, $gName, $orderId, $summarySubj, $comments !== '' ? $comments : 'General canteen feedback', $overall]
    );
    json_response(['ok' => true, 'message' => 'Thank you for your feedback!']);
}

json_response(['ok' => false, 'error' => 'Unknown customer action'], 400);

