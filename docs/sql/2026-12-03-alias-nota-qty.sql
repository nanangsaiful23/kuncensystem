-- Pengganti:
--   php artisan migrate --path=database/migrations/2026_12_03_000003_add_nota_qty_to_distributor_good_aliases.php
--
-- Konversi satuan alias dua arah: "nota_qty satuan nota = unit_qty satuan
-- loading", mis. 12 PCS di nota = 1 pcs (renteng) di toko.
--
-- Cara termudah: buka Tambah Loading Barang atau Alias Barang Distributor
-- sebagai admin; kolom ditambahkan otomatis. File ini hanya cadangan kalau
-- penambahan otomatis gagal. Jalankan SEKALI di phpMyAdmin (tab SQL) pada
-- database toko. Kalau muncul "Duplicate column name 'nota_qty'", kolomnya
-- sudah ada.
--
-- Hanya kolom baru (nilai awal 1 = seperti sebelumnya). Data lama tidak berubah.

ALTER TABLE `distributor_good_aliases`
  ADD COLUMN `nota_qty` decimal(10,3) NOT NULL DEFAULT 1.000 AFTER `unit_qty`;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT x.`migration`, x.`batch` FROM (
    SELECT '2026_12_03_000003_add_nota_qty_to_distributor_good_aliases' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch`
    FROM `migrations`
) x
WHERE NOT EXISTS (SELECT 1 FROM `migrations` m WHERE m.`migration` = '2026_12_03_000003_add_nota_qty_to_distributor_good_aliases');

-- Membatalkan:
--   ALTER TABLE `distributor_good_aliases` DROP COLUMN `nota_qty`;
--   DELETE FROM `migrations` WHERE `migration` = '2026_12_03_000003_add_nota_qty_to_distributor_good_aliases';
