<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json; charset=utf-8');

function respond_to_print_request(int $status, array $response): never
{
    http_response_code($status);
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond_to_print_request(405, ['success' => false, 'message' => 'Metode tidak diizinkan.']);
}

verify_csrf();
$idsValue = $_POST['ids'] ?? '';
if (!is_string($idsValue) || $idsValue === '') {
    respond_to_print_request(422, ['success' => false, 'message' => 'Daftar barang tidak valid.']);
}

$ids = array_values(array_unique(array_filter(
    array_map('intval', explode(',', $idsValue)),
    static fn (int $id): bool => $id > 0
)));
if ($ids === [] || count($ids) > 200) {
    respond_to_print_request(422, ['success' => false, 'message' => 'Daftar barang tidak valid.']);
}

$placeholders = implode(',', array_fill(0, count($ids), '?'));
$statement = $pdo->prepare(
    "SELECT b.id_barang, b.kode_barang, COUNT(u.id_unit) AS jumlah_unit
     FROM barang b
     LEFT JOIN barang_unit u ON u.id_barang = b.id_barang AND u.status <> 'nonaktif'
     WHERE b.id_barang IN ($placeholders)
     GROUP BY b.id_barang, b.kode_barang
     ORDER BY b.nama_barang"
);
$statement->execute($ids);
$items = $statement->fetchAll();
if (count($items) !== count($ids)) {
    respond_to_print_request(404, ['success' => false, 'message' => 'Barang yang dipilih tidak ditemukan.']);
}

$labelCount = array_sum(array_map(static fn (array $item): int => (int) $item['jumlah_unit'], $items));
if ($labelCount <= 0) {
    respond_to_print_request(422, ['success' => false, 'message' => 'Tidak ada stok untuk dicetak.']);
}

$codes = implode(', ', array_column($items, 'kode_barang'));
log_activity(
    $pdo,
    (int) $_SESSION['admin']['id_user'],
    'CETAK BARCODE',
    "Mencetak {$labelCount} label CODE128 untuk kode barang: {$codes}."
);

respond_to_print_request(200, ['success' => true]);
