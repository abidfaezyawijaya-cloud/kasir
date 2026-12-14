<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

require_login();

$pdo = get_db();
$error = '';
$formMode = '';
$formData = [
    'id'          => '',
    'kode_barang' => '',
    'nama_produk' => '',
    'harga'       => '',
    'stok'        => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    $action = (string) ($_POST['action'] ?? '');

    if (!verify_csrf($csrf)) {
        $error = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare('DELETE FROM products WHERE id = :id');
            $stmt->execute(['id' => $id]);
            if ($stmt->rowCount() > 0) {
                set_flash('success', 'Produk berhasil dihapus.');
            } else {
                set_flash('warning', 'Produk tidak ditemukan.');
            }
        }
        header('Location: products.php');
        exit;
    } elseif ($action === 'create' || $action === 'update') {
        $formMode = $action;
        $id = (int) ($_POST['id'] ?? 0);
        $kodeBarang = trim((string) ($_POST['kode_barang'] ?? ''));
        $namaProduk = trim((string) ($_POST['nama_produk'] ?? ''));
        $harga = parse_rupiah_input((string) ($_POST['harga'] ?? ''));
        $stokRaw = trim((string) ($_POST['stok'] ?? ''));
        $stok = filter_var($stokRaw, FILTER_VALIDATE_INT);

        $formData = [
            'id'          => (string) $id,
            'kode_barang' => $kodeBarang,
            'nama_produk' => $namaProduk,
            'harga'       => (string) ($_POST['harga'] ?? ''),
            'stok'        => $stokRaw,
        ];

        if ($kodeBarang === '' || $namaProduk === '') {
            $error = 'Kode barang dan nama produk wajib diisi.';
        } elseif ($harga < 0) {
            $error = 'Harga harus berupa angka valid minimal 0.';
        } elseif ($stok === false || $stok < 0) {
            $error = 'Stok harus berupa bilangan bulat minimal 0.';
        } else {
            try {
                if ($action === 'create') {
                    $stmt = $pdo->prepare(
                        'INSERT INTO products (kode_barang, nama_produk, harga, stok)
                         VALUES (:kode_barang, :nama_produk, :harga, :stok)'
                    );
                    $stmt->execute([
                        'kode_barang' => $kodeBarang,
                        'nama_produk' => $namaProduk,
                        'harga'       => $harga,
                        'stok'        => $stok,
                    ]);
                    set_flash('success', 'Produk "' . $namaProduk . '" berhasil ditambahkan.');
                } else {
                    if ($id <= 0) {
                        $error = 'ID produk tidak valid.';
                    } else {
                        $stmt = $pdo->prepare(
                            'UPDATE products
                             SET kode_barang = :kode_barang,
                                 nama_produk = :nama_produk,
                                 harga = :harga,
                                 stok = :stok
                             WHERE id = :id'
                        );
                        $stmt->execute([
                            'kode_barang' => $kodeBarang,
                            'nama_produk' => $namaProduk,
                            'harga'       => $harga,
                            'stok'        => $stok,
                            'id'          => $id,
                        ]);
                        set_flash('success', 'Produk "' . $namaProduk . '" berhasil diperbarui.');
                    }
                }

                if ($error === '') {
                    header('Location: products.php');
                    exit;
                }
            } catch (PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    $error = 'Kode barang "' . $kodeBarang . '" sudah digunakan produk lain.';
                } else {
                    $error = 'Terjadi kesalahan saat menyimpan produk.';
                }
            }
        }
    }
}

$search = trim((string) ($_GET['q'] ?? ''));
if ($search !== '') {
    $stmt = $pdo->prepare(
        'SELECT id, kode_barang, nama_produk, harga, stok
         FROM products
         WHERE kode_barang LIKE :q1 OR nama_produk LIKE :q2
         ORDER BY id DESC'
    );
    $like = '%' . $search . '%';
    $stmt->execute(['q1' => $like, 'q2' => $like]);
    $products = $stmt->fetchAll();
} else {
    $products = $pdo->query(
        'SELECT id, kode_barang, nama_produk, harga, stok
         FROM products
         ORDER BY id DESC'
    )->fetchAll();
}

$pageTitle = 'Manajemen Produk';
$activePage = 'products';
require_once __DIR__ . '/includes/header.php';
?>

