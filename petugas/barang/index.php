<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_auth.php';
$user = require_role_user('petugas');
$role = 'petugas';
$pageTitle = 'Data Barang';
$activePage = 'barang';
$search = trim((string) ($_GET['q'] ?? ''));
$categoryId = filter_var($_GET['kategori'] ?? 0, FILTER_VALIDATE_INT);
$categoryId = $categoryId !== false && $categoryId > 0 ? $categoryId : 0;

$where = ['1 = 1'];
$parameters = [];
if ($search !== '') {
    $where[] = '(b.nama_barang LIKE ? OR b.kode_barang LIKE ? OR b.barcode LIKE ?)';
    array_push($parameters, '%' . $search . '%', '%' . $search . '%', '%' . $search . '%');
}
if ($categoryId > 0) {
    $where[] = 'b.id_kategori = ?';
    $parameters[] = $categoryId;
}
$itemsStatement = $pdo->prepare(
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
$itemsStatement->execute($parameters);
$items = $itemsStatement->fetchAll();
$categories = $pdo->query('SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori')->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/role_sidebar.php';
require_once __DIR__ . '/../../includes/role_navbar.php';
?>
<main class="main-content">
    <div class="page-heading"><div><h1>Data Barang</h1><nav class="breadcrumb">Inventaris · hanya dapat dilihat Petugas</nav></div></div>
    <form class="filter-bar row g-2 align-items-end" method="get" id="itemFilter">
        <div class="col-md-6"><label class="form-label" for="itemSearch">Cari barang</label><input class="form-control" id="itemSearch" name="q" value="<?= e($search) ?>" placeholder="Nama, kode, atau barcode"></div>
        <div class="col-md-4"><label class="form-label" for="itemCategory">Kategori</label><select class="form-select" id="itemCategory" name="kategori"><option value="0">Semua kategori</option><?php foreach ($categories as $category): ?><option value="<?= e((string) $category['id_kategori']) ?>" <?= $categoryId === (int) $category['id_kategori'] ? 'selected' : '' ?>><?= e($category['nama_kategori']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-2 d-grid"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
    </form>

    <div class="table-modern table-responsive">
        <table class="table align-middle" id="itemTable">
            <thead><tr><th>Gambar</th><th>Barang</th><th>Kategori</th><th>Kode / Barcode</th><th>Stok</th><th>Kondisi</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($items as $item): ?>
                <?php $imageUrl = barang_image_url(is_string($item['gambar']) ? $item['gambar'] : null); ?>
                <tr data-search-row>
                    <td><img class="barang-thumbnail" src="<?= e($imageUrl) ?>" alt="Gambar <?= e($item['nama_barang']) ?>" onerror="this.onerror=null;this.src='/peminjaman_barang/assets/images/no-image.svg';"></td>
                    <td><strong><?= e($item['nama_barang']) ?></strong><div class="text-muted small"><?= e($item['keterangan'] ?? '-') ?></div></td>
                    <td><?= e($item['nama_kategori']) ?></td>
                    <td><code><?= e($item['kode_barang']) ?></code><div><small><?= e($item['barcode'] ?? '-') ?></small></div></td>
                    <td><?= e((string) $item['stok_tersedia']) ?> tersedia / <?= e((string) $item['stok']) ?> stok</td>
                    <td><?= e(ucwords($item['kondisi'])) ?></td>
                    <td><a class="btn btn-sm btn-outline-primary" href="detail.php?id=<?= e((string) $item['id_barang']) ?>">Detail</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($items === []): ?><tr><td colspan="7" class="text-center text-muted py-4">Tidak ada barang yang cocok.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</main>
<script>
const liveItemSearch = document.getElementById('itemSearch');
liveItemSearch.addEventListener('input', () => {
    const query = liveItemSearch.value.trim().toLocaleLowerCase('id-ID');
    document.querySelectorAll('[data-search-row]').forEach(row => {
        row.hidden = !row.textContent.toLocaleLowerCase('id-ID').includes(query);
    });
});
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
