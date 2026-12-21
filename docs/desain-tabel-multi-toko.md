# Desain Tabel Multi-Toko (tahap 2) — draf 7 Des 2026

Dasar: [rencana-multi-toko.md](rencana-multi-toko.md). Draf ini disusun dari skema DB lokal `kuncen_multitoko` dan kode branch `multi-toko`. Bagian yang masih perlu keputusan ada di akhir.

## Temuan dari kode yang mengubah rencana
- **Stok tidak disimpan di `good_units`.** Stok dihitung dari riwayat: loading (`good_loading_details`) dikurangi penjualan (`transaction_details`, tanpa retur). `goods.total_loading / total_transaction / last_stock` hanya cache hasil hitungan itu (lihat `app/Services/StockService.php`).
  Artinya, **stok per toko cukup didapat dengan memberi `store_id` pada loading dan transaksi.** Tidak perlu tabel stok baru selain cache.
- Stok opname juga tercatat sebagai loading (lebih) dan transaksi `stock_opname` (kurang). Jadi stok opname otomatis ikut per toko.
- Yang benar-benar tersimpan di `good_units` adalah **harga beli dan harga jual** per satuan. Inilah yang perlu dipisah per toko.
- Kolom `transactions.store` (isinya "ntn getasan", "kuncen", dll.) diisi dari nama aplikasi atau teks tetap, jadi tidak bisa diandalkan. Kolom ini diganti `store_id`.
- Laci kas (Tutup Kasir) sudah per kasir (`cashier:17`). Kalau kasir terikat ke satu toko, laci ikut terikat.

## Prinsip
1. **Satu daftar barang** (master) untuk semua toko. Harga dan stok per toko.
2. Setiap data kejadian (transaksi, loading, jurnal, opname, tutup kasir, dan sebagainya) punya `store_id`.
3. Migrasi bersifat **menambah**, bukan menghapus. Semua data lama otomatis menjadi milik toko nomor 1 (toko besar). Kolom lama (`good_units.buy_price` dan lainnya) baru dihapus setelah semua kode pindah.
4. Toko yang sedang aktif ditentukan dari:
   - admin: pilihan toko di bagian atas halaman (disimpan di session)
   - kasir web: toko milik kasir
   - Kasir HP/PC: toko milik perangkat (`pos_devices.store_id`)

## Tabel baru

### `stores`
| kolom | tipe | catatan |
|---|---|---|
| id | int | 1 = toko besar |
| code | varchar(10) | singkatan, misal `GTS`, `KCN` |
| name | varchar(100) | tampil di struk dan laporan |
| address, phone | varchar | untuk struk |
| receipt_footer | varchar(255) | teks kaki struk |
| is_active | tinyint | |
| timestamps | | |

### `good_unit_prices` (harga per toko)
| kolom | tipe | catatan |
|---|---|---|
| id | bigint | |
| store_id | int | |
| good_unit_id | bigint | |
| buy_price | decimal(12,2) | pindahan `good_units.buy_price` |
| selling_price | decimal(12,2) | pindahan `good_units.selling_price` |
| clearance_normal_price | decimal(12,2) | harga normal sebelum cuci gudang |
| timestamps | | |

Unik `(store_id, good_unit_id)`. `good_units` tetap ada sebagai definisi "barang X punya satuan Y", tanpa harga.
~~Barang baru yang belum punya harga di suatu toko tidak bisa dijual di toko itu.~~ **Diubah di tahap 3c (13 Des):** satuan yang belum punya harga di suatu toko mengikuti harga (normal) toko 1, sampai harganya diubah di toko itu atau disalin lewat Pengaturan > Harga Toko. Selama transisi, harga toko 1 tetap dibaca dari kolom `good_units` (baris toko 1 di tabel ini ikut ditulis sebagai salinannya). Rincian: [rencana-multi-toko.md](rencana-multi-toko.md), bagian "Tahap 3c selesai".

