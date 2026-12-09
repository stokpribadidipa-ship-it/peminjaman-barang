<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';

$pageTitle = 'Data Pengguna';
$activePage = 'pengguna';
$search = trim((string) ($_GET['q'] ?? ''));
$role = trim((string) ($_GET['role'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));

$where = ['1=1'];
$params = [];
if ($search !== '') {
    $where[] = '(nama_lengkap LIKE ? OR username LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if (in_array($role, ['admin', 'petugas', 'peminjam'], true)) {
    $where[] = 'role = ?';
    $params[] = $role;
}
if (in_array($status, ['aktif', 'nonaktif'], true)) {
    $where[] = 'status = ?';
    $params[] = $status;
}

$statement = $pdo->prepare(
    'SELECT id_user, nama_lengkap, username, role, no_telp, status, created_at
     FROM users
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY nama_lengkap'
);
$statement->execute($params);
$items = $statement->fetchAll();
$invalidPhoneCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM users
     WHERE no_telp IS NULL OR no_telp NOT REGEXP '^[0-9]{10,13}$'"
)->fetchColumn();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>
<main class="main-content">
    <div class="page-heading">
        <div><h1>Data Pengguna</h1><nav class="breadcrumb">Pengguna terdaftar</nav></div>
    </div>
    <?php if ($invalidPhoneCount > 0): ?>
        <div class="alert alert-warning">
            <?= e((string) $invalidPhoneCount) ?> akun memiliki nomor telepon lama yang kosong atau tidak sesuai format 10-13 digit. Pemilik akun dapat memperbaruinya melalui Profil.
        </div>
    <?php endif; ?>
    <form class="filter-bar row g-2 align-items-end">
        <div class="col-md-5">
            <label class="form-label small" for="userSearch">Cari pengguna</label>
            <input class="form-control" id="userSearch" name="q" value="<?= e($search) ?>" placeholder="Nama atau username">
        </div>
        <div class="col-md-3">
            <label class="form-label small" for="userRole">Role</label>
            <select class="form-select" id="userRole" name="role">
                <option value="">Semua role</option>
                <?php foreach (['admin', 'petugas', 'peminjam'] as $option): ?>
                    <option value="<?= e($option) ?>" <?= $role === $option ? 'selected' : '' ?>><?= e(ucfirst($option)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small" for="userStatus">Status</label>
            <select class="form-select" id="userStatus" name="status">
                <option value="">Semua</option>
                <?php foreach (['aktif', 'nonaktif'] as $option): ?>
                    <option value="<?= e($option) ?>" <?= $status === $option ? 'selected' : '' ?>><?= e(ucfirst($option)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-grid"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
    </form>
    <div class="table-modern table-responsive">
        <table class="table align-middle">
            <thead>
                <tr><th>Nama Lengkap</th><th>Username</th><th>Role</th><th>No. Telepon</th><th>Status</th><th>Tanggal Dibuat</th></tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                    <?php $phoneIsValid = is_valid_phone_number((string) ($item['no_telp'] ?? '')); ?>
                    <tr>
                        <td><strong><?= e($item['nama_lengkap']) ?></strong></td>
                        <td><?= e($item['username']) ?></td>
                        <td><?= e(ucfirst($item['role'])) ?></td>
                        <td>
                            <?= e($item['no_telp'] ?? '-') ?>
                            <?php if (!$phoneIsValid): ?><span class="badge text-bg-warning ms-1">Perlu diperbarui</span><?php endif; ?>
                        </td>
                        <td><span class="badge-status badge-<?= e($item['status']) ?>"><?= e(ucfirst($item['status'])) ?></span></td>
                        <td><?= e(date('d/m/Y H:i', strtotime($item['created_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($items === []): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada pengguna.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
