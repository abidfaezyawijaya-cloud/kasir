<?php
declare(strict_types=1);

$pageTitle = $pageTitle ?? 'Aplikasi Kasir';
$activePage = $activePage ?? '';
$user = current_user();
$flash = get_flash();
$namaLengkap = $user['nama_lengkap'] ?? 'Admin';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?> - Aplikasi Kasir</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<nav class="navbar no-print">
  <div class="navbar-inner">
    <div class="navbar-left">
      <a href="dashboard.php" class="brand">Aplikasi Kasir</a>
      <div class="nav-menu">
        <a href="dashboard.php" class="<?= $activePage === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
        <a href="transaksi.php" class="<?= $activePage === 'transaksi' ? 'active' : '' ?>">Transaksi</a>
        <a href="products.php" class="<?= $activePage === 'products' ? 'active' : '' ?>">Produk</a>
        <a href="riwayat.php" class="<?= $activePage === 'riwayat' ? 'active' : '' ?>">Riwayat Penjualan</a>
        <a href="akun.php" class="<?= $activePage === 'akun' ? 'active' : '' ?>">Akun</a>
      </div>
    </div>

    <div class="navbar-right">
      <span class="navbar-user"><?= e($namaLengkap) ?></span>
      <form action="logout.php" method="POST" style="margin:0;">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <button type="submit" class="btn-nav-logout">Logout</button>
      </form>
    </div>
  </div>
</nav>

<main class="container">
  <div class="page-header no-print">
    <h1><?= e($pageTitle) ?></h1>
    <div class="page-date"><?= e(date('d M Y')) ?></div>
  </div>

  <?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?> no-print">
      <?= e($flash['message']) ?>
    </div>
  <?php endif; ?>
