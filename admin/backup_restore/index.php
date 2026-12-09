<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/functions.php';

$pageTitle = 'Backup & Restore';
$activePage = 'backup_restore';
$successMessage = flash('success');
$errorMessage = flash('error');
$warningMessage = flash('warning');
$historyError = '';
$history = [];

try {
    $history = backup_read_history();
} catch (Throwable $exception) {
    error_log('[backup-restore] Backup history could not be read.');
    $historyError = 'Riwayat backup tidak dapat dibaca. Periksa izin folder penyimpanan privat.';
}

$backupHistory = array_values(array_filter(
    $history,
    static fn (array $item): bool => ($item['action'] ?? '') === 'backup'
        && ($item['kind'] ?? '') === 'standard'
        && ($item['status'] ?? '') === 'success'
));
$lastBackup = $backupHistory[0] ?? null;
$restoreHistory = array_slice($history, 0, 100);
$databaseStatus = 'Terhubung';
$databaseVersion = '';
try {
    $databaseVersion = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
} catch (Throwable $exception) {
    $databaseStatus = 'Tidak tersedia';
}

require_once __DIR__ . '/../../includes/header.php';
?>
<link href="/peminjaman_barang/assets/css/backup-restore.css?v=<?= e((string) filemtime(__DIR__ . '/../../assets/css/backup-restore.css')) ?>" rel="stylesheet">
<?php
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>
<main class="main-content backup-restore-page">
    <div class="page-heading">
        <div>
            <h1>Backup &amp; Restore</h1>
            <nav class="breadcrumb">Kelola salinan aman database peminjaman barang</nav>
        </div>
        <span class="database-status">
            <span class="status-dot"></span>
            Database <?= e($databaseStatus) ?>
        </span>
    </div>

    <?php if ($successMessage): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i><?= e($successMessage) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    <?php endif; ?>
    <?php if ($errorMessage): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($errorMessage) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    <?php endif; ?>
    <?php if ($warningMessage): ?>
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($warningMessage) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    <?php endif; ?>
    <?php if ($historyError !== ''): ?>
        <div class="alert alert-warning"><?= e($historyError) ?></div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card backup-stat-card">
                <div class="icon"><i class="bi bi-archive"></i></div>
                <h3><?= e((string) count($backupHistory)) ?></h3>
                <p>Total backup tersimpan</p>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card backup-stat-card">
                <div class="icon"><i class="bi bi-clock-history"></i></div>
                <h3 class="backup-stat-text"><?= e($lastBackup['at'] ?? '-') ?></h3>
                <p>Backup terakhir</p>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card backup-stat-card">
                <div class="icon"><i class="bi bi-hdd"></i></div>
                <h3 class="backup-stat-text">
                    <?= e($lastBackup ? backup_format_bytes((int) $lastBackup['size_bytes']) : '-') ?>
                </h3>
                <p>Ukuran backup terakhir</p>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card backup-stat-card">
                <div class="icon"><i class="bi bi-database-check"></i></div>
                <h3 class="backup-stat-text"><?= e($databaseStatus) ?></h3>
                <p>MySQL <?= e($databaseVersion ?: '-') ?></p>
            </div>
        </div>
    </div>

    <div class="row g-3 align-items-stretch mb-4">
        <div class="col-xl-6">
            <section class="card-panel backup-action-card h-100">
                <div class="section-icon"><i class="bi bi-cloud-arrow-down"></i></div>
                <h5>Backup Database</h5>
                <p class="text-muted">
                    Buat file SQL berisi struktur dan data database, termasuk function, stored procedure,
                    trigger, dan view.
                </p>
                <form method="post" action="backup.php" data-backup-form>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <button class="btn btn-primary" type="submit">
                        <span class="button-label"><i class="bi bi-database-fill-gear me-2"></i>Backup Sekarang</span>
                        <span class="button-loading d-none">
                            <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>
                            Membuat backup...
                        </span>
                    </button>
                </form>
            </section>
        </div>
        <div class="col-xl-6">
            <section class="card-panel restore-action-card h-100">
                <div class="section-icon"><i class="bi bi-cloud-arrow-up"></i></div>
                <h5>Restore Database</h5>
                <p class="text-muted">
                    Pulihkan database dari file SQL backup aplikasi yang valid. Backup pengaman dibuat
                    otomatis sebelum restore.
                </p>
                <form method="post" action="restore.php" enctype="multipart/form-data" data-restore-form>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <label class="form-label" for="backupFile">Pilih file backup SQL</label>
                    <input class="form-control" id="backupFile" name="backup_file" type="file" accept=".sql,text/plain"
                        required data-backup-file>
                    <div class="form-text">File SQL bertanda tangan aplikasi; ukuran maksimal 256 MB.</div>
                    <div class="selected-file d-none" data-selected-file aria-live="polite"></div>
                    <button class="btn btn-outline-primary mt-3" type="button" data-open-restore-modal disabled>
                        <i class="bi bi-arrow-counterclockwise me-2"></i>Restore Database
                    </button>
                </form>
            </section>
        </div>
    </div>

    <section class="card-panel p-0 overflow-hidden">
        <div class="history-heading">
            <div>
                <h5 class="mb-1">Riwayat Backup &amp; Restore</h5>
                <p class="text-muted small mb-0">Aktivitas terbaru dan file backup yang tersedia untuk diunduh.</p>
            </div>
            <span class="history-count"><?= e((string) count($restoreHistory)) ?> aktivitas</span>
        </div>
        <div class="table-modern table-responsive border-0 rounded-0">
            <table class="table align-middle">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Aktivitas</th>
                        <th>Nama File</th>
                        <th>Ukuran</th>
                        <th>Status</th>
                        <th>Admin</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($restoreHistory === []): ?>
                        <tr><td class="text-center text-muted py-4" colspan="7">Belum ada riwayat backup atau restore.</td></tr>
                    <?php else: ?>
                        <?php foreach ($restoreHistory as $item): ?>
                            <?php
                            $isBackup = ($item['action'] ?? '') === 'backup';
                            $isSuccess = ($item['status'] ?? '') === 'success';
                            $downloadName = (string) ($item['file_name'] ?? '');
                            $hasDownload = $isBackup && $isSuccess
                                && preg_match('/\A(?:backup|safety_backup)_db_peminjaman_barang_/', $downloadName) === 1;
                            ?>
                            <tr>
                                <td class="text-nowrap"><?= e($item['at'] ?? '-') ?></td>
                                <td>
                                    <span class="activity-label <?= $isBackup ? 'activity-backup' : 'activity-restore' ?>">
                                        <i class="bi <?= $isBackup ? 'bi-database-down' : 'bi-arrow-counterclockwise' ?>"></i>
                                        <?= $isBackup ? (($item['kind'] ?? '') === 'safety' ? 'Backup Pengaman' : 'Backup') : 'Restore' ?>
                                    </span>
                                </td>
                                <td class="file-cell">
                                    <span title="<?= e($item['source_name'] ?? $downloadName) ?>">
                                        <?= e($item['source_name'] ?? $downloadName ?: '-') ?>
                                    </span>
                                </td>
                                <td class="text-nowrap"><?= e(backup_format_bytes((int) ($item['size_bytes'] ?? 0))) ?></td>
                                <td>
                                    <span class="badge rounded-pill <?= $isSuccess ? 'text-bg-success-subtle text-success' : 'text-bg-danger-subtle text-danger' ?>">
                                        <?= $isSuccess ? 'Berhasil' : 'Gagal' ?>
                                    </span>
                                </td>
                                <td><?= e($item['admin_name'] ?? 'Admin') ?></td>
                                <td>
                                    <?php if ($hasDownload): ?>
                                        <a class="btn btn-sm btn-light" href="download.php?file=<?= rawurlencode($downloadName) ?>"
                                            aria-label="Download <?= e($downloadName) ?>" title="Download backup">
                                            <i class="bi bi-download"></i>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<div class="modal fade" id="restoreConfirmModal" tabindex="-1" aria-labelledby="restoreConfirmTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title" id="restoreConfirmTitle">
                    <i class="bi bi-exclamation-triangle-fill text-warning me-2"></i>Konfirmasi Restore
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning">
                    Restore dapat mengganti seluruh data dan objek database saat ini. Backup pengaman akan
                    dibuat sebelum proses dimulai.
                </div>
                <p class="mb-1"><strong>File:</strong> <span data-confirm-file>-</span></p>
                <p class="mb-0"><strong>Ukuran:</strong> <span data-confirm-size>-</span></p>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-danger" data-confirm-restore>
                    <span class="button-label"><i class="bi bi-arrow-counterclockwise me-2"></i>Ya, Restore</span>
                    <span class="button-loading d-none">
                        <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>
                        Memulihkan...
                    </span>
                </button>
            </div>
        </div>
    </div>
</div>
<script src="/peminjaman_barang/assets/js/backup-restore.js?v=1" defer></script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
