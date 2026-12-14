<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

require_login();

$pdo = get_db();
$user = current_user();
$currentUserId = (int) $user['id'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    $action = (string) ($_POST['action'] ?? '');

    if (!verify_csrf($csrf)) {
        $error = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    } elseif ($action === 'update_password') {
        $namaBaru = trim((string) ($_POST['nama_lengkap'] ?? ''));
        $passLama = (string) ($_POST['password_lama'] ?? '');
        $passBaru = (string) ($_POST['password_baru'] ?? '');

        $stmt = $pdo->prepare('SELECT password FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $currentUserId]);
        $row = $stmt->fetch();

        if ($namaBaru === '') {
            $error = 'Nama lengkap wajib diisi.';
        } elseif (!$row) {
            $error = 'Data akun tidak ditemukan.';
        } elseif ($passBaru !== '' && !password_verify($passLama, $row['password'])) {
            $error = 'Password lama tidak sesuai.';
        } elseif ($passBaru !== '' && strlen($passBaru) < 6) {
            $error = 'Password baru minimal 6 karakter.';
        } else {
            if ($passBaru !== '') {
                $upd = $pdo->prepare('UPDATE users SET nama_lengkap = :nama, password = :pass WHERE id = :id');
                $upd->execute([
                    'nama' => $namaBaru,
                    'pass' => password_hash($passBaru, PASSWORD_DEFAULT),
                    'id'   => $currentUserId,
                ]);
            } else {
                $upd = $pdo->prepare('UPDATE users SET nama_lengkap = :nama WHERE id = :id');
                $upd->execute([
                    'nama' => $namaBaru,
                    'id'   => $currentUserId,
                ]);
            }
            $_SESSION['user']['nama_lengkap'] = $namaBaru;
            set_flash('success', 'Profil akun berhasil diperbarui.');
            header('Location: akun.php');
            exit;
        }
    } elseif ($action === 'create_user') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $nama = trim((string) ($_POST['nama_lengkap'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $role = ($_POST['role'] ?? 'admin') === 'kasir' ? 'kasir' : 'admin';

        if ($username === '' || $nama === '' || $password === '') {
            $error = 'Username, nama lengkap, dan password wajib diisi.';
        } elseif (strlen($password) < 6) {
            $error = 'Password user baru minimal 6 karakter.';
        } else {
            try {
                $ins = $pdo->prepare(
                    'INSERT INTO users (username, password, nama_lengkap, role)
                     VALUES (:username, :password, :nama_lengkap, :role)'
                );
                $ins->execute([
                    'username'     => $username,
                    'password'     => password_hash($password, PASSWORD_DEFAULT),
                    'nama_lengkap' => $nama,
                    'role'         => $role,
                ]);
                set_flash('success', 'Akun "' . $username . '" berhasil ditambahkan.');
                header('Location: akun.php');
                exit;
            } catch (PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    $error = 'Username "' . $username . '" sudah digunakan.';
                } else {
                    $error = 'Gagal menambah akun baru.';
                }
            }
        }
    } elseif ($action === 'delete_user') {
        $targetId = (int) ($_POST['id'] ?? 0);
        if ($targetId === $currentUserId) {
            $error = 'Tidak bisa menghapus akun yang sedang digunakan.';
        } elseif ($targetId > 0) {
            try {
                $del = $pdo->prepare('DELETE FROM users WHERE id = :id');
                $del->execute(['id' => $targetId]);
                set_flash('success', 'Akun berhasil dihapus.');
                header('Location: akun.php');
                exit;
            } catch (PDOException $e) {
                $error = 'Akun ini sudah memiliki riwayat transaksi sehingga tidak dapat dihapus.';
            }
        }
    }
}

$usersList = $pdo->query('SELECT id, username, nama_lengkap, role, created_at FROM users ORDER BY id ASC')->fetchAll();

$pageTitle = 'Pengaturan Akun';
$activePage = 'akun';
require_once __DIR__ . '/includes/header.php';
?>

<?php if ($error !== ''): ?>
  <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="two-col">
  <div class="box">
    <div class="box-header">
      <h2 class="box-title">Profil &amp; Ganti Password</h2>
    </div>
    <div class="box-body">
      <form method="POST" action="akun.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="update_password">

        <div class="form-group">
          <label class="form-label">Username</label>
          <input type="text" class="form-control" value="<?= e($user['username']) ?>" disabled>
        </div>

        <div class="form-group">
          <label for="nama_lengkap" class="form-label">Nama Lengkap</label>
          <input type="text" id="nama_lengkap" name="nama_lengkap" class="form-control" value="<?= e($user['nama_lengkap']) ?>" required>
        </div>

        <div class="form-group">
          <label for="password_lama" class="form-label">Password Lama (isi jika ingin ganti password)</label>
          <input type="password" id="password_lama" name="password_lama" class="form-control">
        </div>

        <div class="form-group">
          <label for="password_baru" class="form-label">Password Baru (minimal 6 karakter)</label>
          <input type="password" id="password_baru" name="password_baru" class="form-control">
        </div>

        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
      </form>
    </div>
  </div>

  <div class="box">
    <div class="box-header">
      <h2 class="box-title">Tambah Akun Admin / Kasir</h2>
    </div>
    <div class="box-body">
      <form method="POST" action="akun.php" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="create_user">

        <div class="form-group">
          <label for="new_username" class="form-label">Username</label>
          <input type="text" id="new_username" name="username" class="form-control" required>
        </div>

        <div class="form-group">
          <label for="new_nama" class="form-label">Nama Lengkap</label>
          <input type="text" id="new_nama" name="nama_lengkap" class="form-control" required>
        </div>

        <div class="form-group">
          <label for="new_role" class="form-label">Role</label>
          <select id="new_role" name="role" class="form-control">
            <option value="admin">Admin</option>
            <option value="kasir">Kasir</option>
          </select>
        </div>

        <div class="form-group">
          <label for="new_password" class="form-label">Password</label>
          <input type="password" id="new_password" name="password" class="form-control" minlength="6" required>
        </div>

        <button type="submit" class="btn btn-success">Tambah Akun</button>
      </form>
    </div>
  </div>
</div>

<div class="box">
  <div class="box-header">
    <h2 class="box-title">Daftar Akun Terdaftar</h2>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th style="width: 55px;">No</th>
          <th>Username</th>
          <th>Nama Lengkap</th>
          <th>Role</th>
          <th>Dibuat</th>
          <th class="text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($usersList as $idx => $u): ?>
          <tr>
            <td><?= $idx + 1 ?></td>
            <td><strong><?= e($u['username']) ?></strong></td>
            <td><?= e($u['nama_lengkap']) ?></td>
            <td><?= e(ucfirst($u['role'])) ?></td>
            <td><?= e(format_tanggal($u['created_at'])) ?></td>
            <td class="text-right">
              <?php if ((int) $u['id'] === $currentUserId): ?>
                <span class="text-muted">Sedang login</span>
              <?php else: ?>
                <form method="POST" action="akun.php" onsubmit="return confirm('Hapus akun <?= e($u['username']) ?>?');" style="margin:0;">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete_user">
                  <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                  <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
