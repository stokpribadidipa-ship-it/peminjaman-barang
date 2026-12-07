<?php
declare(strict_types=1);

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

function log_activity(PDO $pdo, int $idUser, string $activity, string $description): void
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

    if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
        throw new InvalidArgumentException('Ukuran gambar maksimal 2 MB.');
    }

    $temporaryPath = (string) ($file['tmp_name'] ?? '');
    if ($temporaryPath === '' || !is_uploaded_file($temporaryPath)) {
        throw new InvalidArgumentException('File gambar yang diunggah tidak valid.');
    }

    $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($allowedTypes[$mimeType]) || @getimagesize($temporaryPath) === false) {
        throw new InvalidArgumentException('Format gambar harus JPG, PNG, atau WEBP.');
    }

    $uploadDirectory = dirname(__DIR__) . '/assets/uploads/barang';
    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
        throw new RuntimeException('Folder penyimpanan gambar tidak dapat dibuat.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mimeType];
    if (!move_uploaded_file($temporaryPath, $uploadDirectory . '/' . $filename)) {
        throw new RuntimeException('Gambar gagal disimpan.');
    }

    return 'assets/uploads/barang/' . $filename;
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
