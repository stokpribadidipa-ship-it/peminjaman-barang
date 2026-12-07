<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';

$pageTitle = 'Data Barang';
$activePage = 'barang';
$search = trim((string) ($_GET['q'] ?? ''));
$categoryId = (int) ($_GET['kategori'] ?? 0);
$condition = trim((string) ($_GET['kondisi'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;

$where = ['1 = 1'];
$params = [];

if ($search !== '') {
    $where[] = '(b.nama_barang LIKE ? OR b.kode_barang LIKE ?)';
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($categoryId > 0) {
    $where[] = 'b.id_kategori = ?';
    $params[] = $categoryId;
}

if (in_array($condition, ['baik', 'rusak ringan', 'rusak berat'], true)) {
    $where[] = 'b.kondisi = ?';
    $params[] = $condition;
}

$whereSql = implode(' AND ', $where);
$count = $pdo->prepare("SELECT COUNT(*) FROM barang b WHERE $whereSql");
$count->execute($params);
$total = (int) $count->fetchColumn();
[$page, $totalPages, $offset] = pagination($search, $total, $page, $perPage);

$params[] = $perPage;
$params[] = $offset;
$sql = "SELECT b.*, k.nama_kategori
        FROM barang b
        JOIN kategori k ON k.id_kategori = b.id_kategori
        WHERE $whereSql
        ORDER BY b.id_barang DESC
        LIMIT ? OFFSET ?";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll();
$categories = $pdo->query('SELECT * FROM kategori ORDER BY nama_kategori')->fetchAll();
$success = flash('success');
$warning = flash('warning');

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>
<main class="main-content">
    <div class="page-heading">
        <div>
            <h1>Data Barang</h1>
            <nav class="breadcrumb">Inventaris / Barang</nav>
        </div>
        <a class="btn btn-primary" href="tambah.php">
            <i class="bi bi-plus-lg me-1"></i>Tambah Barang
        </a>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success"><?= e($success) ?></div>
    <?php endif; ?>
    <?php if ($warning): ?>
        <div class="alert alert-warning"><?= e($warning) ?></div>
    <?php endif; ?>

    <form class="filter-bar row g-2 align-items-end">
        <div class="col-md-5">
            <label class="form-label small" for="cari">Cari barang</label>
            <input
                class="form-control"
                id="cari"
                name="q"
                value="<?= e($search) ?>"
                placeholder="Nama atau kode barang"
            >
        </div>
        <div class="col-md-3">
            <label class="form-label small" for="kategori">Kategori</label>
            <select class="form-select" id="kategori" name="kategori">
                <option value="0">Semua kategori</option>
                <?php foreach ($categories as $category): ?>
                    <option
                        value="<?= e($category['id_kategori']) ?>"
                        <?= $categoryId === (int) $category['id_kategori'] ? 'selected' : '' ?>
                    >
                        <?= e($category['nama_kategori']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small" for="kondisi">Kondisi</label>
            <select class="form-select" id="kondisi" name="kondisi">
                <option value="">Semua</option>
                <?php foreach (['baik', 'rusak ringan', 'rusak berat'] as $itemCondition): ?>
                    <option
                        value="<?= e($itemCondition) ?>"
                        <?= $condition === $itemCondition ? 'selected' : '' ?>
                    >
                        <?= e(ucwords($itemCondition)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-grid">
            <button class="btn btn-outline-primary">
                <i class="bi bi-search me-1"></i>Filter
            </button>
        </div>
    </form>

    <div class="table-modern table-responsive">
        <table class="table align-middle">
            <thead>
                <tr>
                    <th>Gambar</th>
                    <th>Kode</th>
                    <th>Nama Barang</th>
                    <th>Kategori</th>
                    <th>Stok / Label</th>
                    <th>Kondisi</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td>
                            <?php if (!empty($item['gambar'])): ?>
                                <img
                                    class="barang-thumbnail"
                                    src="/peminjaman_barang/<?= e($item['gambar']) ?>"
                                    alt="Gambar <?= e($item['nama_barang']) ?>"
                                    loading="lazy"
                                >
                            <?php else: ?>
                                <div class="barang-image-placeholder" aria-label="Tidak ada gambar">
                                    <i class="bi bi-image"></i>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td><code><?= e($item['kode_barang']) ?></code></td>
                        <td><strong><?= e($item['nama_barang']) ?></strong></td>
                        <td><?= e($item['nama_kategori']) ?></td>
                        <td><?= e($item['stok']) ?> label</td>
                        <td><?= e(ucwords($item['kondisi'])) ?></td>
                        <td class="text-end text-nowrap">
                            <a
                                class="btn btn-sm btn-outline-secondary"
                                href="detail.php?id=<?= e($item['id_barang']) ?>"
                                title="Detail"
                            >
                                <i class="bi bi-eye"></i>
                            </a>
                            <a
                                class="btn btn-sm btn-outline-info"
                                href="../barcode/preview.php?id=<?= e($item['id_barang']) ?>"
                                title="Preview/cetak <?= e($item['stok']) ?> label"
                            >
                                <i class="bi bi-upc-scan"></i> <?= e($item['stok']) ?>
                            </a>
                            <a
                                class="btn btn-sm btn-outline-primary"
                                href="edit.php?id=<?= e($item['id_barang']) ?>"
                                title="Edit"
                            >
                                <i class="bi bi-pencil"></i>
                            </a>
                            <a
                                class="btn btn-sm btn-outline-danger"
                                href="hapus.php?id=<?= e($item['id_barang']) ?>"
                                title="Hapus"
                            >
                                <i class="bi bi-trash"></i>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$items): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">
                            Tidak ada data barang.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <nav aria-label="Navigasi halaman barang">
            <ul class="pagination justify-content-end">
                <?php for ($index = 1; $index <= $totalPages; $index++): ?>
                    <li class="page-item <?= $index === $page ? 'active' : '' ?>">
                        <a
                            class="page-link"
                            href="?<?= e(http_build_query([
                                'q' => $search,
                                'kategori' => $categoryId,
                                'kondisi' => $condition,
                                'page' => $index,
                            ])) ?>"
                        >
                            <?= e($index) ?>
                        </a>
                    </li>
                <?php endfor; ?>
            </ul>
        </nav>
    <?php endif; ?>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
