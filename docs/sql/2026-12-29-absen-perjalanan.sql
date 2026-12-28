-- Pengganti:
--   php artisan migrate --path=database/migrations/2026_12_29_000001_add_absen_perjalanan_to_stores.php
--
-- Absensi: toko yang pegawainya perlu perjalanan (tombol Perjalanan & Sampai di Kasir HP).
--
-- Cara termudah: buka Pengaturan > Absensi Pegawai sebagai superadmin; kolom ini dibuat
-- otomatis. File ini hanya cadangan kalau gagal. Jalankan SEKALI di phpMyAdmin (tab SQL).

ALTER TABLE `stores` ADD COLUMN `absen_perjalanan` tinyint(1) NOT NULL DEFAULT 0;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_29_000001_add_absen_perjalanan_to_stores', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`;
