<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_auth.php';
$user = require_role_user('petugas');
$role = 'petugas';
$pageTitle = 'Data Peminjam';
$activePage = 'peminjam';
$id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);
$id = $id !== false && $id > 0 ? $id : 0;
$search = trim((string) ($_GET['q'] ?? ''));

if ($id > 0) {
    $accountStatement = $pdo->prepare(
        "SELECT id_user, nama_lengkap, username, no_telp, status, created_at,
                (SELECT COALESCE(SUM(p.jumlah), 0) FROM peminjaman p WHERE p.id_user = u.id_user AND p.status = 'disetujui') AS pinjaman_aktif,
                (SELECT COUNT(*) FROM peminjaman p WHERE p.id_user = u.id_user) AS total_pengajuan
         FROM users u
         WHERE u.id_user = ? AND u.role = 'peminjam'"
    );
    $accountStatement->execute([$id]);
    $borrower = $accountStatement->fetch();
    if (!$borrower) {
        redirect('index.php');
    }
    $historyStatement = $pdo->prepare(
        'SELECT p.id_peminjaman, p.jumlah, p.tgl_pengajuan, p.status, p.catatan,
                b.nama_barang, b.kode_barang, g.tgl_kembali, g.denda,
                (SELECT GROUP_CONCAT(bu.kode_unit ORDER BY bu.nomor_unit SEPARATOR \', \')
                 FROM peminjaman_unit pu
                 JOIN barang_unit bu ON bu.id_unit = pu.id_unit
                 WHERE pu.id_peminjaman = p.id_peminjaman) AS kode_unit
         FROM peminjaman p
         JOIN barang b ON b.id_barang = p.id_barang
         LEFT JOIN pengembalian g ON g.id_peminjaman = p.id_peminjaman
         WHERE p.id_user = ?
         ORDER BY p.tgl_pengajuan DESC'
    );
    $historyStatement->execute([$id]);
    $history = $historyStatement->fetchAll();
} else {
    $where = ["u.role = 'peminjam'"];
    $parameters = [];
    if ($search !== '') {
        $where[] = '(u.nama_lengkap LIKE ? OR u.username LIKE ?)';
        array_push($parameters, '%' . $search . '%', '%' . $search . '%');
    }
    $statement = $pdo->prepare(
        'SELECT u.id_user, u.nama_lengkap, u.username, u.no_telp, u.status, u.created_at,
                (SELECT COALESCE(SUM(p.jumlah), 0) FROM peminjaman p WHERE p.id_user = u.id_user AND p.status = \'disetujui\') AS pinjaman_aktif
         FROM users u
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY u.nama_lengkap'
    );
    $statement->execute($parameters);
    $borrowers = $statement->fetchAll();
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/role_sidebar.php';
require_once __DIR__ . '/../../includes/role_navbar.php';
?>
<main class="main-content">
    <div class="page-heading"><div><h1><?= $id > 0 ? 'Detail Peminjam' : 'Data Peminjam' ?></h1><nav class="breadcrumb">Informasi akun dan riwayat transaksi peminjam</nav></div><?php if ($id > 0): ?><a class="btn btn-outline-secondary" href="index.php">Kembali</a><?php endif; ?></div>
    <?php if ($id > 0): ?>
        <section class="card-panel mb-3">
            <dl class="row mb-0">
                <dt class="col-sm-3">Nama</dt><dd class="col-sm-9"><?= e($borrower['nama_lengkap']) ?></dd>
                <dt class="col-sm-3">Username</dt><dd class="col-sm-9"><?= e($borrower['username']) ?></dd>
                <dt class="col-sm-3">Nomor telepon</dt><dd class="col-sm-9"><?= e($borrower['no_telp'] ?? '-') ?></dd>
                <dt class="col-sm-3">Status akun</dt><dd class="col-sm-9"><span class="badge-status badge-<?= e($borrower['status']) ?>"><?= e(ucfirst($borrower['status'])) ?></span></dd>
                <dt class="col-sm-3">Terdaftar</dt><dd class="col-sm-9"><?= e(date('d/m/Y', strtotime($borrower['created_at']))) ?></dd>
                <dt class="col-sm-3">Pinjaman aktif</dt><dd class="col-sm-9"><?= e((string) $borrower['pinjaman_aktif']) ?></dd>
                <dt class="col-sm-3">Total pengajuan</dt><dd class="col-sm-9"><?= e((string) $borrower['total_pengajuan']) ?></dd>
            </dl>
        </section>
        <section class="card-panel">
            <h5>Riwayat Peminjaman</h5>
            <div class="table-modern table-responsive"><table class="table align-middle"><thead><tr><th>ID</th><th>Barang / kode unit</th><th>Jumlah</th><th>Diajukan</th><th>Status</th><th>Kembali</th><th>Denda</th></tr></thead><tbody>
                <?php foreach ($history as $row): ?><tr><td>#<?= e((string) $row['id_peminjaman']) ?></td><td><?= e($row['nama_barang']) ?><div><code><?= e($row['kode_unit'] ?? 'tidak tercatat (transaksi lama)') ?></code></div></td><td><?= e((string) $row['jumlah']) ?></td><td><?= e(date('d/m/Y H:i', strtotime($row['tgl_pengajuan']))) ?></td><td><span class="badge-status badge-<?= e($row['status']) ?>"><?= e(ucfirst($row['status'])) ?></span><?php if ($row['catatan']): ?><div class="small text-muted"><?= e($row['catatan']) ?></div><?php endif; ?></td><td><?= $row['tgl_kembali'] ? e(date('d/m/Y', strtotime($row['tgl_kembali']))) : '-' ?></td><td><?= $row['denda'] !== null ? e(rupiah($row['denda'])) : '-' ?></td></tr><?php endforeach; ?>
                <?php if ($history === []): ?><tr><td colspan="7" class="text-center text-muted">Belum ada riwayat.</td></tr><?php endif; ?>
            </tbody></table></div>
        </section>
    <?php else: ?>
        <form class="filter-bar row g-2 align-items-end" method="get">
            <div class="col-md-9"><label class="form-label" for="borrowerSearch">Cari nama atau username</label><input class="form-control" id="borrowerSearch" name="q" value="<?= e($search) ?>"></div>
            <div class="col-md-3 d-grid"><button class="btn btn-outline-primary">Cari</button></div>
        </form>
        <div class="table-modern table-responsive"><table class="table align-middle"><thead><tr><th>Nama</th><th>Username</th><th>Telepon</th><th>Pinjaman aktif</th><th>Status</th><th>Terdaftar</th><th></th></tr></thead><tbody>
            <?php foreach ($borrowers as $row): ?><tr><td><?= e($row['nama_lengkap']) ?></td><td><?= e($row['username']) ?></td><td><?= e($row['no_telp'] ?? '-') ?></td><td><?= e((string) $row['pinjaman_aktif']) ?></td><td><span class="badge-status badge-<?= e($row['status']) ?>"><?= e(ucfirst($row['status'])) ?></span></td><td><?= e(date('d/m/Y', strtotime($row['created_at']))) ?></td><td><a class="btn btn-sm btn-outline-primary" href="index.php?id=<?= e((string) $row['id_user']) ?>">Detail</a></td></tr><?php endforeach; ?>
            <?php if ($borrowers === []): ?><tr><td colspan="7" class="text-center text-muted py-4">Tidak ada data Peminjam yang cocok.</td></tr><?php endif; ?>
        </tbody></table></div>
    <?php endif; ?>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
