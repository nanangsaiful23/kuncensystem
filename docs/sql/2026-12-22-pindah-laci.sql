-- Pengganti:
--   php artisan migrate --path=database/migrations/2026_12_22_000001_create_cash_drawer_moves_table.php
--
-- Pindah laci di Tutup Kasir (Resume Transaksi Total, khusus superadmin):
-- kalau kasir berganti, sisa laci kasir lama dihitung di kasir baru.
--
-- Cara termudah: buka halaman Resume Transaksi Total sebagai admin; tabel
-- dibuat otomatis. File ini hanya cadangan kalau pembuatan otomatis gagal.
-- Jalankan di phpMyAdmin (tab SQL) pada database toko. Aman dijalankan ulang.

CREATE TABLE IF NOT EXISTS `cash_drawer_moves` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `store_id` int unsigned NOT NULL,
  `move_date` date NOT NULL,
  `from_key` varchar(100) NOT NULL,
  `to_key` varchar(100) NOT NULL,
  `created_by_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cash_drawer_moves_unik` (`store_id`, `move_date`, `from_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabel versi awal dibuat dengan store_id DEFAULT 1: buang nilai bawaannya
-- (store_id selalu diisi aplikasi, aturan multi-toko). Aman diulang.
ALTER TABLE `cash_drawer_moves` ALTER COLUMN `store_id` DROP DEFAULT;

-- Catat migrasinya supaya `php artisan migrate` tidak mencoba membuat ulang.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_22_000001_create_cash_drawer_moves_table', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_22_000001_create_cash_drawer_moves_table');
