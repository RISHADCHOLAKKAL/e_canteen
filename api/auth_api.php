<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/NotificationService.php';

$action = $_GET['action'] ?? '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}
require_api_csrf();
$data = read_json_input();

if ($action === 'forgot_request') {
    $email = strtolower(trim($data['email'] ?? ''));
    $cid = strtoupper(trim($data['college_id'] ?? ''));
    $user = db_fetch_one("SELECT id, name FROM users WHERE LOWER(email) = ? AND UPPER(college_id) = ? AND role_slug = 'student_staff'", [$email, $cid]);
    if (!$user) {
        json_response(['ok' => false, 'error' => 'No matching Student/Staff account found for that email & College ID.'], 404);
    }
    NotificationService::notifyRole('admin', 'system', 'Password Reset Request', "{$user['name']} ($email, ID: $cid) requested a password reset.", 'admin/users.php');
    audit_log((int)$user['id'], 'student_staff', 'password_reset_request', 'user', (int)$user['id'], "Requested reset for $email");
    json_response(['ok' => true, 'message' => 'Verified! Password reset request sent to the canteen admin.']);
}

json_response(['ok' => false, 'error' => 'Unknown auth action'], 400);

