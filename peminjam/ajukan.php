<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/role_auth.php';
require_once __DIR__ . '/../includes/role_helpers.php';
$user = require_role_user('peminjam');
$role = 'peminjam';
$pageTitle = 'Ajukan Peminjaman';
$activePage = 'ajukan';
$errorMessage = '';
$quotaReached = false;
$activeLoanCount = 0;
$selectedUnitId = filter_var($_GET['id_unit'] ?? $_POST['id_unit'] ?? 0, FILTER_VALIDATE_INT);
$selectedUnitId = $selectedUnitId !== false && $selectedUnitId > 0 ? $selectedUnitId : 0;
$selectedItemId = filter_var($_GET['id_barang'] ?? $_GET['id'] ?? 0, FILTER_VALIDATE_INT);
$selectedItemId = $selectedItemId !== false && $selectedItemId > 0 ? $selectedItemId : 0;
$oldStartDate = (string) ($_POST['tgl_pinjam'] ?? date('Y-m-d'));
$oldDueDate = (string) ($_POST['tgl_kembali_rencana'] ?? date('Y-m-d', strtotime('+7 days')));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $unitId = filter_var($_POST['id_unit'] ?? null, FILTER_VALIDATE_INT);
    $startDate = (string) ($_POST['tgl_pinjam'] ?? '');
    $dueDate = (string) ($_POST['tgl_kembali_rencana'] ?? '');

    if ($unitId === false || $unitId === null || $unitId < 1
        || !is_valid_iso_date($startDate) || !is_valid_iso_date($dueDate)
        || $startDate < date('Y-m-d') || $dueDate < $startDate) {
        $errorMessage = 'Pilih satu kode unit yang tersedia dan periksa tanggal pinjam/pengembalian.';
    } else {
        try {
            $pdo->beginTransaction();

            $accountLock = $pdo->prepare(
                'SELECT role, status FROM users WHERE id_user = ? FOR UPDATE'
            );
            $accountLock->execute([$user['id_user']]);
            $account = $accountLock->fetch();
            if (!$account || $account['role'] !== 'peminjam' || $account['status'] !== 'aktif') {
                throw new RuntimeException('Akun Peminjam tidak aktif.');
            }

            $unitLookup = $pdo->prepare('SELECT id_barang FROM barang_unit WHERE id_unit = ?');
            $unitLookup->execute([$unitId]);
            $itemId = $unitLookup->fetchColumn();
            if ($itemId === false) {
                throw new DomainException('Kode unit tidak ditemukan.');
            }

            $itemLock = $pdo->prepare(
                'SELECT stok, kondisi FROM barang WHERE id_barang = ? FOR UPDATE'
            );
            $itemLock->execute([(int) $itemId]);
            $item = $itemLock->fetch();
            if (!$item || $item['kondisi'] !== 'baik') {
                throw new DomainException('Barang ini tidak tersedia untuk dipinjam.');
            }

            $unitLock = $pdo->prepare(
                'SELECT id_barang, kode_unit, status
                 FROM barang_unit
                 WHERE id_unit = ?
                 FOR UPDATE'
            );
            $unitLock->execute([$unitId]);
            $unit = $unitLock->fetch();
            if (!$unit || (int) $unit['id_barang'] !== (int) $itemId || $unit['status'] !== 'tersedia') {
                throw new DomainException('Kode unit ini sedang dalam pengajuan atau pinjaman aktif dan tidak tersedia.');
            }

            $legacyPendingStatement = $pdo->prepare(
                "SELECT COALESCE(SUM(p.jumlah), 0)
                 FROM peminjaman p
                 WHERE p.id_barang = ?
                   AND p.status = 'menunggu'
                   AND NOT EXISTS (
                       SELECT 1 FROM peminjaman_unit pu
                       WHERE pu.id_peminjaman = p.id_peminjaman
                   )"
            );
            $legacyPendingStatement->execute([(int) $itemId]);
            if ((int) $item['stok'] - (int) $legacyPendingStatement->fetchColumn() < 1) {
                throw new DomainException('Stok unit yang tersedia sudah habis.');
            }

            $quotaStatement = $pdo->prepare(
                "SELECT COALESCE(SUM(jumlah), 0)
                 FROM peminjaman
                 WHERE id_user = ? AND status IN ('menunggu', 'disetujui')"
            );
            $quotaStatement->execute([$user['id_user']]);
            $activeLoanCount = (int) $quotaStatement->fetchColumn();
            if ($activeLoanCount >= 3) {
                $quotaReached = true;
                throw new DomainException('Batas maksimal 3 pinjaman aktif sudah tercapai.');
            }

            $duplicateStatement = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM peminjaman_unit pu
                 JOIN peminjaman p ON p.id_peminjaman = pu.id_peminjaman
                 WHERE pu.id_unit = ? AND p.status IN ('menunggu', 'disetujui')"
            );
            $duplicateStatement->execute([$unitId]);
            if ((int) $duplicateStatement->fetchColumn() > 0) {
                throw new DomainException('Kode unit ini sedang dalam pengajuan atau pinjaman aktif dan tidak tersedia.');
            }

            $result = call_role_procedure(
                $pdo,
                'CALL sp_ajukan_peminjaman(?, ?, ?, ?, ?)',
                [$user['id_user'], (int) $itemId, 1, $startDate, $dueDate]
            );
            $loanId = filter_var($result[0]['id_peminjaman_baru'] ?? null, FILTER_VALIDATE_INT);
            if ($loanId === false || $loanId === null || $loanId < 1) {
                throw new RuntimeException('Pengajuan tersimpan tanpa ID transaksi yang dapat dikonfirmasi.');
            }

            $linkUnit = $pdo->prepare(
                'INSERT INTO peminjaman_unit (id_peminjaman, id_unit) VALUES (?, ?)'
            );
            $linkUnit->execute([$loanId, $unitId]);
            $pdo->commit();
            flash('success', 'Pengajuan kode unit ' . $unit['kode_unit'] . ' berhasil dikirim dan menunggu persetujuan Petugas.');
            redirect('/peminjaman_barang/peminjam/pengajuan/index.php');
        } catch (DomainException | InvalidArgumentException | RuntimeException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errorMessage = $exception->getMessage();
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Peminjam gagal mengajukan unit ID ' . $selectedUnitId . ': ' . $exception->getMessage());
            $errorMessage = 'Pengajuan unit gagal disimpan. Periksa stok, kuota, dan status kode unit.';
        }
    }
}

