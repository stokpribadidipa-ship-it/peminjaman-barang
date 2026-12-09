<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

$pageTitle = 'Dashboard';
$activePage = 'dashboard';
$clockNow = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
$clockDays = [
    'Sunday' => 'Minggu',
    'Monday' => 'Senin',
    'Tuesday' => 'Selasa',
    'Wednesday' => 'Rabu',
    'Thursday' => 'Kamis',
    'Friday' => 'Jumat',
    'Saturday' => 'Sabtu',
];
$clockMonths = [
    1 => 'Januari',
    2 => 'Februari',
    3 => 'Maret',
    4 => 'April',
    5 => 'Mei',
    6 => 'Juni',
    7 => 'Juli',
    8 => 'Agustus',
    9 => 'September',
    10 => 'Oktober',
    11 => 'November',
    12 => 'Desember',
];
$clockDate = $clockDays[$clockNow->format('l')] . ', '
    . $clockNow->format('j') . ' '
    . $clockMonths[(int) $clockNow->format('n')] . ' '
    . $clockNow->format('Y');
$clockServerTimestamp = (int) floor(microtime(true) * 1000);
$finePeriod = trim((string) ($_GET['periode_denda'] ?? 'semua'));
$finePeriodOptions = [
    'hari_ini' => 'Hari Ini',
    'minggu_ini' => 'Minggu Ini',
    'bulan_ini' => 'Bulan Ini',
    'tahun_ini' => 'Tahun Ini',
    'semua' => 'Semua Periode',
];
if (!isset($finePeriodOptions[$finePeriod])) {
    $finePeriod = 'semua';
}

$periodStart = null;
$periodEnd = null;
$todayWib = $clockNow->setTime(0, 0);
switch ($finePeriod) {
    case 'hari_ini':
        $periodStart = $todayWib;
        $periodEnd = $periodStart->modify('+1 day');
        break;
    case 'minggu_ini':
        $periodStart = $todayWib->modify('monday this week');
        $periodEnd = $periodStart->modify('+7 days');
        break;
    case 'bulan_ini':
        $periodStart = $todayWib->modify('first day of this month');
        $periodEnd = $periodStart->modify('+1 month');
        break;
    case 'tahun_ini':
        $periodStart = $todayWib->setDate((int) $todayWib->format('Y'), 1, 1);
        $periodEnd = $periodStart->modify('+1 year');
        break;
}

$fineSql = "
    SELECT
        COALESCE(SUM(denda), 0) AS total_denda,
        COALESCE(SUM(CASE WHEN status_pembayaran = 'belum_lunas' THEN denda ELSE 0 END), 0) AS denda_belum_lunas,
        COALESCE(SUM(CASE WHEN status_pembayaran = 'lunas' THEN denda ELSE 0 END), 0) AS denda_lunas,
        COUNT(CASE WHEN denda > 0 THEN 1 END) AS transaksi_terlambat
    FROM pengembalian
";
$fineParameters = [];
if ($periodStart !== null && $periodEnd !== null) {
    $fineSql .= ' WHERE tgl_kembali >= :period_start AND tgl_kembali < :period_end';
    $fineParameters = [
        'period_start' => $periodStart->format('Y-m-d'),
        'period_end' => $periodEnd->format('Y-m-d'),
    ];
}
$fineStatement = $pdo->prepare($fineSql);
$fineStatement->execute($fineParameters);
$fineStats = $fineStatement->fetch();

$stats = [
    'jenis_barang' => $pdo->query('SELECT COUNT(*) FROM barang')->fetchColumn(),
    'stok' => $pdo->query('SELECT COALESCE(SUM(stok), 0) FROM barang')->fetchColumn(),
    'kategori' => $pdo->query('SELECT COUNT(*) FROM kategori')->fetchColumn(),
    'pengguna' => $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'aktif'")->fetchColumn(),
    'menunggu' => $pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status = 'menunggu'")->fetchColumn(),
    'disetujui' => $pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status = 'disetujui'")->fetchColumn(),
    'dipinjam' => $pdo->query(
        "SELECT COALESCE(SUM(jumlah), 0) FROM peminjaman WHERE status = 'disetujui'"
    )->fetchColumn(),
    'pengembalian' => $pdo->query('SELECT COUNT(*) FROM pengembalian')->fetchColumn(),
];

