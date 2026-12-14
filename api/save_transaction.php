<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

require_login(true);

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Metode request tidak diizinkan.']);
    exit;
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw ?: '', true);
if (!is_array($payload)) {
    $payload = $_POST;
}

$csrf = (string) ($payload['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!verify_csrf($csrf)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Token keamanan tidak valid. Silakan muat ulang halaman.']);
    exit;
}

$itemsInput = $payload['items'] ?? [];
$uangBayarRaw = $payload['uang_bayar'] ?? null;

if (!is_array($itemsInput) || count($itemsInput) === 0) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Keranjang belanja masih kosong.']);
    exit;
}

if (!is_numeric($uangBayarRaw) || (float) $uangBayarRaw < 0) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Nominal uang pembayaran tidak valid.']);
    exit;
}

$uangBayar = round((float) $uangBayarRaw, 2);

// Gabungkan item duplikat jika ada product_id yang sama
$groupedQuantities = [];
foreach ($itemsInput as $item) {
    $productId = (int) ($item['product_id'] ?? 0);
    $qty = (int) ($item['jumlah'] ?? 0);
    if ($productId <= 0 || $qty <= 0) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Data produk atau jumlah barang tidak valid.']);
        exit;
    }
    $groupedQuantities[$productId] = ($groupedQuantities[$productId] ?? 0) + $qty;
}

$pdo = get_db();
$user = current_user();
$userId = (int) $user['id'];

try {
    $pdo->beginTransaction();

    $selectProduct = $pdo->prepare(
        'SELECT id, kode_barang, nama_produk, harga, stok
         FROM products
         WHERE id = :id
         FOR UPDATE'
    );

    $resolvedItems = [];
    $totalBelanja = 0.0;

    foreach ($groupedQuantities as $productId => $qty) {
        $selectProduct->execute(['id' => $productId]);
        $product = $selectProduct->fetch();

        if (!$product) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Produk dengan ID ' . $productId . ' tidak ditemukan.']);
            exit;
        }

        if ((int) $product['stok'] < $qty) {
            $pdo->rollBack();
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => 'Stok "' . $product['nama_produk'] . '" tidak mencukupi (tersisa ' . (int) $product['stok'] . ').',
            ]);
            exit;
        }

        $hargaSatuan = (float) $product['harga'];
        $subtotal = round($hargaSatuan * $qty, 2);
        $totalBelanja += $subtotal;

        $resolvedItems[] = [
            'product_id'  => (int) $product['id'],
            'kode_barang' => $product['kode_barang'],
            'nama_produk' => $product['nama_produk'],
            'harga_satuan'=> $hargaSatuan,
            'jumlah'      => $qty,
            'subtotal'    => $subtotal,
        ];
    }

    $totalBelanja = round($totalBelanja, 2);

    if ($uangBayar < $totalBelanja) {
        $pdo->rollBack();
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'message' => 'Uang pembayaran kurang dari total belanja (' . format_rupiah($totalBelanja) . ').',
        ]);
        exit;
    }

    $kembalian = round($uangBayar - $totalBelanja, 2);
    $kodeTransaksi = 'TRX-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(2)));
    $tanggalTransaksi = date('Y-m-d H:i:s');

    $insertTrx = $pdo->prepare(
        'INSERT INTO transactions (kode_transaksi, user_id, tanggal_transaksi, total_belanja, uang_bayar, kembalian)
         VALUES (:kode_transaksi, :user_id, :tanggal_transaksi, :total_belanja, :uang_bayar, :kembalian)'
    );
    $insertTrx->execute([
        'kode_transaksi'    => $kodeTransaksi,
        'user_id'           => $userId,
        'tanggal_transaksi' => $tanggalTransaksi,
        'total_belanja'     => $totalBelanja,
        'uang_bayar'        => $uangBayar,
        'kembalian'         => $kembalian,
    ]);

    $transactionId = (int) $pdo->lastInsertId();

    $insertDetail = $pdo->prepare(
        'INSERT INTO transaction_details (transaction_id, product_id, kode_barang, nama_produk, harga_satuan, jumlah, subtotal)
         VALUES (:transaction_id, :product_id, :kode_barang, :nama_produk, :harga_satuan, :jumlah, :subtotal)'
    );

    $updateStock = $pdo->prepare(
        'UPDATE products SET stok = stok - :qty WHERE id = :id'
    );

    foreach ($resolvedItems as $item) {
        $insertDetail->execute([
            'transaction_id' => $transactionId,
            'product_id'     => $item['product_id'],
            'kode_barang'    => $item['kode_barang'],
            'nama_produk'    => $item['nama_produk'],
            'harga_satuan'   => $item['harga_satuan'],
            'jumlah'         => $item['jumlah'],
            'subtotal'       => $item['subtotal'],
        ]);

        $updateStock->execute([
            'qty' => $item['jumlah'],
            'id'  => $item['product_id'],
        ]);
    }

    $pdo->commit();

    echo json_encode([
        'success'     => true,
        'message'     => 'Transaksi berhasil disimpan.',
        'transaction' => [
            'id'                => $transactionId,
            'kode_transaksi'    => $kodeTransaksi,
            'tanggal_transaksi' => format_tanggal($tanggalTransaksi),
            'kasir'             => $user['nama_lengkap'],
            'total_belanja'     => $totalBelanja,
            'uang_bayar'        => $uangBayar,
            'kembalian'         => $kembalian,
            'items'             => $resolvedItems,
        ],
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal menyimpan transaksi ke database.']);
}
