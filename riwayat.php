<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

require_login();

$pdo = get_db();

$tanggalDari = trim((string) ($_GET['dari'] ?? ''));
$tanggalSampai = trim((string) ($_GET['sampai'] ?? ''));
$searchKode = trim((string) ($_GET['q'] ?? ''));
$detailId = (int) ($_GET['detail_id'] ?? 0);

$where = [];
$params = [];

if ($tanggalDari !== '') {
    $where[] = 'DATE(t.tanggal_transaksi) >= :dari';
    $params['dari'] = $tanggalDari;
}
if ($tanggalSampai !== '') {
    $where[] = 'DATE(t.tanggal_transaksi) <= :sampai';
    $params['sampai'] = $tanggalSampai;
}
if ($searchKode !== '') {
    $where[] = 't.kode_transaksi LIKE :kode';
    $params['kode'] = '%' . $searchKode . '%';
}

$sql = 'SELECT t.id, t.kode_transaksi, t.tanggal_transaksi, t.total_belanja, t.uang_bayar, t.kembalian,
               u.nama_lengkap AS kasir,
               (SELECT COALESCE(SUM(td.jumlah), 0) FROM transaction_details td WHERE td.transaction_id = t.id) AS total_item
        FROM transactions t
        JOIN users u ON u.id = t.user_id';

if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY t.tanggal_transaksi DESC, t.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$transactions = $stmt->fetchAll();

$totalOmzetFilter = 0.0;
foreach ($transactions as $row) {
    $totalOmzetFilter += (float) $row['total_belanja'];
}

$selectedTransaction = null;
$selectedItems = [];
if ($detailId > 0) {
    $trxStmt = $pdo->prepare(
        'SELECT t.id, t.kode_transaksi, t.tanggal_transaksi, t.total_belanja, t.uang_bayar, t.kembalian, u.nama_lengkap AS kasir
         FROM transactions t
         JOIN users u ON u.id = t.user_id
         WHERE t.id = :id LIMIT 1'
    );
    $trxStmt->execute(['id' => $detailId]);
    $selectedTransaction = $trxStmt->fetch() ?: null;

    if ($selectedTransaction) {
        $detStmt = $pdo->prepare(
            'SELECT kode_barang, nama_produk, harga_satuan, jumlah, subtotal
             FROM transaction_details
             WHERE transaction_id = :transaction_id
             ORDER BY id ASC'
        );
        $detStmt->execute(['transaction_id' => $detailId]);
        $selectedItems = $detStmt->fetchAll();
    }
}

$pageTitle = 'Riwayat Penjualan';
$activePage = 'riwayat';
require_once __DIR__ . '/includes/header.php';
?>

<div class="box">
  <div class="box-header">
    <form method="GET" action="riwayat.php" class="filter-bar">
      <input
        type="text"
        name="q"
        class="form-control"
        style="width: 195px;"
        placeholder="Cari kode transaksi..."
        value="<?= e($searchKode) ?>"
      >
      <input
        type="date"
        name="dari"
        class="form-control"
        style="width: 150px;"
        value="<?= e($tanggalDari) ?>"
        title="Dari tanggal"
      >
      <span class="text-muted">s/d</span>
      <input
        type="date"
        name="sampai"
        class="form-control"
        style="width: 150px;"
        value="<?= e($tanggalSampai) ?>"
        title="Sampai tanggal"
      >
      <button type="submit" class="btn btn-default">Filter</button>
      <?php if ($searchKode !== '' || $tanggalDari !== '' || $tanggalSampai !== ''): ?>
        <a href="riwayat.php" class="btn btn-default">Reset</a>
      <?php endif; ?>
    </form>

    <a href="transaksi.php" class="btn btn-primary">+ Transaksi Baru</a>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th style="width: 55px;">No</th>
          <th>Kode Transaksi</th>
          <th>Tanggal Transaksi</th>
          <th>Kasir</th>
          <th class="text-center">Item</th>
          <th class="text-right">Total Belanja</th>
          <th class="text-right">Bayar</th>
          <th class="text-right">Kembalian</th>
          <th class="text-right" style="width: 110px;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$transactions): ?>
          <tr>
            <td colspan="9" class="text-center text-muted" style="padding: 24px 12px;">
              Belum ada riwayat transaksi.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($transactions as $index => $trx): ?>
            <tr>
              <td><?= $index + 1 ?></td>
              <td><strong><?= e($trx['kode_transaksi']) ?></strong></td>
              <td><?= e(format_tanggal($trx['tanggal_transaksi'])) ?></td>
              <td><?= e($trx['kasir']) ?></td>
              <td class="text-center"><?= (int) $trx['total_item'] ?></td>
              <td class="text-right fw-bold"><?= e(format_rupiah($trx['total_belanja'])) ?></td>
              <td class="text-right"><?= e(format_rupiah($trx['uang_bayar'])) ?></td>
              <td class="text-right"><?= e(format_rupiah($trx['kembalian'])) ?></td>
              <td class="text-right">
                <button
                  type="button"
                  class="btn btn-default btn-sm"
                  onclick="viewDetail(<?= (int) $trx['id'] ?>)"
                >
                  Detail
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <?php if ($transactions): ?>
        <tfoot>
          <tr style="background-color: #f8f9fb; font-weight: bold;">
            <td colspan="5">Total (<?= count($transactions) ?> transaksi)</td>
            <td class="text-right"><?= e(format_rupiah($totalOmzetFilter)) ?></td>
            <td colspan="3"></td>
          </tr>
        </tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>

