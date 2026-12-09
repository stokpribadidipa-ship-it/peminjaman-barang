<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    if (!isset($_POST['csrf_token']) || !hash_equals((string) ($_SESSION['csrf_token'] ?? ''), (string) $_POST['csrf_token'])) {
        http_response_code(403);
        exit('Permintaan tidak valid.');
    }
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function dashboard_url_for_role(string $role): string
{
    return match ($role) {
        'admin' => '/peminjaman_barang/admin/dashboard.php',
        'petugas' => '/peminjaman_barang/petugas/dashboard.php',
        'peminjam' => '/peminjaman_barang/peminjam/dashboard.php',
        default => '/peminjaman_barang/login.php',
    };
}

function wib_date_label(DateTimeInterface $date): string
{
    $days = [
        'Sunday' => 'Minggu',
        'Monday' => 'Senin',
        'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday' => 'Kamis',
        'Friday' => 'Jumat',
        'Saturday' => 'Sabtu',
    ];
    $months = [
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

    return $days[$date->format('l')] . ', '
        . $date->format('j') . ' '
        . $months[(int) $date->format('n')] . ' '
        . $date->format('Y');
}

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }
    $value = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $value;
}

function log_activity(PDO $pdo, ?int $idUser, string $activity, string $description): void
{
    $stmt = $pdo->prepare('INSERT INTO log_aktivitas (id_user, aktivitas, keterangan) VALUES (?, ?, ?)');
    $stmt->execute([$idUser, $activity, $description]);
}

function pagination(string $search, int $total, int $page, int $perPage, string $extra = ''): array
{
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($page, $totalPages));
    $offset = ($page - 1) * $perPage;
    return [$page, $totalPages, $offset];
}

function rupiah(float|int|string $value): string
{
    if (!is_numeric($value)) {
        throw new InvalidArgumentException('Nilai rupiah harus berupa angka.');
    }
    return 'Rp ' . number_format((float) $value, 0, ',', '.');
}

function is_valid_phone_number(string $number): bool
{
    return preg_match('/\A[0-9]{10,13}\z/', $number) === 1;
}

function save_barang_image(array $file): ?string
{
    if (!isset($file['error']) || is_array($file['error'])) {
        throw new InvalidArgumentException('Data gambar tidak valid.');
    }

    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Gambar gagal diunggah. Silakan coba kembali.');
    }

    $fileSize = $file['size'] ?? 0;
    if (!is_int($fileSize) || $fileSize <= 0 || $fileSize > 2 * 1024 * 1024) {
        throw new InvalidArgumentException('Ukuran gambar maksimal 2 MB.');
    }

    $temporaryPath = (string) ($file['tmp_name'] ?? '');
    if ($temporaryPath === '' || !is_uploaded_file($temporaryPath)) {
        throw new InvalidArgumentException('File gambar yang diunggah tidak valid.');
    }

    $originalName = $file['name'] ?? null;
    if (!is_string($originalName)) {
        throw new InvalidArgumentException('Nama file gambar tidak valid.');
    }

    $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
    $allowedTypes = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
    ];
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $imageInfo = @getimagesize($temporaryPath);

    if (
        !isset($allowedTypes[$mimeType])
        || !in_array($extension, $allowedTypes[$mimeType], true)
        || !is_array($imageInfo)
        || ($imageInfo['mime'] ?? '') !== $mimeType
    ) {
        throw new InvalidArgumentException('Format gambar harus JPG, PNG, atau WEBP.');
    }

    $uploadDirectory = dirname(__DIR__) . '/assets/uploads/barang';
    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
        throw new RuntimeException('Folder penyimpanan gambar tidak dapat dibuat.');
    }

    $storedExtension = $mimeType === 'image/jpeg' ? 'jpg' : $extension;
    $filename = bin2hex(random_bytes(16)) . '.' . $storedExtension;
    if (!move_uploaded_file($temporaryPath, $uploadDirectory . '/' . $filename)) {
        throw new RuntimeException('Gambar gagal disimpan.');
    }

    return 'assets/uploads/barang/' . $filename;
}

