<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/database.php';

$printMode = isset($printMode) && $printMode === true;
$role = '';
$viewer = null;
if (isset($_SESSION['admin']) && ($_SESSION['admin']['role'] ?? '') === 'admin') {
    $viewerId = filter_var($_SESSION['admin']['id_user'] ?? null, FILTER_VALIDATE_INT);
    $accountStatement = $pdo->prepare(
        "SELECT id_user, role, status
         FROM users
         WHERE id_user = ? AND role = 'admin' AND status = 'aktif'"
    );
    $accountStatement->execute([$viewerId !== false ? (int) $viewerId : 0]);
    $viewer = $accountStatement->fetch();
    if (!$viewer) {
        unset($_SESSION['admin']);
        session_regenerate_id(true);
        redirect('/peminjaman_barang/login.php');
    }
    $role = 'admin';
} else {
    $sessionRole = $_SESSION['user']['role'] ?? '';
    if (!in_array($sessionRole, ['petugas', 'peminjam'], true)) {
        redirect('/peminjaman_barang/login.php');
    }
    require_once __DIR__ . '/../includes/role_auth.php';
    $viewer = require_role_user($sessionRole);
    $role = $sessionRole;
}

$type = $_GET['jenis'] ?? '';
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$paperWidth = filter_var($_GET['lebar'] ?? 58, FILTER_VALIDATE_INT);
if (!in_array($type, ['peminjaman', 'pengembalian'], true)
    || $id === false || $id === null || $id < 1
    || !in_array($paperWidth, [58, 80], true)) {
    http_response_code(400);
    exit('Parameter struk tidak valid.');
}

$ownerFilter = $role === 'peminjam' ? ' AND p.id_user = ?' : '';
$parameters = [$id];
if ($role === 'peminjam') {
    $parameters[] = (int) $viewer['id_user'];
}

if ($type === 'peminjaman') {
    $statement = $pdo->prepare(
        "SELECT p.id_peminjaman, p.kode_transaksi, p.tgl_disetujui, p.tgl_pinjam,
                p.tgl_kembali_rencana, p.batas_kembali_at, p.status,
                p.jumlah,
               u.nama_lengkap AS peminjam,
                pet.nama_lengkap AS petugas,
                b.nama_barang,
                (SELECT GROUP_CONCAT(bu.kode_unit ORDER BY bu.nomor_unit SEPARATOR ', ')
                 FROM peminjaman_unit pu
                 JOIN barang_unit bu ON bu.id_unit = pu.id_unit
                 WHERE pu.id_peminjaman = p.id_peminjaman) AS kode_unit,
                (SELECT COUNT(*)
                 FROM peminjaman_unit pu
                 WHERE pu.id_peminjaman = p.id_peminjaman) AS jumlah_unit
         FROM peminjaman p
         JOIN users u ON u.id_user = p.id_user
         JOIN barang b ON b.id_barang = p.id_barang
         LEFT JOIN users pet ON pet.id_user = p.id_petugas
         WHERE p.id_peminjaman = ?
           AND p.status IN ('disetujui', 'dikembalikan')
           AND p.kode_transaksi IS NOT NULL" . $ownerFilter
    );
    $statement->execute($parameters);
} else {
    $statement = $pdo->prepare(
        "SELECT g.id_pengembalian, g.kode_transaksi AS kode_transaksi_kembali,
                g.tgl_kembali, g.tgl_kembali_at, g.kondisi_kembali,
                g.hari_terlambat, g.denda, g.tarif_denda_per_hari,
                g.status_pembayaran, g.dibayar_pada,
                p.id_peminjaman, p.kode_transaksi AS kode_transaksi_pinjam,
                p.tgl_pinjam, p.tgl_kembali_rencana, p.jumlah, p.status AS status_peminjaman,
                u.nama_lengkap AS peminjam,
                pet.nama_lengkap AS petugas,
                verifier.nama_lengkap AS petugas_verifikasi,
                b.nama_barang,
                (SELECT GROUP_CONCAT(bu.kode_unit ORDER BY bu.nomor_unit SEPARATOR ', ')
                 FROM peminjaman_unit pu
                 JOIN barang_unit bu ON bu.id_unit = pu.id_unit
                 WHERE pu.id_peminjaman = p.id_peminjaman) AS kode_unit,
                (SELECT COUNT(*)
                 FROM peminjaman_unit pu
                 WHERE pu.id_peminjaman = p.id_peminjaman) AS jumlah_unit
         FROM pengembalian g
         JOIN peminjaman p ON p.id_peminjaman = g.id_peminjaman
         JOIN users u ON u.id_user = p.id_user
         JOIN users pet ON pet.id_user = g.id_petugas
         LEFT JOIN users verifier ON verifier.id_user = g.id_petugas_verifikasi
         JOIN barang b ON b.id_barang = p.id_barang
         WHERE g.id_pengembalian = ?
           AND g.kode_transaksi IS NOT NULL" . $ownerFilter
    );
    $statement->execute($parameters);
}
$receipt = $statement->fetch();
if (!$receipt) {
    http_response_code(404);
    exit('Struk tidak tersedia atau Anda tidak memiliki akses ke transaksi ini.');
}
$receiptCode = $type === 'peminjaman'
    ? (string) ($receipt['kode_transaksi'] ?? '')
    : (string) ($receipt['kode_transaksi_kembali'] ?? '');
