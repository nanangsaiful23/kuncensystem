-- Pengganti:
--   php artisan migrate --path=database/migrations/2026_12_08_000001_create_attendance_tables.php
--
-- Absensi pegawai dari HP pribadi (menu Absen di aplikasi Kasir HP).
--
-- Cara termudah: buka halaman Pengaturan > Absensi Pegawai sebagai superadmin;
-- tabel dibuat otomatis. File ini hanya cadangan kalau pembuatan otomatis
-- gagal. Jalankan SEKALI di phpMyAdmin (tab SQL), sesudah
-- 2026-12-06-pegawai-dan-menu-perangkat.sql.
--
-- Hanya tabel baru; data lama tidak berubah.

CREATE TABLE IF NOT EXISTS `attendance_logs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `client_uuid` char(36) DEFAULT NULL,
  `cashier_id` bigint unsigned NOT NULL,
  `pos_device_id` int unsigned DEFAULT NULL,
  `type` varchar(10) NOT NULL,
  `at` datetime NOT NULL,
  `tapped_at` datetime DEFAULT NULL,
  `received_at` datetime DEFAULT NULL,
  `delay_seconds` int unsigned DEFAULT NULL,
  `offline` tinyint(1) NOT NULL DEFAULT 0,
  `lat` decimal(10,7) DEFAULT NULL,
  `lng` decimal(10,7) DEFAULT NULL,
  `accuracy` int unsigned DEFAULT NULL,
  `source` varchar(10) NOT NULL DEFAULT 'hp',
  `created_by` int unsigned DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `attendance_logs_client_uuid_unique` (`client_uuid`),
  KEY `attendance_logs_cashier_id_at_index` (`cashier_id`, `at`),
  KEY `attendance_logs_at_index` (`at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `attendance_places` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `lat` decimal(10,7) NOT NULL,
  `lng` decimal(10,7) NOT NULL,
  `radius` smallint unsigned NOT NULL DEFAULT 150,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Catat migrasi sebagai sudah dijalankan.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT x.`migration`, x.`batch`
FROM (
    SELECT '2026_12_08_000001_create_attendance_tables' AS `migration`,
           COALESCE(MAX(`batch`), 0) + 1 AS `batch`
    FROM `migrations`
) x
WHERE NOT EXISTS (
    SELECT 1 FROM `migrations` m2 WHERE m2.`migration` = x.`migration`
);

-- Untuk membatalkan:
--   DROP TABLE `attendance_places`;
--   DROP TABLE `attendance_logs`;
--   DELETE FROM `migrations` WHERE `migration` = '2026_12_08_000001_create_attendance_tables';
