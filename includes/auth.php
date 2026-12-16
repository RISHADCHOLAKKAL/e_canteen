<?php
/**
 * Authentication, Session & Role-Based Access Control (RBAC)
 */

require_once __DIR__ . '/functions.php';

function is_logged_in(): bool {
    return !empty($_SESSION['auth_role']);
}

function ensure_guest_session(): void {
    if (!is_logged_in()) {
        $_SESSION['auth_role'] = 'guest';
        $_SESSION['user_type'] = 'guest';
        $_SESSION['user_name'] = $_SESSION['user_name'] ?? 'Guest';
    }
}

function current_role(): string {
    return $_SESSION['auth_role'] ?? '';
}

function current_user_id(): ?int {
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

function current_user_name(): string {
    return $_SESSION['user_name'] ?? 'Guest';
}

function current_user_type(): string {
    return $_SESSION['user_type'] ?? 'guest';
}

function is_student_or_staff(): bool {
    return current_role() === 'student_staff' && !empty($_SESSION['user_id']);
}

function is_guest(): bool {
    return current_role() === 'guest';
}

function is_kitchen(): bool {
    return current_role() === 'kitchen';
}

function is_admin(): bool {
    return current_role() === 'admin';
}

function has_discount_privilege(): bool {
    return is_student_or_staff();
}

function current_user_record(): ?array {
    $uid = current_user_id();
    if (!$uid) return null;
    return db_fetch_one(
        "SELECT u.*,
                CASE u.role_slug
                    WHEN 'admin' THEN 'Administrator'
                    WHEN 'kitchen' THEN 'Kitchen Staff'
                    WHEN 'guest' THEN 'Guest'
                    ELSE 'Student / Staff'
                END AS role_name
         FROM users u
         WHERE u.id = ?",
        [$uid]
    );
}

function require_login(): void {
    if (!is_logged_in()) {
        flash_set('warning', 'Please log in to continue.');
        header('Location: ' . app_url('login.php'));
        exit;
    }
}

function require_role(array $allowedRoles, bool $isApi = false): void {
    if (!is_logged_in() || !in_array(current_role(), $allowedRoles, true)) {
        if ($isApi) {
            json_response(['ok' => false, 'error' => 'Unauthorized access for your role.'], 403);
        }
        if (!empty($_GET['qr']) && !is_logged_in()) {
            $_SESSION['pending_table_qr'] = trim((string)$_GET['qr']);
        }
        flash_set('error', is_logged_in()
            ? 'Access denied: you do not have permission to view that page.'
            : (!empty($_SESSION['pending_table_qr']) ? 'Table QR scanned! Please log in or continue as Guest to order for your table.' : 'Please log in to continue.'));
        $redirect = match (current_role()) {
            'admin'         => 'admin/index.php',
            'kitchen'       => 'kitchen/index.php',
            'student_staff', 'guest' => 'menu.php',
            default         => 'login.php',
        };
        header('Location: ' . app_url($redirect));
        exit;
    }
}

function require_api_csrf(): void {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    if (!$token) {
        $body = json_decode(file_get_contents('php://input'), true);
        if (is_array($body) && !empty($body['csrf_token'])) {
            $token = $body['csrf_token'];
        }
    }
    if (!verify_csrf($token)) {
        json_response(['ok' => false, 'error' => 'Invalid or expired security token (CSRF). Please refresh the page.'], 419);
    }
}

function is_login_locked(string $identifier): bool {
    $fails = $_SESSION['login_fails'][$identifier] ?? [];
    $cutoff = time() - (LOGIN_LOCKOUT_MINUTES * 60);
    $recent = array_filter($fails, fn($ts) => $ts >= $cutoff);
    $_SESSION['login_fails'][$identifier] = array_values($recent);
    return count($recent) >= MAX_LOGIN_ATTEMPTS;
}

function record_login_attempt(string $identifier, bool $success): void {
    if ($success) {
        unset($_SESSION['login_fails'][$identifier]);
        return;
    }
    $_SESSION['login_fails'][$identifier][] = time();
}

function attempt_credential_login(string $email, string $password, string $expectedTab): array {
    $email = trim(strtolower($email));
    if ($email === '' || $password === '') {
        return ['ok' => false, 'error' => 'Please fill all fields'];
    }
    if (is_login_locked($email)) {
        return ['ok' => false, 'error' => 'Too many failed login attempts. Please wait ' . LOGIN_LOCKOUT_MINUTES . ' minutes.'];
    }

    $user = db_fetch_one(
        "SELECT u.* FROM users u WHERE LOWER(u.email) = ? LIMIT 1",
        [$email]
    );

    if (!$user || !$user['password_hash'] || !password_verify($password, $user['password_hash'])) {
        record_login_attempt($email, false);
        return ['ok' => false, 'error' => 'Invalid email or password'];
    }

    if ((int)$user['is_active'] !== 1) {
        return ['ok' => false, 'error' => 'This account is currently deactivated. Contact admin.'];
    }

    // Ensure selected role tab matches user's actual role
    if ($expectedTab !== '' && $user['role_slug'] !== $expectedTab) {
        record_login_attempt($email, false);
        return ['ok' => false, 'error' => 'Invalid email or password for the selected role tab.'];
    }

    record_login_attempt($email, true);
    if (!headers_sent()) {
        session_regenerate_id(true);
    }
    $_SESSION['user_id']   = (int)$user['id'];
    $_SESSION['user_name'] = $user['name'];
    $_SESSION['user_type'] = $user['user_type'];
    $_SESSION['auth_role'] = $user['role_slug'];
    $_SESSION['email']     = $user['email'];
    $_SESSION['last_activity'] = time();

    db_execute("UPDATE users SET last_login_at = NOW() WHERE id = ?", [$user['id']]);
    audit_log((int)$user['id'], $user['role_slug'], 'login_success', 'user', (int)$user['id'], 'Logged in via ' . $expectedTab);

    $redirect = match ($user['role_slug']) {
        'admin'   => app_url('admin/index.php'),
        'kitchen' => app_url('kitchen/index.php'),
        default   => app_url('menu.php'),
    };
    return ['ok' => true, 'redirect' => $redirect, 'role' => $user['role_slug']];
}

function start_guest_session(string $guestName): array {
    $guestName = trim($guestName);
    if ($guestName === '' || mb_strlen($guestName) < 2) {
        return ['ok' => false, 'error' => 'Please enter a valid guest username (at least 2 characters).'];
    }
    if (!headers_sent()) {
        session_regenerate_id(true);
    }
    unset($_SESSION['user_id'], $_SESSION['email']);
    $_SESSION['user_name'] = mb_substr($guestName, 0, 60);
    $_SESSION['user_type'] = 'guest';
    $_SESSION['auth_role'] = 'guest';
    $_SESSION['last_activity'] = time();
    audit_log(null, 'guest', 'guest_login', 'session', null, 'Guest entered as ' . $_SESSION['user_name']);
    return ['ok' => true, 'redirect' => app_url('menu.php')];
}

function register_student_staff(array $data): array {
    $name      = trim($data['name'] ?? '');
    $collegeId = strtoupper(trim($data['college_id'] ?? ''));
    $email     = strtolower(trim($data['email'] ?? ''));
    $password  = $data['password'] ?? '';
    $confirm   = $data['confirm_password'] ?? '';
    $userType  = ($data['user_type'] ?? 'student') === 'staff' ? 'staff' : 'student';
    $dept      = trim($data['department'] ?? '');
    $phone     = trim($data['phone'] ?? '');

    if ($name === '' || $collegeId === '' || $email === '' || $password === '' || $confirm === '') {
        return ['ok' => false, 'error' => 'Please fill all required fields.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Please enter a valid email address.'];
    }
    if (strlen($password) < 6) {
        return ['ok' => false, 'error' => 'Password must be at least 6 characters.'];
    }
    if ($password !== $confirm) {
        return ['ok' => false, 'error' => 'Passwords do not match.'];
    }

    $dupEmail = db_fetch_one("SELECT id FROM users WHERE LOWER(email) = ?", [$email]);
    if ($dupEmail) {
        return ['ok' => false, 'error' => 'An account with this email already exists.'];
    }
    $dupCid = db_fetch_one("SELECT id FROM users WHERE UPPER(college_id) = ?", [$collegeId]);
    if ($dupCid) {
        return ['ok' => false, 'error' => 'This College ID is already registered.'];
    }

    // College ID pattern check (auto-verifies standard campus IDs or marks pending admin verification)
    $isAutoVerified = preg_match('/^(BCA|BCOM|MCA|BSC|MSC|STF|FAC|EC)[A-Z0-9\-]{2,14}$/', $collegeId) ? 1 : 0;
    $hash = password_hash($password, PASSWORD_BCRYPT);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO users (role_slug, user_type, name, email, password_hash, college_id, college_id_verified, phone, department, is_active)
             VALUES ('student_staff', ?, ?, ?, ?, ?, ?, ?, ?, 1)"
        );
        $stmt->execute([$userType, $name, $email, $hash, $collegeId, $isAutoVerified, $phone ?: null, $dept ?: null]);
        $newId = (int)$pdo->lastInsertId();

        $pdo->commit();
        audit_log($newId, 'student_staff', 'user_register', 'user', $newId, "Registered $userType with College ID $collegeId");
        return ['ok' => true, 'user_id' => $newId, 'verified' => (bool)$isAutoVerified];
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'Registration failed. Please try again.'];
    }
}

function logout_user(): void {
    $uid = current_user_id();
    $role = current_role();
    if ($uid || $role) {
        audit_log($uid, $role, 'logout', 'user', $uid, 'User logged out');
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
