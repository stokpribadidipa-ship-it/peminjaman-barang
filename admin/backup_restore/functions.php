<?php
declare(strict_types=1);

function backup_restore_config(): array
{
    static $config;
    if ($config === null) {
        $config = require __DIR__ . '/../../config/backup.php';
    }

    return $config;
}

function backup_storage_paths(): array
{
    $config = backup_restore_config();
    $root = (string) $config['storage_path'];
    if (!backup_is_absolute_path($root)) {
        throw new RuntimeException('Folder backup harus menggunakan path absolut.');
    }

    $documentRoot = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
    if ($documentRoot !== '' && backup_path_is_within($root, $documentRoot)) {
        throw new RuntimeException('Folder backup harus berada di luar document root.');
    }

    if (!is_dir($root) && !mkdir($root, 0700, true) && !is_dir($root)) {
        throw new RuntimeException('Folder backup privat tidak dapat dibuat.');
    }
    if (is_link($root)) {
        throw new RuntimeException('Folder backup privat tidak boleh berupa symbolic link.');
    }

    $realRoot = realpath($root);
    if ($realRoot === false || ($documentRoot !== '' && backup_path_is_within($realRoot, $documentRoot))) {
        throw new RuntimeException('Folder backup harus berada di luar document root.');
    }

    $paths = [
        'root' => $realRoot,
        'backups' => $realRoot . DIRECTORY_SEPARATOR . 'backups',
        'safety' => $realRoot . DIRECTORY_SEPARATOR . 'safety',
    ];

    foreach (['backups', 'safety'] as $directory) {
        if (!is_dir($paths[$directory])
            && !mkdir($paths[$directory], 0700, true)
            && !is_dir($paths[$directory])) {
            throw new RuntimeException('Folder penyimpanan backup tidak dapat dibuat.');
        }
        if (is_link($paths[$directory])) {
            throw new RuntimeException('Folder penyimpanan backup tidak valid.');
        }
    }

    return $paths;
}

function backup_is_absolute_path(string $path): bool
{
    if (PHP_OS_FAMILY === 'Windows') {
        return preg_match('/\A[A-Za-z]:[\\\\\/]/', $path) === 1
            || str_starts_with($path, '\\\\');
    }

    return str_starts_with($path, DIRECTORY_SEPARATOR);
}

function backup_path_is_within(string $path, string $parent): bool
{
    $path = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
    $parent = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $parent), DIRECTORY_SEPARATOR);
    if (PHP_OS_FAMILY === 'Windows') {
        $path = strtolower($path);
        $parent = strtolower($parent);
    }

    return $path === $parent || str_starts_with($path, $parent . DIRECTORY_SEPARATOR);
}

function backup_lock(): mixed
{
    $paths = backup_storage_paths();
    $handle = fopen($paths['root'] . DIRECTORY_SEPARATOR . 'operation.lock', 'c');
    if ($handle === false || !flock($handle, LOCK_EX)) {
        if (is_resource($handle)) {
            fclose($handle);
        }
        throw new RuntimeException('Operasi backup sedang tidak dapat dimulai.');
    }

    return $handle;
}

