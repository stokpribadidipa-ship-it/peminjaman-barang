<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_auth.php';
$user = require_role_user('peminjam');
$role = 'peminjam';
$pageTitle = 'Pinjaman Aktif';
$activePage = 'pinjaman';
$statement = $pdo->prepare(
    "SELECT p.id_peminjaman, p.kode_transaksi, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana,
            b.nama_barang, b.kode_barang, b.barcode, b.gambar, k.nama_kategori,
            (SELECT GROUP_CONCAT(u.kode_unit ORDER BY u.nomor_unit SEPARATOR ', ')
             FROM peminjaman_unit pu
             JOIN barang_unit u ON u.id_unit = pu.id_unit
             WHERE pu.id_peminjaman = p.id_peminjaman) AS kode_unit,
            DATEDIFF(CURDATE(), p.tgl_kembali_rencana) AS hari_terlambat
     FROM peminjaman p
     JOIN barang b ON b.id_barang = p.id_barang
     JOIN kategori k ON k.id_kategori = b.id_kategori
     WHERE p.id_user = ? AND p.status = 'disetujui'
     ORDER BY p.tgl_kembali_rencana"
);
$statement->execute([$user['id_user']]);
$loans = $statement->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/role_sidebar.php';
require_once __DIR__ . '/../../includes/role_navbar.php';
?>
<main class="main-content">
    <div class="page-heading"><div><h1>Pinjaman Aktif</h1><nav class="breadcrumb">Barang yang saat ini menjadi tanggung jawab Anda</nav></div></div>
    <div class="row g-3">
        <?php foreach ($loans as $loan): ?>
            <?php $imageUrl = barang_image_url(is_string($loan['gambar']) ? $loan['gambar'] : null); ?>
            <div class="col-lg-6">
                <article class="card-panel h-100">
                    <div class="d-flex gap-3">
                        <img class="catalog-thumbnail" style="width:120px;height:110px" src="<?= e($imageUrl) ?>" alt="Gambar <?= e($loan['nama_barang']) ?>" loading="lazy" onerror="this.onerror=null;this.src='/peminjaman_barang/assets/images/no-image.svg';">
                        <div class="flex-grow-1">
                            <h2 class="h5"><?= e($loan['nama_barang']) ?></h2>
                            <div><?= e($loan['nama_kategori']) ?> · jumlah <?= e((string) $loan['jumlah']) ?></div>
                            <div>Kode unit: <code><?= e($loan['kode_unit'] ?? '-') ?></code></div>
                            <div class="small text-muted">Model: <?= e($loan['kode_barang']) ?> · barcode model <?= e($loan['barcode'] ?? '-') ?></div>
                            <div class="small mt-2">Dipinjam: <?= e(date('d/m/Y', strtotime($loan['tgl_pinjam']))) ?></div>
                            <div class="small">Batas kembali: <?= e(date('d/m/Y', strtotime($loan['tgl_kembali_rencana']))) ?></div>
                            <?php if ($loan['kode_transaksi']): ?><a class="btn btn-sm btn-outline-secondary mt-2" href="/peminjaman_barang/transaksi/struk.php?jenis=peminjaman&amp;id=<?= e((string) $loan['id_peminjaman']) ?>"><i class="bi bi-receipt me-1"></i>Lihat Nota</a><?php endif; ?>
                            <?php if ((int) $loan['hari_terlambat'] > 0): ?><span class="badge-status badge-ditolak mt-2 d-inline-block">Terlambat <?= e((string) $loan['hari_terlambat']) ?> hari</span><?php else: ?><span class="badge-status badge-disetujui mt-2 d-inline-block">Berjalan</span><?php endif; ?>
                        </div>
                    </div>
                </article>
            </div>
        <?php endforeach; ?>
        <?php if ($loans === []): ?><div class="col-12"><div class="card-panel text-center text-muted">Tidak ada pinjaman aktif.</div></div><?php endif; ?>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
