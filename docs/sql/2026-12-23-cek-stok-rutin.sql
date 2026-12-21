-- Pengganti:
--   php artisan migrate --path=database/migrations/2026_12_23_000002_cek_stok_rutin.php
--
-- Tugas cek stok rutin (menu Cek Stok di Kasir HP).
--
-- Cara termudah: buka Pengaturan > Kasir HP > Cek Stok Rutin sebagai superadmin;
-- tabel & kolom dibuat otomatis. File ini hanya cadangan kalau pembuatan otomatis
-- gagal. Jalankan SEKALI di phpMyAdmin (tab SQL), SETELAH
-- docs/sql/2026-11-28-tugas-cek-stok-dan-harga-obral.sql.
-- Kalau muncul "Duplicate column name", bagian itu sudah pernah dijalankan.
--
-- Semua penambahan. Data lama tidak diubah.

CREATE TABLE IF NOT EXISTS `stock_check_schedules` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `store_id` bigint unsigned NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `check_time` varchar(5) NOT NULL DEFAULT '20:30',
  `days` varchar(20) NOT NULL DEFAULT '1,2,3,4,5,6,7',
  `fixed_good_ids` text NULL,
  `random_count` tinyint unsigned NOT NULL DEFAULT 5,
  `cashier_ids` text NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_scs_store` (`store_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `stock_inspections`
  ADD COLUMN `stock_check_schedule_id` bigint unsigned NULL,
  ADD COLUMN `task_date` date NULL,
  ADD UNIQUE KEY `uq_si_schedule_date` (`stock_check_schedule_id`, `task_date`);

ALTER TABLE `stock_inspection_details`
  ADD COLUMN `cashier_id` bigint unsigned NULL;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_23_000002_cek_stok_rutin', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`;
