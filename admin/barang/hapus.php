<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM barang WHERE id_barang = ?');
$stmt->execute([$id]);
$barang = $stmt->fetch();
if (!$barang) {
    redirect('index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    try {
        $stmt = $pdo->prepare('DELETE FROM barang WHERE id_barang = ?');
        $stmt->execute([$id]);
        log_activity(
            $pdo,
            (int) $_SESSION['admin']['id_user'],
            'HAPUS BARANG',
            "Menghapus barang {$barang['nama_barang']} ({$barang['kode_barang']})."
        );

        if (delete_barang_image($barang['gambar'] ?? null)) {
            flash('success', 'Barang berhasil dihapus.');
        } else {
            error_log('Gagal menghapus gambar barang ID ' . $id);
            flash('warning', 'Barang berhasil dihapus, tetapi file gambarnya gagal dihapus.');
        }

        redirect('index.php');
    } catch (PDOException $exception) {
        $error = 'Barang tidak dapat dihapus karena masih memiliki relasi transaksi.';
    }
}

$pageTitle = 'Hapus Barang';
$activePage = 'barang';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>
<main class="main-content">
    <div class="page-heading">
        <div>
            <h1>Hapus Barang</h1>
        </div>
        <a class="btn btn-outline-secondary" href="index.php">Kembali</a>
    </div>

    <div class="card-panel">
        <div class="alert alert-warning">
            Hapus barang <strong><?= e($barang['nama_barang']) ?></strong>
            (<?= e($barang['kode_barang']) ?>)?
        </div>
        <?php if ($error): ?>
            <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endif; ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <button class="btn btn-danger" type="submit">Ya, Hapus</button>
            <a class="btn btn-outline-secondary" href="index.php">Batal</a>
        </form>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
