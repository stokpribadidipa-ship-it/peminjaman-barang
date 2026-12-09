<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';

$pageTitle = 'Edit Barang';
$activePage = 'barang';
$id = (int) ($_GET['id'] ?? 0);
$error = '';

if ($id <= 0) {
    redirect('index.php');
}

$stmt = $pdo->prepare('SELECT * FROM barang WHERE id_barang = ?');
$stmt->execute([$id]);
$data = $stmt->fetch();
if (!$data) {
    redirect('index.php');
}

$categories = $pdo->query('SELECT * FROM kategori ORDER BY nama_kategori')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $code = strtoupper(trim((string) ($_POST['kode_barang'] ?? '')));
    $name = trim((string) ($_POST['nama_barang'] ?? ''));
    $categoryId = (int) ($_POST['id_kategori'] ?? 0);
    $stock = (int) ($_POST['stok'] ?? -1);
    $condition = (string) ($_POST['kondisi'] ?? '');
    $description = trim((string) ($_POST['keterangan'] ?? ''));
    $removeCurrentImage = isset($_POST['hapus_gambar']);
    $uploadedImage = null;
    $recordUpdated = false;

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
            'SELECT COUNT(*) FROM barang
             WHERE (kode_barang = ? OR barcode = ?) AND id_barang <> ?'
        );
        $check->execute([$code, $code, $id]);

        if ($check->fetchColumn() > 0) {
            $error = 'Kode barang sudah digunakan.';
        } else {
            try {
                $uploadedImage = save_barang_image(
                    $_FILES['gambar'] ?? ['error' => UPLOAD_ERR_NO_FILE]
                );
                $imagePath = $uploadedImage
                    ?? ($removeCurrentImage ? null : $data['gambar']);

                $pdo->beginTransaction();
                $stmt = $pdo->prepare(
                    'UPDATE barang
                     SET id_kategori = ?, kode_barang = ?, barcode = ?, gambar = ?,
                         nama_barang = ?, stok = ?, kondisi = ?, keterangan = ?
                     WHERE id_barang = ?'
                );
                $stmt->execute([
                    $categoryId,
                    $code,
                    $code,
                    $imagePath,
                    $name,
                    $stock,
                    $condition,
                    $description !== '' ? $description : null,
                    $id,
                ]);
                sync_barang_units($pdo, $id);
                $pdo->commit();
                $recordUpdated = true;

                $activityLogged = true;
                try {
                    log_activity(
                        $pdo,
                        (int) $_SESSION['admin']['id_user'],
                        'EDIT BARANG',
                        "Mengedit barang $name ($code)"
                            . ($uploadedImage !== null
                                ? ' dengan mengganti gambar.'
                                : ($removeCurrentImage ? ' dengan menghapus gambar.' : '.'))
                    );
                } catch (PDOException $exception) {
                    error_log('Gagal mencatat aktivitas edit barang.');
                    $activityLogged = false;
                }

                $warnings = [];
                if ($uploadedImage !== null || $removeCurrentImage) {
                    if (!delete_barang_image($data['gambar'])) {
                        error_log('Gagal menghapus gambar lama barang ID ' . $id);
                        $warnings[] = 'Gambar lama gagal dihapus.';
                    }
                }
                if (!$activityLogged) {
                    $warnings[] = 'Aktivitas gagal dicatat.';
                }
                flash(
                    $warnings === [] ? 'success' : 'warning',
                    $warnings === []
                        ? 'Barang berhasil diperbarui.'
                        : 'Barang diperbarui. ' . implode(' ', $warnings)
                );

                redirect('index.php');
            } catch (InvalidArgumentException | RuntimeException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($uploadedImage !== null && !$recordUpdated) {
                    delete_barang_image($uploadedImage);
                }
                $error = $exception->getMessage();
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($uploadedImage !== null && !$recordUpdated) {
                    delete_barang_image($uploadedImage);
                }
                $error = 'Gagal memperbarui barang. Pastikan migration barcode, gambar, dan unit barang sudah dijalankan serta kode unit tidak bentrok.';
            }
        }
    }
}

$values = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $data;
$currentImage = $data['gambar'] ?? null;
$currentImageUrl = barang_image_url(is_string($currentImage) ? $currentImage : null);

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>
<main class="main-content">
    <div class="page-heading">
        <div>
            <h1>Edit Barang</h1>
            <nav class="breadcrumb">Barang / Edit</nav>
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
                        value="<?= e($values['kode_barang']) ?>"
                    >
                </div>

                <div class="col-md-8">
                    <label class="form-label" for="namaBarang">Nama Barang *</label>
                    <input
                        class="form-control"
                        id="namaBarang"
                        name="nama_barang"
                        maxlength="100"
                        required
                        value="<?= e($values['nama_barang']) ?>"
                    >
                </div>

                <div class="col-md-4">
                    <label class="form-label" for="kategori">Kategori *</label>
                    <select class="form-select" id="kategori" name="id_kategori" required>
                        <?php foreach ($categories as $category): ?>
                            <option
                                value="<?= e($category['id_kategori']) ?>"
                                <?= (int) $values['id_kategori'] === (int) $category['id_kategori'] ? 'selected' : '' ?>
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
                        value="<?= e($values['stok']) ?>"
                    >
                </div>

                <div class="col-md-4">
                    <label class="form-label" for="kondisi">Kondisi *</label>
                    <select class="form-select" id="kondisi" name="kondisi" required>
                        <?php foreach (['baik', 'rusak ringan', 'rusak berat'] as $condition): ?>
                            <option
                                value="<?= e($condition) ?>"
                                <?= $values['kondisi'] === $condition ? 'selected' : '' ?>
                            >
                                <?= e(ucwords($condition)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="gambar">Ganti Gambar Barang</label>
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
                        <img
                            data-image-preview-image
                            data-initial-src="<?= e($currentImageUrl ?? '') ?>"
                            src="<?= e($currentImageUrl ?? '') ?>"
                            alt="Preview gambar <?= e($data['nama_barang']) ?>"
                            class="<?= $currentImageUrl === null ? 'd-none' : '' ?>"
                        >
                        <div
                            data-image-preview-placeholder
                            class="<?= $currentImageUrl !== null ? 'd-none' : '' ?>"
                        >
                            <i class="bi bi-image me-1"></i>Belum ada gambar barang
                        </div>
                    </div>
                </div>

                <?php if ($currentImage): ?>
                    <div class="col-md-6">
                        <div class="d-flex align-items-center gap-3">
                            <?php if ($currentImageUrl !== null): ?>
                                <img
                                    class="barang-thumbnail"
                                    src="<?= e($currentImageUrl) ?>"
                                    alt="Gambar <?= e($data['nama_barang']) ?>"
                                >
                            <?php else: ?>
                                <div class="barang-image-placeholder">
                                    <i class="bi bi-image"></i>
                                </div>
                            <?php endif; ?>
                            <div class="form-check">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    id="hapusGambar"
                                    name="hapus_gambar"
                                    value="1"
                                    <?= isset($_POST['hapus_gambar']) ? 'checked' : '' ?>
                                >
                                <label class="form-check-label" for="hapusGambar">
                                    Hapus gambar saat ini
                                </label>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="col-12">
                    <label class="form-label" for="keterangan">Keterangan</label>
                    <textarea
                        class="form-control"
                        id="keterangan"
                        name="keterangan"
                        maxlength="255"
                    ><?= e($values['keterangan'] ?? '') ?></textarea>
                </div>
            </div>

            <button class="btn btn-primary mt-4" type="submit">Simpan Perubahan</button>
        </form>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
