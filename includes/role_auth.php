<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../config/database.php';

function require_role_user(string $requiredRole): array
{
    global $pdo;

    if (!in_array($requiredRole, ['petugas', 'peminjam'], true)) {
        throw new InvalidArgumentException('Role dashboard tidak valid.');
    }

    if (isset($_SESSION['admin'])) {
        redirect(dashboard_url_for_role('admin'));
    }

    $user = $_SESSION['user'] ?? null;
    if (!is_array($user) || !in_array(($user['role'] ?? ''), ['petugas', 'peminjam'], true)) {
        redirect('/peminjaman_barang/login.php');
    }

    if ($user['role'] !== $requiredRole) {
        redirect(dashboard_url_for_role($user['role']));
    }

    $statement = $pdo->prepare(
        'SELECT id_user, nama_lengkap, username, role, status
         FROM users
         WHERE id_user = ?
         LIMIT 1'
    );
    $statement->execute([(int) ($user['id_user'] ?? 0)]);
    $account = $statement->fetch();
    if (!$account || $account['role'] !== $requiredRole || $account['status'] !== 'aktif') {
        unset($_SESSION['user']);
        session_regenerate_id(true);
        redirect('/peminjaman_barang/login.php');
    }

    $_SESSION['user'] = [
        'id_user' => (int) $account['id_user'],
        'nama_lengkap' => $account['nama_lengkap'],
        'username' => $account['username'],
        'role' => $account['role'],
    ];

    return $_SESSION['user'];
}
