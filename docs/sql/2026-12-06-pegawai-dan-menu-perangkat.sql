-- Pengganti:
--   php artisan migrate --path=database/migrations/2026_12_06_000003_add_pegawai_and_device_menus.php
--
-- Pegawai (kasir & non-kasir) dan menu per perangkat (persiapan absensi pegawai).
--
-- Cara termudah: buka halaman Pengaturan > Pegawai atau Pengaturan > Kasir HP
-- sebagai superadmin; kolom dibuat otomatis. File ini hanya cadangan kalau
-- pembuatan otomatis gagal. Jalankan SEKALI di phpMyAdmin (tab SQL).
-- Jalankan sesudah 2026-11-23-kasir-hp-tahap1.sql.
--
-- Data lama tidak berubah: semua akun kasir menjadi jenis 'kasir', semua
-- perangkat yang sudah ada tetap bermenu 'kasir'.

ALTER TABLE `cashiers`
  ADD COLUMN `jenis` varchar(20) NOT NULL DEFAULT 'kasir' AFTER `name`,
  MODIFY `email` varchar(255) COLLATE utf8mb4_unicode_ci NULL,
  MODIFY `password` varchar(255) COLLATE utf8mb4_unicode_ci NULL;

ALTER TABLE `pos_devices`
  ADD COLUMN `menus` varchar(100) NOT NULL DEFAULT 'kasir' AFTER `is_active`,
  ADD COLUMN `cashier_id` bigint unsigned NULL AFTER `menus`;

-- Catat migrasi sebagai sudah dijalankan.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT x.`migration`, x.`batch`
FROM (
    SELECT '2026_12_06_000003_add_pegawai_and_device_menus' AS `migration`,
           COALESCE(MAX(`batch`), 0) + 1 AS `batch`
    FROM `migrations`
) x
WHERE NOT EXISTS (
    SELECT 1 FROM `migrations` m2 WHERE m2.`migration` = x.`migration`
);

-- Untuk membatalkan (pegawai non-kasir tanpa email harus dihapus dulu):
--   ALTER TABLE `pos_devices` DROP COLUMN `menus`, DROP COLUMN `cashier_id`;
--   ALTER TABLE `cashiers` DROP COLUMN `jenis`;
--   DELETE FROM `migrations` WHERE `migration` = '2026_12_06_000003_add_pegawai_and_device_menus';
