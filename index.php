<?php
require_once __DIR__ . '/includes/functions.php';

if (isset($_SESSION['admin'])) {
    redirect(dashboard_url_for_role('admin'));
}

$role = $_SESSION['user']['role'] ?? null;
if (is_string($role) && in_array($role, ['petugas', 'peminjam'], true)) {
    redirect(dashboard_url_for_role($role));
}

redirect('/peminjaman_barang/login.php');