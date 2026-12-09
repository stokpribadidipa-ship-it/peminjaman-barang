<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';

$idValue = $_GET['id'] ?? 0;
$id = filter_var($idValue, FILTER_VALIDATE_INT);
$sizeValue = $_GET['size'] ?? 'large';
$size = is_string($sizeValue) && in_array($sizeValue, ['large', 'small'], true) ? $sizeValue : 'large';
if ($id === false || $id <= 0) {
    redirect('index.php');
}

$statement = $pdo->prepare(
    'SELECT b.*, k.nama_kategori
     FROM barang b
     JOIN kategori k ON k.id_kategori = b.id_kategori
     WHERE b.id_barang = ?'
);
$statement->execute([$id]);
$item = $statement->fetch();
if (!$item) {
    redirect('index.php');
}
$unitStatement = $pdo->prepare(
    "SELECT id_unit, kode_unit
     FROM barang_unit
     WHERE id_barang = ? AND status <> 'nonaktif'
     ORDER BY nomor_unit"
);
$unitStatement->execute([$id]);
$units = $unitStatement->fetchAll();
$labelCount = count($units);

$pageTitle = 'Preview Barcode';
$activePage = 'barcode';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>
<link href="/peminjaman_barang/assets/css/barcode.css?v=<?= e((string) filemtime(__DIR__ . '/../../assets/css/barcode.css')) ?>" rel="stylesheet">
<main class="main-content">
    <div class="page-heading">
        <div>
            <h1>Preview Barcode</h1>
            <nav class="breadcrumb"><?= e($item['nama_barang']) ?> / <?= e($item['kode_barang']) ?></nav>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="index.php">Kembali</a>
            <a
                class="btn btn-primary"
                href="cetak.php?ids=<?= e($item['id_barang']) ?>&amp;size=<?= e($size) ?>"
            >
                <i class="bi bi-printer me-1"></i>Cetak <?= e((string) $labelCount) ?> Label
            </a>
        </div>
    </div>

    <div class="card-panel">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
            <div>
                <label class="form-label" for="labelSize">Ukuran label</label>
                <select
                    class="form-select"
                    id="labelSize"
                    onchange="location.href='preview.php?id=<?= e($item['id_barang']) ?>&size='+this.value"
                >
                    <option value="large" <?= $size === 'large' ? 'selected' : '' ?>>Besar — 8 × 2 cm</option>
                    <option value="small" <?= $size === 'small' ? 'selected' : '' ?>>Kecil — 3 × 1 cm</option>
                </select>
            </div>
            <div class="text-muted small">
                <?= e($item['nama_kategori']) ?> · <?= e(ucwords($item['kondisi'])) ?> ·
                <?= e((string) $labelCount) ?> unit tercatat · stok tersedia <?= e($item['stok']) ?>
            </div>
        </div>

        <p class="small text-muted">Preview seluruh kode unit yang masih tercatat. Kode CODE128 tersimpan permanen pada inventaris unit.</p>
        <?php if ($units !== []): ?>
            <div class="preview-stage">
                <?php foreach ($units as $unit): ?>
                    <div class="barcode-label label-<?= e($size) ?>">
                        <div class="barcode-label-content">
                            <div class="barcode-name"><?= e($item['nama_barang']) ?></div>
                            <svg class="barcode-symbol" data-value="<?= e($unit['kode_unit']) ?>"></svg>
                            <div class="barcode-code"><?= e($unit['kode_unit']) ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="alert alert-info mb-0">Belum ada unit aktif untuk dicetak.</div>
        <?php endif; ?>
    </div>
</main>
<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<script>
document.querySelectorAll('.barcode-symbol').forEach(symbol => {
    JsBarcode(symbol, symbol.dataset.value, {
        format: 'CODE128',
        width: <?= $size === 'large' ? '2' : '1' ?>,
        height: <?= $size === 'large' ? '34' : '22' ?>,
        displayValue: false,
        margin: 0
    });
});
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
