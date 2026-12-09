<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_auth.php';
$user = require_role_user('peminjam');
$role = 'peminjam';
$pageTitle = 'Pengajuan Saya';
$activePage = 'pengajuan';
$statement = $pdo->prepare(
    'SELECT p.id_peminjaman, p.jumlah, p.tgl_pengajuan, p.tgl_pinjam, p.tgl_kembali_rencana, p.status, p.catatan,
            b.nama_barang, b.kode_barang, k.nama_kategori
            , (SELECT GROUP_CONCAT(u.kode_unit ORDER BY u.nomor_unit SEPARATOR \', \')
               FROM peminjaman_unit pu
               JOIN barang_unit u ON u.id_unit = pu.id_unit
               WHERE pu.id_peminjaman = p.id_peminjaman) AS kode_unit
     FROM peminjaman p
     JOIN barang b ON b.id_barang = p.id_barang
     JOIN kategori k ON k.id_kategori = b.id_kategori
     WHERE p.id_user = ?
     ORDER BY p.tgl_pengajuan DESC'
);
$statement->execute([$user['id_user']]);
$applications = $statement->fetchAll();
$successMessage = flash('success');

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/role_sidebar.php';
require_once __DIR__ . '/../../includes/role_navbar.php';
?>
<main class="main-content">
    <div class="page-heading"><div><h1>Pengajuan Saya</h1><nav class="breadcrumb">Status dan rincian pengajuan peminjaman Anda</nav></div><a class="btn btn-primary" href="/peminjaman_barang/peminjam/ajukan.php">Ajukan barang</a></div>
    <?php if ($successMessage): ?><div class="alert alert-success"><?= e($successMessage) ?></div><?php endif; ?>
    <div class="table-modern table-responsive">
        <table class="table align-middle"><thead><tr><th>ID</th><th>Barang / kode unit</th><th>Jumlah</th><th>Diajukan</th><th>Tanggal pinjam</th><th>Rencana kembali</th><th>Status</th><th>Catatan</th></tr></thead>
            <tbody>
            <?php foreach ($applications as $application): ?>
                <tr>
                    <td>#<?= e((string) $application['id_peminjaman']) ?></td>
                    <td><?= e($application['nama_barang']) ?><div><small>Model: <code><?= e($application['kode_barang']) ?></code></small></div><div><small>Unit: <code><?= e($application['kode_unit'] ?? 'belum dialokasikan (transaksi lama)') ?></code></small></div></td>
                    <td><?= e((string) $application['jumlah']) ?></td>
                    <td><?= e(date('d/m/Y H:i', strtotime($application['tgl_pengajuan']))) ?></td>
                    <td><?= e(date('d/m/Y', strtotime($application['tgl_pinjam']))) ?></td>
                    <td><?= e(date('d/m/Y', strtotime($application['tgl_kembali_rencana']))) ?></td>
                    <td><span class="badge-status badge-<?= e($application['status']) ?>"><?= e(ucfirst($application['status'])) ?></span></td>
                    <td><?= e($application['catatan'] ?: '-') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($applications === []): ?><tr><td colspan="8" class="text-center text-muted py-4">Belum ada pengajuan peminjaman.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