if ($printMode) {
    $requestedCode = $_GET['kode'] ?? null;
    if (!is_string($requestedCode) || $receiptCode === '' || !hash_equals($receiptCode, $requestedCode)) {
        http_response_code(404);
        exit('Kode transaksi tidak valid.');
    }
}

$formatDate = static function (?string $value, string $format): string {
    if ($value === null || $value === '') {
        return '-';
    }
    return (new DateTimeImmutable($value, new DateTimeZone('Asia/Jakarta')))->format($format);
};
$paymentLabels = [
    'tidak_ada_denda' => 'TIDAK ADA DENDA',
    'belum_lunas' => 'BELUM LUNAS',
    'lunas' => 'LUNAS',
];
$title = $type === 'peminjaman' ? 'BUKTI PEMINJAMAN BARANG' : 'BUKTI PENGEMBALIAN BARANG';
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> | Inventaris</title>
    <style>
        :root { color-scheme: light; }
        @page { size: <?= $paperWidth ?>mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 26px 16px; color: #172033; background: #f1f5f9; font: 12px/1.5 Arial, sans-serif; }
        .receipt { width: <?= $paperWidth ?>mm; max-width: 100%; margin: 0 auto; padding: 5mm 4mm; overflow-wrap: anywhere; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; box-shadow: 0 18px 48px rgba(15, 23, 42, .12); }
        .receipt-header, .receipt-footer { text-align: center; }
        .brand-mark { display: grid; width: 34px; height: 34px; place-items: center; margin: 0 auto 7px; border-radius: 10px; background: #172033; color: #fff; font-size: 14px; font-weight: 800; letter-spacing: .06em; }
        .receipt-header h1 { margin: 0; color: #172033; font-size: 15px; letter-spacing: .12em; }
        .receipt-header p { margin: 2px 0 0; color: #64748b; font-size: 9px; font-weight: 700; letter-spacing: .12em; }
        .receipt-title { display: inline-block; margin: 12px auto 8px; padding: 4px 8px; border: 1px solid #cbd5e1; border-radius: 999px; color: #334155; font-size: 9px; font-weight: 800; letter-spacing: .07em; }
        .receipt-title-wrap { text-align: center; }
        .receipt-code { margin: 4px 0 10px; padding: 8px 6px; border: 1px dashed #94a3b8; border-radius: 8px; background: #f8fafc; text-align: center; overflow-wrap: anywhere; }
        .receipt-code span { display: block; margin-bottom: 3px; color: #64748b; font-size: 8px; font-weight: 700; letter-spacing: .1em; }
        .receipt-code strong { display: block; color: #0f172a; font-size: 13px; letter-spacing: .03em; }
        .receipt-rule { border: 0; border-top: 1px dashed #cbd5e1; margin: 9px 0; }
        .receipt-section-title { display: flex; align-items: center; gap: 6px; margin: 0 0 5px; color: #475569; font-size: 8px; font-weight: 800; letter-spacing: .1em; }
        .receipt-section-title::after { height: 1px; flex: 1; background: #e2e8f0; content: ""; }
        .receipt-row { display: flex; justify-content: space-between; gap: 7px; margin: 4px 0; }
        .receipt-row > * { min-width: 0; flex: 1 1 50%; overflow-wrap: anywhere; }
        .receipt-row > :first-child { color: #64748b; }
        .receipt-row > :last-child { color: #172033; text-align: right; font-weight: 600; }
        .receipt-item { margin: 0 0 7px; padding: 7px; border: 1px solid #e2e8f0; border-radius: 7px; color: #0f172a; font-size: 11px; font-weight: 700; }
        .receipt-unit-heading { margin-top: 7px; color: #64748b; font-size: 9px; font-weight: 700; }
        .receipt-unit-list { margin: 3px 0 8px; padding-left: 15px; overflow-wrap: anywhere; word-break: break-word; }
        .receipt-unit-list li { padding-left: 2px; }
        .receipt-status { margin: 12px 0 9px; padding: 7px 5px; border: 1px solid #94a3b8; border-radius: 7px; color: #172033; text-align: center; font-size: 10px; font-weight: 800; letter-spacing: .08em; }
        .receipt-footer { padding-top: 2px; color: #64748b; font-size: 9px; }
        .screen-controls { display: flex; flex-wrap: wrap; justify-content: center; align-items: center; gap: 8px; width: fit-content; max-width: 100%; margin: 0 auto 18px; padding: 9px; border: 1px solid #e2e8f0; border-radius: 12px; background: rgba(255,255,255,.92); box-shadow: 0 8px 24px rgba(15, 23, 42, .08); }
        .paper-picker { display: inline-flex; align-items: center; gap: 7px; padding: 0 4px; color: #475569; font-size: 11px; font-weight: 700; }
        .screen-controls button, .screen-controls a, .screen-controls select { min-height: 34px; padding: 7px 10px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; color: #334155; font: inherit; font-size: 11px; font-weight: 700; text-decoration: none; cursor: pointer; transition: background .15s ease, border-color .15s ease, transform .15s ease; }
        .screen-controls .action-primary { display: inline-flex; align-items: center; gap: 6px; border-color: #1d4ed8; background: #2563eb; color: #fff; }
        .screen-controls .action-secondary { display: inline-flex; align-items: center; gap: 6px; border-color: #bfdbfe; background: #eff6ff; color: #1d4ed8; }
        .screen-controls .action-muted { display: inline-flex; align-items: center; gap: 6px; }
        .screen-controls button:hover, .screen-controls a:hover { transform: translateY(-1px); }
        .screen-controls .action-primary:hover { border-color: #1d4ed8; background: #1d4ed8; }
        .screen-controls .action-secondary:hover { border-color: #93c5fd; background: #dbeafe; }
        .borrower-print-block { display: none; }
        @media screen and (max-width: 520px) {
            body { padding: 14px 8px; }
            .screen-controls { gap: 6px; padding: 7px; }
            .screen-controls button, .screen-controls a, .screen-controls select { padding: 7px 8px; }
        }
        @media print {
            body { padding: 0; background: #fff; color: #000; }
            .receipt { width: <?= $paperWidth ?>mm; max-width: none; margin: 0; padding: 3mm; border: 0; border-radius: 0; box-shadow: none; color: #000; }
            .brand-mark { border: 1px solid #000; background: #fff; color: #000; }
            .receipt-code { background: #fff; }
            .receipt-item { border-color: #aaa; }
            .receipt-status { border-color: #000; }
            .screen-controls { display: none !important; }
            body.role-peminjam .receipt { display: none !important; }
            body.role-peminjam .borrower-print-block { display: block; padding: 12mm 4mm; text-align: center; }
        }
    </style>
</head>
<body class="role-<?= e($role) ?>">
    <nav class="screen-controls" aria-label="Aksi nota">
        <label class="paper-picker" for="paperWidth">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7h16M7 4v6m10-6v6M5 11h14v9H5z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
            <span>Kertas</span>
        </label>
        <select id="paperWidth" aria-label="Lebar kertas nota">
            <option value="58" <?= $paperWidth === 58 ? 'selected' : '' ?>>58 mm</option>
            <option value="80" <?= $paperWidth === 80 ? 'selected' : '' ?>>80 mm</option>
        </select>
        <?php if ($printMode): ?>
            <button class="action-primary" type="button" onclick="window.print()">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M7 8V4h10v4M7 17H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2m-10-3h10v6H7z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                Cetak Nota
            </button>
            <a class="action-secondary" href="/peminjaman_barang/transaksi/struk.php?jenis=<?= e($type) ?>&amp;id=<?= e((string) $id) ?>">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="2.5" stroke="currentColor" stroke-width="1.8"/></svg>
                Lihat Nota
            </a>
        <?php elseif (in_array($role, ['admin', 'petugas'], true)): ?>
            <a class="action-primary" href="/peminjaman_barang/transaksi/cetak.php?jenis=<?= e($type) ?>&amp;id=<?= e((string) $id) ?>&amp;kode=<?= e(rawurlencode($receiptCode)) ?>">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M7 8V4h10v4M7 17H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2m-10-3h10v6H7z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                Cetak Nota
            </a>
        <?php endif; ?>
        <a class="action-muted" href="javascript:history.back()">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m14 18-6-6 6-6M8 12h13" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
            Kembali
        </a>
    </nav>
    <article class="receipt">
        <header class="receipt-header">
            <div class="brand-mark" aria-hidden="true">PB</div>
            <h1>INVENTARIS</h1>
            <p>PEMINJAMAN BARANG</p>
        </header>
        <div class="receipt-title-wrap"><div class="receipt-title"><?= e($title) ?></div></div>
        <?php if ($type === 'peminjaman'): ?>
            <div class="receipt-code"><span>KODE PEMINJAMAN</span><strong><?= e($receipt['kode_transaksi']) ?></strong></div>
            <div class="receipt-section-title">INFORMASI PEMINJAM</div>
            <div class="receipt-row"><span>Peminjam</span><strong><?= e($receipt['peminjam']) ?></strong></div>
            <div class="receipt-row"><span>Petugas</span><strong><?= e($receipt['petugas'] ?? '-') ?></strong></div>
            <div class="receipt-row"><span>Disetujui</span><strong><?= e($formatDate($receipt['tgl_disetujui'], 'd-m-Y H:i')) ?> WIB</strong></div>
            <div class="receipt-rule"></div>
            <div class="receipt-section-title">DETAIL BARANG</div>
            <div class="receipt-item"><?= e($receipt['nama_barang']) ?></div>
            <div class="receipt-row"><span>Jumlah unit</span><span><?= e((string) ((int) $receipt['jumlah_unit'] > 0 ? $receipt['jumlah_unit'] : $receipt['jumlah'])) ?> unit</span></div>
            <div class="receipt-unit-heading">KODE UNIT</div>
            <ul class="receipt-unit-list">
                <?php foreach (explode(', ', (string) ($receipt['kode_unit'] ?? '')) as $unitCode): ?>
                    <?php if ($unitCode !== ''): ?><li><?= e($unitCode) ?></li><?php endif; ?>
                <?php endforeach; ?>
                <?php if (!$receipt['kode_unit']): ?><li>Unit tidak tercatat pada transaksi lama</li><?php endif; ?>
            </ul>
            <div class="receipt-row"><span>Tanggal pinjam</span><strong><?= e($formatDate($receipt['tgl_pinjam'], 'd-m-Y')) ?></strong></div>
            <div class="receipt-row"><span>Batas kembali</span><strong><?= e($formatDate($receipt['batas_kembali_at'], 'd-m-Y H:i')) ?> WIB</strong></div>
            <div class="receipt-status">STATUS: DISETUJUI</div>
            <div class="receipt-footer">Simpan nota ini sebagai bukti peminjaman.<br>Terima kasih.</div>
        <?php else: ?>
            <div class="receipt-code"><span>KODE PENGEMBALIAN</span><strong><?= e($receipt['kode_transaksi_kembali']) ?></strong></div>
            <div class="receipt-section-title">INFORMASI PEMINJAM</div>
            <div class="receipt-row"><span>Peminjam</span><strong><?= e($receipt['peminjam']) ?></strong></div>
            <div class="receipt-row"><span>Petugas</span><strong><?= e($receipt['petugas']) ?></strong></div>
            <div class="receipt-row"><span>Pengembalian</span><strong><?= e($formatDate($receipt['tgl_kembali_at'], 'd-m-Y H:i')) ?> WIB</strong></div>
            <div class="receipt-row"><span>Ref. pinjam</span><strong><?= e($receipt['kode_transaksi_pinjam'] ?: 'Transaksi lama #' . $receipt['id_peminjaman']) ?></strong></div>
            <div class="receipt-rule"></div>
            <div class="receipt-section-title">DETAIL BARANG</div>
            <div class="receipt-item"><?= e($receipt['nama_barang']) ?></div>
            <div class="receipt-row"><span>Jumlah unit</span><span><?= e((string) ((int) $receipt['jumlah_unit'] > 0 ? $receipt['jumlah_unit'] : $receipt['jumlah'])) ?> unit</span></div>
            <div class="receipt-unit-heading">KODE UNIT</div>
            <ul class="receipt-unit-list">
                <?php foreach (explode(', ', (string) ($receipt['kode_unit'] ?? '')) as $unitCode): ?>
                    <?php if ($unitCode !== ''): ?><li><?= e($unitCode) ?></li><?php endif; ?>
                <?php endforeach; ?>
                <?php if (!$receipt['kode_unit']): ?><li>Unit tidak tercatat pada transaksi lama</li><?php endif; ?>
            </ul>
            <div class="receipt-row"><span>Tanggal pinjam</span><strong><?= e($formatDate($receipt['tgl_pinjam'], 'd-m-Y')) ?></strong></div>
            <div class="receipt-row"><span>Batas kembali</span><strong><?= e($formatDate($receipt['tgl_kembali_rencana'], 'd-m-Y')) ?></strong></div>
            <div class="receipt-row"><span>Dikembalikan</span><strong><?= e($formatDate($receipt['tgl_kembali_at'], 'd-m-Y H:i')) ?> WIB</strong></div>
            <div class="receipt-row"><span>Kondisi</span><strong><?= e(ucwords($receipt['kondisi_kembali'])) ?></strong></div>
            <div class="receipt-rule"></div>
            <div class="receipt-section-title">INFORMASI DENDA</div>
            <div class="receipt-row"><span>Terlambat</span><strong><?= e((string) $receipt['hari_terlambat']) ?> hari</strong></div>
            <div class="receipt-row"><span>Tarif / hari / unit</span><strong><?= e(rupiah($receipt['tarif_denda_per_hari'] ?? 0)) ?></strong></div>
            <div class="receipt-row"><strong>Total denda</strong><strong><?= e(rupiah($receipt['denda'])) ?></strong></div>
            <div class="receipt-row"><span>Status pembayaran</span><strong><?= e($paymentLabels[$receipt['status_pembayaran']] ?? 'TIDAK DIKETAHUI') ?></strong></div>
            <?php if ($receipt['dibayar_pada']): ?><div class="receipt-row"><span>Diverifikasi</span><strong><?= e($formatDate($receipt['dibayar_pada'], 'd-m-Y H:i')) ?> WIB · <?= e($receipt['petugas_verifikasi'] ?? '-') ?></strong></div><?php endif; ?>
            <div class="receipt-status">STATUS: DIKEMBALIKAN</div>
            <div class="receipt-footer">Pengembalian telah tercatat dalam sistem.<br>Terima kasih.</div>
        <?php endif; ?>
    </article>
    <?php if ($role === 'peminjam'): ?>
        <div class="borrower-print-block">Nota hanya dapat dilihat pada halaman aplikasi.</div>
    <?php endif; ?>
    <script>
    document.getElementById('paperWidth').addEventListener('change', event => {
        const url = new URL(window.location.href);
        url.searchParams.set('lebar', event.target.value);
        window.location.href = url.toString();
    });
    </script>
</body>
</html>
