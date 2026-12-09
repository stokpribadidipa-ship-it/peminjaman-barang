<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/role_auth.php';

$user = require_role_user('peminjam');
$role = 'peminjam';
$pageTitle = 'Dashboard Peminjam';
$activePage = 'dashboard';

$quotaStatement = $pdo->prepare(
    "SELECT COALESCE(SUM(jumlah), 0)
     FROM peminjaman
     WHERE id_user = ? AND status IN ('menunggu', 'disetujui')"
);
$quotaStatement->execute([$user['id_user']]);
$quotaUsed = (int) $quotaStatement->fetchColumn();
$quotaRemaining = max(0, 3 - $quotaUsed);

$activeStatement = $pdo->prepare(
    "SELECT p.id_peminjaman, p.kode_transaksi, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana, p.status,
            b.nama_barang, b.kode_barang, b.gambar,
            (SELECT GROUP_CONCAT(u.kode_unit ORDER BY u.nomor_unit SEPARATOR ', ')
             FROM peminjaman_unit pu
             JOIN barang_unit u ON u.id_unit = pu.id_unit
             WHERE pu.id_peminjaman = p.id_peminjaman) AS kode_unit,
            DATEDIFF(CURDATE(), p.tgl_kembali_rencana) AS hari_terlambat,
            DATEDIFF(p.tgl_kembali_rencana, CURDATE()) AS hari_tersisa,
            (SELECT tarif_per_hari FROM pengaturan_denda WHERE id_pengaturan = 1) AS tarif_denda_per_hari,
            GREATEST(DATEDIFF(CURDATE(), p.tgl_kembali_rencana), 0) * p.jumlah
                * (SELECT tarif_per_hari FROM pengaturan_denda WHERE id_pengaturan = 1) AS estimasi_denda
     FROM peminjaman p
     JOIN barang b ON b.id_barang = p.id_barang
     WHERE p.id_user = ? AND p.status = 'disetujui'
     ORDER BY p.tgl_kembali_rencana"
);
$activeStatement->execute([$user['id_user']]);
$activeLoans = $activeStatement->fetchAll();
$activeUnitCount = array_sum(array_map(
    static fn (array $loan): int => (int) $loan['jumlah'],
    $activeLoans
));

$latestStatement = $pdo->prepare(
    'SELECT id_peminjaman, status, catatan, tgl_pengajuan
     FROM peminjaman
     WHERE id_user = ?
     ORDER BY tgl_pengajuan DESC
     LIMIT 1'
);
$latestStatement->execute([$user['id_user']]);
$latestApplication = $latestStatement->fetch();

$updatesStatement = $pdo->prepare(
    "SELECT id_peminjaman, status, catatan, tgl_pengajuan
     FROM peminjaman
     WHERE id_user = ? AND status IN ('disetujui', 'ditolak', 'dikembalikan')
     ORDER BY tgl_pengajuan DESC
     LIMIT 3"
);
$updatesStatement->execute([$user['id_user']]);
$recentUpdates = $updatesStatement->fetchAll();

