<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_auth.php';
require_once __DIR__ . '/../../includes/role_helpers.php';
$user = require_role_user('petugas');
$role = 'petugas';
$pageTitle = 'Laporan';
$activePage = 'laporan';
$fromDate = (string) ($_GET['dari'] ?? '');
$toDate = (string) ($_GET['sampai'] ?? '');
$borrowerSearch = trim((string) ($_GET['peminjam'] ?? ''));
$statusFilter = (string) ($_GET['status'] ?? '');
$typeFilter = (string) ($_GET['jenis'] ?? 'semua');
$errorMessage = '';
$validStatuses = ['', 'menunggu', 'disetujui', 'ditolak', 'dikembalikan'];
$validTypes = ['semua', 'terlambat', 'denda'];
if (($fromDate !== '' && !is_valid_iso_date($fromDate))
    || ($toDate !== '' && !is_valid_iso_date($toDate))
    || ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate)
    || !in_array($statusFilter, $validStatuses, true)
    || !in_array($typeFilter, $validTypes, true)) {
    $errorMessage = 'Filter laporan tidak valid. Periksa rentang tanggal dan status.';
    $fromDate = $toDate = $borrowerSearch = '';
    $statusFilter = '';
    $typeFilter = 'semua';
}
$where = ['1 = 1'];
$parameters = [];
if ($fromDate !== '') {
    $where[] = 'tgl_pinjam >= ?';
    $parameters[] = $fromDate;
}
if ($toDate !== '') {
    $where[] = 'tgl_pinjam <= ?';
    $parameters[] = $toDate;
}
if ($borrowerSearch !== '') {
    $where[] = 'peminjam LIKE ?';
    $parameters[] = '%' . $borrowerSearch . '%';
}
if ($statusFilter !== '') {
    $where[] = 'status = ?';
    $parameters[] = $statusFilter;
}
if ($typeFilter === 'terlambat') {
    $where[] = '(tgl_kembali > tgl_kembali_rencana OR (tgl_kembali IS NULL AND tgl_kembali_rencana < CURDATE()))';
} elseif ($typeFilter === 'denda') {
    $where[] = 'denda > 0';
}
$statement = $pdo->prepare(
    'SELECT id_peminjaman, peminjam, nama_barang, nama_kategori, jumlah,
            tgl_pinjam, tgl_kembali_rencana, tgl_kembali, denda, status,
            (SELECT GROUP_CONCAT(bu.kode_unit ORDER BY bu.nomor_unit SEPARATOR \', \')
             FROM peminjaman_unit pu
             JOIN barang_unit bu ON bu.id_unit = pu.id_unit
             WHERE pu.id_peminjaman = laporan.id_peminjaman) AS kode_unit,
            (SELECT p.kode_transaksi FROM peminjaman p
             WHERE p.id_peminjaman = laporan.id_peminjaman) AS kode_transaksi,
            (SELECT g.id_pengembalian FROM pengembalian g
             WHERE g.id_peminjaman = laporan.id_peminjaman) AS id_pengembalian,
            (SELECT g.kode_transaksi FROM pengembalian g
             WHERE g.id_peminjaman = laporan.id_peminjaman) AS kode_transaksi_kembali,
            (SELECT g.status_pembayaran FROM pengembalian g
             WHERE g.id_peminjaman = laporan.id_peminjaman) AS status_pembayaran
     FROM v_laporan_peminjaman AS laporan
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY tgl_pinjam DESC, id_peminjaman DESC
     LIMIT 500'
);
$statement->execute($parameters);
$rows = $statement->fetchAll();
$totalFine = array_sum(array_map(static fn (array $row): float => (float) $row['denda'], $rows));

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/role_sidebar.php';
require_once __DIR__ . '/../../includes/role_navbar.php';
?>
<main class="main-content">
    <div class="page-heading"><div><h1>Laporan Peminjaman</h1><nav class="breadcrumb">Laporan transaksi, keterlambatan, dan denda</nav></div></div>
    <?php if ($errorMessage): ?><div class="alert alert-danger"><?= e($errorMessage) ?></div><?php endif; ?>
    <form class="filter-bar row g-2 align-items-end" method="get">
        <div class="col-sm-6 col-lg-2"><label class="form-label" for="dateFrom">Dari tanggal</label><input class="form-control" id="dateFrom" type="date" name="dari" value="<?= e($fromDate) ?>"></div>
        <div class="col-sm-6 col-lg-2"><label class="form-label" for="dateTo">Sampai tanggal</label><input class="form-control" id="dateTo" type="date" name="sampai" value="<?= e($toDate) ?>"></div>
        <div class="col-sm-6 col-lg-3"><label class="form-label" for="borrowerFilter">Peminjam</label><input class="form-control" id="borrowerFilter" name="peminjam" value="<?= e($borrowerSearch) ?>"></div>
        <div class="col-sm-6 col-lg-2"><label class="form-label" for="statusFilter">Status</label><select class="form-select" id="statusFilter" name="status"><option value="">Semua</option><?php foreach (array_slice($validStatuses, 1) as $status): ?><option value="<?= e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option><?php endforeach; ?></select></div>
        <div class="col-sm-6 col-lg-2"><label class="form-label" for="typeFilter">Jenis laporan</label><select class="form-select" id="typeFilter" name="jenis"><option value="semua" <?= $typeFilter === 'semua' ? 'selected' : '' ?>>Semua</option><option value="terlambat" <?= $typeFilter === 'terlambat' ? 'selected' : '' ?>>Terlambat</option><option value="denda" <?= $typeFilter === 'denda' ? 'selected' : '' ?>>Ada denda</option></select></div>
        <div class="col-lg-1 d-grid"><button class="btn btn-primary">Filter</button></div>
    </form>
    <div class="d-flex flex-wrap gap-3 mb-3 text-muted"><span>Baris laporan: <strong><?= e((string) count($rows)) ?></strong> (maksimal 500)</span><span>Total denda: <strong><?= e(rupiah($totalFine)) ?></strong></span></div>
    <div class="table-modern table-responsive"><table class="table align-middle"><thead><tr><th>ID</th><th>Peminjam</th><th>Barang / kode unit</th><th>Jumlah</th><th>Pinjam</th><th>Batas kembali</th><th>Kembali</th><th>Status</th><th>Denda</th><th>Pembayaran</th><th>Bukti</th></tr></thead><tbody>
        <?php foreach ($rows as $row): ?><tr><td>#<?= e((string) $row['id_peminjaman']) ?></td><td><?= e($row['peminjam']) ?></td><td><?= e($row['nama_barang']) ?><div class="small text-muted"><?= e($row['nama_kategori']) ?> · <code><?= e($row['kode_unit'] ?? 'tidak tercatat (transaksi lama)') ?></code></div></td><td><?= e((string) $row['jumlah']) ?></td><td><?= e(date('d/m/Y', strtotime($row['tgl_pinjam']))) ?></td><td><?= e(date('d/m/Y', strtotime($row['tgl_kembali_rencana']))) ?></td><td><?= $row['tgl_kembali'] ? e(date('d/m/Y', strtotime($row['tgl_kembali']))) : '-' ?></td><td><span class="badge-status badge-<?= e($row['status']) ?>"><?= e(ucfirst($row['status'])) ?></span></td><td><?= e(rupiah($row['denda'])) ?></td><td><?= e($row['status_pembayaran'] ? ucwords(str_replace('_', ' ', $row['status_pembayaran'])) : '-') ?></td><td class="text-nowrap"><?php if ($row['kode_transaksi']): ?><a class="btn btn-sm btn-outline-secondary" href="/peminjaman_barang/transaksi/struk.php?jenis=peminjaman&amp;id=<?= e((string) $row['id_peminjaman']) ?>">Lihat Nota Pinjaman</a> <a class="btn btn-sm btn-primary" href="/peminjaman_barang/transaksi/cetak.php?jenis=peminjaman&amp;id=<?= e((string) $row['id_peminjaman']) ?>&amp;kode=<?= e(rawurlencode((string) $row['kode_transaksi'])) ?>">Cetak Nota Peminjaman</a><?php endif; ?><?php if ($row['kode_transaksi_kembali']): ?><a class="btn btn-sm btn-outline-secondary" href="/peminjaman_barang/transaksi/struk.php?jenis=pengembalian&amp;id=<?= e((string) $row['id_pengembalian']) ?>">Lihat Nota Kembali</a> <a class="btn btn-sm btn-primary" href="/peminjaman_barang/transaksi/cetak.php?jenis=pengembalian&amp;id=<?= e((string) $row['id_pengembalian']) ?>&amp;kode=<?= e(rawurlencode((string) $row['kode_transaksi_kembali'])) ?>">Cetak Nota Pengembalian</a><?php endif; ?></td></tr><?php endforeach; ?>
        <?php if ($rows === []): ?><tr><td colspan="11" class="text-center text-muted py-4">Tidak ada transaksi yang sesuai dengan filter.</td></tr><?php endif; ?>
    </tbody></table></div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
