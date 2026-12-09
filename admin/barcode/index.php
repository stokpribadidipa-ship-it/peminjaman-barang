<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';

$pageTitle = 'Barcode';
$activePage = 'barcode';
$successMessage = flash('success');
$warningMessage = flash('warning');
$searchValue = $_GET['q'] ?? '';
$scanValue = $_GET['scan'] ?? '';
$categoryValue = $_GET['kategori'] ?? '0';
$pageValue = $_GET['page'] ?? '1';
$search = is_string($searchValue) ? trim($searchValue) : '';
$scan = is_string($scanValue) ? trim($scanValue) : '';
$categoryId = filter_var($categoryValue, FILTER_VALIDATE_INT);
$categoryId = $categoryId !== false && $categoryId > 0 ? $categoryId : 0;
$requestedPage = filter_var($pageValue, FILTER_VALIDATE_INT);
$requestedPage = $requestedPage !== false && $requestedPage > 0 ? $requestedPage : 1;

$where = ['1 = 1'];
$params = [];
if ($scan !== '') {
    $where[] = "(b.barcode = ? OR b.kode_barang = ?
        OR EXISTS (
            SELECT 1 FROM barang_unit bu
            WHERE bu.id_barang = b.id_barang AND bu.kode_unit = ?
        ))";
    array_push($params, $scan, $scan, $scan);
} elseif ($search !== '') {
    $where[] = '(b.nama_barang LIKE ? OR b.kode_barang LIKE ? OR b.barcode LIKE ?
        OR EXISTS (
            SELECT 1 FROM barang_unit bu
            WHERE bu.id_barang = b.id_barang AND bu.kode_unit LIKE ?
        ))';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if ($categoryId > 0) {
    $where[] = 'b.id_kategori = ?';
    $params[] = $categoryId;
}

$whereSql = implode(' AND ', $where);
$countStatement = $pdo->prepare(
    'SELECT COUNT(*) FROM barang b JOIN kategori k ON k.id_kategori = b.id_kategori WHERE ' . $whereSql
);
$countStatement->execute($params);
$totalItems = (int) $countStatement->fetchColumn();
$perPage = 8;
[$page, $totalPages, $offset] = pagination('', $totalItems, $requestedPage, $perPage);

