<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_auth.php';
require_once __DIR__ . '/../../includes/role_helpers.php';
$user = require_role_user('petugas');
$role = 'petugas';
$pageTitle = 'Pengembalian';
$activePage = 'pengembalian';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'return');
    if ($action === 'payment') {
        $returnId = filter_var($_POST['id_pengembalian'] ?? null, FILTER_VALIDATE_INT);
        if ($returnId === false || $returnId === null || $returnId < 1) {
            flash('error', 'Data pembayaran denda tidak valid.');
            redirect('index.php');
        }

        try {
            $pdo->beginTransaction();
            $paymentLock = $pdo->prepare(
                'SELECT denda, status_pembayaran
                 FROM pengembalian
                 WHERE id_pengembalian = ?
                 FOR UPDATE'
            );
            $paymentLock->execute([$returnId]);
            $payment = $paymentLock->fetch();
            if (!$payment || $payment['status_pembayaran'] !== 'belum_lunas' || (float) $payment['denda'] <= 0) {
                throw new RuntimeException('Hanya denda yang belum lunas dapat dikonfirmasi.');
            }

            $markPaid = $pdo->prepare(
                "UPDATE pengembalian
                 SET status_pembayaran = 'lunas', dibayar_pada = NOW(), id_petugas_verifikasi = ?
                 WHERE id_pengembalian = ? AND status_pembayaran = 'belum_lunas'"
            );
            $markPaid->execute([$user['id_user'], $returnId]);
            if ($markPaid->rowCount() !== 1) {
                throw new RuntimeException('Status pembayaran berubah sebelum dapat dikonfirmasi.');
            }
            log_activity(
                $pdo,
                (int) $user['id_user'],
                'DENDA DIVERIFIKASI LUNAS',
                'Petugas memverifikasi pembayaran denda pengembalian ID ' . $returnId . '.'
            );
            $pdo->commit();
            flash('success', 'Pembayaran denda berhasil dicatat dan diverifikasi.');
        } catch (RuntimeException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception instanceof PDOException) {
                error_log('Petugas gagal memverifikasi denda ID ' . $returnId . ': ' . $exception->getMessage());
                flash('error', 'Pembayaran denda tidak dapat dicatat. Silakan coba kembali.');
            } else {
                flash('error', $exception->getMessage());
            }
        }
        redirect('index.php');
    }

    if ($action !== 'return') {
        flash('error', 'Tindakan pengembalian tidak valid.');
        redirect('index.php');
    }

    $loanId = filter_var($_POST['id_peminjaman'] ?? null, FILTER_VALIDATE_INT);
    $condition = $_POST['kondisi_kembali'] ?? '';
    if ($loanId === false || $loanId === null || $loanId < 1
        || !in_array($condition, ['baik', 'rusak ringan', 'rusak berat'], true)) {
        flash('error', 'Data pengembalian tidak valid.');
        redirect('index.php');
    }

    try {
        $result = [];
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $returnCode = generate_transaction_code($pdo, 'pengembalian');
            try {
                $result = call_role_procedure(
                    $pdo,
                    'CALL sp_proses_pengembalian(?, ?, ?, ?, ?)',
                    [
                        $loanId,
                        $user['id_user'],
                        $condition,
                        $returnCode,
                        date('Y-m-d H:i:s'),
                    ]
                );
                break;
            } catch (PDOException $exception) {
                if (!is_unique_constraint_violation($exception) || $attempt === 2) {
                    throw $exception;
                }
            }
        }
        if (!isset($result[0]['hari_terlambat'], $result[0]['denda'], $result[0]['kode_transaksi_pengembalian'])) {
            error_log('Stored procedure tidak mengembalikan ringkasan pengembalian ID ' . $loanId . '.');
            flash('error', 'Hasil pengembalian belum dapat dikonfirmasi. Periksa riwayat sebelum mencoba kembali.');
        } else {
            $summary = $result[0];
            $returnSummaryJson = json_encode([
                'hari_terlambat' => (int) $summary['hari_terlambat'],
                'denda' => (string) $summary['denda'],
                'tarif_denda_per_hari' => (string) ($summary['tarif_denda_per_hari'] ?? '0'),
                'kode_transaksi' => (string) $summary['kode_transaksi_pengembalian'],
            ]);
            if (!is_string($returnSummaryJson)) {
                error_log('Ringkasan flash pengembalian tidak dapat diserialisasi untuk ID ' . $loanId . '.');
                $returnSummaryJson = '';
            }
            flash('return_summary', $returnSummaryJson);
            flash(
                'success',
                'Pengembalian berhasil diproses.'
            );
        }
    } catch (RuntimeException $exception) {
        error_log('Petugas gagal memproses pengembalian ID ' . $loanId . ': ' . $exception->getMessage());
        flash('error', 'Pengembalian tidak dapat dikonfirmasi. Muat ulang dan periksa riwayat sebelum mencoba kembali.');
    }
    redirect('index.php');
}

