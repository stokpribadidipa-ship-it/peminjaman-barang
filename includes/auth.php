<?php
require_once __DIR__ . '/functions.php';

if (!isset($_SESSION['admin']) || ($_SESSION['admin']['role'] ?? '') !== 'admin') {
    redirect('/peminjaman_barang/login.php');
}