function barang_image_url(?string $imagePath): string
{
    $fallbackUrl = '/peminjaman_barang/assets/images/no-image.svg';
    $relativeDirectory = 'assets/uploads/barang/';
    if ($imagePath === null || !str_starts_with($imagePath, $relativeDirectory)) {
        return $fallbackUrl;
    }

    $filename = substr($imagePath, strlen($relativeDirectory));
    if (!preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/i', $filename)) {
        return $fallbackUrl;
    }

    $fullPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . $relativeDirectory . $filename;
    if (!is_file($fullPath)) {
        return $fallbackUrl;
    }

    return '/peminjaman_barang/' . $relativeDirectory . $filename;
}

function delete_barang_image(?string $imagePath): bool
{
    $relativeDirectory = 'assets/uploads/barang/';
    if ($imagePath === null || !str_starts_with($imagePath, $relativeDirectory)) {
        return true;
    }

    $filename = substr($imagePath, strlen($relativeDirectory));
    if (!preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/i', $filename)) {
        return false;
    }

    $fullPath = dirname(__DIR__) . '/' . $relativeDirectory . $filename;
    return !is_file($fullPath) || unlink($fullPath);
}

function save_profile_image(array $file): ?string
{
    if (!isset($file['error']) || is_array($file['error'])) {
        throw new InvalidArgumentException('Data foto profil tidak valid.');
    }

    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Foto profil gagal diunggah. Silakan coba kembali.');
    }

    $fileSize = $file['size'] ?? 0;
    $temporaryPath = (string) ($file['tmp_name'] ?? '');
    $originalName = $file['name'] ?? null;
    if (!is_int($fileSize) || $fileSize <= 0 || $fileSize > 2 * 1024 * 1024) {
        throw new InvalidArgumentException('Ukuran foto profil maksimal 2 MB.');
    }
    if ($temporaryPath === '' || !is_uploaded_file($temporaryPath) || !is_string($originalName)) {
        throw new InvalidArgumentException('File foto profil tidak valid.');
    }

    $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
    $allowedTypes = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
    ];
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $imageInfo = @getimagesize($temporaryPath);
    if (
        !isset($allowedTypes[$mimeType])
        || !in_array($extension, $allowedTypes[$mimeType], true)
        || !is_array($imageInfo)
        || ($imageInfo['mime'] ?? '') !== $mimeType
    ) {
        throw new InvalidArgumentException('Format foto harus JPG, JPEG, PNG, atau WEBP.');
    }

    $uploadDirectory = dirname(__DIR__) . '/assets/uploads/profil';
    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
        throw new RuntimeException('Folder penyimpanan foto profil tidak dapat dibuat.');
    }

    $storedExtension = $mimeType === 'image/jpeg' ? 'jpg' : $extension;
    $filename = bin2hex(random_bytes(16)) . '.' . $storedExtension;
    if (!move_uploaded_file($temporaryPath, $uploadDirectory . '/' . $filename)) {
        throw new RuntimeException('Foto profil gagal disimpan.');
    }

    return 'assets/uploads/profil/' . $filename;
}

function profile_image_url(?string $imagePath): ?string
{
    $relativeDirectory = 'assets/uploads/profil/';
    if ($imagePath === null || !str_starts_with($imagePath, $relativeDirectory)) {
        return null;
    }

    $filename = substr($imagePath, strlen($relativeDirectory));
    if (!preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/i', $filename)) {
        return null;
    }

    $fullPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . $relativeDirectory . $filename;
    if (!is_file($fullPath)) {
        return null;
    }

    return '/peminjaman_barang/' . $relativeDirectory . $filename;
}

function delete_profile_image(?string $imagePath): bool
{
    $relativeDirectory = 'assets/uploads/profil/';
    if ($imagePath === null || !str_starts_with($imagePath, $relativeDirectory)) {
        return true;
    }

    $filename = substr($imagePath, strlen($relativeDirectory));
    if (!preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/i', $filename)) {
        return false;
    }

    $fullPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . $relativeDirectory . $filename;
    return !is_file($fullPath) || unlink($fullPath);
}

function generate_transaction_code(PDO $pdo, string $transactionType): string
{
    $targets = [
        'peminjaman' => ['prefix' => 'PJM-', 'table' => 'peminjaman'],
        'pengembalian' => ['prefix' => 'KMB-', 'table' => 'pengembalian'],
    ];
    if (!isset($targets[$transactionType])) {
        throw new InvalidArgumentException('Jenis transaksi untuk kode tidak valid.');
    }

    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $checkStatement = $pdo->prepare(
        'SELECT 1 FROM `' . $targets[$transactionType]['table']
            . '` WHERE kode_transaksi = ? LIMIT 1'
    );
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $suffix = '';
        for ($position = 0; $position < 8; $position++) {
            $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $code = $targets[$transactionType]['prefix'] . $suffix;
        $checkStatement->execute([$code]);
        if ($checkStatement->fetchColumn() === false) {
            return $code;
        }
    }

    throw new RuntimeException('Kode transaksi unik tidak dapat dibuat.');
}

