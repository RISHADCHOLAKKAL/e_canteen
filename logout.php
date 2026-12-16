<?php
require_once __DIR__ . '/includes/auth.php';
logout_user();
$next = ($_GET['next'] ?? '') === 'register' ? 'register.php' : 'login.php';
header('Location: ' . app_url($next));
exit;

