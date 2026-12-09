<?php
declare(strict_types=1);

$documentRoot = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
if ($documentRoot === '') {
    $documentRoot = dirname(__DIR__, 2);
}
$defaultPrivateRoot = dirname($documentRoot);

return [
    'mysql_binary' => getenv('MYSQL_BINARY') ?: (
        PHP_OS_FAMILY === 'Windows'
            ? 'C:\\laragon\\bin\\mysql\\mysql-8.4.3-winx64\\bin\\mysql.exe'
            : '/usr/bin/mysql'
    ),
    'mysqldump_binary' => getenv('MYSQLDUMP_BINARY') ?: (
        PHP_OS_FAMILY === 'Windows'
            ? 'C:\\laragon\\bin\\mysql\\mysql-8.4.3-winx64\\bin\\mysqldump.exe'
            : '/usr/bin/mysqldump'
    ),
    'storage_path' => getenv('PEMINJAMAN_BACKUP_DIR')
        ?: $defaultPrivateRoot . DIRECTORY_SEPARATOR . 'peminjaman_barang_backups',
    'max_upload_bytes' => 256 * 1024 * 1024,
    'process_timeout_seconds' => 900,
];
