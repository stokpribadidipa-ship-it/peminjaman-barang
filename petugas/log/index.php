<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_auth.php';
require_once __DIR__ . '/../../includes/role_helpers.php';
$user = require_role_user('petugas');
$role = 'petugas';
$pageTitle = 'Log Aktivitas';
$activePage = 'log';
$fromDate = (string) ($_GET['dari'] ?? '');
$toDate = (string) ($_GET['sampai'] ?? '');
$errorMessage = '';
if (($fromDate !== '' && !is_valid_iso_date($fromDate))
    || ($toDate !== '' && !is_valid_iso_date($toDate))
    || ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate)) {
    $errorMessage = 'Rentang tanggal tidak valid.';
    $fromDate = $toDate = '';
}
$where = ['id_user = ?'];
$parameters = [(int) $user['id_user']];
if ($fromDate !== '') {
    $where[] = 'waktu >= ?';
    $parameters[] = $fromDate . ' 00:00:00';
}
if ($toDate !== '') {
    $where[] = 'waktu < DATE_ADD(?, INTERVAL 1 DAY)';
    $parameters[] = $toDate;
}
$statement = $pdo->prepare(
    'SELECT aktivitas, keterangan, waktu
     FROM log_aktivitas
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY waktu DESC
     LIMIT 200'
);
$statement->execute($parameters);
$logs = $statement->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/role_sidebar.php';
require_once __DIR__ . '/../../includes/role_navbar.php';
?>
<main class="main-content">
    <div class="page-heading"><div><h1>Log Aktivitas</h1><nav class="breadcrumb">Hanya aktivitas yang tercatat atas akun Petugas Anda</nav></div></div>
    <?php if ($errorMessage): ?><div class="alert alert-danger"><?= e($errorMessage) ?></div><?php endif; ?>
    <form class="filter-bar row g-2 align-items-end" method="get">
        <div class="col-md-5"><label class="form-label" for="logFrom">Dari tanggal</label><input class="form-control" id="logFrom" type="date" name="dari" value="<?= e($fromDate) ?>"></div>
        <div class="col-md-5"><label class="form-label" for="logTo">Sampai tanggal</label><input class="form-control" id="logTo" type="date" name="sampai" value="<?= e($toDate) ?>"></div>
        <div class="col-md-2 d-grid"><button class="btn btn-outline-primary">Filter</button></div>
    </form>
    <div class="table-modern table-responsive"><table class="table align-middle"><thead><tr><th>Waktu (WIB)</th><th>Aktivitas</th><th>Keterangan</th></tr></thead><tbody>
        <?php foreach ($logs as $log): ?><tr><td><?= e(date('d/m/Y H:i:s', strtotime($log['waktu']))) ?></td><td><?= e($log['aktivitas']) ?></td><td><?= e($log['keterangan']) ?></td></tr><?php endforeach; ?>
        <?php if ($logs === []): ?><tr><td colspan="3" class="text-center text-muted py-4">Belum ada log untuk akun Petugas ini.</td></tr><?php endif; ?>
    </tbody></table></div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
