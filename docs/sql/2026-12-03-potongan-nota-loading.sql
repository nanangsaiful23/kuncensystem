-- Potongan nota loading (potongan di bawah total nota, bukan per barang).
-- Pengganti migrasi 2026_12_03_000004_add_discount_to_good_loadings.php untuk server tanpa terminal.
-- Tidak wajib: membuka halaman Tambah Loading / Ubah Loading membuat kolom ini otomatis.
-- Jalankan sekali di phpMyAdmin; kalau kolomnya sudah ada, MySQL menolak dengan "Duplicate column" (aman).

ALTER TABLE `good_loadings`
  ADD COLUMN `discount` DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER `total_item_price`;
