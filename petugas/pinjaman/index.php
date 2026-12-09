<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_auth.php';
$user = require_role_user('petugas');
$role = 'petugas';
$pageTitle = 'Peminjaman Aktif';
$activePage = 'pinjaman';
$search = trim((string) ($_GET['q'] ?? ''));
$where = ["p.status = 'disetujui'"];
$parameters = [];
if ($search !== '') {
    $where[] = '(u.nama_lengkap LIKE ? OR b.nama_barang LIKE ? OR b.kode_barang LIKE ?
        OR EXISTS (
            SELECT 1 FROM peminjaman_unit pu
            JOIN barang_unit bu ON bu.id_unit = pu.id_unit
            WHERE pu.id_peminjaman = p.id_peminjaman AND bu.kode_unit LIKE ?
        ))';
    array_push($parameters, '%' . $search . '%', '%' . $search . '%', '%' . $search . '%', '%' . $search . '%');
}
$statement = $pdo->prepare(
    'SELECT p.id_peminjaman, p.kode_transaksi, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana,
            u.nama_lengkap AS peminjam, b.nama_barang, b.kode_barang, b.barcode,
            (SELECT GROUP_CONCAT(bu.kode_unit ORDER BY bu.nomor_unit SEPARATOR \', \')
             FROM peminjaman_unit pu
             JOIN barang_unit bu ON bu.id_unit = pu.id_unit
             WHERE pu.id_peminjaman = p.id_peminjaman) AS kode_unit,
            DATEDIFF(CURDATE(), p.tgl_kembali_rencana) AS hari_terlambat
     FROM peminjaman p
     JOIN users u ON u.id_user = p.id_user
     JOIN barang b ON b.id_barang = p.id_barang
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY p.tgl_kembali_rencana'
);
$statement->execute($parameters);
$loans = $statement->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/role_sidebar.php';
require_once __DIR__ . '/../../includes/role_navbar.php';
?>
<main class="main-content">
    <div class="page-heading"><div><h1>Peminjaman Aktif</h1><nav class="breadcrumb">Barang yang sedang dipinjam</nav></div></div>
    <form class="filter-bar row g-2 align-items-end" method="get">
        <div class="col-md-9"><label class="form-label" for="loanSearch">Cari peminjam, barang, atau kode</label><input class="form-control" id="loanSearch" name="q" value="<?= e($search) ?>"></div>
        <div class="col-md-3 d-grid"><button class="btn btn-outline-primary">Cari</button></div>
    </form>
    <div class="table-modern table-responsive">
        <table class="table align-middle"><thead><tr><th>Peminjam</th><th>Barang / kode</th><th>Jumlah</th><th>Tanggal pinjam</th><th>Batas kembali</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($loans as $loan): ?>
                <tr>
                    <td><?= e($loan['peminjam']) ?></td>
                    <td><strong><?= e($loan['nama_barang']) ?></strong><div>Kode unit: <code><?= e($loan['kode_unit'] ?? '-') ?></code></div></td>
                    <td><?= e((string) $loan['jumlah']) ?> unit</td>
                    <td><?= e(date('d/m/Y', strtotime($loan['tgl_pinjam']))) ?></td>
                    <td><?= e(date('d/m/Y', strtotime($loan['tgl_kembali_rencana']))) ?></td>
                    <td><?php if ((int) $loan['hari_terlambat'] > 0): ?><span class="badge-status badge-ditolak">Terlambat <?= e((string) $loan['hari_terlambat']) ?> hari</span><?php else: ?><span class="badge-status badge-disetujui">Berjalan</span><?php endif; ?></td>
                    <td class="text-nowrap">
                        <?php if ($loan['kode_transaksi']): ?><a class="btn btn-sm btn-outline-secondary" href="/peminjaman_barang/transaksi/struk.php?jenis=peminjaman&amp;id=<?= e((string) $loan['id_peminjaman']) ?>">Lihat Nota</a> <a class="btn btn-sm btn-primary" href="/peminjaman_barang/transaksi/cetak.php?jenis=peminjaman&amp;id=<?= e((string) $loan['id_peminjaman']) ?>&amp;kode=<?= e(rawurlencode((string) $loan['kode_transaksi'])) ?>">Cetak Nota Peminjaman</a><?php endif; ?>
                        <a class="btn btn-sm btn-outline-primary" href="/peminjaman_barang/petugas/pengembalian/index.php?q=<?= e(rawurlencode($loan['kode_unit'] ?: $loan['kode_barang'])) ?>">Proses kembali</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($loans === []): ?><tr><td colspan="7" class="text-center text-muted py-4">Tidak ada peminjaman aktif.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