<!-- Modal Detail Barang Transaksi -->
<div class="modal-backdrop <?= $selectedTransaction ? 'open' : '' ?>" id="detailModal">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title">Detail Transaksi</h3>
      <button type="button" class="modal-close" onclick="closeDetailModal()">&times;</button>
    </div>

    <div class="modal-body" id="detailModalBody">
      <?php if ($selectedTransaction): ?>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; margin-bottom: 14px; padding: 10px 12px; background: #f8f9fb; border: 1px solid #e3e7ec; border-radius: 4px; font-size: 13px;">
          <div><span class="text-muted">Kode:</span> <strong><?= e($selectedTransaction['kode_transaksi']) ?></strong></div>
          <div><span class="text-muted">Tanggal:</span> <strong><?= e(format_tanggal($selectedTransaction['tanggal_transaksi'])) ?></strong></div>
          <div><span class="text-muted">Kasir:</span> <strong><?= e($selectedTransaction['kasir']) ?></strong></div>
          <div><span class="text-muted">Total:</span> <strong><?= e(format_rupiah($selectedTransaction['total_belanja'])) ?></strong></div>
        </div>

        <table>
          <thead>
            <tr>
              <th>Kode</th>
              <th>Nama Barang</th>
              <th class="text-right">Harga</th>
              <th class="text-center">Qty</th>
              <th class="text-right">Subtotal</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($selectedItems as $item): ?>
              <tr>
                <td><?= e($item['kode_barang']) ?></td>
                <td><?= e($item['nama_produk']) ?></td>
                <td class="text-right"><?= e(format_rupiah($item['harga_satuan'])) ?></td>
                <td class="text-center"><?= (int) $item['jumlah'] ?></td>
                <td class="text-right fw-bold"><?= e(format_rupiah($item['subtotal'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>

        <div style="margin-top: 12px; padding-top: 10px; border-top: 1px dashed #ccc; font-size: 14px;">
          <div style="display:flex; justify-content:space-between; margin-bottom:4px;"><span>Total Belanja</span><strong><?= e(format_rupiah($selectedTransaction['total_belanja'])) ?></strong></div>
          <div style="display:flex; justify-content:space-between; margin-bottom:4px;"><span>Uang Bayar</span><span><?= e(format_rupiah($selectedTransaction['uang_bayar'])) ?></span></div>
          <div style="display:flex; justify-content:space-between; font-weight:bold; color: #1e8449;"><span>Kembalian</span><span><?= e(format_rupiah($selectedTransaction['kembalian'])) ?></span></div>
        </div>
      <?php endif; ?>
    </div>

    <div class="modal-footer no-print">
      <button type="button" class="btn btn-default" onclick="window.print()">Cetak</button>
      <button type="button" class="btn btn-primary" onclick="closeDetailModal()">Tutup</button>
    </div>
  </div>
</div>

<script>
function closeDetailModal() {
  closeModal('detailModal');
  if (window.location.search.includes('detail_id=')) {
    const url = new URL(window.location.href);
    url.searchParams.delete('detail_id');
    window.history.replaceState({}, '', url.toString());
  }
}

async function viewDetail(id) {
  const body = document.getElementById('detailModalBody');
  body.innerHTML = '<p class="text-muted">Memuat detail transaksi...</p>';
  openModal('detailModal');

  try {
    const res = await fetch(`api/transaction_detail.php?id=${encodeURIComponent(id)}`);
    const data = await res.json();
    if (!res.ok || !data.success) {
      body.innerHTML = `<div class="alert alert-danger">${escapeHtml(data.message || 'Gagal memuat detail.')}</div>`;
      return;
    }

    const trx = data.transaction;
    const rows = trx.items.map(item => `
      <tr>
        <td>${escapeHtml(item.kode_barang)}</td>
        <td>${escapeHtml(item.nama_produk)}</td>
        <td class="text-right">${formatRupiah(item.harga_satuan)}</td>
        <td class="text-center">${Number(item.jumlah)}</td>
        <td class="text-right fw-bold">${formatRupiah(item.subtotal)}</td>
      </tr>
    `).join('');

    body.innerHTML = `
      <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; margin-bottom: 14px; padding: 10px 12px; background: #f8f9fb; border: 1px solid #e3e7ec; border-radius: 4px; font-size: 13px;">
        <div><span class="text-muted">Kode:</span> <strong>${escapeHtml(trx.kode_transaksi)}</strong></div>
        <div><span class="text-muted">Tanggal:</span> <strong>${escapeHtml(trx.tanggal_formatted)}</strong></div>
        <div><span class="text-muted">Kasir:</span> <strong>${escapeHtml(trx.kasir)}</strong></div>
        <div><span class="text-muted">Total:</span> <strong>${formatRupiah(trx.total_belanja)}</strong></div>
      </div>

      <table>
        <thead>
          <tr>
            <th>Kode</th>
            <th>Nama Barang</th>
            <th class="text-right">Harga</th>
            <th class="text-center">Qty</th>
            <th class="text-right">Subtotal</th>
          </tr>
        </thead>
        <tbody>${rows}</tbody>
      </table>

      <div style="margin-top: 12px; padding-top: 10px; border-top: 1px dashed #ccc; font-size: 14px;">
        <div style="display:flex; justify-content:space-between; margin-bottom:4px;"><span>Total Belanja</span><strong>${formatRupiah(trx.total_belanja)}</strong></div>
        <div style="display:flex; justify-content:space-between; margin-bottom:4px;"><span>Uang Bayar</span><span>${formatRupiah(trx.uang_bayar)}</span></div>
        <div style="display:flex; justify-content:space-between; font-weight:bold; color: #1e8449;"><span>Kembalian</span><span>${formatRupiah(trx.kembalian)}</span></div>
      </div>
    `;
  } catch (err) {
    body.innerHTML = '<div class="alert alert-danger">Terjadi gangguan koneksi saat memuat detail.</div>';
  }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
