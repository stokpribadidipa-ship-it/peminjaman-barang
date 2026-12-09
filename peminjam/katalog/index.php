<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_auth.php';
$user = require_role_user('peminjam');
$role = 'peminjam';
$pageTitle = 'Katalog Barang';
$activePage = 'katalog';
$id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);
$id = $id !== false && $id > 0 ? $id : 0;

if ($id > 0) {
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
} else {
    $search = trim((string) ($_GET['q'] ?? ''));
    $categoryId = filter_var($_GET['kategori'] ?? 0, FILTER_VALIDATE_INT);
    $categoryId = $categoryId !== false && $categoryId > 0 ? $categoryId : 0;
    $where = ['1 = 1'];
    $parameters = [];
    if ($categoryId > 0) {
        $where[] = 'b.id_kategori = ?';
        $parameters[] = $categoryId;
    }
    $statement = $pdo->prepare(
        'SELECT b.id_barang, b.kode_barang, b.barcode, b.nama_barang, b.gambar, b.stok,
                b.kondisi, b.keterangan, k.nama_kategori,
                GREATEST(b.stok - COALESCE(reservasi.jumlah_menunggu, 0), 0) AS stok_tersedia
         FROM barang b
         JOIN kategori k ON k.id_kategori = b.id_kategori
         LEFT JOIN (
             SELECT id_barang, SUM(jumlah) AS jumlah_menunggu
             FROM peminjaman
             WHERE status = \'menunggu\'
             GROUP BY id_barang
         ) reservasi ON reservasi.id_barang = b.id_barang
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY b.nama_barang'
    );
    $statement->execute($parameters);
    $items = $statement->fetchAll();
    $categories = $pdo->query('SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori')->fetchAll();
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/role_sidebar.php';
require_once __DIR__ . '/../../includes/role_navbar.php';
?>
<main class="main-content">
    <?php if ($id > 0): ?>
        <div class="page-heading"><div><h1><?= e($item['nama_barang']) ?></h1><nav class="breadcrumb">Detail katalog barang</nav></div><a class="btn btn-outline-secondary" href="index.php">Kembali ke katalog</a></div>
        <section class="card-panel">
            <div class="row g-4">
                <div class="col-md-4">
                    <div class="product-image-container">
                        <img src="<?= e($imageUrl) ?>" alt="Gambar <?= e($item['nama_barang']) ?>" onerror="this.onerror=null;this.src='/peminjaman_barang/assets/images/no-image.svg';">
                    </div>
                </div>
                <div class="col-md-8">
                    <dl class="row">
                        <dt class="col-sm-4">Kategori</dt><dd class="col-sm-8"><?= e($item['nama_kategori']) ?></dd>
                        <dt class="col-sm-4">Kode barang</dt><dd class="col-sm-8"><code><?= e($item['kode_barang']) ?></code></dd>
                        <dt class="col-sm-4">Barcode</dt><dd class="col-sm-8"><code><?= e($item['barcode'] ?? '-') ?></code></dd>
                        <dt class="col-sm-4">Deskripsi</dt><dd class="col-sm-8"><?= e($item['keterangan'] ?? '-') ?></dd>
                        <dt class="col-sm-4">Stok tersedia</dt><dd class="col-sm-8"><?= e((string) $item['stok_tersedia']) ?></dd>
                        <dt class="col-sm-4">Status</dt><dd class="col-sm-8"><?= (int) $item['stok_tersedia'] > 0 ? 'Tersedia' : 'Tidak tersedia' ?></dd>
                    </dl>
                    <?php if ((int) $item['stok_tersedia'] > 0): ?>
                        <a class="btn btn-primary" href="/peminjaman_barang/peminjam/ajukan.php?id_barang=<?= e((string) $item['id_barang']) ?>">Pilih Kode Unit</a>
                    <?php else: ?>
                        <button class="btn btn-secondary" type="button" disabled>Stok tidak tersedia</button>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    <?php else: ?>
        <div class="page-heading"><div><h1>Katalog Barang</h1><nav class="breadcrumb">Pilih barang yang tersedia untuk diajukan</nav></div></div>
        <form class="filter-bar row g-2 align-items-end" method="get">
            <div class="col-md-6"><label class="form-label" for="catalogSearch">Cari barang</label><input class="form-control" id="catalogSearch" name="q" value="<?= e($search) ?>" placeholder="Nama, kode, atau barcode"></div>
            <div class="col-md-4"><label class="form-label" for="catalogCategory">Kategori</label><select class="form-select" id="catalogCategory" name="kategori"><option value="0">Semua kategori</option><?php foreach ($categories as $category): ?><option value="<?= e((string) $category['id_kategori']) ?>" <?= $categoryId === (int) $category['id_kategori'] ? 'selected' : '' ?>><?= e($category['nama_kategori']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-2 d-grid"><button class="btn btn-outline-primary">Filter</button></div>
        </form>
        <div class="row g-3" id="catalogGrid">
            <?php foreach ($items as $item): ?>
                <?php $imageUrl = barang_image_url(is_string($item['gambar']) ? $item['gambar'] : null); ?>
                <div class="col-sm-6 col-xl-4" data-catalog-item>
                    <article class="card-panel h-100 d-flex flex-column">
                        <img class="catalog-thumbnail mb-3" src="<?= e($imageUrl) ?>" alt="Gambar <?= e($item['nama_barang']) ?>" loading="lazy" onerror="this.onerror=null;this.src='/peminjaman_barang/assets/images/no-image.svg';">
                        <div class="text-muted small"><?= e($item['nama_kategori']) ?></div>
                        <h2 class="h5 mt-1"><?= e($item['nama_barang']) ?></h2>
                        <div class="small"><code><?= e($item['kode_barang']) ?></code> · <?= e($item['barcode'] ?? '-') ?></div>
                        <p class="text-muted small mt-2 flex-grow-1"><?= e($item['keterangan'] ?? 'Tidak ada deskripsi.') ?></p>
                        <div class="d-flex align-items-center justify-content-between gap-2">
                            <span class="badge-status <?= (int) $item['stok_tersedia'] > 0 ? 'badge-aktif' : 'badge-nonaktif' ?>">
                                <?= (int) $item['stok_tersedia'] > 0 ? 'Tersedia: ' . e((string) $item['stok_tersedia']) : 'Tidak tersedia' ?>
                            </span>
                            <a class="btn btn-sm btn-outline-primary" href="index.php?id=<?= e((string) $item['id_barang']) ?>">Detail</a>
                        </div>
                        <?php if ((int) $item['stok_tersedia'] > 0): ?><a class="btn btn-primary mt-2" href="/peminjaman_barang/peminjam/ajukan.php?id_barang=<?= e((string) $item['id_barang']) ?>">Pilih Kode Unit</a><?php endif; ?>
                    </article>
                </div>
            <?php endforeach; ?>
            <?php if ($items === []): ?><div class="col-12"><div class="card-panel text-center text-muted">Tidak ada barang yang cocok.</div></div><?php endif; ?>
        </div>
    <?php endif; ?>
</main>
<script>
const catalogSearch = document.getElementById('catalogSearch');
if (catalogSearch) {
    const filterCatalog = () => {
        const query = catalogSearch.value.trim().toLocaleLowerCase('id-ID');
        document.querySelectorAll('[data-catalog-item]').forEach(card => {
            card.hidden = !card.textContent.toLocaleLowerCase('id-ID').includes(query);
        });
    };
    catalogSearch.addEventListener('input', filterCatalog);
    filterCatalog();
}
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
