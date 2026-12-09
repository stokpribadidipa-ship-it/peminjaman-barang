<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/role_auth.php';

$user = require_role_user('petugas');
$role = 'petugas';
$pageTitle = 'Dashboard Petugas';
$activePage = 'dashboard';

$stats = [
    'pengajuan' => (int) $pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status = 'menunggu'")->fetchColumn(),
    'aktif' => (int) $pdo->query("SELECT COALESCE(SUM(jumlah), 0) FROM peminjaman WHERE status = 'disetujui'")->fetchColumn(),
];
$returnsToday = $pdo->query('SELECT COUNT(*) FROM pengembalian WHERE tgl_kembali = CURDATE()')->fetchColumn();
$lateCount = $pdo->query(
    "SELECT COUNT(*) FROM peminjaman
     WHERE status = 'disetujui' AND tgl_kembali_rencana < CURDATE()"
)->fetchColumn();
$activityStatement = $pdo->prepare(
    'SELECT COUNT(*) FROM log_aktivitas WHERE id_user = ? AND DATE(waktu) = CURDATE()'
);
$activityStatement->execute([$user['id_user']]);
$activityToday = (int) $activityStatement->fetchColumn();
$pendingRequests = $pdo->query(
    "SELECT p.id_peminjaman, p.jumlah, p.tgl_pengajuan, u.nama_lengkap AS peminjam, b.nama_barang,
            (SELECT GROUP_CONCAT(bu.kode_unit ORDER BY bu.nomor_unit SEPARATOR ', ')
             FROM peminjaman_unit pu
             JOIN barang_unit bu ON bu.id_unit = pu.id_unit
             WHERE pu.id_peminjaman = p.id_peminjaman) AS kode_unit
     FROM peminjaman p
     JOIN users u ON u.id_user = p.id_user
     JOIN barang b ON b.id_barang = p.id_barang
     WHERE p.status = 'menunggu'
     ORDER BY p.tgl_pengajuan
     LIMIT 5"
)->fetchAll();
$dueLoans = $pdo->query(
    "SELECT p.id_peminjaman, p.tgl_kembali_rencana, u.nama_lengkap AS peminjam, b.nama_barang,
            (SELECT GROUP_CONCAT(bu.kode_unit ORDER BY bu.nomor_unit SEPARATOR ', ')
             FROM peminjaman_unit pu
             JOIN barang_unit bu ON bu.id_unit = pu.id_unit
             WHERE pu.id_peminjaman = p.id_peminjaman) AS kode_unit,
            DATEDIFF(CURDATE(), p.tgl_kembali_rencana) AS hari_terlambat
     FROM peminjaman p
     JOIN users u ON u.id_user = p.id_user
     JOIN barang b ON b.id_barang = p.id_barang
     WHERE p.status = 'disetujui'
     ORDER BY p.tgl_kembali_rencana
     LIMIT 5"
)->fetchAll();
$clockNow = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
$clockServerTimestamp = (int) floor(microtime(true) * 1000);
$successMessage = flash('success');
$errorMessage = flash('error');

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/role_sidebar.php';
require_once __DIR__ . '/../includes/role_navbar.php';
?>
<main class="main-content">
    <div class="page-heading">
        <div>
            <h1>Dashboard Petugas</h1>
            <nav class="breadcrumb">Ringkasan operasional</nav>
        </div>
        <div
            class="dashboard-clock"
            data-live-clock
            data-server-now="<?= e((string) $clockServerTimestamp) ?>"
            aria-label="Jam dan tanggal WIB"
            aria-live="off"
        >
            <div class="dashboard-clock-heading"><span>Waktu server</span><span class="dashboard-clock-zone">WIB · Asia/Jakarta</span></div>
            <time class="dashboard-clock-time" data-clock-time datetime="<?= e($clockNow->format(DateTimeInterface::ATOM)) ?>"><?= e($clockNow->format('H:i:s')) ?></time>
            <div class="dashboard-clock-date" data-clock-date><?= e(wib_date_label($clockNow)) ?></div>
        </div>
    </div>

    <?php if ($successMessage): ?><div class="alert alert-success"><?= e($successMessage) ?></div><?php endif; ?>
    <?php if ($errorMessage): ?><div class="alert alert-danger"><?= e($errorMessage) ?></div><?php endif; ?>

    <section class="row g-3 mb-4" aria-label="Ringkasan Petugas">
        <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="icon"><i class="bi bi-inbox"></i></div><h3><?= e((string) $stats['pengajuan']) ?></h3><p>Pengajuan menunggu</p></div></div>
        <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="icon"><i class="bi bi-arrow-left-right"></i></div><h3><?= e((string) $stats['aktif']) ?></h3><p>Peminjaman berjalan</p></div></div>
        <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="icon"><i class="bi bi-arrow-counterclockwise"></i></div><h3><?= e((string) $returnsToday) ?></h3><p>Pengembalian hari ini</p></div></div>
        <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="icon"><i class="bi bi-exclamation-triangle"></i></div><h3><?= e((string) $lateCount) ?></h3><p>Peminjaman terlambat</p></div></div>
    </section>

    <div class="row g-3">
        <section class="col-xl-7">
            <div class="card-panel h-100">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                    <h5 class="mb-0">Pengajuan Perlu Diproses</h5>
                    <a class="btn btn-sm btn-outline-primary" href="/peminjaman_barang/petugas/pengajuan/index.php">Semua pengajuan</a>
                </div>
                <?php if ($pendingRequests === []): ?>
                    <p class="text-muted mb-0">Tidak ada pengajuan yang menunggu.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th>Peminjam</th><th>Barang</th><th>Diajukan</th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($pendingRequests as $request): ?>
                                <tr>
                                    <td><?= e($request['peminjam']) ?></td>
                                    <td><?= e($request['nama_barang']) ?> (<?= e((string) $request['jumlah']) ?> unit)<div><code><?= e($request['kode_unit'] ?? 'alokasi belum ada') ?></code></div></td>
                                    <td><?= e(date('d/m/Y H:i', strtotime($request['tgl_pengajuan']))) ?></td>
                                    <td><a class="btn btn-sm btn-outline-primary" href="/peminjaman_barang/petugas/pengajuan/index.php?id=<?= e((string) $request['id_peminjaman']) ?>">Detail</a></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="col-xl-5">
            <div class="card-panel h-100">
                <h5>Notifikasi Operasional</h5>
                <?php if ((int) $stats['pengajuan'] > 0): ?>
                    <div class="alert alert-warning">Ada <?= e((string) $stats['pengajuan']) ?> pengajuan baru yang menunggu keputusan.</div>
                <?php endif; ?>
                <?php if ((int) $lateCount > 0): ?>
                    <div class="alert alert-danger">Ada <?= e((string) $lateCount) ?> peminjaman melewati batas pengembalian.</div>
                <?php endif; ?>
                <?php if ((int) $stats['aktif'] > 0): ?>
                    <div class="alert alert-info mb-2"><?= e((string) $stats['aktif']) ?> peminjaman aktif menunggu barang dikembalikan dan diperiksa.</div>
                <?php endif; ?>
                <div class="text-muted small">Aktivitas akun Anda hari ini: <strong><?= e((string) $activityToday) ?></strong></div>
                <?php if ((int) $stats['pengajuan'] === 0 && (int) $lateCount === 0 && (int) $stats['aktif'] === 0): ?>
                    <p class="text-muted mb-0">Belum ada notifikasi baru.</p>
                <?php endif; ?>
            </div>
        </section>

        <section class="col-12">
            <div class="card-panel">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                    <h5 class="mb-0">Peminjaman Menunggu Pengembalian</h5>
                    <a class="btn btn-sm btn-outline-primary" href="/peminjaman_barang/petugas/pengembalian/index.php">Proses pengembalian</a>
                </div>
                <?php if ($dueLoans === []): ?>
                    <p class="text-muted mb-0">Tidak ada peminjaman aktif.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th>Peminjam</th><th>Barang</th><th>Batas kembali</th><th>Status waktu</th></tr></thead>
                            <tbody>
                            <?php foreach ($dueLoans as $loan): ?>
                                <tr>
                                    <td><?= e($loan['peminjam']) ?></td>
                                    <td><?= e($loan['nama_barang']) ?><div><code><?= e($loan['kode_unit'] ?? 'kode unit belum tercatat') ?></code></div></td>
                                    <td><?= e(date('d/m/Y', strtotime($loan['tgl_kembali_rencana']))) ?></td>
                                    <td>
                                        <?php if ((int) $loan['hari_terlambat'] > 0): ?>
                                            <span class="badge-status badge-ditolak">Terlambat <?= e((string) $loan['hari_terlambat']) ?> hari</span>
                                        <?php else: ?>
                                            <span class="badge-status badge-disetujui">Berjalan</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