$itemsStatement = $pdo->prepare(
    "SELECT b.*, k.nama_kategori,
            (SELECT COUNT(*) FROM barang_unit bu
             WHERE bu.id_barang = b.id_barang AND bu.status <> 'nonaktif') AS jumlah_unit,
            (SELECT bu.kode_unit FROM barang_unit bu
             WHERE bu.id_barang = b.id_barang AND bu.status <> 'nonaktif'
             ORDER BY bu.nomor_unit LIMIT 1) AS kode_unit_label
     FROM barang b
     JOIN kategori k ON k.id_kategori = b.id_kategori
     WHERE " . $whereSql . "
     ORDER BY b.nama_barang
     LIMIT " . $perPage . " OFFSET " . $offset
);
$itemsStatement->execute($params);
$items = $itemsStatement->fetchAll();
$scannedUnit = null;
if ($scan !== '' && $items !== []) {
    $scannedUnitStatement = $pdo->prepare(
        'SELECT id_unit, kode_unit, status
         FROM barang_unit
         WHERE id_barang = ? AND kode_unit = ?'
    );
    $scannedUnitStatement->execute([$items[0]['id_barang'], $scan]);
    $scannedUnit = $scannedUnitStatement->fetch() ?: null;
    if ($scannedUnit) {
        $items[0]['kode_unit_label'] = $scannedUnit['kode_unit'];
    }
}
$categories = $pdo->query('SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori')->fetchAll();
$pageUrl = static function (int $targetPage) use ($search, $scan, $categoryId): string {
    $query = ['page' => $targetPage];
    if ($search !== '') {
        $query['q'] = $search;
    }
    if ($scan !== '') {
        $query['scan'] = $scan;
    }
    if ($categoryId > 0) {
        $query['kategori'] = $categoryId;
    }

    return 'index.php?' . http_build_query($query);
};

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>
<link href="/peminjaman_barang/assets/css/barcode.css?v=<?= e((string) filemtime(__DIR__ . '/../../assets/css/barcode.css')) ?>" rel="stylesheet">
<main class="main-content">
    <div class="page-heading">
        <div>
            <h1>Barcode Inventaris</h1>
            <nav class="breadcrumb">Inventaris / Barcode</nav>
        </div>
    </div>

    <?php if ($successMessage): ?>
        <div class="alert alert-success"><?= e($successMessage) ?></div>
    <?php endif; ?>
    <?php if ($warningMessage): ?>
        <div class="alert alert-warning"><?= e($warningMessage) ?></div>
    <?php endif; ?>

    <div class="card-panel mb-3">
        <h5><i class="bi bi-upc-scan me-1"></i>Scan Barcode</h5>
        <p class="text-muted small mb-3">Gunakan scanner USB atau kamera perangkat.</p>
        <form id="scanForm" class="row g-2 align-items-end">
            <div class="col-md-8">
                <label class="form-label small" for="scanInput">Kode hasil scan</label>
                <input class="form-control" id="scanInput" placeholder="Scan barcode lalu tekan Enter" autocomplete="off">
            </div>
            <div class="col-md-2 d-grid">
                <button class="btn btn-primary" type="submit"><i class="bi bi-search me-1"></i>Cari</button>
            </div>
            <div class="col-md-2 d-grid">
                <button class="btn btn-outline-primary" type="button" id="cameraToggle">
                    <i class="bi bi-camera me-1"></i>Scan Kamera
                </button>
            </div>
        </form>
        <div id="scanStatus" class="small mt-2" role="status">
            <?php if ($scan !== ''): ?>
                <?= $items
                    ? 'Barcode ditemukan: ' . e($items[0]['nama_barang'])
                        . ($scannedUnit ? ' · status unit ' . e($scannedUnit['status']) : '')
                    : 'Tidak ditemukan barang dengan kode barcode tersebut.' ?>
            <?php endif; ?>
        </div>
        <div id="cameraScanner" class="scanner-camera d-none mt-3">
            <video id="scannerVideo" playsinline muted></video>
        </div>
    </div>

    <form class="filter-bar row g-2 align-items-end" method="get">
        <div class="col-md-6">
            <label class="form-label small" for="barcodeSearch">Cari barang</label>
            <input
                class="form-control"
                id="barcodeSearch"
                name="q"
                value="<?= e($search) ?>"
                placeholder="Nama atau kode barang"
            >
        </div>
        <div class="col-md-4">
            <label class="form-label small" for="barcodeCategory">Kategori</label>
            <select class="form-select" id="barcodeCategory" name="kategori">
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
        <div class="col-md-2 d-grid">
            <button class="btn btn-outline-primary" type="submit">Filter</button>
        </div>
    </form>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="table-modern table-responsive">
                <table class="table align-middle barcode-table">
                    <thead>
                        <tr>
                            <th><input type="checkbox" id="selectAll" aria-label="Pilih semua barang di halaman"></th>
                            <th>Gambar</th>
                            <th>Barang</th>
                            <th>Kategori</th>
                            <th>Kode unit CODE128</th>
                            <th>Status</th>
                            <th>Stok / Label</th>
                            <th>Ukuran</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <?php
                            $imageUrl = barang_image_url(is_string($item['gambar']) ? $item['gambar'] : null);
                            $barcodeValue = (string) ($item['kode_unit_label'] ?: ($item['barcode'] ?: $item['kode_barang']));
                            ?>
                            <tr>
                                <td>
                                    <input
                                        type="checkbox"
                                        class="item-check"
                                        value="<?= e($item['id_barang']) ?>"
                                        aria-label="Pilih <?= e($item['nama_barang']) ?>"
                                    >
                                </td>
                                <td>
                                    <?php if ($imageUrl !== null): ?>
                                        <img
                                            class="barcode-item-image"
                                            src="<?= e($imageUrl) ?>"
                                            alt="Gambar <?= e($item['nama_barang']) ?>"
                                            loading="lazy"
                                            onerror="this.onerror=null;this.src='/peminjaman_barang/assets/images/no-image.svg';"
                                        >
                                    <?php else: ?>
                                        <div class="barcode-item-placeholder" aria-label="Gambar belum tersedia">
                                            <i class="bi bi-image"></i>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="barcode-item-name">
                                    <strong><?= e($item['nama_barang']) ?></strong>
                                    <code><?= e($item['kode_barang']) ?></code>
                                </td>
                                <td><?= e($item['nama_kategori']) ?></td>
                                <td class="barcode-code-cell">
                                    <svg class="barcode-list-symbol" data-barcode-value="<?= e($barcodeValue) ?>"></svg>
                                    <code><?= e($barcodeValue) ?></code>
                                </td>
                                <td>
                                    <span class="badge-status <?= $item['kondisi'] === 'baik' ? 'badge-aktif' : 'badge-condition-warning' ?>">
                                        <?= e(ucwords($item['kondisi'])) ?>
                                    </span>
                                    <?php if ($scannedUnit): ?><div class="small text-muted">Unit: <?= e(ucfirst($scannedUnit['status'])) ?></div><?php endif; ?>
                                </td>
                                <td class="text-nowrap"><?= e((string) $item['jumlah_unit']) ?> unit / label</td>
                                <td>
                                    <select class="form-select form-select-sm item-size" aria-label="Ukuran label">
                                        <option value="large">Besar 8 × 2 cm</option>
                                        <option value="small">Kecil 3 × 1 cm</option>
                                    </select>
                                </td>
                                <td>
                                    <div class="d-flex gap-1">
                                        <a
                                            class="btn btn-sm btn-outline-primary"
                                            href="preview.php?id=<?= e($item['id_barang']) ?>"
                                            title="Preview label"
                                            aria-label="Preview barcode <?= e($item['nama_barang']) ?>"
                                        >
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        <a
                                            class="btn btn-sm btn-light"
                                            href="../barang/edit.php?id=<?= e($item['id_barang']) ?>"
                                            title="Kelola gambar barang"
                                            aria-label="Kelola gambar <?= e($item['nama_barang']) ?>"
                                        >
                                            <i class="bi bi-pencil-square"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($items === []): ?>
                            <tr>
                                <td colspan="9" class="text-center text-muted py-4">Tidak ada barang yang cocok.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <?php $firstPage = max(1, $page - 2); $lastPage = min($totalPages, $page + 2); ?>
                <nav aria-label="Halaman daftar barcode">
                    <ul class="pagination justify-content-end">
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e($pageUrl(max(1, $page - 1))) ?>" aria-label="Sebelumnya">&laquo;</a>
                        </li>
                        <?php if ($firstPage > 1): ?>
                            <li class="page-item"><a class="page-link" href="<?= e($pageUrl(1)) ?>">1</a></li>
                            <?php if ($firstPage > 2): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
                        <?php endif; ?>
                        <?php for ($pageNumber = $firstPage; $pageNumber <= $lastPage; $pageNumber++): ?>
                            <li class="page-item <?= $pageNumber === $page ? 'active' : '' ?>">
                                <a class="page-link" href="<?= e($pageUrl($pageNumber)) ?>"><?= e((string) $pageNumber) ?></a>
                            </li>
                        <?php endfor; ?>
                        <?php if ($lastPage < $totalPages): ?>
                            <?php if ($lastPage < $totalPages - 1): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
                            <li class="page-item"><a class="page-link" href="<?= e($pageUrl($totalPages)) ?>"><?= e((string) $totalPages) ?></a></li>
                        <?php endif; ?>
                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e($pageUrl(min($totalPages, $page + 1))) ?>" aria-label="Berikutnya">&raquo;</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>

        <div class="col-lg-4">
            <div class="card-panel barcode-print-panel">
                <h5>Cetak Barcode</h5>
                <p class="text-muted small">Pilih barang, tentukan ukuran label, lalu buka preview atau cetak.</p>
                <button class="btn btn-primary w-100 mb-2" id="printSelected" type="button">
                    <i class="bi bi-printer me-1"></i>Cetak Barang Dipilih
                </button>
                <a class="btn btn-outline-primary w-100" id="previewSelected" href="#">Preview Dipilih</a>
                <hr>
                <p class="small text-muted mb-0">
                    Gunakan tautan bergambar untuk menambah, mengganti, atau menghapus gambar barang.
                </p>
            </div>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<script>
