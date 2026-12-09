<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

if (isset($_SESSION['admin']) && ($_SESSION['admin']['role'] ?? '') === 'admin') {
    require_once __DIR__ . '/../config/database.php';
    $accountStatement = $pdo->prepare(
        "SELECT id_user
         FROM users
         WHERE id_user = ? AND role = 'admin' AND status = 'aktif'
         LIMIT 1"
    );
    $accountStatement->execute([(int) ($_SESSION['admin']['id_user'] ?? 0)]);
    if (!$accountStatement->fetchColumn()) {
        http_response_code(403);
        exit('Akses cetak nota ditolak.');
    }
} elseif (($_SESSION['user']['role'] ?? '') === 'petugas') {
    require_once __DIR__ . '/../includes/role_auth.php';
    require_role_user('petugas');
} else {
    http_response_code(403);
    exit('Akses cetak nota ditolak.');
}

$printMode = true;
require __DIR__ . '/struk.php';