$lateLoans = array_values(array_filter(
    $activeLoans,
    static fn (array $loan): bool => (int) $loan['hari_terlambat'] > 0
));
$dueSoonLoans = array_values(array_filter(
    $activeLoans,
    static fn (array $loan): bool => (int) $loan['hari_tersisa'] >= 0 && (int) $loan['hari_tersisa'] <= 3
));
$fineStatement = $pdo->prepare(
    'SELECT COUNT(*) AS jumlah_denda, COALESCE(SUM(g.denda), 0) AS total_denda
     FROM pengembalian g
     JOIN peminjaman p ON p.id_peminjaman = g.id_peminjaman
     WHERE p.id_user = ? AND g.denda > 0'
);
$fineStatement->execute([$user['id_user']]);
$fineSummary = $fineStatement->fetch();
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
            <h1>Dashboard Peminjam</h1>
            <nav class="breadcrumb">Selamat datang, <?= e($user['nama_lengkap']) ?></nav>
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

    <section class="row g-3 mb-4" aria-label="Ringkasan peminjaman Anda">
        <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="icon"><i class="bi bi-arrow-left-right"></i></div><h3><?= e((string) $activeUnitCount) ?></h3><p>Unit sedang dipinjam</p></div></div>
        <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="icon"><i class="bi bi-speedometer2"></i></div><h3><?= e($quotaUsed . '/3') ?></h3><p>Kuota aktif (termasuk menunggu)</p></div></div>
        <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="icon"><i class="bi bi-check2-circle"></i></div><h3><?= e((string) $quotaRemaining) ?></h3><p>Sisa kuota</p></div></div>
        <div class="col-sm-6 col-xl-3"><div class="stat-card"><div class="icon"><i class="bi bi-exclamation-triangle"></i></div><h3><?= e((string) count($lateLoans)) ?></h3><p>Terlambat dikembalikan</p></div></div>
    </section>

    <div class="row g-3">
        <section class="col-lg-7">
            <div class="card-panel h-100">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                    <h5 class="mb-0">Barang yang Sedang Dipinjam</h5>
                    <a class="btn btn-sm btn-outline-primary" href="/peminjaman_barang/peminjam/pinjaman/index.php">Lihat semua</a>
                </div>
                <?php if ($activeLoans === []): ?>
                    <p class="text-muted mb-0">Belum ada pinjaman yang disetujui.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th>Barang</th><th>Batas kembali</th><th>Status</th></tr></thead>
                            <tbody>
                            <?php foreach ($activeLoans as $loan): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($loan['nama_barang']) ?></strong>
                                        <div>Kode unit: <code><?= e($loan['kode_unit'] ?? '-') ?></code></div>
                                        <?php if ($loan['kode_transaksi']): ?><a class="small" href="/peminjaman_barang/transaksi/struk.php?jenis=peminjaman&amp;id=<?= e((string) $loan['id_peminjaman']) ?>">Lihat Nota Peminjaman</a><?php endif; ?>
                                    </td>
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

        <section class="col-lg-5">
            <div class="card-panel h-100">
                <h5>Notifikasi</h5>
                <?php if ($latestApplication): ?>
                    <div class="alert alert-<?= $latestApplication['status'] === 'ditolak' ? 'warning' : 'info' ?>">
                        Pengajuan terbaru #<?= e((string) $latestApplication['id_peminjaman']) ?>:
                        <?= e(ucfirst($latestApplication['status'])) ?>.
                        <?php if ($latestApplication['status'] === 'ditolak' && $latestApplication['catatan']): ?>
                            Alasan: <?= e($latestApplication['catatan']) ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php foreach ($recentUpdates as $update): ?>
                    <?php if ($latestApplication && (int) $latestApplication['id_peminjaman'] === (int) $update['id_peminjaman']) { continue; } ?>
                    <div class="alert alert-<?= $update['status'] === 'ditolak' ? 'warning' : 'info' ?>">
                        Pembaruan pengajuan #<?= e((string) $update['id_peminjaman']) ?>: <?= e(ucfirst($update['status'])) ?>.
                        <?php if ($update['status'] === 'ditolak' && $update['catatan']): ?>Alasan: <?= e($update['catatan']) ?><?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if ($lateLoans !== []): ?>
                    <div class="alert alert-danger mb-2">
                        <?php foreach ($lateLoans as $lateLoan): ?>
                            <div>
                                <?= e($lateLoan['nama_barang']) ?> (<?= e($lateLoan['kode_unit'] ?? 'unit lama') ?>)
                                terlambat <?= e((string) $lateLoan['hari_terlambat']) ?> hari.
                                Estimasi denda saat ini <?= e(rupiah($lateLoan['estimasi_denda'] ?? 0)) ?>.
                            </div>
                        <?php endforeach; ?>
                        <div>Estimasi memakai tarif yang berlaku; nilai final disimpan saat pengembalian diproses.</div>
                    </div>
                <?php endif; ?>
                <?php if ($dueSoonLoans !== []): ?>
                    <div class="alert alert-warning mb-2">
                        <?= e((string) count($dueSoonLoans)) ?> pinjaman jatuh tempo dalam 3 hari ke depan. Periksa batas pengembalian di halaman pinjaman aktif.
                    </div>
                <?php endif; ?>
                <?php if ((int) $fineSummary['jumlah_denda'] > 0): ?>
                    <div class="alert alert-info mb-2">
                        Terdapat <?= e((string) $fineSummary['jumlah_denda']) ?> catatan denda dengan total <?= e(rupiah($fineSummary['total_denda'])) ?>.
                        <a href="/peminjaman_barang/peminjam/denda/index.php">Lihat rincian</a>
                    </div>
                <?php endif; ?>
                <?php if ($latestApplication === null && $recentUpdates === [] && $lateLoans === [] && $dueSoonLoans === [] && (int) $fineSummary['jumlah_denda'] === 0): ?>
                    <p class="text-muted mb-0">Belum ada notifikasi baru.</p>
                <?php endif; ?>
                <a class="btn btn-primary" href="/peminjaman_barang/peminjam/katalog/index.php">Lihat Katalog Barang</a>
            </div>
        </section>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