document.querySelectorAll('.barcode-list-symbol').forEach(symbol => {
    JsBarcode(symbol, symbol.dataset.barcodeValue, {
        format: 'CODE128',
        width: 1,
        height: 24,
        displayValue: false,
        margin: 0
    });
});

document.getElementById('selectAll').addEventListener('change', event => {
    document.querySelectorAll('.item-check').forEach(input => {
        input.checked = event.target.checked;
    });
});

function selectedMap() {
    const selected = [];
    document.querySelectorAll('.barcode-table tbody tr').forEach(row => {
        const checkbox = row.querySelector('.item-check');
        const size = row.querySelector('.item-size');
        if (checkbox?.checked && size) selected.push(`${checkbox.value}:${size.value}`);
    });
    return selected;
}

function openLabels(preview) {
    const selected = selectedMap();
    if (selected.length === 0) {
        alert('Pilih minimal satu barang.');
        return;
    }
    const url = `cetak.php?ids=${encodeURIComponent(selected.map(item => item.split(':')[0]).join(','))}`
        + `&size=mixed&sizes=${encodeURIComponent(selected.join(','))}`;
    if (preview) location.href = url;
    else window.open(url, '_blank', 'noopener');
}

document.getElementById('previewSelected').addEventListener('click', event => {
    event.preventDefault();
    openLabels(true);
});
document.getElementById('printSelected').addEventListener('click', () => openLabels(false));

