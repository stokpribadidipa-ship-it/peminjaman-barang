<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_auth.php';
$user = require_role_user('peminjam');
$role = 'peminjam';
$pageTitle = 'Informasi Denda';
$activePage = 'denda';
$statement = $pdo->prepare(
    "SELECT p.id_peminjaman, p.tgl_kembali_rencana, g.id_pengembalian,
            g.kode_transaksi AS kode_transaksi_kembali, g.tgl_kembali, g.tgl_kembali_at,
            g.hari_terlambat, g.denda, g.tarif_denda_per_hari,
            g.status_pembayaran, g.dibayar_pada,
            b.nama_barang, b.kode_barang,
            (SELECT GROUP_CONCAT(u.kode_unit ORDER BY u.nomor_unit SEPARATOR ', ')
             FROM peminjaman_unit pu
             JOIN barang_unit u ON u.id_unit = pu.id_unit
             WHERE pu.id_peminjaman = p.id_peminjaman) AS kode_unit
     FROM pengembalian g
     JOIN peminjaman p ON p.id_peminjaman = g.id_peminjaman
     JOIN barang b ON b.id_barang = p.id_barang
     WHERE p.id_user = ? AND g.denda > 0
     ORDER BY g.tgl_kembali DESC"
);
$statement->execute([$user['id_user']]);
$fines = $statement->fetchAll();
$totalFine = array_sum(array_map(static fn (array $fine): float => (float) $fine['denda'], $fines));

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/role_sidebar.php';
require_once __DIR__ . '/../../includes/role_navbar.php';
?>
<main class="main-content">
    <div class="page-heading"><div><h1>Informasi Denda</h1><nav class="breadcrumb">Informasi denda peminjaman Anda</nav></div></div>
    <div class="stat-card mb-3"><h3><?= e(rupiah($totalFine)) ?></h3><p>Total denda tercatat</p></div>
    <div class="table-modern table-responsive">
        <table class="table align-middle"><thead><tr><th>Barang</th><th>Batas kembali</th><th>Dikembalikan</th><th>Terlambat</th><th>Denda</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($fines as $fine): ?>
                <tr>
                    <td><?= e($fine['nama_barang']) ?><div>Unit: <code><?= e($fine['kode_unit'] ?? '-') ?></code></div><div class="small"><code><?= e($fine['kode_transaksi_kembali'] ?? 'transaksi lama') ?></code></div></td>
                    <td><?= e(date('d/m/Y', strtotime($fine['tgl_kembali_rencana']))) ?></td>
                    <td><?= e(date('d/m/Y H:i', strtotime($fine['tgl_kembali_at'] ?? $fine['tgl_kembali']))) ?> WIB</td>
                    <td><?= e((string) $fine['hari_terlambat']) ?> hari</td>
                    <td><?= e(rupiah($fine['denda'])) ?><div class="small text-muted"><?= e(rupiah($fine['tarif_denda_per_hari'] ?? 0)) ?>/hari/unit</div></td>
                    <td>
                        <span class="badge-status <?= $fine['status_pembayaran'] === 'lunas' ? 'badge-aktif' : 'badge-ditolak' ?>"><?= e(ucwords(str_replace('_', ' ', $fine['status_pembayaran']))) ?></span>
                        <?php if ($fine['dibayar_pada']): ?><div class="small"><?= e(date('d/m/Y H:i', strtotime($fine['dibayar_pada']))) ?> WIB</div><?php endif; ?>
                        <?php if ($fine['kode_transaksi_kembali']): ?><a class="btn btn-sm btn-outline-secondary mt-1" href="/peminjaman_barang/transaksi/struk.php?jenis=pengembalian&amp;id=<?= e((string) $fine['id_pengembalian']) ?>">Lihat Nota Pengembalian</a><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($fines === []): ?><tr><td colspan="6" class="text-center text-muted py-4">Tidak ada denda yang tercatat.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
