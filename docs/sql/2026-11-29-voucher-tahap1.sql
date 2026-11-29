-- Pengganti:
--   php artisan migrate --path=database/migrations/2026_11_29_000002_add_voucher_rules.php
--
-- Voucher tahap 1: aturan voucher (minimal belanja, maksimal potongan, batas
-- pakai per member) dan kolom angka yang benar untuk kuota & nominal.
--
-- Jalankan SEKALI di phpMyAdmin (tab SQL) pada database toko.
-- Kalau muncul "Duplicate column name" atau "Duplicate key name", bagian itu
-- sudah pernah dijalankan: jalankan sisanya saja.
--
-- Data voucher lama tetap ada. Kuota/nominal yang berupa teks kosong atau
-- bukan angka menjadi NULL (kuota NULL = tanpa batas).

-- 1. Rapikan isi kuota & nominal sebelum diubah menjadi angka
UPDATE `vouchers` SET `quota` = NULL
 WHERE `quota` IS NOT NULL AND TRIM(`quota`) NOT REGEXP '^[0-9]+([.][0-9]+)?$';
UPDATE `vouchers` SET `quota` = ROUND(TRIM(`quota`))
 WHERE `quota` IS NOT NULL;
UPDATE `vouchers` SET `nominal` = NULL
 WHERE `nominal` IS NOT NULL AND TRIM(`nominal`) NOT REGEXP '^[0-9]+([.][0-9]+)?$';
UPDATE `vouchers` SET `nominal` = TRIM(`nominal`)
 WHERE `nominal` IS NOT NULL;

ALTER TABLE `vouchers`
  MODIFY `quota` INT UNSIGNED NULL DEFAULT NULL,
  MODIFY `nominal` DECIMAL(14,2) NULL DEFAULT NULL;

-- 2. Aturan baru (semua boleh kosong = tidak dibatasi)
ALTER TABLE `vouchers`
  ADD COLUMN `min_purchase` DECIMAL(14,2) NULL DEFAULT NULL AFTER `nominal`,
  ADD COLUMN `max_discount` DECIMAL(14,2) NULL DEFAULT NULL AFTER `min_purchase`,
  ADD COLUMN `max_per_member` INT UNSIGNED NULL DEFAULT NULL AFTER `quota`;

-- 3. Index untuk menghitung pemakaian voucher di transaksi
ALTER TABLE `transactions` ADD INDEX `idx_trx_voucher` (`voucher`(40));

-- 4. Catat migrasinya supaya `php artisan migrate` tidak mencoba membuat ulang.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT x.`migration`, x.`batch` FROM (
    SELECT '2026_11_29_000002_add_voucher_rules' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch`
    FROM `migrations`
) x
WHERE NOT EXISTS (SELECT 1 FROM `migrations` m WHERE m.`migration` = '2026_11_29_000002_add_voucher_rules');

-- Membatalkan (hanya kalau benar-benar perlu; aturan voucher baru hilang):
--   ALTER TABLE `transactions` DROP INDEX `idx_trx_voucher`;
--   ALTER TABLE `vouchers` DROP COLUMN `min_purchase`, DROP COLUMN `max_discount`, DROP COLUMN `max_per_member`;
--   DELETE FROM `migrations` WHERE `migration` = '2026_11_29_000002_add_voucher_rules';