const scanInput = document.getElementById('scanInput');
document.getElementById('scanForm').addEventListener('submit', event => {
    event.preventDefault();
    const value = scanInput.value.trim();
    if (value) location.href = `index.php?scan=${encodeURIComponent(value)}`;
});

const cameraButton = document.getElementById('cameraToggle');
const cameraWrap = document.getElementById('cameraScanner');
const video = document.getElementById('scannerVideo');
const scanStatus = document.getElementById('scanStatus');
let cameraStream = null;
let scanFrame = 0;
let detector = null;

function stopCamera() {
    if (scanFrame) cancelAnimationFrame(scanFrame);
    scanFrame = 0;
    if (cameraStream) cameraStream.getTracks().forEach(track => track.stop());
    cameraStream = null;
    video.srcObject = null;
    cameraWrap.classList.add('d-none');
    cameraButton.innerHTML = '<i class="bi bi-camera me-1"></i>Scan Kamera';
}

async function scanFrameLoop() {
    if (!cameraStream) return;
    try {
        const results = await detector.detect(video);
        if (results.length) {
            scanInput.value = results[0].rawValue;
            stopCamera();
            document.getElementById('scanForm').requestSubmit();
            return;
        }
    } catch (error) {
        scanStatus.textContent = 'Pemindaian kamera gagal. Periksa izin kamera atau gunakan scanner USB.';
        stopCamera();
        return;
    }
    scanFrame = requestAnimationFrame(scanFrameLoop);
}

cameraButton.addEventListener('click', async () => {
    if (cameraStream) {
        stopCamera();
        return;
    }
    if (!('BarcodeDetector' in window)) {
        scanStatus.textContent = 'Pemindaian kamera tidak didukung browser ini. Gunakan scanner barcode USB.';
        return;
    }
    try {
        detector = new BarcodeDetector({formats: ['code_128']});
        cameraStream = await navigator.mediaDevices.getUserMedia({
            video: {facingMode: {ideal: 'environment'}},
            audio: false
        });
        video.srcObject = cameraStream;
        cameraWrap.classList.remove('d-none');
        cameraButton.innerHTML = '<i class="bi bi-stop-circle me-1"></i>Hentikan Kamera';
        await video.play();
        scanFrame = requestAnimationFrame(scanFrameLoop);
        scanStatus.textContent = 'Arahkan barcode Code 128 ke kamera.';
    } catch (error) {
        stopCamera();
        scanStatus.textContent = 'Kamera tidak dapat dibuka. Izinkan akses kamera atau gunakan scanner USB.';
    }
});

window.addEventListener('pagehide', stopCamera);
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
