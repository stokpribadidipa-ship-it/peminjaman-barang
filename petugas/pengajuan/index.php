<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_auth.php';
require_once __DIR__ . '/../../includes/role_helpers.php';
$user = require_role_user('petugas');
$role = 'petugas';
$pageTitle = 'Pengajuan Peminjaman';
$activePage = 'pengajuan';
$id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);
$id = $id !== false && $id > 0 ? $id : 0;
$errorMessage = flash('error');
$successMessage = flash('success');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($id < 1 || !in_array($action, ['approve', 'reject'], true)) {
            throw new InvalidArgumentException('Pengajuan atau tindakan tidak valid.');
        }

        if ($action === 'approve') {
            $allocation = $pdo->prepare(
                'SELECT p.status, p.jumlah,
                        (SELECT COUNT(*) FROM peminjaman_unit pu
                         WHERE pu.id_peminjaman = p.id_peminjaman) AS jumlah_unit
                 FROM peminjaman p
                 WHERE p.id_peminjaman = ?'
            );
            $allocation->execute([$id]);
            $request = $allocation->fetch();
            if (!$request || $request['status'] !== 'menunggu') {
                throw new RuntimeException('Pengajuan ini sudah diproses atau tidak ditemukan.');
            }
            if ((int) $request['jumlah_unit'] !== (int) $request['jumlah']) {
                throw new RuntimeException('Pengajuan lama belum memiliki alokasi kode unit. Tolak pengajuan ini dan minta Peminjam mengajukan ulang.');
            }
            $approved = false;
            for ($attempt = 0; $attempt < 3; $attempt++) {
                $transactionCode = generate_transaction_code($pdo, 'peminjaman');
                try {
                    call_role_procedure(
                        $pdo,
                        'CALL sp_setujui_peminjaman(?, ?, ?)',
                        [$id, $user['id_user'], $transactionCode]
                    );
                    $approved = true;
                    break;
                } catch (PDOException $exception) {
                    if (!is_unique_constraint_violation($exception) || $attempt === 2) {
                        throw $exception;
                    }
                }
            }
            if (!$approved) {
                throw new RuntimeException('Kode transaksi peminjaman unik tidak dapat dibuat.');
            }
            flash('success', 'Pengajuan disetujui dan stok barang diperbarui.');
        } else {
            $reason = trim((string) ($_POST['reason'] ?? ''));
            if ($reason === '' || strlen($reason) > 255) {
                throw new InvalidArgumentException('Alasan penolakan wajib diisi (maksimal 255 karakter).');
            }

            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT status FROM peminjaman WHERE id_peminjaman = ? FOR UPDATE');
            $lock->execute([$id]);
            if ($lock->fetchColumn() !== 'menunggu') {
                throw new RuntimeException('Pengajuan ini sudah diproses.');
            }
            call_role_procedure(
                $pdo,
                'CALL sp_tolak_peminjaman(?, ?, ?)',
                [$id, $user['id_user'], $reason]
            );
            $pdo->commit();
            flash('success', 'Pengajuan ditolak. Alasan penolakan tersimpan.');
        }
        redirect('index.php?id=' . $id);
    } catch (InvalidArgumentException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $errorMessage = $exception->getMessage();
    } catch (RuntimeException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception instanceof PDOException) {
            error_log('Petugas gagal memproses pengajuan ID ' . $id . ': ' . $exception->getMessage());
            $errorMessage = 'Pengajuan tidak dapat diproses. Pastikan status dan stok masih sesuai.';
        } else {
            $errorMessage = $exception->getMessage();
        }
    }
}

