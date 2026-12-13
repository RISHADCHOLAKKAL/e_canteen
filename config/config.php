<?php
/**
 * Core Application Configuration & Security Bootstrap
 */

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

date_default_timezone_set('Asia/Kolkata');

// Database Credentials (never exposed to frontend)
define('DB_HOST', getenv('ECANTEEN_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('ECANTEEN_DB_PORT') ?: '3306');
define('DB_NAME', getenv('ECANTEEN_DB_NAME') ?: 'ecanteen');
define('DB_USER', getenv('ECANTEEN_DB_USER') ?: 'root');
define('DB_PASS', getenv('ECANTEEN_DB_PASS') ?: '');

// Application Paths & URL
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_FOOD_DIR', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'food');
define('SESSION_TIMEOUT_SECONDS', 7200); // 2 hours
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_MINUTES', 10);
define('CRON_SECRET_TOKEN', 'ecanteen-cron-2026-secure');

// Auto-detect BASE_URL reliably across root, /kitchen, /admin, /api
if (!defined('BASE_URL')) {
    if (PHP_SAPI === 'cli') {
        define('BASE_URL', '/ecanteen');
    } else {
        $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
        $appRoot = str_replace('\\', '/', realpath(ROOT_PATH));
        if ($docRoot && strpos($appRoot, $docRoot) === 0) {
            $rel = substr($appRoot, strlen($docRoot));
            define('BASE_URL', rtrim($rel, '/'));
        } else {
            define('BASE_URL', '/ecanteen');
        }
    }
}

function app_url(string $path = ''): string {
    $base = BASE_URL === '' ? '' : BASE_URL;
    return $base . '/' . ltrim($path, '/');
}

// Session Idle Timeout Check
if (isset($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity']) > SESSION_TIMEOUT_SECONDS) {
    $_SESSION = [];
    session_destroy();
    session_start();
    $_SESSION['flash_warning'] = 'Your session expired due to inactivity. Please log in again.';
}
$_SESSION['last_activity'] = time();

// CSRF Token Generation
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function csrf_token(): string {
    return $_SESSION['csrf_token'] ?? '';
}

function verify_csrf(?string $token): bool {
    if (empty($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

