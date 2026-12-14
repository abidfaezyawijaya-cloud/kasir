<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

require_login(true);

header('Content-Type: application/json; charset=utf-8');

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'ID transaksi tidak valid.']);
    exit;
}

$pdo = get_db();

$stmt = $pdo->prepare(
    'SELECT t.id, t.kode_transaksi, t.tanggal_transaksi, t.total_belanja, t.uang_bayar, t.kembalian, u.nama_lengkap AS kasir
     FROM transactions t
     JOIN users u ON u.id = t.user_id
     WHERE t.id = :id
     LIMIT 1'
);
$stmt->execute(['id' => $id]);
$transaction = $stmt->fetch();

if (!$transaction) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Transaksi tidak ditemukan.']);
    exit;
}

$detailStmt = $pdo->prepare(
    'SELECT id, product_id, kode_barang, nama_produk, harga_satuan, jumlah, subtotal
     FROM transaction_details
     WHERE transaction_id = :transaction_id
     ORDER BY id ASC'
);
$detailStmt->execute(['transaction_id' => $id]);
$items = $detailStmt->fetchAll();

$transaction['tanggal_formatted'] = format_tanggal($transaction['tanggal_transaksi']);
$transaction['items'] = $items;

echo json_encode([
    'success'     => true,
    'transaction' => $transaction,
]);
