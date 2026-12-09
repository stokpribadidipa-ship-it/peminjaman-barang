<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/functions.php';

$requestedFile = $_GET['file'] ?? '';
$fileName = is_string($requestedFile) ? $requestedFile : '';
$path = backup_download_path($fileName);
if ($path === null) {
    http_response_code(404);
    exit('File backup tidak ditemukan.');
}

header('Content-Type: application/sql');
header('Content-Disposition: attachment; filename="' . basename($fileName) . '"');
header('Content-Length: ' . (string) filesize($path));
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
