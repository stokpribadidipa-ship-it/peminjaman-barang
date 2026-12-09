<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';

$pageTitle = 'Tambah Barang';
$activePage = 'barang';
$error = '';
$categories = $pdo->query('SELECT * FROM kategori ORDER BY nama_kategori')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $code = strtoupper(trim((string) ($_POST['kode_barang'] ?? '')));
    $name = trim((string) ($_POST['nama_barang'] ?? ''));
    $categoryId = (int) ($_POST['id_kategori'] ?? 0);
    $stock = (int) ($_POST['stok'] ?? -1);
    $condition = (string) ($_POST['kondisi'] ?? '');
    $description = trim((string) ($_POST['keterangan'] ?? ''));
    $uploadedImage = null;
    $recordCreated = false;

    if (
        $code === ''
        || $name === ''
        || $categoryId <= 0
        || $stock < 0
        || !in_array($condition, ['baik', 'rusak ringan', 'rusak berat'], true)
    ) {
        $error = 'Data belum lengkap atau tidak valid.';
    } else {
        $check = $pdo->prepare(
            'SELECT COUNT(*) FROM barang WHERE kode_barang = ? OR barcode = ?'
        );
        $check->execute([$code, $code]);

        if ($check->fetchColumn() > 0) {
            $error = 'Kode barang sudah digunakan.';
        } else {
            try {
                $uploadedImage = save_barang_image(
                    $_FILES['gambar'] ?? ['error' => UPLOAD_ERR_NO_FILE]
                );

                $pdo->beginTransaction();
                $stmt = $pdo->prepare(
                    'INSERT INTO barang
                        (id_kategori, kode_barang, barcode, gambar, nama_barang, stok, kondisi, keterangan)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $categoryId,
                    $code,
                    $code,
                    $uploadedImage,
                    $name,
                    $stock,
                    $condition,
                    $description !== '' ? $description : null,
                ]);
                $newItemId = (int) $pdo->lastInsertId();
                sync_barang_units($pdo, $newItemId);
                $pdo->commit();
                $recordCreated = true;

                $activityLogged = true;
                try {
                    log_activity(
                        $pdo,
                        (int) $_SESSION['admin']['id_user'],
                        'TAMBAH BARANG',
                        "Menambahkan barang $name ($code)"
                            . ($uploadedImage !== null ? ' dengan gambar.' : '.')
                    );
                } catch (PDOException $exception) {
                    error_log('Gagal mencatat aktivitas tambah barang.');
                    $activityLogged = false;
                }
                flash(
                    $activityLogged ? 'success' : 'warning',
                    $activityLogged
                        ? 'Barang berhasil ditambahkan dengan barcode otomatis.'
                        : 'Barang berhasil ditambahkan, tetapi aktivitas gagal dicatat.'
                );
                redirect('index.php');
            } catch (InvalidArgumentException | RuntimeException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($uploadedImage !== null && !$recordCreated) {
                    delete_barang_image($uploadedImage);
                }
                $error = $exception->getMessage();
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($uploadedImage !== null && !$recordCreated) {
                    delete_barang_image($uploadedImage);
                }
                $error = 'Gagal menyimpan barang. Pastikan migration barcode, gambar, dan unit barang sudah dijalankan serta kode unit tidak bentrok.';
            }
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>
<main class="main-content">
    <div class="page-heading">
        <div>
            <h1>Tambah Barang</h1>
            <nav class="breadcrumb">Barang / Tambah</nav>
        </div>
        <a class="btn btn-outline-secondary" href="index.php">Kembali</a>
    </div>

    <div class="card-panel">
        <form method="post" enctype="multipart/form-data">
            <?php if ($error): ?>
                <div class="alert alert-danger"><?= e($error) ?></div>
            <?php endif; ?>

            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="kodeBarang">Kode Barang *</label>
                    <input
                        class="form-control"
                        id="kodeBarang"
                        name="kode_barang"
                        maxlength="20"
                        required
                        value="<?= e($_POST['kode_barang'] ?? '') ?>"
                    >
                    <div class="form-text">Kode ini otomatis menjadi nilai barcode.</div>
                </div>

                <div class="col-md-8">
                    <label class="form-label" for="namaBarang">Nama Barang *</label>
                    <input
                        class="form-control"
                        id="namaBarang"
                        name="nama_barang"
                        maxlength="100"
                        required
                        value="<?= e($_POST['nama_barang'] ?? '') ?>"
                    >
                </div>

                <div class="col-md-4">
                    <label class="form-label" for="kategori">Kategori *</label>
                    <select class="form-select" id="kategori" name="id_kategori" required>
                        <option value="">Pilih kategori</option>
                        <?php foreach ($categories as $category): ?>
                            <option
                                value="<?= e($category['id_kategori']) ?>"
                                <?= (int) ($_POST['id_kategori'] ?? 0) === (int) $category['id_kategori'] ? 'selected' : '' ?>
                            >
                                <?= e($category['nama_kategori']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label" for="stok">Stok *</label>
                    <input
                        class="form-control"
                        type="number"
                        id="stok"
                        name="stok"
                        min="0"
                        required
                        value="<?= e($_POST['stok'] ?? '0') ?>"
                    >
                </div>

                <div class="col-md-4">
                    <label class="form-label" for="kondisi">Kondisi *</label>
                    <select class="form-select" id="kondisi" name="kondisi" required>
                        <?php foreach (['baik', 'rusak ringan', 'rusak berat'] as $condition): ?>
                            <option
                                value="<?= e($condition) ?>"
                                <?= ($_POST['kondisi'] ?? 'baik') === $condition ? 'selected' : '' ?>
                            >
                                <?= e(ucwords($condition)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="gambar">Gambar Barang</label>
                    <input
                        class="form-control"
                        type="file"
                        id="gambar"
                        name="gambar"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                        data-image-preview-input
                        data-preview-target="imagePreview"
                    >
                    <div class="form-text">JPG, PNG, atau WEBP. Maksimal 2 MB.</div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Preview Gambar</label>
                    <div class="image-upload-preview" id="imagePreview">
                        <img data-image-preview-image data-initial-src="" alt="Preview gambar barang" class="d-none">
                        <div data-image-preview-placeholder>
                            <i class="bi bi-image me-1"></i>Pilih gambar untuk melihat preview
                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <label class="form-label" for="keterangan">Keterangan</label>
                    <textarea
                        class="form-control"
                        id="keterangan"
                        name="keterangan"
                        maxlength="255"
                    ><?= e($_POST['keterangan'] ?? '') ?></textarea>
                </div>

                <div class="col-12">
                    <div class="border rounded p-3 text-center bg-light">
                        <div class="small text-muted mb-1">Preview barcode Code 128</div>
                        <div id="barcodeEmpty" class="small text-muted py-2">
                            Masukkan kode barang untuk membuat barcode.
                        </div>
                        <svg id="newBarcode" aria-label="Preview barcode"></svg>
                        <div id="barcodeText" class="font-monospace fw-semibold mt-1"></div>
                    </div>
                </div>
            </div>

            <button class="btn btn-primary mt-4" type="submit">Simpan Barang</button>
        </form>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<script>
const codeInput = document.getElementById('kodeBarang');

function refreshBarcode() {
    const value = codeInput.value.trim().toUpperCase();
    document.getElementById('barcodeEmpty').classList.toggle('d-none', Boolean(value));
    document.getElementById('newBarcode').classList.toggle('d-none', !value);
    document.getElementById('barcodeText').textContent = value;

    if (value) {
        JsBarcode('#newBarcode', value, {
            format: 'CODE128',
            width: 2,
            height: 55,
            displayValue: false,
            margin: 4
        });
    }
}

codeInput.addEventListener('input', refreshBarcode);
refreshBarcode();
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
