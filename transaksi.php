<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

require_login();

$pdo = get_db();
$products = $pdo->query(
    'SELECT id, kode_barang, nama_produk, harga, stok
     FROM products
     ORDER BY nama_produk ASC'
)->fetchAll();

$pageTitle = 'Transaksi Kasir';
$activePage = 'transaksi';
require_once __DIR__ . '/includes/header.php';
?>

<div class="pos-layout">
  <!-- Panel Kiri: Pilih Produk -->
  <div class="box">
    <div class="box-header">
      <h2 class="box-title">Daftar Produk</h2>
      <input
        type="text"
        id="productSearch"
        class="form-control"
        style="width: 240px;"
        placeholder="Cari kode / nama (Enter untuk tambah)..."
      >
    </div>

    <div class="box-body">
      <div class="pos-quick-form">
        <div>
          <label for="quickProductSelect" class="form-label">Pilih Produk</label>
          <select id="quickProductSelect" class="form-control">
            <option value="">-- Pilih Produk --</option>
            <?php foreach ($products as $p): ?>
              <option value="<?= (int) $p['id'] ?>" <?= (int) $p['stok'] <= 0 ? 'disabled' : '' ?>>
                <?= e($p['kode_barang']) ?> - <?= e($p['nama_produk']) ?> (<?= e(format_rupiah($p['harga'])) ?> | Stok: <?= (int) $p['stok'] ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label for="quickQty" class="form-label">Jumlah</label>
          <input type="number" id="quickQty" class="form-control" min="1" value="1">
        </div>
        <div>
          <button type="button" class="btn btn-primary" onclick="addFromSelect()">+ Tambah</button>
        </div>
      </div>

      <div class="pos-table-scroll">
        <table>
          <thead>
            <tr>
              <th>Kode</th>
              <th>Nama Produk</th>
              <th class="text-right">Harga</th>
              <th class="text-center">Stok</th>
              <th class="text-right">Aksi</th>
            </tr>
          </thead>
          <tbody id="productTableBody"></tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Panel Kanan: Keranjang & Pembayaran -->
  <div class="box">
    <div class="box-header">
      <h2 class="box-title">Keranjang Belanja</h2>
      <button type="button" class="btn btn-default btn-sm" onclick="clearCart()">Reset</button>
    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Produk</th>
            <th class="text-center" style="width: 115px;">Jumlah</th>
            <th class="text-right">Subtotal</th>
            <th style="width: 40px;"></th>
          </tr>
        </thead>
        <tbody id="cartBody">
          <tr>
            <td colspan="4" class="text-center text-muted" style="padding: 24px 12px;">
              Belum ada barang dipilih.
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="pos-footer">
      <div class="total-line">
        <span class="text-muted">Total Item</span>
        <strong id="totalItems">0 pcs</strong>
      </div>
      <div class="total-line grand">
        <span>Total Belanja</span>
        <span id="totalBelanja">Rp 0</span>
      </div>

      <div class="form-group">
        <label for="uangBayar" class="form-label">Uang Pembayaran (Rp)</label>
        <input
          type="number"
          id="uangBayar"
          class="form-control"
          min="0"
          step="100"
          placeholder="Masukkan nominal bayar"
        >
        <div style="margin-top: 6px;">
          <button type="button" class="btn btn-default btn-sm" onclick="setExactCash()">Uang Pas</button>
        </div>
      </div>

      <div class="kembalian-line" id="kembalianBox">
        <span id="kembalianLabel">Kembalian</span>
        <span id="kembalianValue">Rp 0</span>
      </div>

      <div id="posError" class="alert alert-danger" style="display: none; margin-bottom: 12px;"></div>

      <button type="button" class="btn btn-success btn-block" id="btnSimpanTransaksi" onclick="submitTransaction()" disabled>
        Simpan Transaksi
      </button>
    </div>
  </div>
</div>

<!-- Modal Struk Transaksi Berhasil -->
<div class="modal-backdrop" id="receiptModal">
  <div class="modal" style="max-width: 450px;">
    <div class="modal-header">
      <h3 class="modal-title">Struk Pembayaran</h3>
      <button type="button" class="modal-close" onclick="closeModal('receiptModal')">&times;</button>
    </div>
    <div class="modal-body" id="receiptContent"></div>
    <div class="modal-footer no-print">
      <button type="button" class="btn btn-default" onclick="window.print()">Cetak Struk</button>
      <a href="riwayat.php" class="btn btn-default">Riwayat Penjualan</a>
      <button type="button" class="btn btn-primary" onclick="closeModal('receiptModal')">Tutup</button>
    </div>
  </div>
</div>

<script>
const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
let productsData = <?= json_encode(array_map(static function ($p) {
    return [
        'id'          => (int) $p['id'],
        'kode_barang' => $p['kode_barang'],
        'nama_produk' => $p['nama_produk'],
        'harga'       => (float) $p['harga'],
        'stok'        => (int) $p['stok'],
    ];
}, $products), JSON_UNESCAPED_UNICODE) ?>;

let cart = [];

function getProductById(id) {
  return productsData.find(p => p.id === Number(id));
}

function renderProducts(filterText = '') {
  const tbody = document.getElementById('productTableBody');
  const q = filterText.trim().toLowerCase();
  const filtered = productsData.filter(p =>
    p.nama_produk.toLowerCase().includes(q) || p.kode_barang.toLowerCase().includes(q)
  );

  if (filtered.length === 0) {
    tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted">Produk tidak ditemukan.</td></tr>';
    return;
  }

  tbody.innerHTML = filtered.map(p => {
    const disabled = p.stok <= 0 ? 'disabled' : '';
    const stokHtml = p.stok <= 0
      ? '<span class="stok-habis">Habis</span>'
      : (p.stok <= 10 ? `<span class="stok-tipis">${p.stok}</span>` : `<span class="stok-aman">${p.stok}</span>`);

    return `
      <tr>
        <td>${escapeHtml(p.kode_barang)}</td>
        <td class="fw-bold">${escapeHtml(p.nama_produk)}</td>
        <td class="text-right">${formatRupiah(p.harga)}</td>
        <td class="text-center">${stokHtml}</td>
        <td class="text-right">
          <button type="button" class="btn btn-primary btn-sm" ${disabled} onclick="addToCart(${p.id}, 1)">Pilih</button>
        </td>
      </tr>
    `;
  }).join('');
}

function refreshSelectOptions(resetSelection = false) {
  const select = document.getElementById('quickProductSelect');
  const currentVal = resetSelection ? '' : select.value;
  select.innerHTML = '<option value="">-- Pilih Produk --</option>' + productsData.map(p => {
    const disabled = p.stok <= 0 ? 'disabled' : '';
    return `<option value="${p.id}" ${disabled}>${escapeHtml(p.kode_barang)} - ${escapeHtml(p.nama_produk)} (${formatRupiah(p.harga)} | Stok: ${p.stok})</option>`;
  }).join('');
  select.value = currentVal;
}

function addFromSelect() {
  const select = document.getElementById('quickProductSelect');
  const qtyInput = document.getElementById('quickQty');
  const productId = Number(select.value);
  const qty = parseInt(qtyInput.value, 10) || 1;
  if (!productId) {
    showPosError('Silakan pilih produk terlebih dahulu.');
    return;
  }
  if (qty <= 0) {
    showPosError('Jumlah barang minimal 1.');
    return;
  }
  addToCart(productId, qty);
  qtyInput.value = 1;
  select.value = '';
}

function addToCart(productId, qtyToAdd = 1) {
  hidePosError();
  const product = getProductById(productId);
  if (!product || product.stok <= 0) {
    showPosError('Stok produk sedang habis.');
    return;
  }

  const existing = cart.find(item => item.id === product.id);
  const currentQty = existing ? existing.jumlah : 0;
  if (currentQty + qtyToAdd > product.stok) {
    showPosError(`Stok "${product.nama_produk}" hanya tersisa ${product.stok}.`);
    return;
  }

  if (existing) {
    existing.jumlah += qtyToAdd;
  } else {
    cart.push({
      id: product.id,
      kode_barang: product.kode_barang,
      nama_produk: product.nama_produk,
      harga: product.harga,
      stok: product.stok,
      jumlah: qtyToAdd
    });
  }
  renderCart();
}

function handleQtyInput(productId, rawVal) {
  hidePosError();
  const item = cart.find(i => i.id === productId);
  if (!item) return;

  if (rawVal === '') return;
  const qty = parseInt(rawVal, 10);
  if (isNaN(qty) || qty < 1) return;

  if (qty > item.stok) {
    item.jumlah = item.stok;
    showPosError(`Jumlah "${item.nama_produk}" dibatasi maksimal ${item.stok} sesuai stok.`);
    const inputEl = document.getElementById(`qty-input-${productId}`);
    if (inputEl) inputEl.value = item.stok;
  } else {
    item.jumlah = qty;
  }

  const subEl = document.getElementById(`subtotal-${productId}`);
  if (subEl) subEl.textContent = formatRupiah(item.harga * item.jumlah);
  updateSummaryOnly();
}

function updateQty(productId, newQty) {
  hidePosError();
  const item = cart.find(i => i.id === productId);
  if (!item) return;

  const qty = parseInt(newQty, 10);
  if (isNaN(qty) || qty <= 0) {
    removeFromCart(productId);
    return;
  }

  if (qty > item.stok) {
    showPosError(`Jumlah melebihi stok tersedia (${item.stok}).`);
    item.jumlah = item.stok;
  } else {
    item.jumlah = qty;
  }
  renderCart();
}

function removeFromCart(productId) {
  cart = cart.filter(i => i.id !== productId);
  renderCart();
}

function clearCart() {
  cart = [];
  document.getElementById('uangBayar').value = '';
  hidePosError();
  renderCart();
}

function getTotalBelanja() {
  return cart.reduce((sum, item) => sum + (item.harga * item.jumlah), 0);
}

function updateSummaryOnly() {
  const totalItems = cart.reduce((sum, item) => sum + item.jumlah, 0);
  const totalBelanja = getTotalBelanja();
  document.getElementById('totalItems').textContent = `${totalItems} pcs`;
  document.getElementById('totalBelanja').textContent = formatRupiah(totalBelanja);
  updateKembalian();
}

function renderCart() {
  const tbody = document.getElementById('cartBody');
  if (cart.length === 0) {
    tbody.innerHTML = `
      <tr>
        <td colspan="4" class="text-center text-muted" style="padding: 24px 12px;">
          Belum ada barang dipilih.
        </td>
      </tr>
    `;
  } else {
    tbody.innerHTML = cart.map(item => {
      const subtotal = item.harga * item.jumlah;
      return `
        <tr>
          <td>
            <div class="fw-bold">${escapeHtml(item.nama_produk)}</div>
            <div class="text-muted" style="font-size: 12px;">${formatRupiah(item.harga)} (Stok: ${item.stok})</div>
          </td>
          <td class="text-center">
            <div class="action-group">
              <button type="button" class="btn btn-default btn-sm" onclick="updateQty(${item.id}, ${item.jumlah - 1})">-</button>
              <input
                type="number"
                id="qty-input-${item.id}"
                class="qty-input"
                min="1"
                max="${item.stok}"
                value="${item.jumlah}"
                oninput="handleQtyInput(${item.id}, this.value)"
                onchange="updateQty(${item.id}, this.value)"
              >
              <button type="button" class="btn btn-default btn-sm" onclick="updateQty(${item.id}, ${item.jumlah + 1})">+</button>
            </div>
          </td>
          <td class="text-right fw-bold" id="subtotal-${item.id}">${formatRupiah(subtotal)}</td>
          <td class="text-right">
            <button type="button" class="btn btn-danger btn-sm" onclick="removeFromCart(${item.id})" title="Hapus">&times;</button>
          </td>
        </tr>
      `;
    }).join('');
  }

  updateSummaryOnly();
}

function updateKembalian() {
  const totalBelanja = getTotalBelanja();
  const bayarVal = parseFloat(document.getElementById('uangBayar').value);
  const uangBayar = isNaN(bayarVal) ? 0 : bayarVal;
  const selisih = uangBayar - totalBelanja;

  const box = document.getElementById('kembalianBox');
  const label = document.getElementById('kembalianLabel');
  const value = document.getElementById('kembalianValue');
  const btn = document.getElementById('btnSimpanTransaksi');

  if (cart.length === 0) {
    box.classList.remove('kurang');
    label.textContent = 'Kembalian';
    value.textContent = 'Rp 0';
    btn.disabled = true;
    return;
  }

  if (selisih < 0) {
    box.classList.add('kurang');
    label.textContent = 'Kurang';
    value.textContent = formatRupiah(Math.abs(selisih));
    btn.disabled = true;
  } else {
    box.classList.remove('kurang');
    label.textContent = 'Kembalian';
    value.textContent = formatRupiah(selisih);
    btn.disabled = false;
  }
}

function setExactCash() {
  const total = getTotalBelanja();
  document.getElementById('uangBayar').value = total > 0 ? Math.round(total) : '';
  updateKembalian();
}

function showPosError(msg) {
  const el = document.getElementById('posError');
  el.textContent = msg;
  el.style.display = 'block';
}

function hidePosError() {
  const el = document.getElementById('posError');
  el.style.display = 'none';
}

async function submitTransaction() {
  hidePosError();
  if (cart.length === 0) {
    showPosError('Keranjang belanja masih kosong.');
    return;
  }

  const uangBayar = parseFloat(document.getElementById('uangBayar').value) || 0;
  const totalBelanja = getTotalBelanja();
  if (uangBayar < totalBelanja) {
    showPosError('Nominal uang pembayaran kurang dari total belanja.');
    return;
  }

  const btn = document.getElementById('btnSimpanTransaksi');
  btn.disabled = true;
  btn.textContent = 'Menyimpan...';

  try {
    const res = await fetch('api/save_transaction.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': CSRF_TOKEN
      },
      body: JSON.stringify({
        csrf_token: CSRF_TOKEN,
        uang_bayar: uangBayar,
        items: cart.map(i => ({ product_id: i.id, jumlah: i.jumlah }))
      })
    });

    const data = await res.json();
    if (!res.ok || !data.success) {
      showPosError(data.message || 'Gagal menyimpan transaksi.');
      btn.disabled = false;
      btn.textContent = 'Simpan Transaksi';
      return;
    }

    cart.forEach(item => {
      const p = getProductById(item.id);
      if (p) {
        p.stok = Math.max(0, p.stok - item.jumlah);
      }
    });

    showReceipt(data.transaction);
    clearCart();
    renderProducts(document.getElementById('productSearch').value);
    refreshSelectOptions(true);
  } catch (err) {
    showPosError('Terjadi gangguan koneksi saat menyimpan transaksi.');
  } finally {
    btn.textContent = 'Simpan Transaksi';
    updateKembalian();
  }
}