function backup_unlock(mixed $handle): void
{
    if (is_resource($handle)) {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

function backup_log_admin_activity(array $admin, string $activity, string $description): bool
{
    global $dsn, $dbUser, $dbPass, $options;

    try {
        $connection = new PDO($dsn, $dbUser, $dbPass, $options);
        $connection->exec("SET time_zone = '+07:00'");
        $adminId = (int) ($admin['id_user'] ?? 0);
        $statement = $connection->prepare('SELECT id_user FROM users WHERE id_user = ?');
        $statement->execute([$adminId]);
        $existingAdminId = $statement->fetchColumn();
        log_activity(
            $connection,
            $existingAdminId === false ? null : (int) $existingAdminId,
            $activity,
            $description
        );
        return true;
    } catch (Throwable $exception) {
        error_log('[backup-restore] Database activity could not be recorded.');
        return false;
    }
}

function backup_create_file(string $kind = 'standard'): array
{
    if (!in_array($kind, ['standard', 'safety'], true)) {
        throw new InvalidArgumentException('Jenis backup tidak valid.');
    }

    $paths = backup_storage_paths();
    $directory = $kind === 'safety' ? $paths['safety'] : $paths['backups'];
    $prefix = $kind === 'safety'
        ? 'safety_backup_db_peminjaman_barang_'
        : 'backup_db_peminjaman_barang_';
    $timestamp = date('Y-m-d_H-i-s');
    $filename = $prefix . $timestamp . '.sql';
    while (is_file($directory . DIRECTORY_SEPARATOR . $filename)) {
        sleep(1);
        $timestamp = date('Y-m-d_H-i-s');
        $filename = $prefix . $timestamp . '.sql';
    }

    $temporaryPath = tempnam($directory, '.backup-');
    if ($temporaryPath === false) {
        throw new RuntimeException('File sementara backup tidak dapat dibuat.');
    }

    try {
        backup_run_dump($temporaryPath);
        $key = backup_signing_key();
        $signature = backup_hmac_file($temporaryPath, $key);
        $trailer = "\n-- PEMINJAMAN_BACKUP_SIGNATURE_V1:" . $signature . "\n";
        $handle = fopen($temporaryPath, 'ab');
        if ($handle === false) {
            throw new RuntimeException('File backup tidak dapat ditandatangani.');
        }
        try {
            if (fwrite($handle, $trailer) !== strlen($trailer)) {
                throw new RuntimeException('Tanda tangan backup tidak dapat disimpan.');
            }
        } finally {
            fclose($handle);
        }

        $destination = $directory . DIRECTORY_SEPARATOR . $filename;
        if (!rename($temporaryPath, $destination)) {
            throw new RuntimeException('File backup tidak dapat disimpan.');
        }
        @chmod($destination, 0600);

        return [
            'file_name' => $filename,
            'size_bytes' => (int) filesize($destination),
            'kind' => $kind,
        ];
    } finally {
        if (is_file($temporaryPath)) {
            unlink($temporaryPath);
        }
    }
}

function backup_run_dump(string $outputPath): void
{
    global $dbName;

    $config = backup_restore_config();
    $binary = (string) $config['mysqldump_binary'];
    if (!is_file($binary)) {
        throw new RuntimeException('Executable mysqldump tidak ditemukan.');
    }

    $paths = backup_storage_paths();
    $optionFile = backup_write_client_options($paths['root']);
    $errorPath = tempnam($paths['root'], '.mysql-error-');
    if ($errorPath === false) {
        unlink($optionFile);
        throw new RuntimeException('File proses backup tidak dapat dibuat.');
    }

    $command = [
        $binary,
        '--defaults-extra-file=' . $optionFile,
        '--protocol=tcp',
        '--default-character-set=utf8mb4',
        '--single-transaction',
        '--quick',
        '--hex-blob',
        '--no-tablespaces',
        '--column-statistics=0',
        '--set-gtid-purged=OFF',
        '--routines',
        '--triggers',
        '--events',
        '--add-drop-database',
        '--databases',
        (string) $dbName,
    ];

    try {
        $exitCode = backup_execute_process($command, $outputPath, $errorPath, null);
        if ($exitCode !== 0 || !is_file($outputPath) || filesize($outputPath) < 100) {
            error_log('[backup-restore] mysqldump failed with exit code ' . $exitCode . '.');
            throw new RuntimeException('Backup gagal dijalankan oleh MySQL.');
        }
    } finally {
        @unlink($optionFile);
        @unlink($errorPath);
    }
}

function backup_run_restore(string $inputPath): void
{
    $config = backup_restore_config();
    $binary = (string) $config['mysql_binary'];
    if (!is_file($binary)) {
        throw new RuntimeException('Executable mysql tidak ditemukan.');
    }

    $paths = backup_storage_paths();
    $optionFile = backup_write_client_options($paths['root']);
    $outputPath = tempnam($paths['root'], '.mysql-output-');
    $errorPath = tempnam($paths['root'], '.mysql-error-');
    if ($outputPath === false || $errorPath === false) {
        @unlink($optionFile);
        if ($outputPath !== false) {
            @unlink($outputPath);
        }
        if ($errorPath !== false) {
            @unlink($errorPath);
        }
        throw new RuntimeException('File proses restore tidak dapat dibuat.');
    }

    $command = [
        $binary,
        '--defaults-extra-file=' . $optionFile,
        '--protocol=tcp',
        '--default-character-set=utf8mb4',
        '--show-warnings',
    ];

    try {
        $exitCode = backup_execute_process($command, $outputPath, $errorPath, $inputPath);
        if ($exitCode !== 0) {
            error_log('[backup-restore] mysql restore failed with exit code ' . $exitCode . '.');
            throw new RuntimeException('Restore ditolak oleh MySQL.');
        }
    } finally {
        @unlink($optionFile);
        @unlink($outputPath);
        @unlink($errorPath);
    }
}

function backup_verify_restored_database(): array
{
    global $dsn, $dbUser, $dbPass, $options;

    $connection = new PDO($dsn, $dbUser, $dbPass, $options);
    $expectedObjects = [
        'BASE TABLE' => [
            'barang',
            'barang_unit',
            'kategori',
            'log_aktivitas',
            'peminjaman',
            'peminjaman_unit',
            'pengembalian',
            'pengaturan_denda',
            'users',
        ],
        'VIEW' => [
            'v_laporan_peminjaman',
            'v_inventaris_barang',
        ],
        'FUNCTION' => [
            'fn_hitung_denda',
            'fn_pinjam_aktif',
        ],
        'PROCEDURE' => [
            'sp_ajukan_peminjaman',
            'sp_proses_pengembalian',
            'sp_setujui_peminjaman',
            'sp_tolak_peminjaman',
        ],
        'TRIGGER' => [
            'trg_alat_bu_cek_stok',
            'trg_barang_bi_barcode',
            'trg_peminjaman_ai_log',
            'trg_peminjaman_au_log',
            'trg_peminjaman_receipt_bu',
            'trg_peminjaman_unit_ai',
            'trg_peminjaman_unit_au',
            'trg_peminjaman_unit_bi',
            'trg_peminjaman_unit_bu',
            'trg_pengembalian_ai',
        ],
    ];
    $counts = [];

    foreach ($expectedObjects as $type => $names) {
        foreach ($names as $name) {
            if ($type === 'FUNCTION' || $type === 'PROCEDURE') {
                $query = 'SELECT COUNT(*) FROM information_schema.ROUTINES'
                    . ' WHERE ROUTINE_SCHEMA = ? AND ROUTINE_TYPE = ? AND ROUTINE_NAME = ?';
                $statement = $connection->prepare($query);
                $statement->execute(['db_peminjaman_barang', $type, $name]);
            } elseif ($type === 'TRIGGER') {
                $statement = $connection->prepare(
                    'SELECT COUNT(*) FROM information_schema.TRIGGERS'
                    . ' WHERE TRIGGER_SCHEMA = ? AND TRIGGER_NAME = ?'
                );
                $statement->execute(['db_peminjaman_barang', $name]);
            } else {
                $statement = $connection->prepare(
                    'SELECT COUNT(*) FROM information_schema.TABLES'
                    . ' WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = ? AND TABLE_NAME = ?'
                );
                $statement->execute(['db_peminjaman_barang', $type, $name]);
            }

            if ((int) $statement->fetchColumn() !== 1) {
                throw new RuntimeException('Objek database hasil restore tidak lengkap.');
            }
        }
        $counts[$type] = count($names);
    }

    foreach ($expectedObjects['BASE TABLE'] as $table) {
        $connection->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
    }

    return $counts;
}

function backup_write_client_options(string $directory): string
{
    global $dbHost, $dbUser, $dbPass;

    foreach ([(string) $dbHost, (string) $dbUser, (string) $dbPass] as $value) {
        if (str_contains($value, "\n") || str_contains($value, "\r") || str_contains($value, "\0")) {
            throw new RuntimeException('Konfigurasi koneksi MySQL tidak valid.');
        }
    }

    $escape = static function (string $value): string {
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
    };

    $contents = "[client]\n"
        . 'host=' . $escape((string) $dbHost) . "\n"
        . 'user=' . $escape((string) $dbUser) . "\n"
        . 'password=' . $escape((string) $dbPass) . "\n";
    $path = tempnam($directory, '.mysql-client-');
    if ($path === false || file_put_contents($path, $contents, LOCK_EX) !== strlen($contents)) {
        if ($path !== false) {
            @unlink($path);
        }
        throw new RuntimeException('File konfigurasi proses MySQL tidak dapat dibuat.');
    }
    @chmod($path, 0600);

    return $path;
}

function backup_execute_process(array $command, string $outputPath, string $errorPath, ?string $inputPath): int
{
    $config = backup_restore_config();
    $nullDevice = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => $inputPath === null ? ['file', $nullDevice, 'r'] : ['file', $inputPath, 'r'],
        1 => ['file', $outputPath, 'w'],
        2 => ['file', $errorPath, 'w'],
    ];
    $options = PHP_OS_FAMILY === 'Windows' ? ['bypass_shell' => true] : [];
    $process = proc_open($command, $descriptors, $pipes, dirname(__DIR__, 2), null, $options);
    if (!is_resource($process)) {
        throw new RuntimeException('Proses MySQL tidak dapat dimulai.');
    }

    $deadline = microtime(true) + (int) $config['process_timeout_seconds'];
    $exitCode = null;
    while (true) {
        $status = proc_get_status($process);
        if (!$status['running']) {
            $exitCode = (int) $status['exitcode'];
            break;
        }
        if (microtime(true) >= $deadline) {
            proc_terminate($process);
            proc_close($process);
            throw new RuntimeException('Proses MySQL melewati batas waktu.');
        }
        usleep(100000);
    }

    $closeCode = proc_close($process);
    return $exitCode !== null && $exitCode >= 0 ? $exitCode : $closeCode;
}

function backup_signing_key(): string
{
    $paths = backup_storage_paths();
    $keyPath = $paths['root'] . DIRECTORY_SEPARATOR . '.signing-key';
    $lockPath = $paths['root'] . DIRECTORY_SEPARATOR . 'signing-key.lock';
    $lock = fopen($lockPath, 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        if (is_resource($lock)) {
            fclose($lock);
        }
        throw new RuntimeException('Kunci integritas backup tidak dapat diakses.');
    }

    try {
        if (!is_file($keyPath)) {
            $keyFile = @fopen($keyPath, 'xb');
            if ($keyFile !== false) {
                try {
                    if (fwrite($keyFile, random_bytes(32)) !== 32) {
                        throw new RuntimeException('Kunci integritas backup tidak dapat disimpan.');
                    }
                    fflush($keyFile);
                } finally {
                    fclose($keyFile);
                }
                @chmod($keyPath, 0600);
            }
        }

        $key = @file_get_contents($keyPath);
        if (!is_string($key) || strlen($key) !== 32) {
            throw new RuntimeException('Kunci integritas backup tidak valid.');
        }

        return $key;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function backup_hmac_file(string $path, string $key, ?int $length = null): string
{
    $handle = fopen($path, 'rb');
    if ($handle === false) {
        throw new RuntimeException('File backup tidak dapat dibaca.');
    }

    $remaining = $length ?? filesize($path);
    if ($remaining === false || $remaining < 0) {
        fclose($handle);
        throw new RuntimeException('Ukuran file backup tidak valid.');
    }
    $context = hash_init('sha256', HASH_HMAC, $key);
    try {
        while ($remaining > 0) {
            $chunk = fread($handle, min(1024 * 1024, $remaining));
            if ($chunk === false || $chunk === '') {
                throw new RuntimeException('File backup tidak dapat dibaca seluruhnya.');
            }
            hash_update($context, $chunk);
            $remaining -= strlen($chunk);
        }
    } finally {
        fclose($handle);
    }

    return hash_final($context);
}

function backup_validate_uploaded_file(string $path, string $originalName, int $size): void
{
    $config = backup_restore_config();
    if ($size <= 0 || $size > (int) $config['max_upload_bytes']) {
        throw new InvalidArgumentException('Ukuran file backup tidak valid atau melebihi batas 256 MB.');
    }
    if (strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) !== 'sql') {
        throw new InvalidArgumentException('File restore harus berekstensi .sql.');
    }

    $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    if (!in_array($mimeType, ['text/plain', 'application/sql', 'text/x-sql', 'application/octet-stream'], true)) {
        throw new InvalidArgumentException('Format file bukan dump SQL yang valid.');
    }

    $sizeOnDisk = filesize($path);
    if ($sizeOnDisk === false || $sizeOnDisk !== $size) {
        throw new InvalidArgumentException('Ukuran file upload tidak cocok.');
    }

    $key = backup_signing_key();
    $handle = fopen($path, 'rb');
    if ($handle === false) {
        throw new InvalidArgumentException('File backup tidak dapat dibaca.');
    }
    try {
        fseek($handle, -min($sizeOnDisk, 160), SEEK_END);
        $tail = stream_get_contents($handle);
    } finally {
        fclose($handle);
    }

    if (!is_string($tail)
        || preg_match('/\n-- PEMINJAMAN_BACKUP_SIGNATURE_V1:([a-f0-9]{64})\n\z/', $tail, $matches) !== 1) {
        throw new InvalidArgumentException('File tidak valid atau bukan backup aplikasi yang utuh.');
    }

    $trailer = "\n-- PEMINJAMAN_BACKUP_SIGNATURE_V1:" . $matches[1] . "\n";
    $contentLength = $sizeOnDisk - strlen($trailer);
    if ($contentLength <= 0
        || !hash_equals($matches[1], backup_hmac_file($path, $key, $contentLength))) {
        throw new InvalidArgumentException('Integritas file backup tidak valid.');
    }

    backup_validate_dump_contents($path, $contentLength);
}

function backup_validate_dump_contents(string $path, int $length): void
{
    global $dbName;

    $requiredTokens = [
        'CREATE DATABASE',
        'USE `' . (string) $dbName . '`',
        '`barang`',
        '`barang_unit`',
        '`kategori`',
        '`log_aktivitas`',
        '`peminjaman`',
        '`peminjaman_unit`',
        '`pengembalian`',
        '`pengaturan_denda`',
        '`users`',
        '`kode_transaksi`',
        '`status_pembayaran`',
        '`fn_hitung_denda`',
        '`fn_pinjam_aktif`',
        '`sp_ajukan_peminjaman`',
        '`sp_proses_pengembalian`',
        '`sp_setujui_peminjaman`',
        '`sp_tolak_peminjaman`',
        '`trg_alat_bu_cek_stok`',
        '`trg_peminjaman_ai_log`',
        '`trg_peminjaman_au_log`',
        '`trg_peminjaman_receipt_bu`',
        '`trg_peminjaman_unit_ai`',
        '`trg_peminjaman_unit_au`',
        '`trg_peminjaman_unit_bi`',
        '`trg_peminjaman_unit_bu`',
        '`trg_pengembalian_ai`',
        '`trg_barang_bi_barcode`',
        '`v_laporan_peminjaman`',
        '`v_inventaris_barang`',
    ];
    $found = array_fill_keys($requiredTokens, false);
    $handle = fopen($path, 'rb');
    if ($handle === false) {
        throw new InvalidArgumentException('File backup tidak dapat dibaca.');
    }

    $carry = '';
    $remaining = $length;
    try {
        while ($remaining > 0) {
            $chunk = fread($handle, min(1024 * 1024, $remaining));
            if ($chunk === false || $chunk === '') {
                throw new InvalidArgumentException('File backup terpotong atau tidak valid.');
            }
            $remaining -= strlen($chunk);
            $searchable = $carry . $chunk;
            foreach ($requiredTokens as $token) {
                if (!$found[$token] && stripos($searchable, $token) !== false) {
                    $found[$token] = true;
                }
            }
            $carry = substr($searchable, -256);
        }
    } finally {
        fclose($handle);
    }

    if (in_array(false, $found, true)) {
        throw new InvalidArgumentException(
            'Dump tidak berisi database, tabel, routine, trigger, dan view yang diharapkan.'
        );
    }
}

function backup_sanitize_original_name(string $name): string
{
    $name = str_replace('\\', '/', $name);
    $name = basename($name);
    $name = preg_replace('/[\x00-\x1F\x7F]/', '', $name) ?? '';
    return substr($name, 0, 255);
}

function backup_add_history(
    string $action,
    string $status,
    string $fileName,
    int $sizeBytes,
    string $kind,
    array $admin,
    string $sourceName = ''
): void {
    if (!in_array($action, ['backup', 'restore'], true)
        || !in_array($status, ['success', 'failed'], true)
        || !in_array($kind, ['standard', 'safety', 'restore'], true)) {
        throw new InvalidArgumentException('Catatan riwayat tidak valid.');
    }

    $paths = backup_storage_paths();
    $historyPath = $paths['root'] . DIRECTORY_SEPARATOR . 'history.json';
    $lock = fopen($paths['root'] . DIRECTORY_SEPARATOR . 'history.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        if (is_resource($lock)) {
            fclose($lock);
        }
        throw new RuntimeException('Riwayat backup tidak dapat diperbarui.');
    }

    try {
        $history = [];
        if (is_file($historyPath)) {
            $contents = file_get_contents($historyPath);
            $decoded = is_string($contents) ? json_decode($contents, true) : null;
            if (!is_array($decoded)) {
                throw new RuntimeException('File riwayat backup tidak valid.');
            }
            $history = $decoded;
        }

        $history[] = [
            'action' => $action,
            'status' => $status,
            'kind' => $kind,
            'file_name' => backup_sanitize_original_name($fileName),
            'source_name' => backup_sanitize_original_name($sourceName),
            'at' => date('Y-m-d H:i:s'),
            'size_bytes' => max(0, $sizeBytes),
            'admin_id' => (int) ($admin['id_user'] ?? 0),
            'admin_name' => backup_sanitize_original_name((string) ($admin['nama_lengkap'] ?? 'Admin')),
        ];
        $json = json_encode($history, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $temporaryPath = tempnam($paths['root'], '.history-');
        if ($temporaryPath === false || file_put_contents($temporaryPath, $json, LOCK_EX) !== strlen($json)) {
            if ($temporaryPath !== false) {
                @unlink($temporaryPath);
            }
            throw new RuntimeException('Riwayat backup tidak dapat disimpan.');
        }
        @chmod($temporaryPath, 0600);
        if (!rename($temporaryPath, $historyPath)) {
            @unlink($temporaryPath);
            throw new RuntimeException('Riwayat backup tidak dapat disimpan.');
        }
        @chmod($historyPath, 0600);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function backup_read_history(): array
{
    $paths = backup_storage_paths();
    $historyPath = $paths['root'] . DIRECTORY_SEPARATOR . 'history.json';
    if (!is_file($historyPath)) {
        return [];
    }

    $contents = file_get_contents($historyPath);
    $history = is_string($contents) ? json_decode($contents, true) : null;
    if (!is_array($history)) {
        throw new RuntimeException('Riwayat backup tidak dapat dibaca.');
    }

    return array_reverse($history);
}

function backup_download_path(string $fileName): ?string
{
    if (preg_match(
        '/\A(?:backup_db_peminjaman_barang_|safety_backup_db_peminjaman_barang_)\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}\.sql\z/',
        $fileName
    ) !== 1) {
        return null;
    }

    foreach (backup_read_history() as $item) {
        if (($item['action'] ?? '') !== 'backup'
            || ($item['status'] ?? '') !== 'success'
            || ($item['file_name'] ?? '') !== $fileName) {
            continue;
        }

        $folder = ($item['kind'] ?? '') === 'safety' ? 'safety' : 'backups';
        $paths = backup_storage_paths();
        $path = $paths[$folder] . DIRECTORY_SEPARATOR . $fileName;
        return is_file($path) ? $path : null;
    }

    return null;
}

function backup_format_bytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1024 * 1024) {
        return number_format($bytes / 1024, 1, ',', '.') . ' KB';
    }
    if ($bytes < 1024 * 1024 * 1024) {
        return number_format($bytes / (1024 * 1024), 1, ',', '.') . ' MB';
    }

    return number_format($bytes / (1024 * 1024 * 1024), 2, ',', '.') . ' GB';
}
