<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_auth.php';
$user = require_role_user('peminjam');
$role = 'peminjam';
$pageTitle = 'Riwayat Peminjaman';
$activePage = 'riwayat';
$statement = $pdo->prepare(
    "SELECT p.id_peminjaman, p.kode_transaksi, p.jumlah, p.tgl_pengajuan, p.tgl_pinjam, p.tgl_kembali_rencana,
            p.status, p.catatan, b.nama_barang, b.kode_barang,
            (SELECT GROUP_CONCAT(u.kode_unit ORDER BY u.nomor_unit SEPARATOR ', ')
             FROM peminjaman_unit pu
             JOIN barang_unit u ON u.id_unit = pu.id_unit
             WHERE pu.id_peminjaman = p.id_peminjaman) AS kode_unit,
            g.id_pengembalian, g.kode_transaksi AS kode_transaksi_kembali,
            g.tgl_kembali, g.hari_terlambat, g.denda, g.status_pembayaran
     FROM peminjaman p
     JOIN barang b ON b.id_barang = p.id_barang
     LEFT JOIN pengembalian g ON g.id_peminjaman = p.id_peminjaman
     WHERE p.id_user = ?
     ORDER BY p.tgl_pengajuan DESC"
);
$statement->execute([$user['id_user']]);
$history = $statement->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/role_sidebar.php';
require_once __DIR__ . '/../../includes/role_navbar.php';
?>
<main class="main-content">
    <div class="page-heading"><div><h1>Riwayat Peminjaman</h1><nav class="breadcrumb">Seluruh transaksi milik Anda</nav></div></div>
    <div class="table-modern table-responsive">
        <table class="table align-middle"><thead><tr><th>Pengajuan</th><th>Barang</th><th>Pinjam</th><th>Batas kembali</th><th>Dikembalikan</th><th>Status</th><th>Denda</th></tr></thead>
            <tbody>
            <?php foreach ($history as $row): ?>
                <tr>
                    <td><?= e(date('d/m/Y H:i', strtotime($row['tgl_pengajuan']))) ?></td>
                    <td><?= e($row['nama_barang']) ?><div>Unit: <code><?= e($row['kode_unit'] ?? 'tidak tercatat (transaksi lama)') ?></code></div><div class="small text-muted">Model <?= e($row['kode_barang']) ?> · jumlah historis <?= e((string) $row['jumlah']) ?></div></td>
                    <td><?= e(date('d/m/Y', strtotime($row['tgl_pinjam']))) ?></td>
                    <td><?= e(date('d/m/Y', strtotime($row['tgl_kembali_rencana']))) ?></td>
                    <td><?= $row['tgl_kembali'] ? e(date('d/m/Y', strtotime($row['tgl_kembali']))) : '-' ?></td>
                    <td><span class="badge-status badge-<?= e($row['status']) ?>"><?= e(ucfirst($row['status'])) ?></span><?php if ($row['catatan']): ?><div class="small text-muted"><?= e($row['catatan']) ?></div><?php endif; ?><?php if ($row['kode_transaksi']): ?><div class="mt-1"><code><?= e($row['kode_transaksi']) ?></code> <a class="btn btn-sm btn-outline-secondary" href="/peminjaman_barang/transaksi/struk.php?jenis=peminjaman&amp;id=<?= e((string) $row['id_peminjaman']) ?>">Lihat Nota Peminjaman</a></div><?php endif; ?><?php if ($row['kode_transaksi_kembali']): ?><div class="mt-1"><code><?= e($row['kode_transaksi_kembali']) ?></code> <a class="btn btn-sm btn-outline-secondary" href="/peminjaman_barang/transaksi/struk.php?jenis=pengembalian&amp;id=<?= e((string) $row['id_pengembalian']) ?>">Lihat Nota Pengembalian</a></div><?php endif; ?></td>
                    <td><?= $row['denda'] !== null ? e(rupiah($row['denda'])) : '-' ?><?php if ($row['denda'] !== null): ?><div class="small"><?= e(ucwords(str_replace('_', ' ', $row['status_pembayaran']))) ?></div><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($history === []): ?><tr><td colspan="7" class="text-center text-muted py-4">Belum ada riwayat peminjaman.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
