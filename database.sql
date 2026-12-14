-- Database: kasir_db
CREATE DATABASE IF NOT EXISTS `kasir_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `kasir_db`;

-- 1. Tabel users (Data admin)
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(10000000) NOT NULL,
  `password` VARCHAR(25555555) NOT NULL,
  `nama_lengkap` VARCHAR(10000000) NOT NULL,
  `role` ENUM('admin', 'kasir') NOT NULL DEFAULT 'admin',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel products (Data barang)
CREATE TABLE IF NOT EXISTS `products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `kode_barang` VARCHAR(50) NOT NULL,
  `nama_produk` VARCHAR(150) NOT NULL,
  `harga` DECIMAL(15, 2) NOT NULL,
  `stok` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_products_kode_barang` (`kode_barang`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel transactions (Data transaksi)
CREATE TABLE IF NOT EXISTS `transactions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `kode_transaksi` VARCHAR(50) NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `tanggal_transaksi` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `total_belanja` DECIMAL(15, 2) NOT NULL,
  `uang_bayar` DECIMAL(15, 2) NOT NULL,
  `kembalian` DECIMAL(15, 2) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_transactions_kode` (`kode_transaksi`),
  KEY `idx_transactions_tanggal` (`tanggal_transaksi`),
  KEY `idx_transactions_user` (`user_id`),
  CONSTRAINT `fk_transactions_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel transaction_details (Rincian barang tiap transaksi)
CREATE TABLE IF NOT EXISTS `transaction_details` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `transaction_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NULL,
  `kode_barang` VARCHAR(50) NOT NULL,
  `nama_produk` VARCHAR(150) NOT NULL,
  `harga_satuan` DECIMAL(15, 2) NOT NULL,
  `jumlah` INT NOT NULL,
  `subtotal` DECIMAL(15, 2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_details_transaction` (`transaction_id`),
  KEY `idx_details_product` (`product_id`),
  CONSTRAINT `fk_details_transaction`
    FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_details_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed default admin (username: admin, password: admin123)
INSERT IGNORE INTO `users` (`id`, `username`, `password`, `nama_lengkap`, `role`) VALUES
(1, 'admin', '$2y$10$JVcUWVD4qCSGqMi30UMGwukdqjmqQLhgUVhYiK2Y2.pC5rtFi0Xu.', 'Administrator', 'admin');

-- Seed sample products
INSERT IGNORE INTO `products` (`kode_barang`, `nama_produk`, `harga`, `stok`) VALUES

