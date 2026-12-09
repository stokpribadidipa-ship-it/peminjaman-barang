<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';

$currentUser = $_SESSION['admin'] ?? $_SESSION['user'] ?? null;
if (is_array($currentUser) && isset($currentUser['id_user'])) {
    $role = (string) ($currentUser['role'] ?? 'pengguna');
    log_activity(
        $pdo,
        (int) $currentUser['id_user'],
        'LOGOUT',
        ucfirst($role) . ' keluar dari aplikasi.'
    );
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();
header('Location: /peminjaman_barang/login.php');
