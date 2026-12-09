<?php
$menu = [
    'dashboard' => ['Dashboard', '/peminjaman_barang/admin/dashboard.php', 'bi-grid'],
    'barang' => ['Data Barang', '/peminjaman_barang/admin/barang/index.php', 'bi-box-seam'],
    'kategori' => ['Kategori', '/peminjaman_barang/admin/kategori/index.php', 'bi-tags'],
    'barcode' => ['Barcode', '/peminjaman_barang/admin/barcode/index.php', 'bi-upc-scan'],
    'pengguna' => ['Data Pengguna', '/peminjaman_barang/admin/pengguna/index.php', 'bi-people'],
    'peminjaman' => ['Peminjaman', '/peminjaman_barang/admin/peminjaman/index.php', 'bi-arrow-left-right'],
    'pengembalian' => ['Pengembalian', '/peminjaman_barang/admin/pengembalian/index.php', 'bi-arrow-counterclockwise'],
    'laporan' => ['Laporan', '/peminjaman_barang/admin/laporan/index.php', 'bi-file-earmark-bar-graph'],
    'log' => ['Log Aktivitas', '/peminjaman_barang/admin/log/index.php', 'bi-clock-history'],
    'backup_restore' => ['Backup & Restore', '/peminjaman_barang/admin/backup_restore/index.php', 'bi-database-fill-gear'],
    'denda' => ['Tarif Denda', '/peminjaman_barang/admin/denda/index.php', 'bi-cash-coin'],
    'profil' => ['Profil', '/peminjaman_barang/admin/profil/index.php', 'bi-person-circle'],
];
?>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<aside class="sidebar" id="sidebar">
    <div class="brand">
        <div class="brand-icon"><i class="bi bi-boxes"></i></div>
        <div><strong>Inventaris</strong><small>Sistem Barang</small></div>
        <button class="sidebar-close" type="button" id="sidebarClose" aria-label="Tutup menu">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </div>
    <div class="sidebar-section-label">Menu utama</div>
    <nav class="sidebar-nav" aria-label="Navigasi utama">
        <?php foreach ($menu as $key => $menuItem): ?>
            <a class="<?= $activePage === $key ? 'active' : '' ?>" href="<?= e($menuItem[1]) ?>">
                <i class="bi <?= e($menuItem[2]) ?>"></i><span><?= e($menuItem[0]) ?></span>
            </a>
        <?php endforeach; ?>
        <a href="/peminjaman_barang/logout.php" class="logout-link">
            <i class="bi bi-box-arrow-right"></i><span>Logout</span>
        </a>
    </nav>
</aside>
