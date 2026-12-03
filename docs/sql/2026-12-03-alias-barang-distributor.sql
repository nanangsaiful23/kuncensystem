-- Pengganti:
--   php artisan migrate --path=database/migrations/2026_12_03_000001_create_distributor_good_aliases_table.php
--
-- Alias barang per distributor: nama barang di nota distributor yang sudah
-- pernah dicocokkan ke barang di sistem (loading dari foto nota).
--
-- Cara termudah: buka Tambah Loading Barang atau Alias Barang Distributor
-- sebagai admin; tabel dibuat otomatis. File ini hanya cadangan kalau
-- pembuatan otomatis gagal. Jalankan SEKALI di phpMyAdmin (tab SQL) pada
-- database toko. Kalau muncul "Table ... already exists", tabelnya sudah ada.
--
-- Hanya tabel baru. Data lama tidak diubah.

CREATE TABLE `distributor_good_aliases` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `distributor_id` bigint unsigned NOT NULL,
  `alias_name` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `alias_code` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `good_id` bigint unsigned NOT NULL,
  `unit_id` bigint unsigned DEFAULT NULL,
  `unit_qty` decimal(10,3) NOT NULL DEFAULT 1.000,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `inactive_reason` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `used_count` int unsigned NOT NULL DEFAULT 0,
  `last_good_loading_id` bigint unsigned DEFAULT NULL,
  `confirmed_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `distributor_good_aliases_distributor_id_alias_name_unique` (`distributor_id`, `alias_name`),
  KEY `distributor_good_aliases_distributor_id_alias_code_index` (`distributor_id`, `alias_code`),
  KEY `distributor_good_aliases_good_id_index` (`good_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catat migrasinya supaya `php artisan migrate` tidak mencoba membuat ulang.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT x.`migration`, x.`batch` FROM (
    SELECT '2026_12_03_000001_create_distributor_good_aliases_table' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch`
    FROM `migrations`
) x
WHERE NOT EXISTS (SELECT 1 FROM `migrations` m WHERE m.`migration` = '2026_12_03_000001_create_distributor_good_aliases_table');

-- Membatalkan:
--   DROP TABLE `distributor_good_aliases`;
--   DELETE FROM `migrations` WHERE `migration` = '2026_12_03_000001_create_distributor_good_aliases_table';