$search = trim((string) ($_GET['q'] ?? ''));
$activeWhere = ["p.status = 'disetujui'"];
$activeParameters = [];
if ($search !== '') {
    $activeWhere[] = '(u.nama_lengkap LIKE ? OR b.nama_barang LIKE ? OR b.kode_barang LIKE ?
        OR EXISTS (
            SELECT 1 FROM peminjaman_unit pu
            JOIN barang_unit bu ON bu.id_unit = pu.id_unit
            WHERE pu.id_peminjaman = p.id_peminjaman AND bu.kode_unit LIKE ?
        ))';
    array_push($activeParameters, '%' . $search . '%', '%' . $search . '%', '%' . $search . '%', '%' . $search . '%');
}
$activeStatement = $pdo->prepare(
    'SELECT p.id_peminjaman, p.kode_transaksi, p.jumlah, p.tgl_kembali_rencana,
            u.nama_lengkap AS peminjam, b.nama_barang, b.kode_barang,
            (SELECT GROUP_CONCAT(bu.kode_unit ORDER BY bu.nomor_unit SEPARATOR \', \')
             FROM peminjaman_unit pu
             JOIN barang_unit bu ON bu.id_unit = pu.id_unit
             WHERE pu.id_peminjaman = p.id_peminjaman) AS kode_unit,
            DATEDIFF(CURDATE(), p.tgl_kembali_rencana) AS hari_terlambat
            , (SELECT tarif_per_hari FROM pengaturan_denda WHERE id_pengaturan = 1) AS tarif_denda_per_hari,
            GREATEST(DATEDIFF(CURDATE(), p.tgl_kembali_rencana), 0) * p.jumlah
                * (SELECT tarif_per_hari FROM pengaturan_denda WHERE id_pengaturan = 1) AS estimasi_denda
     FROM peminjaman p
     JOIN users u ON u.id_user = p.id_user
     JOIN barang b ON b.id_barang = p.id_barang
     WHERE ' . implode(' AND ', $activeWhere) . '
     ORDER BY p.tgl_kembali_rencana'
);
$activeStatement->execute($activeParameters);
$activeLoans = $activeStatement->fetchAll();

$historyWhere = ['1 = 1'];
$historyParameters = [];
if ($search !== '') {
    $historyWhere[] = '(u.nama_lengkap LIKE ? OR b.nama_barang LIKE ? OR b.kode_barang LIKE ?
        OR EXISTS (
            SELECT 1 FROM peminjaman_unit pu
            JOIN barang_unit bu ON bu.id_unit = pu.id_unit
            WHERE pu.id_peminjaman = p.id_peminjaman AND bu.kode_unit LIKE ?
        ))';
    array_push($historyParameters, '%' . $search . '%', '%' . $search . '%', '%' . $search . '%', '%' . $search . '%');
}
$historyStatement = $pdo->prepare(
    'SELECT g.id_pengembalian, g.kode_transaksi, g.tgl_kembali, g.tgl_kembali_at,
            g.kondisi_kembali, g.hari_terlambat, g.denda, g.tarif_denda_per_hari,
            g.status_pembayaran, g.dibayar_pada, p.id_peminjaman, p.kode_transaksi AS kode_transaksi_pinjam,
            p.tgl_kembali_rencana, u.nama_lengkap AS peminjam, b.nama_barang, b.kode_barang,
            (SELECT GROUP_CONCAT(bu.kode_unit ORDER BY bu.nomor_unit SEPARATOR \', \')
             FROM peminjaman_unit pu
             JOIN barang_unit bu ON bu.id_unit = pu.id_unit
             WHERE pu.id_peminjaman = p.id_peminjaman) AS kode_unit
     FROM pengembalian g
     JOIN peminjaman p ON p.id_peminjaman = g.id_peminjaman
     JOIN users u ON u.id_user = p.id_user
     JOIN barang b ON b.id_barang = p.id_barang
     WHERE ' . implode(' AND ', $historyWhere) . '
     ORDER BY g.tgl_kembali DESC, g.id_pengembalian DESC
     LIMIT 100'
);
$historyStatement->execute($historyParameters);
$history = $historyStatement->fetchAll();
$successMessage = flash('success');
$returnSummaryJson = flash('return_summary');
$returnSummary = null;
if ($returnSummaryJson !== null && $returnSummaryJson !== '') {
    try {
        $decodedSummary = json_decode($returnSummaryJson, true, 512, JSON_THROW_ON_ERROR);
        if (is_array($decodedSummary)
            && isset(
                $decodedSummary['hari_terlambat'],
                $decodedSummary['denda'],
                $decodedSummary['tarif_denda_per_hari'],
                $decodedSummary['kode_transaksi']
            )) {
            $returnSummary = $decodedSummary;
        } else {
            error_log('Ringkasan flash pengembalian tidak memiliki format yang diharapkan.');
        }
    } catch (JsonException $exception) {
        error_log('Ringkasan flash pengembalian tidak dapat dibaca: ' . $exception->getMessage());
    }
}
$errorMessage = flash('error');

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/role_sidebar.php';
require_once __DIR__ . '/../../includes/role_navbar.php';
?>
<main class="main-content">
    <div class="page-heading"><div><h1>Pengembalian</h1><nav class="breadcrumb">Pemeriksaan dan riwayat pengembalian</nav></div></div>
    <?php if ($returnSummary !== null): ?>
        <div class="alert alert-success alert-feature alert-return-success" role="status" aria-live="polite">
            <span class="alert-feature-icon" aria-hidden="true"><i class="bi bi-check2-circle"></i></span>
            <div class="alert-feature-content">
                <strong class="alert-feature-title"><?= e($successMessage ?? 'Pengembalian berhasil diproses.') ?></strong>
                <div class="return-summary-grid">
                    <div class="return-summary-item">
                        <span>Keterlambatan</span>
                        <strong><?= e((string) $returnSummary['hari_terlambat']) ?> hari</strong>
                    </div>
                    <div class="return-summary-item">
                        <span>Total denda</span>
                        <strong><?= e(rupiah($returnSummary['denda'])) ?></strong>
                    </div>
                    <div class="return-summary-item">
                        <span>Tarif per hari / unit</span>
                        <strong><?= e(rupiah($returnSummary['tarif_denda_per_hari'])) ?></strong>
                    </div>
                </div>
                <div class="alert-feature-meta">
                    <?= (float) $returnSummary['denda'] > 0 ? 'Status pembayaran: Belum lunas.' : 'Tidak ada denda untuk pengembalian ini.' ?>
                    Kode nota: <code><?= e($returnSummary['kode_transaksi']) ?></code>
                </div>
            </div>
            <span class="alert-feature-badge"><i class="bi bi-receipt me-1"></i>Transaksi tercatat</span>
        </div>
    <?php elseif ($successMessage): ?>
        <div class="alert alert-success" role="status"><?= e($successMessage) ?></div>
    <?php endif; ?>
    <?php if ($errorMessage): ?><div class="alert alert-danger"><?= e($errorMessage) ?></div><?php endif; ?>
    <form class="filter-bar row g-2 align-items-end" method="get">
        <div class="col-md-9"><label class="form-label" for="returnSearch">Cari kode barang atau nama Peminjam</label><input class="form-control" id="returnSearch" name="q" value="<?= e($search) ?>"></div>
        <div class="col-md-3 d-grid"><button class="btn btn-outline-primary">Cari</button></div>
    </form>
    <section class="card-panel mb-4">
        <h5>Peminjaman menunggu pengembalian</h5>
        <div class="table-modern table-responsive">
            <table class="table align-middle"><thead><tr><th>Peminjam</th><th>Barang</th><th>Jumlah</th><th>Batas kembali</th><th>Keterlambatan</th><th>Estimasi denda</th><th>Kondisi barang kembali</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($activeLoans as $loan): ?>
                    <tr>
                        <td><?= e($loan['peminjam']) ?></td><td><?= e($loan['nama_barang']) ?><div><code><?= e($loan['kode_unit'] ?? 'unit belum tercatat') ?></code></div></td>
                        <td><?= e((string) $loan['jumlah']) ?></td><td><?= e(date('d/m/Y', strtotime($loan['tgl_kembali_rencana']))) ?></td>
                        <td><?php if ((int) $loan['hari_terlambat'] > 0): ?><span class="badge-status badge-ditolak"><?= e((string) $loan['hari_terlambat']) ?> hari</span><?php else: ?>Tidak terlambat<?php endif; ?></td>
                        <td><?= e(rupiah($loan['estimasi_denda'] ?? 0)) ?><div class="small text-muted"><?= e(rupiah($loan['tarif_denda_per_hari'] ?? 0)) ?>/hari/unit</div></td>
                        <td>
                            <form method="post" class="d-flex flex-wrap gap-2">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="return">
                                <input type="hidden" name="id_peminjaman" value="<?= e((string) $loan['id_peminjaman']) ?>">
                                <select class="form-select form-select-sm" name="kondisi_kembali" aria-label="Kondisi barang saat kembali">
                                    <option value="baik">Baik</option><option value="rusak ringan">Rusak ringan</option><option value="rusak berat">Rusak berat</option>
                                </select>
                                <button class="btn btn-sm btn-primary" type="submit">Proses</button>
                            </form>
                        </td>
                        <td><?php if ($loan['kode_transaksi']): ?><a class="btn btn-sm btn-outline-secondary" href="/peminjaman_barang/transaksi/struk.php?jenis=peminjaman&amp;id=<?= e((string) $loan['id_peminjaman']) ?>">Lihat Nota</a> <a class="btn btn-sm btn-primary" href="/peminjaman_barang/transaksi/cetak.php?jenis=peminjaman&amp;id=<?= e((string) $loan['id_peminjaman']) ?>&amp;kode=<?= e(rawurlencode((string) $loan['kode_transaksi'])) ?>">Cetak Nota Peminjaman</a><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($activeLoans === []): ?><tr><td colspan="8" class="text-center text-muted py-4">Tidak ada barang yang menunggu pengembalian.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <section class="card-panel">
        <h5>Riwayat pengembalian</h5>
        <div class="table-modern table-responsive">
            <table class="table align-middle"><thead><tr><th>Tanggal</th><th>Kode transaksi</th><th>Peminjam</th><th>Barang</th><th>Kondisi</th><th>Terlambat</th><th>Denda</th><th>Pembayaran</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($history as $return): ?>
                    <tr>
                        <td><?= e(date('d/m/Y H:i', strtotime($return['tgl_kembali_at'] ?? $return['tgl_kembali']))) ?> WIB</td>
                        <td><code><?= e($return['kode_transaksi'] ?? 'transaksi lama') ?></code><div class="small text-muted">Pinjam: <?= e($return['kode_transaksi_pinjam'] ?? 'kode lama') ?></div></td>
                        <td><?= e($return['peminjam']) ?></td>
                        <td><?= e($return['nama_barang']) ?> <code><?= e($return['kode_unit'] ?? $return['kode_barang']) ?></code></td>
                        <td><?= e(ucwords($return['kondisi_kembali'])) ?></td>
                        <td><?= e((string) $return['hari_terlambat']) ?> hari</td>
                        <td><?= e(rupiah($return['denda'])) ?><div class="small text-muted"><?= e(rupiah($return['tarif_denda_per_hari'] ?? 0)) ?>/hari/unit</div></td>
                        <td><?= e(ucwords(str_replace('_', ' ', $return['status_pembayaran']))) ?><?php if ($return['dibayar_pada']): ?><div class="small"><?= e(date('d/m/Y H:i', strtotime($return['dibayar_pada']))) ?> WIB</div><?php endif; ?></td>
                        <td class="text-nowrap">
                            <?php if ($return['kode_transaksi']): ?><a class="btn btn-sm btn-outline-secondary" href="/peminjaman_barang/transaksi/struk.php?jenis=pengembalian&amp;id=<?= e((string) $return['id_pengembalian']) ?>">Lihat Nota</a> <a class="btn btn-sm btn-primary" href="/peminjaman_barang/transaksi/cetak.php?jenis=pengembalian&amp;id=<?= e((string) $return['id_pengembalian']) ?>&amp;kode=<?= e(rawurlencode((string) $return['kode_transaksi'])) ?>">Cetak Nota Pengembalian</a><?php endif; ?>
                            <?php if ($return['status_pembayaran'] === 'belum_lunas'): ?>
                                <form method="post" class="d-inline" onsubmit="return confirm('Pembayaran denda sudah diverifikasi?')">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="payment">
                                    <input type="hidden" name="id_pengembalian" value="<?= e((string) $return['id_pengembalian']) ?>">
                                    <button class="btn btn-sm btn-success" type="submit">Konfirmasi lunas</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($history === []): ?><tr><td colspan="9" class="text-center text-muted py-4">Belum ada riwayat pengembalian.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