<?php if ($error !== ''): ?>
  <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="box">
  <div class="box-header">
    <form method="GET" action="products.php" class="filter-bar">
      <input
        type="text"
        name="q"
        class="form-control"
        style="width: 240px;"
        placeholder="Cari kode atau nama produk..."
        value="<?= e($search) ?>"
      >
      <button type="submit" class="btn btn-default">Cari</button>
      <?php if ($search !== ''): ?>
        <a href="products.php" class="btn btn-default">Reset</a>
      <?php endif; ?>
    </form>

    <button type="button" class="btn btn-primary" onclick="openCreateProduct()">+ Tambah Produk</button>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th style="width: 55px;">No</th>
          <th>Kode Barang</th>
          <th>Nama Produk</th>
          <th class="text-right">Harga</th>
          <th class="text-center">Stok</th>
          <th class="text-right" style="width: 150px;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$products): ?>
          <tr>
            <td colspan="6" class="text-center text-muted">
              <?= $search !== '' ? 'Produk tidak ditemukan.' : 'Belum ada data produk.' ?>
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($products as $index => $product): ?>
            <tr>
              <td><?= $index + 1 ?></td>
              <td><?= e($product['kode_barang']) ?></td>
              <td class="fw-bold"><?= e($product['nama_produk']) ?></td>
              <td class="text-right"><?= e(format_rupiah($product['harga'])) ?></td>
              <td class="text-center">
                <?php if ((int) $product['stok'] === 0): ?>
                  <span class="stok-habis">0 (Habis)</span>
                <?php elseif ((int) $product['stok'] <= 10): ?>
                  <span class="stok-tipis"><?= (int) $product['stok'] ?></span>
                <?php else: ?>
                  <span class="stok-aman"><?= (int) $product['stok'] ?></span>
                <?php endif; ?>
              </td>
              <td class="text-right">
                <div class="action-group">
                  <button
                    type="button"
                    class="btn btn-default btn-sm"
                    data-id="<?= (int) $product['id'] ?>"
                    data-kode="<?= e($product['kode_barang']) ?>"
                    data-nama="<?= e($product['nama_produk']) ?>"
                    data-harga="<?= (int) round((float) $product['harga']) ?>"
                    data-stok="<?= (int) $product['stok'] ?>"
                    onclick="openEditProduct(this)"
                  >
                    Edit
                  </button>

                  <form method="POST" action="products.php" onsubmit="return confirm('Hapus produk <?= e($product['nama_produk']) ?>?');" style="margin: 0;">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $product['id'] ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal Tambah / Edit Produk -->
<div class="modal-backdrop <?= $formMode !== '' && $error !== '' ? 'open' : '' ?>" id="productModal">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title" id="productModalTitle">
        <?= $formMode === 'update' ? 'Edit Produk' : 'Tambah Produk' ?>
      </h3>
      <button type="button" class="modal-close" onclick="closeModal('productModal')">&times;</button>
    </div>

    <form method="POST" action="products.php">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" id="productAction" value="<?= e($formMode !== '' ? $formMode : 'create') ?>">
        <input type="hidden" name="id" id="productId" value="<?= e($formData['id']) ?>">

        <div class="form-group">
          <label for="kode_barang" class="form-label">Kode Barang</label>
          <input
            type="text"
            id="kode_barang"
            name="kode_barang"
            class="form-control"
            value="<?= e($formData['kode_barang']) ?>"
            required
          >
        </div>

        <div class="form-group">
          <label for="nama_produk" class="form-label">Nama Produk</label>
          <input
            type="text"
            id="nama_produk"
            name="nama_produk"
            class="form-control"
            value="<?= e($formData['nama_produk']) ?>"
            required
          >
        </div>

        <div class="two-col">
          <div class="form-group">
            <label for="harga" class="form-label">Harga (Rp)</label>
            <input
              type="text"
              inputmode="numeric"
              id="harga"
              name="harga"
              class="form-control"
              value="<?= e($formData['harga']) ?>"
              required
            >
          </div>

          <div class="form-group">
            <label for="stok" class="form-label">Stok</label>
            <input
              type="number"
              id="stok"
              name="stok"
              class="form-control"
              min="0"
              step="1"
              value="<?= e($formData['stok']) ?>"
              required
            >
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-default" onclick="closeModal('productModal')">Batal</button>
        <button type="submit" class="btn btn-primary" id="productSubmitBtn">
          <?= $formMode === 'update' ? 'Simpan Perubahan' : 'Simpan Produk' ?>
        </button>
      </div>
    </form>
  </div>
</div>

<script>
function openCreateProduct() {
  document.getElementById('productModalTitle').textContent = 'Tambah Produk';
  document.getElementById('productSubmitBtn').textContent = 'Simpan Produk';
  document.getElementById('productAction').value = 'create';
  document.getElementById('productId').value = '';
  document.getElementById('kode_barang').value = '';
  document.getElementById('nama_produk').value = '';
  document.getElementById('harga').value = '';
  document.getElementById('stok').value = '';
  openModal('productModal');
  setTimeout(() => document.getElementById('kode_barang').focus(), 50);
}

function openEditProduct(btn) {
  document.getElementById('productModalTitle').textContent = 'Edit Produk';
  document.getElementById('productSubmitBtn').textContent = 'Simpan Perubahan';
  document.getElementById('productAction').value = 'update';
  document.getElementById('productId').value = btn.dataset.id;
  document.getElementById('kode_barang').value = btn.dataset.kode;
  document.getElementById('nama_produk').value = btn.dataset.nama;
  document.getElementById('harga').value = btn.dataset.harga;
  document.getElementById('stok').value = btn.dataset.stok;
  openModal('productModal');
  setTimeout(() => document.getElementById('nama_produk').focus(), 50);
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