$barangTerbaru = $pdo->query(
    'SELECT b.id_barang, b.kode_barang, b.nama_barang, b.stok, b.kondisi, k.nama_kategori
     FROM barang b
     JOIN kategori k ON k.id_kategori = b.id_kategori
     ORDER BY b.id_barang DESC
     LIMIT 5'
)->fetchAll();

$aktivitas = $pdo->query(
    'SELECT l.aktivitas, l.keterangan, l.waktu, u.nama_lengkap
     FROM log_aktivitas l
     LEFT JOIN users u ON u.id_user = l.id_user
     ORDER BY l.waktu DESC
     LIMIT 8'
)->fetchAll();

$kondisi = $pdo->query(
    'SELECT kondisi, COUNT(*) jumlah, COALESCE(SUM(stok), 0) stok
     FROM barang
     GROUP BY kondisi'
)->fetchAll();

$perKategori = $pdo->query(
    'SELECT k.nama_kategori, COALESCE(SUM(b.stok), 0) stok
     FROM kategori k
     LEFT JOIN barang b ON b.id_kategori = k.id_kategori
     GROUP BY k.id_kategori, k.nama_kategori
     ORDER BY k.nama_kategori'
)->fetchAll();

$peminjamanBulan = $pdo->query(
    "SELECT DATE_FORMAT(tgl_pengajuan, '%Y-%m') bulan, COUNT(*) jumlah
     FROM peminjaman
     WHERE tgl_pengajuan >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
     GROUP BY DATE_FORMAT(tgl_pengajuan, '%Y-%m')
     ORDER BY bulan"
)->fetchAll();

