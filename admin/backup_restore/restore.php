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
$admin = $_SESSION['admin'];
$lock = null;
$temporaryUpload = null;
$safetyBackup = null;
$restoreStarted = false;
$restoreCompleted = false;
$rollbackCompleted = false;
$initialUpload = $_FILES['backup_file'] ?? null;
$initialName = is_array($initialUpload) ? ($initialUpload['name'] ?? '') : '';
$initialSize = is_array($initialUpload) ? ($initialUpload['size'] ?? 0) : 0;
$originalName = backup_sanitize_original_name(
    is_string($initialName) ? $initialName : 'File tidak diketahui'
);
$uploadSize = is_scalar($initialSize) ? (int) $initialSize : 0;

try {
    $upload = $_FILES['backup_file'] ?? null;
    if (!is_array($upload) || !isset($upload['error']) || is_array($upload['error'])) {
        throw new InvalidArgumentException('File upload tidak valid.');
    }
    if ((int) $upload['error'] !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException(
            (int) $upload['error'] === UPLOAD_ERR_INI_SIZE || (int) $upload['error'] === UPLOAD_ERR_FORM_SIZE
                ? 'Ukuran file melebihi batas server.'
                : 'File gagal diunggah. Silakan coba kembali.'
        );
    }
    $uploadSize = (int) ($upload['size'] ?? 0);
    $temporaryPath = (string) ($upload['tmp_name'] ?? '');
    if ($temporaryPath === '' || !is_uploaded_file($temporaryPath)) {
        throw new InvalidArgumentException('File upload tidak valid.');
    }

    $lock = backup_lock();
    $paths = backup_storage_paths();
    $temporaryUpload = tempnam($paths['root'], '.restore-upload-');
    if ($temporaryUpload === false || !move_uploaded_file($temporaryPath, $temporaryUpload)) {
        throw new RuntimeException('File restore tidak dapat disimpan sementara.');
    }
    @chmod($temporaryUpload, 0600);
    backup_validate_uploaded_file($temporaryUpload, $originalName, $uploadSize);

    $safetyBackup = backup_create_file('safety');
    backup_add_history(
        'backup',
        'success',
        $safetyBackup['file_name'],
        $safetyBackup['size_bytes'],
        'safety',
        $admin,
        $safetyBackup['file_name']
    );

    $restoreStarted = true;
    backup_run_restore($temporaryUpload);
    backup_verify_restored_database();
    $restoreCompleted = true;
    $activityLogged = backup_log_admin_activity(
        $admin,
        'RESTORE DATABASE',
        'Restore database db_peminjaman_barang berhasil dari file ' . $originalName . '.'
    );
    try {
        backup_add_history('restore', 'success', $originalName, $uploadSize, 'restore', $admin, $originalName);
        flash('success', 'Restore berhasil dari ' . $originalName . '. Backup pengaman: '
            . $safetyBackup['file_name'] . '.');
        if (!$activityLogged) {
            flash('warning', 'Restore berhasil, tetapi aktivitas tidak dapat dicatat pada log database.');
        }
    } catch (Throwable $historyException) {
        error_log('[backup-restore] Successful restore could not be recorded in history.');
        flash('error', 'Restore berhasil, tetapi riwayat aktivitas tidak dapat disimpan.');
    }
} catch (InvalidArgumentException $exception) {
    error_log('[backup-restore] Restore validation failed.');
    try {
        backup_add_history('restore', 'failed', $originalName, $uploadSize, 'restore', $admin, $originalName);
    } catch (Throwable $historyException) {
        error_log('[backup-restore] Failed restore could not be recorded.');
    }
    backup_log_admin_activity($admin, 'RESTORE DATABASE GAGAL', 'Restore database gagal saat validasi file.');
    flash('error', $exception->getMessage());
} catch (Throwable $exception) {
    error_log('[backup-restore] Restore request failed (' . get_class($exception) . ').');
    if ($restoreStarted && !$restoreCompleted && $safetyBackup !== null) {
        try {
            $paths = backup_storage_paths();
            $safetyPath = $paths['safety'] . DIRECTORY_SEPARATOR . $safetyBackup['file_name'];
            backup_validate_uploaded_file(
                $safetyPath,
                $safetyBackup['file_name'],
                (int) filesize($safetyPath)
            );
            backup_run_restore($safetyPath);
            backup_verify_restored_database();
            $rollbackCompleted = true;
        } catch (Throwable $rollbackException) {
            error_log('[backup-restore] Safety restore failed (' . get_class($rollbackException) . ').');
        }
    }

    if (!$restoreCompleted) {
        try {
            backup_add_history('restore', 'failed', $originalName, $uploadSize, 'restore', $admin, $originalName);
        } catch (Throwable $historyException) {
            error_log('[backup-restore] Failed restore could not be recorded.');
        }
        if ($rollbackCompleted) {
            backup_log_admin_activity(
                $admin,
                'RESTORE DATABASE GAGAL',
                'Restore yang diminta gagal; database sebelumnya dipulihkan dari backup pengaman.'
            );
            flash('error', 'Restore yang diminta gagal. Database sebelumnya telah dipulihkan dari backup pengaman '
                . $safetyBackup['file_name'] . '.');
        } elseif ($restoreStarted && $safetyBackup !== null) {
            backup_log_admin_activity(
                $admin,
                'RESTORE DATABASE GAGAL',
                'Restore gagal dan pemulihan otomatis dari backup pengaman tidak berhasil.'
            );
            flash('error', 'Restore gagal. File backup pengaman tersimpan di penyimpanan privat sebagai '
                . $safetyBackup['file_name'] . '; pemulihan otomatis tidak berhasil.');
        } elseif ($safetyBackup === null && $temporaryUpload !== null) {
            backup_log_admin_activity(
                $admin,
                'RESTORE DATABASE GAGAL',
                'Restore gagal sebelum proses database dimulai.'
            );
            flash('error', 'Restore gagal sebelum proses database dimulai. Tidak ada perubahan database yang dilaporkan.');
        } else {
            backup_log_admin_activity(
                $admin,
                'RESTORE DATABASE GAGAL',
                'Restore gagal sebelum database diubah.'
            );
            flash('error', 'Restore gagal sebelum database diubah. Periksa konfigurasi MySQL dan penyimpanan privat.');
        }
    }
} finally {
    if (is_string($temporaryUpload) && is_file($temporaryUpload)) {
        @unlink($temporaryUpload);
    }
    backup_unlock($lock);
}

redirect('index.php');
