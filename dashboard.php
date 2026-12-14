<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

require_login();

$pdo = get_db();

$totalProduk = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();

$todayStmt = $pdo->query(
    'SELECT COUNT(*) AS total_transaksi, COALESCE(SUM(total_belanja), 0) AS total_pendapatan
     FROM transactions
     WHERE DATE(tanggal_transaksi) = CURDATE()'
);
$todayStats = $todayStmt->fetch() ?: ['total_transaksi' => 0, 'total_pendapatan' => 0];
$totalTransaksiHariIni = (int) $todayStats['total_transaksi'];
$totalPendapatanHariIni = (float) $todayStats['total_pendapatan'];

$recentTransactions = $pdo->query(
    'SELECT t.id, t.kode_transaksi, t.tanggal_transaksi, t.total_belanja, u.nama_lengkap
     FROM transactions t
     JOIN users u ON u.id = t.user_id
     ORDER BY t.tanggal_transaksi DESC, t.id DESC
     LIMIT 5'
)->fetchAll();

$lowStockProducts = $pdo->query(
    'SELECT id, kode_barang, nama_produk, stok, harga
     FROM products
     WHERE stok <= 10
     ORDER BY stok ASC, nama_produk ASC
     LIMIT 6'
)->fetchAll();

$pageTitle = 'Dashboard';
$activePage = 'dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<div class="summary-grid">
  <div class="summary-box blue">
    <div class="summary-label">Jumlah Produk</div>
    <div class="summary-number"><?= number_format($totalProduk, 0, ',', '.') ?></div>
    <div class="summary-note">Total barang terdaftar</div>
  </div>

  <div class="summary-box">
    <div class="summary-label">Total Transaksi Hari Ini</div>
    <div class="summary-number"><?= number_format($totalTransaksiHariIni, 0, ',', '.') ?></div>
    <div class="summary-note">Transaksi tanggal <?= e(date('d M Y')) ?></div>
  </div>

  <div class="summary-box green">
    <div class="summary-label">Total Pendapatan Hari Ini</div>
    <div class="summary-number"><?= e(format_rupiah($totalPendapatanHariIni)) ?></div>
    <div class="summary-note">Pendapatan kotor hari ini</div>
  </div>
</div>

<div class="two-col">
  <div class="box">
    <div class="box-header">
      <h2 class="box-title">Transaksi Terbaru</h2>
      <a href="transaksi.php" class="btn btn-primary btn-sm">+ Transaksi Baru</a>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Kode</th>
            <th>Tanggal</th>
            <th>Kasir</th>
            <th class="text-right">Total</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$recentTransactions): ?>
            <tr>
              <td colspan="4" class="text-center text-muted">Belum ada transaksi.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($recentTransactions as $trx): ?>
              <tr>
                <td><a href="riwayat.php?detail_id=<?= (int) $trx['id'] ?>"><strong><?= e($trx['kode_transaksi']) ?></strong></a></td>
                <td><?= e(format_tanggal($trx['tanggal_transaksi'])) ?></td>
                <td><?= e($trx['nama_lengkap']) ?></td>
                <td class="text-right fw-bold"><?= e(format_rupiah($trx['total_belanja'])) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="box">
    <div class="box-header">
      <h2 class="box-title">Stok Menipis (&le; 10)</h2>
      <a href="products.php" class="btn btn-default btn-sm">Lihat Semua Produk</a>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Kode</th>
            <th>Nama Produk</th>
            <th class="text-right">Harga</th>
            <th class="text-center">Stok</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$lowStockProducts): ?>
            <tr>
              <td colspan="4" class="text-center text-muted">Semua stok produk aman.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($lowStockProducts as $item): ?>
              <tr>
                <td><?= e($item['kode_barang']) ?></td>
                <td><?= e($item['nama_produk']) ?></td>
                <td class="text-right"><?= e(format_rupiah($item['harga'])) ?></td>
                <td class="text-center">
                  <?php if ((int) $item['stok'] === 0): ?>
                    <span class="stok-habis">Habis</span>
                  <?php else: ?>
                    <span class="stok-tipis"><?= (int) $item['stok'] ?></span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
