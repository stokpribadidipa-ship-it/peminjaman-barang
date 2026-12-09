<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_auth.php';
$user = require_role_user('petugas');
$role = 'petugas';
$pageTitle = 'Detail Barang';
$activePage = 'barang';
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id < 1) {
    redirect('index.php');
}

$statement = $pdo->prepare(
    'SELECT b.*, k.nama_kategori,
            GREATEST(b.stok - COALESCE(reservasi.jumlah_menunggu, 0), 0) AS stok_tersedia
     FROM barang b
     JOIN kategori k ON k.id_kategori = b.id_kategori
     LEFT JOIN (
         SELECT id_barang, SUM(jumlah) AS jumlah_menunggu
         FROM peminjaman
         WHERE status = \'menunggu\'
         GROUP BY id_barang
     ) reservasi ON reservasi.id_barang = b.id_barang
     WHERE b.id_barang = ?'
);
$statement->execute([$id]);
$item = $statement->fetch();
if (!$item) {
    redirect('index.php');
}
$imageUrl = barang_image_url(is_string($item['gambar']) ? $item['gambar'] : null);

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/role_sidebar.php';
require_once __DIR__ . '/../../includes/role_navbar.php';
?>
<main class="main-content">
    <div class="page-heading"><div><h1><?= e($item['nama_barang']) ?></h1><nav class="breadcrumb">Detail barang · baca-saja</nav></div><a class="btn btn-outline-secondary" href="index.php">Kembali</a></div>
    <section class="card-panel">
        <div class="row g-4 align-items-start">
            <div class="col-md-4">
                <div class="product-image-container">
                    <img src="<?= e($imageUrl) ?>" alt="Gambar <?= e($item['nama_barang']) ?>" onerror="this.onerror=null;this.src='/peminjaman_barang/assets/images/no-image.svg';">
                </div>
            </div>
            <div class="col-md-8">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Kode barang</dt><dd class="col-sm-8"><code><?= e($item['kode_barang']) ?></code></dd>
                    <dt class="col-sm-4">Barcode</dt><dd class="col-sm-8"><code><?= e($item['barcode'] ?? '-') ?></code></dd>
                    <dt class="col-sm-4">Kategori</dt><dd class="col-sm-8"><?= e($item['nama_kategori']) ?></dd>
                    <dt class="col-sm-4">Stok tersedia</dt><dd class="col-sm-8"><?= e((string) $item['stok_tersedia']) ?> dari <?= e((string) $item['stok']) ?></dd>
                    <dt class="col-sm-4">Kondisi</dt><dd class="col-sm-8"><?= e(ucwords($item['kondisi'])) ?></dd>
                    <dt class="col-sm-4">Keterangan</dt><dd class="col-sm-8"><?= e($item['keterangan'] ?? '-') ?></dd>
                </dl>
            </div>
        </div>
    </section>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
