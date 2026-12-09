<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';

$idsValue = $_GET['ids'] ?? '';
$idsInput = is_string($idsValue) ? $idsValue : '';
$ids = array_values(array_unique(array_filter(
    array_map('intval', explode(',', $idsInput)),
    static fn (int $id): bool => $id > 0
)));
$sizeValue = $_GET['size'] ?? 'large';
$size = is_string($sizeValue) && in_array($sizeValue, ['large', 'small', 'mixed'], true)
    ? $sizeValue
    : 'large';
if ($ids === [] || count($ids) > 200) {
    redirect('index.php');
}

$sizeMap = [];
$sizesValue = $_GET['sizes'] ?? '';
if (is_string($sizesValue)) {
    foreach (explode(',', $sizesValue) as $entry) {
        $parts = explode(':', $entry, 2);
        if (count($parts) === 2 && in_array($parts[1], ['large', 'small'], true)) {
            $sizeMap[(int) $parts[0]] = $parts[1];
        }
    }
}

$placeholders = implode(',', array_fill(0, count($ids), '?'));
$statement = $pdo->prepare(
    "SELECT b.*, k.nama_kategori
     FROM barang b
     JOIN kategori k ON k.id_kategori = b.id_kategori
     WHERE b.id_barang IN ($placeholders)
     ORDER BY b.nama_barang"
);
$statement->execute($ids);
$items = $statement->fetchAll();
if ($items === []) {
    redirect('index.php');
}

$unitStatement = $pdo->prepare(
    "SELECT u.id_unit, u.id_barang, u.kode_unit
     FROM barang_unit u
     WHERE u.id_barang IN ($placeholders) AND u.status <> 'nonaktif'
     ORDER BY u.id_barang, u.nomor_unit"
);
$unitStatement->execute($ids);
$units = $unitStatement->fetchAll();
$labelCount = count($units);
$itemsById = [];
foreach ($items as $item) {
    $itemsById[(int) $item['id_barang']] = $item;
}
$isBulkLayout = $size === 'mixed';
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cetak Barcode</title>
    <link
        rel="stylesheet"
        href="/peminjaman_barang/assets/css/barcode.css?v=<?= e((string) filemtime(__DIR__ . '/../../assets/css/barcode.css')) ?>"
    >
</head>
<body>
    <div class="print-toolbar">
        <?php if ($isBulkLayout): ?>
            <strong>Cetak massal:</strong> kertas A4 landscape, grid 3 kolom, skala 100%.
        <?php else: ?>
            <strong>Pengaturan cetak:</strong>
            ukuran halaman mengikuti label 8 × 2 cm atau 3 × 1 cm, skala 100%, margin 0.
        <?php endif; ?>
    </div>
    <div class="print-controls">
        <?php if ($labelCount > 0): ?>
            <button type="button" id="printNow">Cetak Sekarang</button>
        <?php else: ?>
            <span>Stok barang yang dipilih 0; tidak ada label untuk dicetak.</span>
        <?php endif; ?>
        <a href="index.php">Kembali ke Barcode</a>
    </div>
    <div class="print-error d-none" id="printError" role="alert"></div>
    <form id="printActivityForm" class="d-none">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="ids" value="<?= e(implode(',', $ids)) ?>">
    </form>
    <div class="print-sheet <?= $isBulkLayout ? 'layout-a4' : '' ?>">
        <?php foreach ($units as $unit): ?>
            <?php
            $item = $itemsById[(int) $unit['id_barang']];
            $labelSize = $size === 'mixed'
                ? ($sizeMap[(int) $item['id_barang']] ?? 'large')
                : ($size === 'small' ? 'small' : 'large');
            ?>
                <div class="barcode-label label-<?= e($labelSize) ?>">
                    <div class="barcode-label-content">
                        <div class="barcode-name"><?= e($item['nama_barang']) ?></div>
                        <svg class="barcode-symbol" data-value="<?= e($unit['kode_unit']) ?>"></svg>
                        <div class="barcode-code"><?= e($unit['kode_unit']) ?></div>
                    </div>
                </div>
        <?php endforeach; ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
    <script>
    document.querySelectorAll('.barcode-symbol').forEach(symbol => {
        const isSmall = symbol.closest('.barcode-label').classList.contains('label-small');
        JsBarcode(symbol, symbol.dataset.value, {
            format: 'CODE128',
            width: isSmall ? 1 : 2,
            height: isSmall ? 22 : 34,
            displayValue: false,
            margin: 0
        });
    });

    const printButton = document.getElementById('printNow');
    const printError = document.getElementById('printError');
    const printForm = document.getElementById('printActivityForm');
    if (printButton && printError && printForm) {
        printButton.addEventListener('click', async () => {
            printButton.disabled = true;
            printButton.textContent = 'Mencatat aktivitas...';
            try {
                const response = await fetch('log_cetak.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {'Accept': 'application/json'},
                    body: new FormData(printForm)
                });
                const result = await response.json();
                if (!response.ok || result.success !== true) {
                    throw new Error('Pencatatan aktivitas cetak gagal.');
                }
                printError.classList.add('d-none');
                window.print();
            } catch (error) {
                printError.textContent = 'Barcode tidak dicetak karena aktivitas gagal dicatat. Muat ulang halaman lalu coba kembali.';
                printError.classList.remove('d-none');
            } finally {
                printButton.disabled = false;
                printButton.textContent = 'Cetak Sekarang';
            }
        });
    }
    </script>
</body>
</html>
