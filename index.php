<?php
require_once __DIR__ . '/includes/functions.php';

if (isset($_SESSION['admin'])) {
    redirect('/peminjaman_barang/admin/dashboard.php');
}

redirect('/peminjaman_barang/login.php');