function showReceipt(trx) {
  const itemsHtml = trx.items.map(item => `
    <tr>
      <td>
        <div>${escapeHtml(item.nama_produk)}</div>
        <div class="text-muted" style="font-size: 12px;">${item.jumlah} x ${formatRupiah(item.harga_satuan)}</div>
      </td>
      <td class="text-right fw-bold">${formatRupiah(item.subtotal)}</td>
    </tr>
  `).join('');

  document.getElementById('receiptContent').innerHTML = `
    <div style="text-align: center; margin-bottom: 12px;">
      <strong style="font-size: 16px;">Aplikasi Kasir</strong><br>
      <span class="text-muted" style="font-size: 12px;">Struk Pembayaran</span>
    </div>
    <div style="font-size: 13px; margin-bottom: 10px; border-bottom: 1px dashed #ccc; padding-bottom: 8px;">
      <div style="display:flex; justify-content:space-between;"><span>Kode</span><strong>${escapeHtml(trx.kode_transaksi)}</strong></div>
      <div style="display:flex; justify-content:space-between;"><span>Tanggal</span><span>${escapeHtml(trx.tanggal_transaksi)}</span></div>
      <div style="display:flex; justify-content:space-between;"><span>Kasir</span><span>${escapeHtml(trx.kasir)}</span></div>
    </div>
    <table style="margin-bottom: 10px;">
      <tbody>${itemsHtml}</tbody>
    </table>
    <div style="border-top: 1px dashed #ccc; padding-top: 8px; font-size: 14px;">
      <div style="display:flex; justify-content:space-between; margin-bottom:4px;"><span>Total Belanja</span><strong>${formatRupiah(trx.total_belanja)}</strong></div>
      <div style="display:flex; justify-content:space-between; margin-bottom:4px;"><span>Uang Bayar</span><span>${formatRupiah(trx.uang_bayar)}</span></div>
      <div style="display:flex; justify-content:space-between; font-weight: bold; color: #1e8449;"><span>Kembalian</span><span>${formatRupiah(trx.kembalian)}</span></div>
    </div>
  `;
  openModal('receiptModal');
}

const searchEl = document.getElementById('productSearch');
searchEl.addEventListener('input', (e) => {
  renderProducts(e.target.value);
});

searchEl.addEventListener('keydown', (e) => {
  if (e.key === 'Enter') {
    e.preventDefault();
    const q = searchEl.value.trim().toLowerCase();
    if (!q) return;
    const exactCode = productsData.find(p => p.kode_barang.toLowerCase() === q);
    if (exactCode) {
      addToCart(exactCode.id, 1);
      searchEl.value = '';
      renderProducts('');
    }
  }
});

document.getElementById('uangBayar').addEventListener('input', updateKembalian);

renderProducts();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
