<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';

$adminId = (int) ($_SESSION['admin']['id_user'] ?? 0);
$settingStatement = $pdo->prepare(
    'SELECT d.tarif_per_hari, d.diubah_pada, u.nama_lengkap AS pengubah
     FROM pengaturan_denda d
     LEFT JOIN users u ON u.id_user = d.diubah_oleh
     WHERE d.id_pengaturan = 1'
);
$settingStatement->execute();
$setting = $settingStatement->fetch();
if (!$setting) {
    throw new RuntimeException('Pengaturan tarif denda belum tersedia. Jalankan migration_receipt_profile.sql.');
}

$errorMessage = '';
$successMessage = flash('success');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $rateInput = trim((string) ($_POST['tarif_per_hari'] ?? ''));
    if (!preg_match('/\A\d{1,8}(?:\.\d{1,2})?\z/', $rateInput)) {
        $errorMessage = 'Tarif harus berupa angka Rupiah dari 0 sampai 99.999.999,99.';
    } else {
        try {
            $pdo->beginTransaction();
            $update = $pdo->prepare(
                'UPDATE pengaturan_denda
                 SET tarif_per_hari = ?, diubah_oleh = ?
                 WHERE id_pengaturan = 1'
            );
            $update->execute([$rateInput, $adminId]);
            log_activity(
                $pdo,
                $adminId,
                'TARIF DENDA DIPERBARUI',
                'Administrator memperbarui tarif denda keterlambatan menjadi Rp ' . $rateInput . ' per hari.'
            );
            $pdo->commit();
            flash('success', 'Tarif denda berhasil diperbarui. Tarif baru berlaku untuk pengembalian berikutnya.');
            redirect('index.php');
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Admin gagal memperbarui tarif denda: ' . $exception->getMessage());
            $errorMessage = 'Tarif denda tidak dapat diperbarui. Silakan coba kembali.';
        }
    }
}

$settingStatement->execute();
$setting = $settingStatement->fetch();
$pageTitle = 'Tarif Denda';
$activePage = 'denda';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>
<main class="main-content">
    <div class="page-heading"><div><h1>Tarif Denda</h1><nav class="breadcrumb">Pengaturan denda keterlambatan</nav></div></div>
    <?php if ($successMessage): ?><div class="alert alert-success"><?= e($successMessage) ?></div><?php endif; ?>
    <?php if ($errorMessage): ?><div class="alert alert-danger"><?= e($errorMessage) ?></div><?php endif; ?>
    <section class="card-panel">
        <h5>Tarif yang berlaku</h5>
        <p>Pengembalian setelah batas waktu dikenai tarif ini untuk setiap hari keterlambatan dan setiap unit. Pengembalian pada atau sebelum batas waktu dikenai Rp0.</p>
        <p class="fs-4 fw-semibold"><?= e(rupiah($setting['tarif_per_hari'])) ?> <span class="fs-6 fw-normal text-muted">per unit per hari</span></p>
        <p class="small text-muted">Terakhir diubah <?= e(date('d/m/Y H:i', strtotime($setting['diubah_pada']))) ?> WIB oleh <?= e($setting['pengubah'] ?? 'pengaturan awal') ?>.</p>
        <form method="post" class="row g-3 align-items-end">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <div class="col-md-6">
                <label class="form-label" for="fineRate">Tarif baru per hari (Rupiah)</label>
                <input class="form-control" id="fineRate" name="tarif_per_hari" type="number" min="0" max="99999999.99" step="0.01" value="<?= e((string) $setting['tarif_per_hari']) ?>" required>
            </div>
            <div class="col-md-3 d-grid"><button class="btn btn-primary" type="submit">Simpan Tarif</button></div>
        </form>
    </section>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
