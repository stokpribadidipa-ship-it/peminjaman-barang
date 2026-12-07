<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';

$pageTitle = 'Detail Barang';
$activePage = 'barang';
$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT b.*, k.nama_kategori
     FROM barang b
     JOIN kategori k ON k.id_kategori = b.id_kategori
     WHERE b.id_barang = ?'
);
$stmt->execute([$id]);
$barang = $stmt->fetch();
if (!$barang) {
    flash('warning', 'Data barang tidak ditemukan.');
    redirect('index.php');
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>
<main class="main-content">
    <div class="page-heading">
        <div>
            <h1>Detail Barang</h1>
            <nav class="breadcrumb">Barang / <?= e($barang['kode_barang']) ?></nav>
        </div>
        <div>
            <a class="btn btn-outline-secondary" href="index.php">Kembali</a>
            <a class="btn btn-primary" href="edit.php?id=<?= e($barang['id_barang']) ?>">Edit</a>
            <a class="btn btn-info" href="../barcode/preview.php?id=<?= e($barang['id_barang']) ?>">
                <i class="bi bi-upc-scan me-1"></i>Preview <?= e($barang['stok']) ?> Label
            </a>
        </div>
    </div>

    <div class="card-panel">
        <div class="row g-4">
            <div class="col-md-4">
                <?php if (!empty($barang['gambar'])): ?>
                    <img
                        class="barang-detail-image"
                        src="/peminjaman_barang/<?= e($barang['gambar']) ?>"
                        alt="Gambar <?= e($barang['nama_barang']) ?>"
                    >
                <?php else: ?>
                    <div class="barang-image-placeholder barang-detail-placeholder w-100">
                        <i class="bi bi-image"></i>
                    </div>
                <?php endif; ?>
            </div>

            <div class="col-md-8">
                <table class="table">
                    <tr>
                        <th width="180">Kode Barang</th>
                        <td><code><?= e($barang['kode_barang']) ?></code></td>
                    </tr>
                    <tr>
                        <th>Nama Barang</th>
                        <td><?= e($barang['nama_barang']) ?></td>
                    </tr>
                    <tr>
                        <th>Kategori</th>
                        <td><?= e($barang['nama_kategori']) ?></td>
                    </tr>
                    <tr>
                        <th>Stok / jumlah label</th>
                        <td><?= e($barang['stok']) ?> label</td>
                    </tr>
                    <tr>
                        <th>Kondisi</th>
                        <td><?= e(ucwords($barang['kondisi'])) ?></td>
                    </tr>
                    <tr>
                        <th>Keterangan</th>
                        <td><?= e($barang['keterangan'] ?? '-') ?></td>
                    </tr>
                </table>
            </div>

            <div class="col-12">
                <div class="border rounded p-3 text-center">
                    <div class="small text-muted mb-2">Satu label untuk setiap unit stok</div>
                    <?php if ((int) $barang['stok'] > 0): ?>
                        <code class="fs-5"><?= e($barang['kode_barang']) ?>01</code>
                    <?php else: ?>
                        <span class="text-muted">Tidak ada label karena stok 0</span>
                    <?php endif; ?>
                    <div>
                        <a
                            class="btn btn-outline-primary mt-3"
                            href="../barcode/preview.php?id=<?= e($barang['id_barang']) ?>"
                        >
                            <i class="bi bi-printer me-1"></i>Lihat semua label
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
