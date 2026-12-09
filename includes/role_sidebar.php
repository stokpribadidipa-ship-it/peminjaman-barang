<?php
$roleMenus = [
    'petugas' => [
        'dashboard' => ['Dashboard', '/peminjaman_barang/petugas/dashboard.php', 'bi-grid'],
        'barang' => ['Data Barang', '/peminjaman_barang/petugas/barang/index.php', 'bi-box-seam'],
        'pengajuan' => ['Pengajuan Peminjaman', '/peminjaman_barang/petugas/pengajuan/index.php', 'bi-inbox'],
        'pinjaman' => ['Peminjaman Aktif', '/peminjaman_barang/petugas/pinjaman/index.php', 'bi-arrow-left-right'],
        'pengembalian' => ['Pengembalian', '/peminjaman_barang/petugas/pengembalian/index.php', 'bi-arrow-counterclockwise'],
        'peminjam' => ['Data Peminjam', '/peminjaman_barang/petugas/peminjam/index.php', 'bi-people'],
        'laporan' => ['Laporan', '/peminjaman_barang/petugas/laporan/index.php', 'bi-file-earmark-bar-graph'],
        'log' => ['Log Aktivitas', '/peminjaman_barang/petugas/log/index.php', 'bi-clock-history'],
        'profil' => ['Profil', '/peminjaman_barang/petugas/profil.php', 'bi-person'],
    ],
    'peminjam' => [
        'dashboard' => ['Dashboard', '/peminjaman_barang/peminjam/dashboard.php', 'bi-grid'],
        'katalog' => ['Katalog Barang', '/peminjaman_barang/peminjam/katalog/index.php', 'bi-box-seam'],
        'ajukan' => ['Ajukan Peminjaman', '/peminjaman_barang/peminjam/ajukan.php', 'bi-plus-circle'],
        'pengajuan' => ['Pengajuan Saya', '/peminjaman_barang/peminjam/pengajuan/index.php', 'bi-inbox'],
        'pinjaman' => ['Pinjaman Aktif', '/peminjaman_barang/peminjam/pinjaman/index.php', 'bi-arrow-left-right'],
        'riwayat' => ['Riwayat Peminjaman', '/peminjaman_barang/peminjam/riwayat/index.php', 'bi-clock-history'],
        'denda' => ['Informasi Denda', '/peminjaman_barang/peminjam/denda/index.php', 'bi-cash-coin'],
        'profil' => ['Profil Saya', '/peminjaman_barang/peminjam/profil.php', 'bi-person'],
    ],
];

$menuItems = $roleMenus[$role] ?? [];
?>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<aside class="sidebar" id="sidebar">
    <div class="brand">
        <div class="brand-icon"><i class="bi bi-boxes"></i></div>
        <div><strong>Inventaris</strong><small>Panel <?= e(ucfirst($role)) ?></small></div>
        <button class="sidebar-close" type="button" id="sidebarClose" aria-label="Tutup menu">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </div>
    <div class="sidebar-section-label">Menu <?= e(ucfirst($role)) ?></div>
    <nav class="sidebar-nav" aria-label="Navigasi <?= e(ucfirst($role)) ?>">
        <?php foreach ($menuItems as $key => $menuItem): ?>
            <a class="<?= $activePage === $key ? 'active' : '' ?>" href="<?= e($menuItem[1]) ?>">
                <i class="bi <?= e($menuItem[2]) ?>"></i><span><?= e($menuItem[0]) ?></span>
            </a>
        <?php endforeach; ?>
        <a href="/peminjaman_barang/logout.php" class="logout-link">
            <i class="bi bi-box-arrow-right"></i><span>Logout</span>
        </a>
    </nav>
</aside>