### `good_stocks` (cache stok per toko)
| kolom | tipe | catatan |
|---|---|---|
| id | bigint | |
| store_id | int | |
| good_id | bigint | |
| total_loading, total_transaction, last_stock | decimal(12,2) | pindahan dari `goods` |
| last_loading, last_transaction | date | pindahan dari `goods` |
| is_clearance, clearance_at, clearance_reason, clearance_by, clearance_stock | | cuci gudang per toko (lihat keputusan no. 1) |
| timestamps | | |

Unik `(store_id, good_id)`. Isinya tetap dihitung ulang oleh `StockService`, sekarang per toko.

### `account_balances` (saldo awal akun per toko)
| kolom | tipe | catatan |
|---|---|---|
| id | bigint | |
| store_id | int | |
| account_id | bigint | |
| balance | decimal(15,2) | pindahan `accounts.balance` (saldo awal, dipakai di neraca/laba rugi) |
| timestamps | | |

Unik `(store_id, account_id)`. Akun yang sama (misal Kas di Tangan) punya saldo sendiri di tiap toko.

### `distributor_totals` (aset/untung/rugi distributor per toko, tahap 3e)
| kolom | tipe | catatan |
|---|---|---|
| id | bigint | |
| store_id | int | unik bersama `distributor_id` |
| distributor_id | bigint | |
| total_aset, total_profit, total_rugi | decimal(15,2) | pindahan `distributors.total_*`; dihitung ulang saat neraca disimpan (`Distributor::hitungTotalToko()`) |
| timestamps | | |

Migrasi `2026_12_15_000001_multi_toko_tahap_3e.php` (baris toko 1 diisi dari kolom lama). Kolom lama `distributors.total_*` tetap diisi angka toko 1 sampai tahap 3f.

### `stock_transfers` (pengganti fitur transfer lama, tahap 4, **dibuat 15 Des** dengan bentuk sedikit berbeda: lihat migrasi `2026_12_17_000001` dan rencana-multi-toko.md "Tahap 4 selesai")
| kolom | tipe | catatan |
|---|---|---|
| id | bigint | |
| from_store_id, to_store_id | int | |
| transfer_date | date | |
| status | varchar(10) | `dikirim` lalu `diterima` |
| transaction_id | bigint | transaksi keluar di toko asal (`type = transfer_keluar`) |
| good_loading_id | bigint | loading masuk di toko tujuan (`type = transfer_masuk`) |
| note, role, role_id | | |
| timestamps, deleted_at | | |

Barang dan jumlahnya tetap memakai detail transaksi dan loading, jadi rumus stok tidak berubah. Nilai barang memakai harga beli toko asal.

## Kolom `store_id` di tabel yang sudah ada

| Tabel | Wajib? | Keterangan |
|---|---|---|
| transactions | ya | ganti kolom `store` |
| transaction_details | ya | salinan dari induk, untuk mempercepat hitung stok (lihat di bawah) |
| good_loadings | ya | |
| good_loading_details | ya | salinan dari induk |
| good_prices (riwayat harga) | ya | harga berubah di toko mana |
| journals | ya* | lihat keputusan no. 2 |
| cash_closings, reconciliation_checks | ya | Tutup Kasir dan cek kecocokan per toko |
| stock_opnames, stock_inspections | ya | |
| retur_items | ya | |
| stock_minus_logs, action_logs | ya | |
| stock_snapshots | ya | catatan stok bulanan per toko; unik `period` diganti unik `(store_id, period)` (tahap 3e, migrasi `2026_12_15_000001`) |
| piutang_payments | ya | lihat keputusan no. 3 |
| distributor_ledgers | ya | utang ke distributor per toko |
| scale_ledgers | ya | |
| pos_devices | ya | perangkat kasir milik satu toko; `store_changed_at` (tahap 3d, migrasi `2026_12_14_000001`) = kapan tokonya terakhir diganti, supaya katalog di perangkat diunduh ulang penuh |
| cashiers | ya | toko utama pegawai; toko tambahan di tabel `cashier_stores` (cashier_id, store_id) |
| admins | tidak | kosong = boleh semua toko; diisi = hanya toko itu |
| vouchers | tidak | kosong = berlaku di semua toko (keputusan no. 4) |