function sync_barang_units(PDO $pdo, int $idBarang): void
{
    $itemStatement = $pdo->prepare(
        'SELECT kode_barang, stok FROM barang WHERE id_barang = ? FOR UPDATE'
    );
    $itemStatement->execute([$idBarang]);
    $item = $itemStatement->fetch();
    if (!$item) {
        throw new RuntimeException('Barang untuk sinkronisasi unit tidak ditemukan.');
    }

    $unitStatement = $pdo->prepare(
        "SELECT
            COALESCE(SUM(status = 'tersedia'), 0) AS tersedia,
            COALESCE(SUM(status = 'menunggu'), 0) AS menunggu,
            COALESCE(MAX(nomor_unit), 0) AS nomor_terakhir
         FROM barang_unit
         WHERE id_barang = ?"
    );
    $unitStatement->execute([$idBarang]);
    $units = $unitStatement->fetch();
    $waiting = (int) $units['menunggu'];
    $targetAvailable = (int) $item['stok'] - $waiting;
    if ($targetAvailable < 0) {
        throw new RuntimeException('Stok tidak dapat lebih kecil daripada jumlah unit yang sudah diajukan.');
    }

    $available = (int) $units['tersedia'];
    if ($available > $targetAvailable) {
        $retireCount = $available - $targetAvailable;
        $retireStatement = $pdo->prepare(
            "SELECT id_unit FROM barang_unit
             WHERE id_barang = ? AND status = 'tersedia'
             ORDER BY nomor_unit DESC
             LIMIT ?"
        );
        $retireStatement->bindValue(1, $idBarang, PDO::PARAM_INT);
        $retireStatement->bindValue(2, $retireCount, PDO::PARAM_INT);
        $retireStatement->execute();
        $unitIds = $retireStatement->fetchAll(PDO::FETCH_COLUMN);
        $update = $pdo->prepare(
            "UPDATE barang_unit SET status = 'nonaktif'
             WHERE id_unit = ? AND status = 'tersedia'"
        );
        foreach ($unitIds as $unitId) {
            $update->execute([(int) $unitId]);
        }
        $available -= count($unitIds);
    }

    if ($available < $targetAvailable) {
        $restoreCount = min(
            $targetAvailable - $available,
            (int) $pdo->query(
                'SELECT COUNT(*) FROM barang_unit WHERE id_barang = ' . (int) $idBarang . " AND status = 'nonaktif'"
            )->fetchColumn()
        );
        if ($restoreCount > 0) {
            $restoreStatement = $pdo->prepare(
                "SELECT id_unit FROM barang_unit
                 WHERE id_barang = ? AND status = 'nonaktif'
                 ORDER BY nomor_unit
                 LIMIT ?"
            );
            $restoreStatement->bindValue(1, $idBarang, PDO::PARAM_INT);
            $restoreStatement->bindValue(2, $restoreCount, PDO::PARAM_INT);
            $restoreStatement->execute();
            $unitIds = $restoreStatement->fetchAll(PDO::FETCH_COLUMN);
            $update = $pdo->prepare(
                "UPDATE barang_unit SET status = 'tersedia'
                 WHERE id_unit = ? AND status = 'nonaktif'"
            );
            foreach ($unitIds as $unitId) {
                $update->execute([(int) $unitId]);
            }
            $available += count($unitIds);
        }

        $insert = $pdo->prepare(
            "INSERT INTO barang_unit (id_barang, nomor_unit, kode_unit, status)
             VALUES (?, ?, ?, 'tersedia')"
        );
        $nextNumber = (int) $units['nomor_terakhir'];
        while ($available < $targetAvailable) {
            $nextNumber++;
            $insert->execute([
                $idBarang,
                $nextNumber,
                (string) $item['kode_barang'] . str_pad((string) $nextNumber, 2, '0', STR_PAD_LEFT),
            ]);
            $available++;
        }
    }

}