$unitStatement = $pdo->prepare(
    "SELECT available_units.id_unit, available_units.id_barang, available_units.kode_unit,
            available_units.kode_barang, available_units.nama_barang, available_units.nama_kategori,
            available_units.stok_tersedia
     FROM (
         SELECT u.id_unit, u.id_barang, u.kode_unit, u.nomor_unit,
                b.kode_barang, b.nama_barang, k.nama_kategori,
                GREATEST(b.stok - COALESCE(legacy_pending.jumlah, 0), 0) AS stok_tersedia,
                ROW_NUMBER() OVER (PARTITION BY u.id_barang ORDER BY u.nomor_unit) AS urutan
         FROM barang_unit u
         JOIN barang b ON b.id_barang = u.id_barang
         JOIN kategori k ON k.id_kategori = b.id_kategori
         LEFT JOIN (
             SELECT p.id_barang, SUM(p.jumlah) AS jumlah
             FROM peminjaman p
             WHERE p.status = 'menunggu'
               AND NOT EXISTS (
                   SELECT 1 FROM peminjaman_unit pu
                   WHERE pu.id_peminjaman = p.id_peminjaman
               )
             GROUP BY p.id_barang
         ) legacy_pending ON legacy_pending.id_barang = b.id_barang
         WHERE u.status = 'tersedia' AND b.kondisi = 'baik'
     ) AS available_units
     WHERE available_units.urutan <= available_units.stok_tersedia
       AND (? = 0 OR available_units.id_barang = ?)
     ORDER BY available_units.nama_barang, available_units.nomor_unit"
);
$unitStatement->execute([$selectedItemId, $selectedItemId]);
$units = $unitStatement->fetchAll();
$selectedUnit = null;
foreach ($units as $unit) {
    if ((int) $unit['id_unit'] === $selectedUnitId) {
        $selectedUnit = $unit;
        break;
    }
}
$successMessage = flash('success');

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/role_sidebar.php';
require_once __DIR__ . '/../includes/role_navbar.php';
?>
<main class="main-content">
    <div class="page-heading"><div><h1>Ajukan Peminjaman</h1><nav class="breadcrumb">Pilih satu unit berdasarkan kode barang unik</nav></div></div>
    <?php if ($successMessage): ?><div class="alert alert-success"><?= e($successMessage) ?></div><?php endif; ?>
    <?php if ($errorMessage): ?>
        <?php if ($quotaReached): ?>
            <div class="alert alert-danger alert-feature alert-quota" role="alert">
                <span class="alert-feature-icon" aria-hidden="true"><i class="bi bi-shield-exclamation"></i></span>
                <div class="alert-feature-content">
                    <strong class="alert-feature-title">Kuota pinjaman sudah penuh</strong>
                    <div class="alert-feature-message"><?= e($errorMessage) ?></div>
                    <div class="alert-feature-meta"><span class="quota-counter"><?= e((string) $activeLoanCount) ?> <span>/ 3 pinjaman aktif</span></span> Kembalikan salah satu unit terlebih dahulu sebelum mengajukan pinjaman baru.</div>
                </div>
                <a class="alert-feature-action" href="/peminjaman_barang/peminjam/pinjaman/index.php">Lihat pinjaman</a>
            </div>
        <?php else: ?>
            <div class="alert alert-danger" role="alert"><?= e($errorMessage) ?></div>
        <?php endif; ?>
    <?php endif; ?>
    <section class="card-panel">
        <form method="post" class="row g-3">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <div class="col-12">
                <label class="form-label" for="loanUnit">Unit barang (setiap pilihan adalah satu unit fisik)</label>
                <select class="form-select" id="loanUnit" name="id_unit" required>
                    <option value="">Pilih kode unit</option>
                    <?php foreach ($units as $unit): ?>
                        <option value="<?= e((string) $unit['id_unit']) ?>" <?= $selectedUnitId === (int) $unit['id_unit'] ? 'selected' : '' ?>>
                            <?= e($unit['nama_barang']) ?> · kode unit <?= e($unit['kode_unit']) ?> · model <?= e($unit['kode_barang']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div id="selectedUnitInfo" class="form-text mt-2" aria-live="polite">
                    <?php if ($selectedUnit): ?>
                        Kode <strong><?= e($selectedUnit['kode_unit']) ?></strong> mewakili satu unit <?= e($selectedUnit['nama_barang']) ?> (<?= e($selectedUnit['nama_kategori']) ?>).
                    <?php else: ?>
                        <?= $units === [] ? 'Tidak ada unit yang tersedia untuk dipinjam.' : 'Pilih satu kode unit yang tersedia.' ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="loanStartDate">Tanggal pinjam</label>
                <input class="form-control" type="date" id="loanStartDate" name="tgl_pinjam" min="<?= e(date('Y-m-d')) ?>" value="<?= e($oldStartDate) ?>" required>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="loanDueDate">Rencana kembali</label>
                <input class="form-control" type="date" id="loanDueDate" name="tgl_kembali_rencana" min="<?= e(date('Y-m-d')) ?>" value="<?= e($oldDueDate) ?>" required>
            </div>
            <div class="col-12"><div class="alert alert-info mb-0">Satu pengajuan mewakili satu kode unit. Maksimal keseluruhan tetap 3 pinjaman aktif; untuk barang sejenis, pilih kode unit yang berbeda.</div></div>
            <div class="col-12"><button class="btn btn-primary" type="submit" <?= $units === [] ? 'disabled' : '' ?>>Konfirmasi Pengajuan</button></div>
        </form>
    </section>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