$cards = [
    ['jenis_barang', 'Jenis barang', 'bi-box-seam'],
    ['stok', 'Total stok', 'bi-stack'],
    ['kategori', 'Kategori', 'bi-tags'],
    ['pengguna', 'Pengguna aktif', 'bi-person-check'],
    ['menunggu', 'Menunggu', 'bi-hourglass-split'],
    ['disetujui', 'Disetujui', 'bi-check2-circle'],
    ['dipinjam', 'Sedang dipinjam', 'bi-box-arrow-up-right'],
    ['pengembalian', 'Pengembalian', 'bi-arrow-counterclockwise'],
];

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/navbar.php';
?>
<main class="main-content">
    <div class="page-heading">
        <div>
            <h1>Dashboard</h1>
            <nav class="breadcrumb">Ringkasan sistem inventaris</nav>
        </div>
        <div
            class="dashboard-clock"
            data-live-clock
            data-server-now="<?= e((string) $clockServerTimestamp) ?>"
            aria-label="Jam dan tanggal waktu WIB"
            aria-live="off"
        >
            <div class="dashboard-clock-heading">
                <span>Waktu server</span>
                <span class="dashboard-clock-zone">WIB · Asia/Jakarta</span>
            </div>
            <time class="dashboard-clock-time" data-clock-time datetime="<?= e($clockNow->format(DateTimeInterface::ATOM)) ?>">
                <?= e($clockNow->format('H:i:s')) ?>
            </time>
            <div class="dashboard-clock-date" data-clock-date><?= e($clockDate) ?></div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <?php foreach ($cards as $card): ?>
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="icon">
                        <i class="bi <?= e($card[2]) ?>"></i>
                    </div>
                    <h3><?= e($stats[$card[0]]) ?></h3>
                    <p><?= e($card[1]) ?></p>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <div>
            <h2 class="h5 mb-1">Ringkasan Denda</h2>
            <div class="small text-muted">Dihitung berdasarkan tanggal pengembalian WIB.</div>
        </div>
        <form class="d-flex flex-wrap align-items-end gap-2" method="get">
            <div>
                <label class="form-label mb-1" for="finePeriod">Periode denda</label>
                <select class="form-select" id="finePeriod" name="periode_denda">
                    <?php foreach ($finePeriodOptions as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $finePeriod === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="btn btn-outline-primary" type="submit">Terapkan</button>
        </form>
    </div>
    <section class="row g-3 mb-4" aria-label="Ringkasan denda">
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card fine-stat-card fine-stat-total">
                <div class="icon"><i class="bi bi-cash-stack"></i></div>
                <h3><?= e(rupiah($fineStats['total_denda'])) ?></h3>
                <p>Total Denda</p>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card fine-stat-card fine-stat-unpaid">
                <div class="icon"><i class="bi bi-hourglass-split"></i></div>
                <h3><?= e(rupiah($fineStats['denda_belum_lunas'])) ?></h3>
                <p>Denda Belum Lunas</p>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card fine-stat-card fine-stat-paid">
                <div class="icon"><i class="bi bi-check-circle"></i></div>
                <h3><?= e(rupiah($fineStats['denda_lunas'])) ?></h3>
                <p>Denda Lunas</p>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card fine-stat-card fine-stat-late">
                <div class="icon"><i class="bi bi-exclamation-triangle"></i></div>
                <h3><?= e((string) $fineStats['transaksi_terlambat']) ?></h3>
                <p>Transaksi Terlambat</p>
            </div>
        </div>
    </section>

    <div class="row g-3 mb-4">
        <div class="col-lg-8">
            <div class="card-panel">
                <div class="d-flex justify-content-between mb-3">
                    <h5 class="mb-0">Peminjaman 6 Bulan</h5>
                </div>
                <canvas id="loanChart" height="110"></canvas>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card-panel">
                <h5>Ringkasan Kondisi</h5>
                <?php foreach ($kondisi as $row): ?>
                    <div class="d-flex justify-content-between border-bottom py-2">
                        <span><?= e(ucwords($row['kondisi'])) ?></span>
                        <strong>
                            <?= e($row['jumlah']) ?> jenis /
                            <?= e($row['stok']) ?> stok
                        </strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card-panel">
                <h5>Barang Terbaru</h5>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Kode</th>
                                <th>Barang</th>
                                <th>Kategori</th>
                                <th>Stok</th>
                                <th>Kondisi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($barangTerbaru as $barang): ?>
                                <tr>
                                    <td><code><?= e($barang['kode_barang']) ?></code></td>
                                    <td><?= e($barang['nama_barang']) ?></td>
                                    <td><?= e($barang['nama_kategori']) ?></td>
                                    <td><?= e($barang['stok']) ?></td>
                                    <td><?= e(ucwords($barang['kondisi'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card-panel">
                <h5>Aktivitas Terbaru</h5>
                <?php foreach ($aktivitas as $item): ?>
                    <div class="border-bottom py-2">
                        <div class="d-flex justify-content-between">
                            <strong class="small"><?= e($item['aktivitas']) ?></strong>
                            <small class="text-muted">
                                <?= e(date('d/m H:i', strtotime($item['waktu']))) ?>
                            </small>
                        </div>
                        <div class="small text-muted"><?= e($item['keterangan']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
const loanData = <?= json_encode($peminjamanBulan) ?>;

new Chart(document.getElementById('loanChart'), {
    type: 'bar',
    data: {
        labels: loanData.map(item => item.bulan),
        datasets: [{
            label: 'Peminjaman',
            data: loanData.map(item => item.jumlah),
            backgroundColor: '#3155d8',
            borderRadius: 6
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: { display: false }
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: { precision: 0 }
            }
        }
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
