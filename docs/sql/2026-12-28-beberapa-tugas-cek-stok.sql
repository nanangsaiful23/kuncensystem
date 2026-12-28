-- Pengganti:
--   php artisan migrate --path=database/migrations/2026_12_28_000001_beberapa_tugas_cek_stok.php
--
-- Cek stok rutin: beberapa tugas per toko per hari (tiap tugas punya nama).
--
-- Cara termudah: buka Pengaturan > Kasir HP > Cek Stok Rutin sebagai superadmin;
-- perubahan ini dijalankan otomatis. File ini hanya cadangan kalau gagal.
-- Jalankan SEKALI di phpMyAdmin (tab SQL), SETELAH docs/sql/2026-12-23-cek-stok-rutin.sql.
--
-- Jadwal dan hasil lama tidak diubah; jadwal lama menjadi tugas pertama.

ALTER TABLE `stock_check_schedules`
  DROP INDEX `uq_scs_store`,
  ADD INDEX `idx_scs_store` (`store_id`),
  ADD COLUMN `name` varchar(50) NULL;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_28_000001_beberapa_tugas_cek_stok', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`;
