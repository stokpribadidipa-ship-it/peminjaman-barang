<nav class="topbar">
    <button class="btn btn-light sidebar-toggle" type="button" id="sidebarToggle" aria-label="Buka menu" aria-controls="sidebar" aria-expanded="false">
        <i class="bi bi-list"></i>
    </button>
    <div class="topbar-context ms-3 ms-lg-0">
        <strong>Panel Administrator</strong>
        Inventaris &amp; peminjaman barang
    </div>
    <div class="ms-auto d-flex align-items-center gap-3">
        <div class="text-end d-none d-sm-block">
            <div class="fw-semibold small"><?= e($_SESSION['admin']['nama_lengkap'] ?? 'Administrator') ?></div>
            <div class="text-muted small">Administrator</div>
        </div>
        <div class="avatar"><?= e(strtoupper(substr($_SESSION['admin']['nama_lengkap'] ?? 'A', 0, 1))) ?></div>
    </div>
</nav>
