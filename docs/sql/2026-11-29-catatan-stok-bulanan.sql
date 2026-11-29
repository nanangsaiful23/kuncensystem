-- Pengganti:
--   php artisan migrate --path=database/migrations/2026_11_29_000001_create_stock_snapshots.php
--
-- Catatan stok bulanan untuk laporan Efisiensi Belanja (nilai Fast / Slow /
-- Dead per akhir bulan, dan status barang saat dibeli).
--
-- Cara termudah: buka menu Laporan > Efisiensi Belanja sebagai admin; tabel
-- dibuat otomatis. File ini hanya cadangan kalau pembuatan otomatis gagal.
-- Jalankan SEKALI di phpMyAdmin (tab SQL) pada database toko.
--
-- Semua penambahan. Data lama tidak diubah.

-- 1. Satu baris per bulan (kondisi stok pada akhir bulan)
CREATE TABLE IF NOT EXISTS `stock_snapshots` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `period` char(7) NOT NULL,
  `as_of` datetime NOT NULL,
  `is_estimate` tinyint(1) NOT NULL DEFAULT 0,
  `rules` varchar(20) NOT NULL DEFAULT 'v1',
  `goods_count` int unsigned NOT NULL DEFAULT 0,
  `total_value` decimal(18,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_stock_snapshots_period` (`period`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Status & nilai stok tiap barang aktif pada akhir bulan itu
CREATE TABLE IF NOT EXISTS `stock_snapshot_goods` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `stock_snapshot_id` bigint unsigned NOT NULL,
  `good_id` bigint unsigned NOT NULL,
  `category_id` bigint unsigned DEFAULT NULL,
  `status` varchar(12) NOT NULL,
  `stock` decimal(14,2) NOT NULL DEFAULT 0.00,
  `buy_price` decimal(14,2) NOT NULL DEFAULT 0.00,
  `value` decimal(16,2) NOT NULL DEFAULT 0.00,
  `avg_daily` decimal(12,3) NOT NULL DEFAULT 0.000,
  `trx_90` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ssg_snapshot_good` (`stock_snapshot_id`, `good_id`),
  KEY `idx_ssg_good` (`good_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Catat migrasinya supaya `php artisan migrate` tidak mencoba membuat ulang.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT x.`migration`, x.`batch` FROM (
    SELECT '2026_11_29_000001_create_stock_snapshots' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch`
    FROM `migrations`
) x
WHERE NOT EXISTS (SELECT 1 FROM `migrations` m WHERE m.`migration` = '2026_11_29_000001_create_stock_snapshots');

-- Membatalkan (catatan bulanan hilang; bisa dihitung ulang dari menu):
--   DROP TABLE `stock_snapshot_goods`;
--   DROP TABLE `stock_snapshots`;
--   DELETE FROM `migrations` WHERE `migration` = '2026_11_29_000001_create_stock_snapshots';
