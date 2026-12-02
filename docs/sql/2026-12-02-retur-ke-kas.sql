-- Pengganti:
--   php artisan migrate --path=database/migrations/2026_12_02_000001_add_cash_columns_to_retur_items.php
--
-- Retur barang ke distributor (menu Barang Retur): uang retur bisa dipilih
-- masuk ke kas mana (1111 Kas di Tangan + laci/kasirnya, 1112 Kas di Bank,
-- 1113 Kas di Nanang), dan daftar barang yang sudah diretur mencatat jurnal /
-- loading pengembaliannya.
--
-- Cara termudah: buka menu Barang Retur sebagai admin; kolom dibuat otomatis.
-- File ini hanya cadangan kalau pembuatan otomatis gagal. Jalankan SEKALI di
-- phpMyAdmin (tab SQL) pada database toko. Kalau muncul "Duplicate column
-- name", kolomnya sudah ada.
--
-- Hanya penambahan kolom. Data lama tidak diubah; kolom baru berisi NULL.

ALTER TABLE `retur_items`
  ADD COLUMN `cash_account` varchar(10) DEFAULT NULL AFTER `returned_type`,
  ADD COLUMN `cash_drawer` varchar(40) DEFAULT NULL AFTER `cash_account`,
  ADD COLUMN `journal_id` bigint unsigned DEFAULT NULL AFTER `cash_drawer`,
  ADD COLUMN `good_loading_id` bigint unsigned DEFAULT NULL AFTER `journal_id`,
  ADD KEY `retur_items_journal_id_index` (`journal_id`);

-- Catat migrasinya supaya `php artisan migrate` tidak mencoba membuat ulang.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT x.`migration`, x.`batch` FROM (
    SELECT '2026_12_02_000001_add_cash_columns_to_retur_items' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch`
    FROM `migrations`
) x
WHERE NOT EXISTS (SELECT 1 FROM `migrations` m WHERE m.`migration` = '2026_12_02_000001_add_cash_columns_to_retur_items');

-- Membatalkan:
--   ALTER TABLE `retur_items` DROP KEY `retur_items_journal_id_index`,
--     DROP COLUMN `cash_account`, DROP COLUMN `cash_drawer`, DROP COLUMN `journal_id`, DROP COLUMN `good_loading_id`;
--   DELETE FROM `migrations` WHERE `migration` = '2026_12_02_000001_add_cash_columns_to_retur_items';