$detail = null;
if ($id > 0) {
    $detailStatement = $pdo->prepare(
        'SELECT p.*, u.nama_lengkap AS peminjam, u.username, u.no_telp,
                b.nama_barang, b.kode_barang, b.barcode, b.stok, b.gambar,
                k.nama_kategori, b.kondisi AS kondisi_barang,
                (SELECT COUNT(*) FROM peminjaman_unit pu
                 WHERE pu.id_peminjaman = p.id_peminjaman) AS jumlah_unit,
                (SELECT GROUP_CONCAT(bu.kode_unit ORDER BY bu.nomor_unit SEPARATOR \', \')
                 FROM peminjaman_unit pu
                 JOIN barang_unit bu ON bu.id_unit = pu.id_unit
                 WHERE pu.id_peminjaman = p.id_peminjaman) AS kode_unit
         FROM peminjaman p
         JOIN users u ON u.id_user = p.id_user
         JOIN barang b ON b.id_barang = p.id_barang
         JOIN kategori k ON k.id_kategori = b.id_kategori
         WHERE p.id_peminjaman = ?'
    );
    $detailStatement->execute([$id]);
    $detail = $detailStatement->fetch();
    if (!$detail) {
        redirect('index.php');
    }
} else {
    $search = trim((string) ($_GET['q'] ?? ''));
    $where = ["p.status = 'menunggu'"];
    $parameters = [];
    if ($search !== '') {
        $where[] = '(u.nama_lengkap LIKE ? OR b.nama_barang LIKE ? OR b.kode_barang LIKE ?
            OR EXISTS (
                SELECT 1 FROM peminjaman_unit pu
                JOIN barang_unit bu ON bu.id_unit = pu.id_unit
                WHERE pu.id_peminjaman = p.id_peminjaman AND bu.kode_unit LIKE ?
            ))';
        array_push($parameters, '%' . $search . '%', '%' . $search . '%', '%' . $search . '%', '%' . $search . '%');
    }
    $statement = $pdo->prepare(
        'SELECT p.id_peminjaman, p.jumlah, p.tgl_pengajuan, p.tgl_pinjam, p.tgl_kembali_rencana,
                u.nama_lengkap AS peminjam, b.nama_barang, b.kode_barang,
                (SELECT GROUP_CONCAT(bu.kode_unit ORDER BY bu.nomor_unit SEPARATOR \', \')
                 FROM peminjaman_unit pu
                 JOIN barang_unit bu ON bu.id_unit = pu.id_unit
                 WHERE pu.id_peminjaman = p.id_peminjaman) AS kode_unit
         FROM peminjaman p
         JOIN users u ON u.id_user = p.id_user
         JOIN barang b ON b.id_barang = p.id_barang
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY p.tgl_pengajuan'
    );
    $statement->execute($parameters);
    $requests = $statement->fetchAll();
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/role_sidebar.php';
require_once __DIR__ . '/../../includes/role_navbar.php';
?>
<main class="main-content">
    <div class="page-heading"><div><h1><?= $detail ? 'Detail Pengajuan #' . e((string) $detail['id_peminjaman']) : 'Pengajuan Peminjaman' ?></h1><nav class="breadcrumb">Tinjau dan proses pengajuan</nav></div><?php if ($detail): ?><div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-secondary" href="index.php">Kembali</a><?php if ($detail['kode_transaksi'] && in_array($detail['status'], ['disetujui', 'dikembalikan'], true)): ?><a class="btn btn-outline-primary" href="/peminjaman_barang/transaksi/struk.php?jenis=peminjaman&amp;id=<?= e((string) $detail['id_peminjaman']) ?>">Lihat Nota</a><a class="btn btn-primary" href="/peminjaman_barang/transaksi/cetak.php?jenis=peminjaman&amp;id=<?= e((string) $detail['id_peminjaman']) ?>&amp;kode=<?= e(rawurlencode((string) $detail['kode_transaksi'])) ?>">Cetak Nota Peminjaman</a><?php endif; ?></div><?php endif; ?></div>
    <?php if ($successMessage): ?><div class="alert alert-success"><?= e($successMessage) ?></div><?php endif; ?>
    <?php if ($errorMessage): ?><div class="alert alert-danger"><?= e($errorMessage) ?></div><?php endif; ?>

    <?php if ($detail): ?>
        <section class="card-panel">
            <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
                <span class="badge-status badge-<?= e($detail['status']) ?>"><?= e(ucfirst($detail['status'])) ?></span>
                <span class="text-muted small">Diajukan <?= e(date('d/m/Y H:i', strtotime($detail['tgl_pengajuan']))) ?></span>
            </div>
            <dl class="row">
                <dt class="col-sm-3">Peminjam</dt><dd class="col-sm-9"><?= e($detail['peminjam']) ?> (<?= e($detail['username']) ?>) · <?= e($detail['no_telp'] ?? '-') ?></dd>
                <dt class="col-sm-3">Barang</dt><dd class="col-sm-9"><?= e($detail['nama_barang']) ?> · <?= e($detail['nama_kategori']) ?> · <code><?= e($detail['kode_barang']) ?></code></dd>
                <dt class="col-sm-3">Jumlah diminta</dt><dd class="col-sm-9"><?= e((string) $detail['jumlah']) ?> unit</dd>
                <dt class="col-sm-3">Kode unit</dt><dd class="col-sm-9"><code><?= e($detail['kode_unit'] ?? 'belum dialokasikan (pengajuan lama)') ?></code></dd>
                <?php if ($detail['kode_transaksi']): ?><dt class="col-sm-3">Kode transaksi</dt><dd class="col-sm-9"><code><?= e($detail['kode_transaksi']) ?></code> · disetujui <?= e(date('d/m/Y H:i', strtotime($detail['tgl_disetujui']))) ?> WIB</dd><?php endif; ?>
                <dt class="col-sm-3">Tanggal pinjam</dt><dd class="col-sm-9"><?= e(date('d/m/Y', strtotime($detail['tgl_pinjam']))) ?></dd>
                <dt class="col-sm-3">Rencana kembali</dt><dd class="col-sm-9"><?= e(date('d/m/Y', strtotime($detail['tgl_kembali_rencana']))) ?></dd>
                <dt class="col-sm-3">Stok saat ini</dt><dd class="col-sm-9"><?= e((string) $detail['stok']) ?></dd>
                <?php if ($detail['catatan']): ?><dt class="col-sm-3">Catatan/alasan</dt><dd class="col-sm-9"><?= e($detail['catatan']) ?></dd><?php endif; ?>
            </dl>
            <?php if ($detail['status'] === 'menunggu'): ?>
                <?php if ((int) $detail['jumlah_unit'] !== (int) $detail['jumlah']): ?>
                    <div class="alert alert-warning">Pengajuan ini dibuat sebelum pencatatan kode unit tersedia. Pengajuan tidak dapat disetujui tanpa alokasi unit; tolak dan minta Peminjam mengajukan ulang.</div>
                <?php endif; ?>
                <div class="row g-3 mt-2">
                    <?php if ((int) $detail['jumlah_unit'] === (int) $detail['jumlah']): ?><div class="col-md-4">
                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="approve">
                            <button class="btn btn-primary w-100" type="submit"><i class="bi bi-check2-circle me-1"></i>Setujui</button>
                        </form>
                    </div><?php endif; ?>
                    <div class="<?= (int) $detail['jumlah_unit'] === (int) $detail['jumlah'] ? 'col-md-8' : 'col-12' ?>">
                        <form method="post" class="row g-2">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="reject">
                            <div class="col-md-8"><input class="form-control" name="reason" maxlength="255" required placeholder="Alasan penolakan"></div>
                            <div class="col-md-4 d-grid"><button class="btn btn-outline-danger" type="submit">Tolak</button></div>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <form class="filter-bar row g-2" method="get">
            <div class="col-md-9"><label class="form-label" for="requestSearch">Cari peminjam, barang, atau kode</label><input class="form-control" id="requestSearch" name="q" value="<?= e($search) ?>"></div>
            <div class="col-md-3 d-grid align-items-end"><button class="btn btn-outline-primary">Cari</button></div>
        </form>
        <div class="table-modern table-responsive">
            <table class="table align-middle">
                <thead><tr><th>Peminjam</th><th>Barang</th><th>Jumlah</th><th>Diajukan</th><th>Tanggal pinjam</th><th>Rencana kembali</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($requests as $request): ?>
                    <tr>
                        <td><?= e($request['peminjam']) ?></td><td><?= e($request['nama_barang']) ?><div><code><?= e($request['kode_barang']) ?></code></div></td>
                        <td><?= e((string) $request['jumlah']) ?> unit<div><code><?= e($request['kode_unit'] ?? 'alokasi belum ada') ?></code></div></td><td><?= e(date('d/m/Y H:i', strtotime($request['tgl_pengajuan']))) ?></td>
                        <td><?= e(date('d/m/Y', strtotime($request['tgl_pinjam']))) ?></td><td><?= e(date('d/m/Y', strtotime($request['tgl_kembali_rencana']))) ?></td>
                        <td><a class="btn btn-sm btn-outline-primary" href="index.php?id=<?= e((string) $request['id_peminjaman']) ?>">Periksa</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($requests === []): ?><tr><td colspan="7" class="text-center text-muted py-4">Tidak ada pengajuan menunggu.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