**Mengapa `store_id` disalin ke tabel detail?** Hitung stok sekarang cepat karena hanya membaca indeks tabel detail (`idx_td_stock`, `idx_gld_stock`) tanpa join ke induk. Kalau toko hanya ada di induk, setiap hitung stok harus join 270 ribu baris transaksi. Dengan `store_id` di detail, indeks cukup diubah menjadi `(store_id, good_unit_id, deleted_at, …)` dan kecepatannya tetap sama. Nilainya diisi otomatis dari induk lewat event model.

## Tetap satu untuk semua toko
`goods` (kecuali kolom cache stok), `good_units`, `units`, `categories`, `main_categories`, `sub_categories`, `types`, `brands`, `colors`, `seasons`, `season_periods`, `good_photos`, `distributors`, `distributor_good_aliases`, `members`, `accounts` (daftar akun), `delivery_fees`, `ai_settings`, `menu_permissions`.

`goods.is_discontinued` (barang tidak dijual lagi) tetap satu untuk semua toko, karena itu keputusan master barang.

## Langkah migrasi (di `kuncen_multitoko`)
**Status 7 Des 2026: sudah dijalankan** lewat `database/migrations/2026_12_07_000001_add_multi_store_tables.php` (sekitar 6 detik). Hasil yang sudah diperiksa: 9.545 harga dan 8.161 stok tersalin tanpa selisih, saldo awal akun pindah ke `account_balances`, dan hitung stok per toko memakai indeks baru. Migrasi juga sudah diuji dibatalkan lalu dijalankan ulang dengan bersih.
Untuk sementara `store_id` bernilai bawaan 1, supaya kode lama tetap bisa menyimpan data. Nilai bawaan ini dihapus di akhir tahap 3.

1. Buat `stores` dan isi toko 1 (NTN, toko besar) serta toko 2 (Jadigrosir, masih kosong).
2. Tambah kolom `store_id`, lalu isi semua data lama dengan `1`.
3. Salin `good_units.buy_price / selling_price / clearance_normal_price` ke `good_unit_prices` untuk toko 1.
4. Salin cache stok dan data cuci gudang dari `goods` ke `good_stocks` untuk toko 1.
5. Ganti indeks stok di tabel detail.
6. Kolom lama dibiarkan dulu. Kolom itu dihapus di migrasi terpisah setelah tahap 3 selesai dan diuji.

Toko 2 nanti mendapat harga awal dengan disalin dari toko 1, lalu stok awal lewat stok opname (tahap 6).

## Dampak ke kode (bahan tahap 3)
- Sekitar 59 file membaca `buy_price`, 53 file membaca `selling_price`, 48 file membaca `last_stock`, dan 45 file menyentuh `transactions`.
- Rencananya ada satu helper `tokoAktif()` dan scope model (`GoodUnit::denganHarga($storeId)`, `->untukToko($storeId)`), supaya perubahan di tiap file kecil dan seragam.
- `StockService::history()` dan `countersMany()` mendapat parameter toko.
- API Kasir HP/PC (`CatalogController`, `TransactionSyncController`): katalog mengirim harga toko perangkat, dan transaksi masuk ke toko perangkat. Aplikasi HP/PC sendiri hampir tidak berubah.
- `StockOpnameService` yang sekarang menulis teks tetap `'ntn getasan'` ikut diperbaiki.

## Keputusan (disetujui 7 Des 2026)
1. **Cuci gudang per toko.** "Tidak dijual lagi" (`is_discontinued`) tetap untuk semua toko.
2. **Semua jurnal milik satu toko, termasuk nilai kas.** Tidak ada pilihan "Pusat". Akun pemilik (Kas di Nanang, Modal Pemilik, dan lainnya) juga dicatat per toko, karena perhitungan kas selama ini memang terpisah per toko. Laporan bisa per toko atau gabungan. Daftar akun (`accounts`) tetap satu, saldonya dihitung dari jurnal per toko.
3. **Member satu untuk semua toko, piutang per toko.**
4. **Voucher berlaku di semua toko**, dengan pilihan dibatasi ke satu toko (`vouchers.store_id` diisi).
5. **Owner dan admin barang melihat semua toko, supervisor hanya tokonya** (`admins.store_id`).
