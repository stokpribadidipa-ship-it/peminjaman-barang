<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Metode tidak diizinkan.');
}

verify_csrf();
set_time_limit(0);
$lock = null;
$backup = null;
$admin = $_SESSION['admin'];

try {
    $lock = backup_lock();
    $backup = backup_create_file();
    backup_add_history(
        'backup',
        'success',
        $backup['file_name'],
        $backup['size_bytes'],
        'standard',
        $admin,
        $backup['file_name']
    );
    if (!backup_log_admin_activity(
        $admin,
        'BACKUP DATABASE',
        'Backup database db_peminjaman_barang berhasil: ' . $backup['file_name'] . '.'
    )) {
        flash('warning', 'Backup berhasil, tetapi aktivitas tidak dapat dicatat pada log database.');
    }
    flash('success', 'Backup berhasil dibuat. File: ' . $backup['file_name']
        . ' (' . backup_format_bytes($backup['size_bytes']) . ').');
} catch (Throwable $exception) {
    error_log('[backup-restore] Backup request failed (' . get_class($exception) . ').');
    if ($backup === null) {
        try {
            backup_add_history('backup', 'failed', 'Backup gagal', 0, 'standard', $admin);
        } catch (Throwable $historyException) {
            error_log('[backup-restore] Failed backup could not be recorded.');
        }
    }
    backup_log_admin_activity($admin, 'BACKUP DATABASE GAGAL', 'Proses backup database gagal.');
    flash('error', 'Backup gagal. Periksa konfigurasi executable MySQL dan izin database.');
} finally {
    backup_unlock($lock);
}

redirect('index.php');
