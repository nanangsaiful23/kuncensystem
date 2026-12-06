# Rencana Multi-Toko — ringkasan diskusi (6–7 Des 2026)

## Masalah
Sistem dipakai 2 toko, masing-masing di server dan database sendiri. Setiap ada barang baru atau barang diubah, admin harus mengerjakannya dua kali.

## Fakta dan keputusan
- Harga jual **dan** harga beli bisa berbeda per toko. Stok tentu per toko.
- Barcode di kedua toko masih berbeda.
- Admin barang hanya 1 orang.
- Ada rencana menambah toko.
- **Arah yang dipilih: 1 server untuk banyak toko.** Daftar barang satu untuk semua toko, sedangkan harga dan stok per toko.
- **Master barang diambil dari toko yang lebih besar.** Toko kecil tidak dicocokkan barcodenya, cukup dibangun ulang lewat **stok opname** (sekalian sidak toko).
- Fitur transfer barang antar toko yang lama (`storeTransferGoodBase` / `getTransferGoodBase`, kirim antar server lewat Guzzle) dulu dicoba tapi gagal. **Boleh dirombak**: di 1 server cukup jadi perpindahan stok antar toko di database yang sama.

## Opsi yang dibahas
| Opsi | Inti | Catatan |
|---|---|---|
| A | 1 server + 1 DB, data diberi `store_id` | **Dipilih**: cocok untuk banyak toko; pekerjaan terbesar |
| B | Server tetap terpisah, data barang didorong dari pusat lewat API | Cadangan; makin repot tiap tambah toko |
| C | Sinkron dua arah | Rawan konflik, tidak disarankan |
| D | Ekspor/impor Excel manual | Hanya untuk awal |

## Kekhawatiran: kasir jadi lambat?
Umumnya tidak:
- Satu transaksi hanya belasan sampai puluhan query ringan. Beberapa ribu transaksi per hari itu ringan bagi MySQL.
- Kasir HP/PC sudah offline-first, jadi scan dan cetak struk tidak menunggu server.
- Yang biasanya berat adalah laporan, dan laporan bisa dijalankan di luar jam ramai.

Risiko yang perlu dijaga:
- Hosting: shared hosting dibatasi, sebaiknya VPS kecil (sekitar 2 vCPU / 4 GB).
- Server mati berarti semua toko kena (admin dan kasir web), jadi backup rutin wajib.
- Bisa dibuat uji beban lokal (simulasi 2–3 toko bersamaan) sebelum diputuskan.

## Tahapan kerja (rencana)
1. Masukkan ekspor database produksi **toko besar** ke DB lokal `kuncen_multitoko`.
2. Rancang tabel: tabel `stores`, kolom `store_id` di transaksi, stok, kas, jurnal, perangkat kasir, pegawai, dll. Harga beli/jual di `good_units` dipisah per toko. Stok dihitung dari riwayat loading dan transaksi, jadi otomatis per toko begitu keduanya punya `store_id`.
3. Sesuaikan kode: sekitar 40 file menyentuh tabel barang; laporan, kasir web, sinkron Kasir HP/PC, dan jurnal disaring per toko.
4. Rombak transfer antar toko menjadi pindah stok di DB yang sama.
5. Uji beban dan uji penuh di lokal.
6. Pindah: toko kecil masuk lewat stok opname, saat toko tutup, dengan backup lebih dulu.

## Belum diputuskan
- Riwayat transaksi, laporan, dan jurnal toko kecil yang lama: dipindahkan, atau cukup diarsip (server lama dibiarkan hanya untuk dibaca)?
- Hosting tujuan (VPS?).

## Lingkungan uji coba
| | Proyek lama | Uji coba multi-toko |
|---|---|---|
| Folder | `C:\project_caca\kuncensystem` | `C:\project_caca\kuncensystem-multitoko` |
| Branch | `main` | `multi-toko` (dari main `a41056a`) |
| DB lokal | `kuncen` | `kuncen_multitoko` (sementara salinan `kuncen`) |
| Server lokal | seperti biasa | launch `kuncen-multitoko`, http://localhost:8086/admin/login |

- `vendor` di folder multi-toko adalah tautan (junction) ke `vendor` proyek lama.
- Perbaikan di `main` digabung berkala ke `multi-toko`. Tidak ada yang masuk ke `main` atau produksi tanpa permintaan.
- Kalau batal: hapus folder `kuncensystem-multitoko`, branch `multi-toko`, dan DB `kuncen_multitoko`.
- MySQL lokal: XAMPP `C:\xamppnew7`. PHP: `C:\php84\php`. Produksi tidak punya terminal (pakai phpMyAdmin/halaman admin).

## Langkah berikutnya
- Tahap 2 selesai (7 Des): desain di [desain-tabel-multi-toko.md](desain-tabel-multi-toko.md), 5 keputusan disetujui (nilai kas dan semua jurnal per toko), dan migrasi sudah dijalankan di `kuncen_multitoko`.
- Berikutnya tahap 3: helper toko aktif dan pilihan toko di halaman admin, lalu harga dan stok dibaca dari `good_unit_prices` / `good_stocks`, dimulai dari `StockService` dan kasir.
- Masih menunggu file ekspor SQL database toko besar dari phpMyAdmin produksi. Migrasi bisa diuji dulu di salinan sekarang, lalu diulang di ekspor produksi.
