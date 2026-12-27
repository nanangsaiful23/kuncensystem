# Rencana Multi-Toko — ringkasan diskusi (6–7 Des 2026)

## Masalah
Sistem dipakai 2 toko, masing-masing di server dan database sendiri. Setiap ada barang baru atau barang diubah, admin harus mengerjakannya dua kali.

## Fakta dan keputusan
- Harga jual **dan** harga beli bisa berbeda per toko. Stok tentu per toko.
- Barcode di kedua toko masih berbeda.
- Admin barang hanya 1 orang.
- Ada rencana menambah toko.
- **Arah yang dipilih: 1 server untuk banyak toko.** Daftar barang satu untuk semua toko, sedangkan harga dan stok per toko.
- **Master barang diambil dari toko yang lebih besar (NTN).** Stok toko kecil (jadigrosir) dibawa bila barangnya cocok (13 Des, lihat "Toko yang digabung"); sisanya lewat **stok opname** (sekalian sidak toko).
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

## Toko yang digabung (info 13 Des 2026)
| | Toko 1 | Toko 2 |
|---|---|---|
| Nama | NTN (ntnmart; teks lama "ntn getasan") | Jadigrosir (jadigrosir.ntnproject.com) |
| Peran | toko besar, sumber master barang | toko kecil, sistem sama (kuncensystem) |
| Barang | tetap | mengikuti daftar NTN |
| Harga | tetap | disalin dari NTN, lalu boleh diubah |
| Stok | tetap | dibawa dari jadigrosir bila barangnya cocok (lihat pencocokan), sisanya 0 lalu stok opname |

**Pencocokan barang jadigrosir ke NTN (bertingkat):**
1. Barcode sama → otomatis. **Barcode kurang dari 5 karakter tidak dipakai** (biasanya berupa id buatan sistem, jadi hampir pasti berbeda antara NTN dan Jadigrosir). Barcode yang muncul lebih dari sekali di salah satu toko juga tidak dipakai. Barang seperti itu lanjut ke langkah 2.
2. Nama + satuan sama persis setelah dinormalisasi (huruf kecil, spasi rapat) → otomatis.
3. Nama mirip → usulan; admin setuju/tolak.
4. Tidak cocok → stok 0, diisi lewat stok opname.

Satuan dikonversi lewat isi per satuan; satuan yang tidak jelas tidak dicocokkan otomatis. Stok yang terbawa hanya angka awal, tetap disarankan stok opname/sidak bertahap.

**Target:** setelah pemindahan di malam hari H, besok pagi kedua toko sudah jalan di sistem gabungan. Server lama tidak dihapus dan menjadi cadangan.

## Tahapan kerja
1. ~~Rancang tabel dan migrasi~~ (selesai 7 Des, commit `4e2bd18`).
2. **Tahap 3 – sesuaikan kode** (terbesar, ±1–2 minggu):
   a. Model `Store`, helper toko aktif, pilihan toko di halaman admin, toko di akun kasir dan perangkat.
   b. `StockService` per toko (isi `good_stocks`), simpan transaksi/loading/jurnal dengan `store_id`.
   c. ~~Harga per toko: form barang, loading, perubahan harga, kasir web~~ (selesai 13 Des, termasuk obral per toko dan alat salin harga NTN).
   d. ~~API Kasir HP/PC: katalog dan transaksi mengikuti toko perangkat~~ (selesai 14 Des, termasuk login kasir per toko dan katalog penuh saat toko perangkat diganti).
   e. ~~Laporan, jurnal, Tutup Kasir, stok opname, sidak, retur, piutang disaring per toko~~ (selesai 15 Des, lihat "Langkah berikutnya").
   f. ~~Hapus kolom lama dan nilai bawaan `store_id = 1`~~ (selesai 15 Des, lihat "Langkah berikutnya"; harga `good_units` dan `accounts.balance` masih ditunda).
3. ~~**Transfer stok antar toko** di DB yang sama (pengganti fitur lama)~~ (selesai 15 Des, "Tahap 4 selesai" di Langkah berikutnya).
4. ~~**Alat pencocokan barang**: baca DB jadigrosir (diimpor ke DB lokal terpisah), hasilkan daftar cocok otomatis / usulan / tidak cocok, halaman admin untuk setuju/tolak usulan.~~ (selesai 15 Des, "Tahap 5 selesai" di Langkah berikutnya).
5. **Alat pemindahan** (bagian stok selesai 15 Des, "Tahap 6 bagian stok" di Langkah berikutnya; member, piutang, dan saldo awal akun menyusul): dari hasil pencocokan, tulis stok awal toko 2 (satu loading "Stok awal dari Jadigrosir"), salin harga NTN ke toko 2, gabungkan member, bawa sisa piutang sebagai saldo awal piutang toko 2, buat akun kasir/perangkat toko 2. Setiap baris yang dipindah dicatat di tabel log pemindahan (lihat "Cara memastikan pemindahan benar").
   Ditambah halaman **saldo awal akun per toko** (`account_balances`) untuk diisi sendiri oleh pemilik.
6. **Uji penuh dan uji beban** di lokal.
7. **Gladi** dengan ekspor asli kedua toko, dicatat lamanya tiap langkah.
8. **Hari H** (±2–4 jam setelah toko tutup): antrean Kasir HP/PC kosong → ekspor kedua DB → impor ke hosting baru → migrasi multi-toko (`2026_12_07_000001`, `2026_12_14_000001`, `2026_12_15_000001`, `2026_12_16_000001`, `2026_12_17_000001`, `2026_12_18_000001`, `2026_12_19_000001`, `2026_12_19_000002`, lalu fitur yang dibuat sesudahnya: `2026_12_20_000001` logo toko, `2026_12_21_000001` pegawai di beberapa toko, `2026_12_22_000001` pindah laci, `2026_12_23_000001` mutasi bank, `2026_12_23_000002` cek stok rutin, `2026_12_24_000001` broadcast harga WA, `2026_12_25_000001` biaya tambahan nota, `2026_12_27_000001` ubah harga massal; semuanya ikut jalan sekaligus, tidak perlu satu per satu) → impor ekspor Jadigrosir ke database terpisah (`JG_DB_DATABASE`) → jalankan pencocokan barang → admin cek usulan nama mirip → jalankan pemindahan → baca laporan pemeriksaan → isi saldo awal akun toko 2 → pairing ulang perangkat Kasir HP/PC kedua toko ke alamat baru → satu transaksi uji per toko.

Perkiraan total sebelum gladi: 2–4 minggu.

## Keputusan 13 Des 2026
- **Riwayat lama Jadigrosir diarsip**, tidak dipindah. Server lama Jadigrosir dibiarkan hanya untuk dibaca.
- **Saldo akun toko 2 diisi sendiri oleh pemilik** lewat halaman saldo awal akun. Alat pemindahan tidak membawa saldo akun.
- **Member digabung jadi satu daftar.** Dicocokkan lewat nomor HP (angka saja, `08…` = `628…`), lalu nama + alamat sama persis. Yang tidak cocok ditambahkan sebagai member baru. Sisa piutang tiap member Jadigrosir menjadi saldo awal piutang toko 2. Catatan ini khusus, tidak masuk laporan penjualan.
  Karena riwayat diarsip, sisa piutang dihitung di DB lama dengan rumus yang sama dengan `Member::remainingDebt()`. Total sisa piutang ini sebaiknya sama dengan saldo awal akun Piutang Dagang yang diisi pemilik.
- **Pindah hosting.** NTN juga dipasang baru di hosting baru (bukan server NTN yang sekarang). Jadi hari H = ekspor NTN dan Jadigrosir → impor NTN ke hosting baru → migrasi multi-toko → pemindahan Jadigrosir. Kedua server lama tetap utuh sebagai cadangan.

## Belum diputuskan
- Hosting baru yang mana (VPS? spesifikasi?). Saran: VPS kecil sekitar 2 vCPU / 4 GB dengan akses terminal dan backup harian.

## Cara memastikan pemindahan benar
Prinsipnya: tidak ada yang dipindah diam-diam. Semua bisa dilihat sebelum, dicek sesudah, dan dibatalkan.

**1. Sebelum pemindahan: pratinjau pencocokan** (halaman admin, tanpa mengubah data)
- Ringkasan angka: barang Jadigrosir yang berstok = cocok lewat barcode + cocok lewat nama + usulan + tidak cocok. Jumlahnya harus pas.
- Daftar berdampingan: barang Jadigrosir (barcode, nama, satuan, stok) ↔ barang NTN (barcode, nama, satuan), cara cocoknya, dan stok hasil konversi. Bisa disaring per cara cocok dan diunduh ke Excel.
- Penanda khusus untuk yang perlu dilihat manusia: satuan berbeda (dikonversi), stok besar, nilai besar, dan dua barang Jadigrosir yang jatuh ke satu barang NTN.
- Usulan nama mirip: tombol setuju/tolak per baris. Yang ditolak menjadi "tidak cocok".

**2. Saat pemindahan: semua tercatat**
- Tabel log pemindahan: satu baris per barang Jadigrosir, berisi id dan nama lama, stok lama, barang NTN tujuan, stok yang ditulis, cara cocok, dan siapa yang menyetujui. Member dan piutang juga dicatat dengan cara yang sama.
- Stok awal masuk sebagai **satu loading** "Stok awal dari Jadigrosir" di toko 2. Loading ini terlihat di riwayat loading, dan kalau ada yang salah bisa dihapus sekaligus lalu diulang.

**3. Sesudah pemindahan: laporan pemeriksaan otomatis** (hijau = cocok, merah = ada selisih)
- **Jumlah barang:** barang berstok di Jadigrosir lama = barang yang terbawa + barang yang tidak cocok.
- **Nilai stok:** nilai stok lama (stok × harga beli Jadigrosir) = nilai yang terbawa + nilai yang tidak terbawa. Nilai yang tidak terbawa ditampilkan dalam rupiah, supaya terlihat seberapa besar yang masih harus diisi lewat stok opname.
- **Per barang:** stok toko 2 sekarang = stok di log pemindahan (dicek ulang dari hitungan stok, bukan hanya dari log).
- **Member:** member lama = digabung ke member yang ada + member baru. Total sisa piutang lama = total saldo awal piutang toko 2.
- **NTN tidak berubah:** stok, harga, dan saldo NTN sebelum dan sesudah pemindahan harus sama persis.

**4. Besok pagi di toko: cek fisik**
- Sidak acak 20–30 barang di Jadigrosir dengan fitur Sidak yang sudah ada, ditambah 10 barang dengan nilai stok terbesar. Hasilnya langsung terlihat sebagai selisih.
- Kasir mencoba scan beberapa barang: harga dan stok muncul dengan benar.
- Barang yang tidak cocok dicicil lewat stok opname di hari-hari berikutnya.

**5. Gladi lebih dulu.** Semua langkah di atas dijalankan dulu dengan ekspor asli di lokal, jadi hari H hanya mengulang langkah yang sudah terbukti. Waktu tiap langkah juga dicatat.

## Lingkungan uji coba
| | Proyek lama | Uji coba multi-toko |
|---|---|---|
| Folder | `C:\project_caca\kuncensystem` | `C:\project_caca\kuncensystem-multitoko` |
| Branch | `main` | `multi-toko` (dari main `a41056a`) |
| DB lokal | `kuncen` | `kuncen_multitoko` (sementara salinan `kuncen`) |
| Server lokal | seperti biasa | launch `kuncen-multitoko`, http://localhost:8086/admin/login |

- `vendor` di folder multi-toko adalah **salinan** `vendor` proyek lama (sejak 13 Des). Dulu berupa junction, tetapi akibatnya PHP memuat kode `app/` dari folder proyek lama. Kalau `composer.json` berubah di `main`, salin ulang `vendor`.
- Perbaikan di `main` digabung berkala ke `multi-toko`. Tidak ada yang masuk ke `main` atau produksi tanpa permintaan.
- Kalau batal: hapus folder `kuncensystem-multitoko`, branch `multi-toko`, dan DB `kuncen_multitoko`.
- MySQL lokal: XAMPP `C:\xamppnew7`. PHP: `C:\php84\php`. Produksi tidak punya terminal (pakai phpMyAdmin/halaman admin).

## Langkah berikutnya
- **Tahap 3a selesai (13 Des):** model `Store`, `App\Services\TokoAktif` (helper `tokoAktif()`), pilihan toko di header admin, dan isian toko di:
  - Pengaturan > **Pegawai**: setiap pegawai (kasir dan non-kasir) wajib memilih toko utama (`cashiers.store_id`). Sejak 15 Des ada centang **"Juga bekerja di"** (tabel `cashier_stores`, migrasi `2026_12_21_000001_add_cashier_stores.php`, dibuat otomatis saat halaman Pegawai dibuka): pegawai yang bergantian di beberapa toko cukup satu akun. Kasir HP/PC menerima akun bila toko perangkat = toko utama atau toko tambahan. Kasir web masuk ke toko utama dan bisa berpindah toko di header (session `toko_aktif_kasir`, terpisah dari pilihan admin). Kasir beberapa toko tetap BUKAN admin semua toko (`TokoAktif::bisaPilih()` hanya admin; pilihan header lewat `bisaGanti()`/`pilihanToko()`). Tes: `tests/Feature/Stock/MultiTokoPegawaiTest.php`.
  - Pengaturan > **Kasir HP**: setiap perangkat wajib terikat ke satu toko (`pos_devices.store_id`), terlihat di kolom Toko. Kalau toko perangkat diganti, transaksi yang belum terkirim ikut masuk ke toko baru.
  - Pengaturan > **Akun Admin** (halaman baru, hanya superadmin): toko tiap akun admin (`admins.store_id`). "Semua toko" = bisa berpindah toko di header; "Hanya toko X" = hanya melihat toko itu. Sejak 15 Des halaman ini juga membuat akun admin baru dan mengubah nama, login, role, password, dan toko (superadmin tidak bisa menurunkan role-nya sendiri). Tombol Nonaktifkan/Aktifkan: akun admin nonaktif (`is_active` = 0) ditolak saat login dan langsung keluar di halaman berikutnya; superadmin selalu bisa login dan tidak bisa dinonaktifkan (`Admin::bolehLogin()`). Akun lama yang sudah tercatat nonaktif ikut diblokir (keputusan user 15 Des); aktifkan lagi dari halaman ini bila masih dipakai.
- **Tahap 3b dimulai (13 Des):**
  - Transaksi dan loading baru menyimpan toko aktif (`store_id`); detailnya menyalin toko induk (event model).
  - `StockService` menghitung per toko (`history()`, `stock()`, `counters()`, `countersMany()`, `sync()` mendapat parameter toko; tanpa parameter = toko aktif) dan mengisi `good_stocks`. Antrean hitung ulang per toko+barang. Ganti satuan dasar menghitung ulang semua toko.
  - `goods.total_loading / total_transaction / last_stock` tetap diisi untuk **toko 1** selama kode lama masih membacanya. Karena itu Cek Kecocokan, `stock:sync`, dan audit jurnal sementara memeriksa toko 1 saja.
  - Catatan stok minus (`stock_minus_logs`) per toko.
  - Tes: `tests/Feature/Stock/MultiTokoAkunTest.php` dan `MultiTokoStokTest.php`. Tes cabang ini memakai DB **`kuncen_multitoko_test`** (diatur di `phpunit.xml`), dan `StockTestCase` menjalankan migrasi multi-toko di DB tes itu, supaya `kuncen_test` milik `main` tidak berubah.
- **Tahap 3b selesai (13 Des):**
  - **Jurnal per toko.** Jurnal baru mengisi `store_id` sendiri (event model). Jurnal loading, transaksi transfer, dan Tutup Kasir mengikuti toko dokumennya; jurnal lain (manual, penjualan tunai harian, HPP, biaya, piutang) memakai toko aktif.
    - Model `Journal` (dan `CashClosing`, `ReconciliationCheck`) hanya melihat data toko aktif lewat trait `App\Models\Concerns\MilikToko`. Akibatnya jurnal harian penjualan tunai/HPP/piutang terpisah per toko, dan Daftar Jurnal, laporan, Tutup Kasir, serta Cek Kecocokan otomatis per toko.
    - Query mentah `DB::table('journals')` di laporan keuangan, neraca bulanan, ringkasan owner, Tutup Kasir, Cek Kecocokan, dan tutup buku sudah menyaring `store_id`.
    - Mengubah atau membatalkan transaksi/loading milik toko lain (mis. admin semua toko yang sedang di toko 1) dijalankan untuk toko dokumen itu (`TokoAktif::tokoLain()` + `pakai()`). Jurnal pembalik, loading pembalik, dan stoknya masuk ke toko dokumen.
    - Tutup buku dan kunci periode per toko (`PeriodLock` disimpan per toko; `kuncen:close-year 2025 --toko=2`).
    - Saldo awal akun: `Account::saldoAwal()`. Toko 1 tetap memakai `accounts.balance`; toko lain memakai `account_balances` (0 sampai halaman saldo awal per toko dibuat di tahap 5). Laporan lama di `Admin\MainController` (laba rugi/neraca versi lama) masih membaca `accounts.balance` langsung.
    - `kuncen:audit` memeriksa semua toko aktif satu per satu (atau `--toko=2`).
  - **Stok dibaca dari `good_stocks` toko aktif.**
    - `Good::joinStokToko()`, `Good::kolomStokToko()`, `Good::sqlStok()`, scope `Good::denganStokToko()`, dan `Good::urutkan()` dipakai di daftar barang, stok habis, harga grosir, cari barang (kasir web), katalog Kasir HP/PC (toko perangkat), stok opname (barang minus), sidak, perputaran barang, reorder, ringkasan owner, nilai stok, laporan keuangan (nilai persediaan), aset distributor, barang sering hilang, catatan stok bulanan, chatbot, pencarian, pencocokan loading, rangkuman kategori, dan pemetaan kategori.
    - Accessor `last_stock` / `total_loading` / `total_transaction` / `last_loading` / `last_transaction` di model `Good`: di toko 1 membaca kolom `goods` (cache toko 1, sama dengan `good_stocks` toko 1), di toko lain membaca `good_stocks` (relasi `stokToko`). Nilai yang baru diisi kode (teks tampilan lama) tidak ditimpa.
    - `goods.*` tetap diisi sebagai cache toko 1.
    - Cek Kecocokan, `stock:sync` (`--toko=2`, tanpa opsi = semua toko), tombol "Samakan stok" di dashboard, dan `kuncen:audit` memeriksa `good_stocks` per toko.
  - **`good_stocks.last_loading` / `last_transaction`** diisi `StockService::sync()` dari riwayat toko itu (tanggal loading terbaru dan tanggal transaksi terbaru yang belum dihapus).
  - **Isi awal `good_stocks` toko 2:** halaman baru Pengaturan > **Stok Toko** (superadmin, tombol "Isi stok awal" per toko) dan `php artisan stock:isi-toko 2`. Keduanya membuat baris stok 0 untuk barang yang belum punya baris, lalu menyamakan barang yang sudah punya riwayat di toko itu. Aman diulang. Di hari H jalankan sesudah migrasi multi-toko, sebelum stok awal Jadigrosir dimasukkan.
  - Tes: `MultiTokoJurnalTest.php` dan `MultiTokoGoodStocksTest.php`. Tes lama yang mengisi `goods.last_stock` langsung sekarang memakai `aturStokTercatat()` di `StockTestCase`. Seluruh suite: 299 tes lulus.
- **Tahap 3c selesai (13 Des): harga per toko.**
  - **Aturan baca harga** (`GoodUnit`, `App\Services\HargaToko`), polanya sama dengan stok di 3b:
    - **Toko 1 (NTN)** tetap memakai kolom `good_units.buy_price / selling_price / clearance_normal_price`. Baris `good_unit_prices` toko 1 hanya salinannya dan ikut ditulis setiap harga toko 1 berubah, supaya kolom lama bisa dihapus di 3f tanpa memindah data lagi.
    - **Toko lain** memakai baris `good_unit_prices` toko itu. Kalau barisnya belum ada (atau kolomnya kosong), harga **mengikuti NTN**. Saat NTN sedang obral, yang diikuti adalah harga normal NTN (`clearance_normal_price`), bukan harga obralnya. `clearance_normal_price` tidak pernah mengikuti toko lain.
    - Alasan memilih "mengikuti NTN" daripada "tidak bisa dijual" (rencana awal di desain tabel): barang baru dibuat oleh admin barang di NTN, jadi barang itu langsung bisa dijual di Jadigrosir dengan harga NTN tanpa langkah tambahan. Harganya baru terpisah setelah diubah di toko itu atau disalin.
    - Kode yang membaca `$unit->buy_price` / `$unit->selling_price` (model) otomatis mendapat harga toko aktif lewat accessor. Mengisi harga lalu `save()` / `update()` / `create()` / `forceFill()` di toko lain menulis `good_unit_prices` toko itu dan **tidak** mengubah `good_units`. Harga yang disamakan dengan harga NTN tetap tersimpan sebagai harga toko itu. Satuan baru yang dibuat di toko lain juga menjadi harga awal NTN.
    - Query mentah memakai `GoodUnit::sqlHarga('buy_price', 'gu')` (subquery `good_unit_prices` untuk toko selain 1). Untuk daftar model ada `with('hargaPerToko')` dan `GoodUnit::kolomHargaToko()`.
  - **Form barang & perubahan harga:** form Ubah Harga menampilkan dan menyimpan harga toko aktif (ada keterangan nama tokonya). Riwayat harga (`good_prices`) dicatat dan dilihat per toko (trait `MilikToko`), termasuk daftar "harga belum dicek" di dashboard admin/kasir. Jurnal laba kenaikan harga / penyusutan memakai stok dan harga toko aktif, dan jurnalnya milik toko itu.
  - **Loading:** harga beli/jual dari loading memperbarui harga toko loading itu (lewat model, toko aktif = toko loading; mengubah loading toko lain berjalan di `pakai(toko dokumen)`).
  - **Kasir web, Kasir HP/PC, harga grosir:** pencarian barang kasir, HPP penjualan (`transaction_details.buy_price`), katalog Kasir HP/PC (harga toko perangkat; tarikan `?since=` ikut memuat barang yang harga tokonya berubah), dan daftar Harga Grosir memakai harga toko aktif/perangkat. Voucher tidak membaca harga satuan (dihitung dari total belanja), jadi tidak berubah.
  - **Obral per toko:** status obral (`is_clearance`, `clearance_at`, `clearance_reason`, `clearance_by`, `clearance_stock`) di `good_stocks` toko itu, harga normal selama obral di `clearance_normal_price` toko itu. Kolom obral di `goods` tetap diisi sebagai cache toko 1. Perputaran Barang, Rekomendasi Reorder, jendela/label/teks WA obral, dan Catatan Stok Bulanan membaca obral toko aktif.
    - **Discontinue tetap untuk semua toko** (keputusan 7 Des). Karena itu: discontinue manual mengakhiri obral di semua toko (harga tiap toko kembali normal). "Habis obral" baru men-discontinue barang kalau stoknya di semua toko aktif sudah habis; selama toko lain masih punya stok, obral di toko yang sudah habis tetap tercatat (tidak disarankan order).
  - **HPP / nilai persediaan / laporan** yang membaca harga beli satuan memakai harga toko aktif: nilai persediaan (laporan keuangan, termasuk nilai kotak retur), aset distributor, ringkasan owner, laporan stok akhir & retur, perputaran, reorder, rangkuman kategori, chatbot, pencocokan loading, Catatan Stok Bulanan (harga beli masa lalu dari riwayat harga toko itu), dan Efisiensi Belanja (cache per toko).
  - **Salin harga NTN ke toko lain:** halaman baru Pengaturan > **Harga Toko** (superadmin, tombol "Salin harga NTN" per toko, dengan ringkasan satuan yang punya harga sendiri / mengikuti NTN / beda dari NTN) dan `php artisan harga:salin-toko 2`. Keduanya membuat baris harga untuk satuan yang belum punya harga di toko itu (barang obral NTN disalin harga normalnya) dan menyamakan baris toko 1 dengan `good_units`. Harga yang sudah ada tidak ditimpa, jadi aman diulang. Di hari H jalankan sesudah migrasi multi-toko (bersama "Isi stok awal").
  - Tes: `MultiTokoHargaTest.php` dan `MultiTokoObralTest.php`. Seluruh suite: 311 tes lulus.
- **Tahap 3d selesai (14 Des): API Kasir HP/PC mengikuti toko perangkat.**
  - Yang sudah dari 3a–3c: toko aktif API = `pos_devices.store_id` (`TokoAktif`), transaksi HP/PC tersimpan dengan toko perangkat, katalog memakai stok `good_stocks` dan harga `good_unit_prices` toko perangkat.
  - **Info toko ke aplikasi:** respons `/pair` dan `/ping` membawa `device.store` (`id, code, name, address, phone, receipt_footer` dari tabel `stores`). Aplikasi lama mengabaikannya.
  - **Login kasir per toko:** `/login` menolak akun kasir yang tokonya (`cashiers.store_id`) beda dengan toko perangkat (403, `code: store_mismatch`, pesannya menyebut kedua toko). Pemeriksaan ini hanya saat login (online). Transaksi yang sudah dibuat tetap diterima saat sinkron dan masuk ke **toko perangkat** (penjualan sudah terjadi di toko itu), mis. kasir yang tokonya dipindah sesudah login di HP.
  - **Toko perangkat diganti:** kolom baru `pos_devices.store_changed_at` (migrasi `2026_12_14_000001_add_store_changed_at_to_pos_devices.php`, diisi otomatis oleh model `PosDevice` saat `store_id` berubah). Tarikan katalog `?since=` yang lebih lama dari waktu itu dijawab **penuh** (`full: true`), dan aplikasi HP/PC yang sekarang pun sudah mengganti seluruh data barangnya kalau `full: true`. Jadi harga & stok toko lama tidak tertinggal, **tanpa** mengubah aplikasi. Pesan simpan di Pengaturan > Kasir HP menyebut hal ini.
  - **Daftar batal/ubah** (`/transactions/cancelled`, `/transactions/changed`) hanya berisi transaksi toko perangkat, ditambah transaksi perangkat itu sendiri (supaya riwayat lamanya tetap ikut walau tokonya diganti). Isi transaksi toko lain tidak lagi terkirim ke perangkat.
  - **Pengaturan > Kasir HP:** kotak kode pasang menyebut toko perangkat. Daftar transaksi ditolak menyebut toko perangkatnya (halaman ini superadmin, semua toko). Cek Kecocokan sudah menyaring penolakan per toko perangkat sejak 3b.
  - **Tutup Kasir:** daftar status perangkat Kasir HP/PC ("sudah terkirim semua?") hanya perangkat toko aktif (`TutupKasir::devices()`).
  - **Aplikasi HP/PC:** hanya satu baris baru "Toko" di Pengaturan > Sambungan ke server (`mobile/kasir-hp/src/views/pengaturan.js` dan `desktop/kasir-pc/src/views/pengaturan.js`), tampil kalau server mengirim `device.store`. Baru terlihat sesudah APK/PC dibangun ulang; tanpa itu semua fungsi di atas tetap jalan.
  - Tes: `MultiTokoKasirHpTest.php`. `TabelMultiToko` ikut menjalankan migrasi `2026_12_14_000001`. Seluruh suite: 317 tes lulus. Migrasi itu sudah dijalankan di DB lokal `kuncen_multitoko`.
  - **Belum / sengaja tidak di 3d:**
    - **Kepala & kaki struk** HP/PC tetap pengaturan di perangkat (Pengaturan > Struk, bawaan "NTN MART"), belum memakai `stores.address/phone/receipt_footer`. Perangkat Jadigrosir yang dipasang ulang di hari H tetap memakai pengaturan struknya sendiri (pasang ulang ke server lain tidak menghapusnya). Perangkat baru Jadigrosir: isi nama toko di Pengaturan > Struk. Kalau nanti mau memakai data server, ubah `receiptSettings()` di `mobile/kasir-hp/src/sales.js` (sekalian isi alamat/telepon toko di tabel `stores`). Jangan memakai `stores.name` mentah sebagai bawaan, karena nama toko 1 = "NTN", sedangkan struk sekarang "NTN MART".
    - **Voucher** tidak dipakai Kasir HP/PC (API selalu tanpa voucher). Batas voucher per toko di kasir web: selesai di 3e.
    - **Panduan laci per kasir di Tutup Kasir** (`TutupKasir::panduanPerKasir`): sudah per toko sejak 3e.
    - **`pos_sync_rejects`** tidak punya `store_id` sendiri, tokonya mengikuti perangkat. Kalau perangkat dipindah toko, penolakan lamanya ikut pindah ke Cek Kecocokan toko baru. Jarang terjadi, dibiarkan.
    - **Transaksi yang belum terkirim saat toko perangkat diganti** masuk ke toko baru (keputusan 3a). Sebelum mengganti toko perangkat, pastikan antreannya kosong.
    - Kolom teks lama **`transactions.store`** dari HP/PC (dan kasir web) masih `'ntn getasan'`. Tidak ada kode yang membacanya; dihapus di 3f bersama kolom lama lain.
- **Tahap 3e selesai (15 Des): laporan dan data pendukung per toko.**
  - **Cara kerjanya:** model `Transaction`, `TransactionDetail`, `GoodLoading`, `GoodLoadingDetail`, `StockOpname`, `StockInspection`, `ReturItem`, `PiutangPayment`, `DistributorLedger`, dan `ScaleLedger` memakai trait `MilikToko`: lewat model hanya terlihat baris toko aktif, dan baris baru diisi toko aktif. Detail transaksi/loading mengikuti toko induknya (`tokoBaru()`), dan relasi induk↔detail dibaca tanpa saringan toko. Jadi semua daftar dan laporan yang memakai model (daftar transaksi/loading/retur/stok opname/sidak, detail member, piutang, buku besar distributor, grafik penjualan, Laporan Penjualan, laporan harian kasir, riwayat barang) otomatis per toko. Query yang lupa disaring jadi "tidak terlihat", bukan tercampur.
  - **Dokumen lewat URL** (`/transaction/{id}`, `/good-loading/{id}`, cetak barcode loading, `/stock-opname/{id}/detail`, `/sidak-stok/{id}`, admin dan kasir): middleware baru `toko.dokumen` (`App\Http\Middleware\TokoDokumen`). Dokumen toko lain hanya bisa dibuka admin semua toko (`admins.store_id` kosong), dan seluruh request (lihat, cetak, ubah, hapus, batal) berjalan di toko dokumen itu (`TokoAktif::pakai`). Kasir dan admin yang terikat toko mendapat 404. `TokoAktif::tokoLain()` sekarang juga 404 untuk mereka.
  - **Query mentah yang disaring:** ringkasan transaksi (resume total & per barang), panduan laci per kasir dan jumlah transaksi perangkat hari ini di Tutup Kasir, nilai kotak retur di nilai persediaan, Barang Sering Hilang, "terakhir dicek" (sidak/stok opname) di Perputaran, penyebab stok keluar (`StockOutflow`), loading terakhir di Reorder, belanja di Efisiensi Belanja, isi pilihan distributor/checker loading dan jenis detail transaksi (helper), daftar member (total belanja di toko aktif), dan aset/untung/rugi per distributor (`Distributor::detailAsset`, `totalUntung`, `totalRugi`). Penjualan di Perputaran/Reorder (`salesPerGood`) per toko lewat model.
  - **Laporan lama (dashboard admin, Neraca `admin/scale`):** jurnal toko aktif dan saldo awal toko aktif (`Account::saldoAwal`), bukan `accounts.balance`.
  - **Stok opname:** `stock_opnames.store_id` diisi (toko aktif); jurnal SO ikut toko SO (`Journal::INDUK` + `stock_opname`). **Log** (`action_logs`) memakai toko dokumen yang diubah.
  - **Aset/untung/rugi distributor:** tabel baru `distributor_totals` (per toko), dihitung ulang saat neraca disimpan (`Distributor::hitungTotalToko()`, ±2 detik di data lokal). Daftar Distributor membaca tabel ini (`Distributor::denganTotalToko()`). Kolom lama `distributors.total_*` tetap diisi angka toko 1 sampai 3f.
  - **Catatan Stok Bulanan** (`stock_snapshots`): satu catatan per toko per bulan (unik `(store_id, period)`).
  - **Voucher:** voucher dengan `vouchers.store_id` hanya bisa dipakai di toko itu (kasir web: "Voucher X hanya berlaku di <toko>"). Form voucher punya pilihan "Berlaku di toko" (tampil kalau toko aktif lebih dari satu; kosong = semua toko). Kuota dan batas per member dihitung dari pemakaian di **semua toko**.
  - **API Kasir HP/PC tidak berubah:** sinkron transaksi memakai query mentah (cek `client_uuid` dobel tetap lintas toko; daftar batal/ubah tetap "toko perangkat + perangkat ini").
  - Migrasi baru `2026_12_15_000001_multi_toko_tahap_3e.php` (`distributor_totals`, unik snapshot per toko). Aman diulang. Sudah dijalankan di DB lokal `kuncen_multitoko` (`--path`); hasilnya: total toko 1 sama dengan kolom lama (selisih 0). Menu Efisiensi Belanja juga menjalankannya kalau tabel catatan stok belum ada.
  - Tes: `MultiTokoLaporanTest.php` (7 tes). `TabelMultiToko` ikut menjalankan migrasi `2026_12_15_000001`.
  - **Sengaja tidak / belum di 3e:**
    - `stock_inspection_details`, `stock_opname_details`, `stock_snapshot_goods` tidak punya `store_id`; tokonya mengikuti induk (query mentahnya menyaring induk).
    - Daftar pemakaian di detail voucher berisi transaksi semua toko (sesuai kuota lintas toko); membuka nota toko lain dari situ tetap butuh admin semua toko.
    - Halaman Pengaturan > Kasir HP tetap semua toko (superadmin).
    - Indeks pencarian barang (cache) berisi stok saat dibuat; urutan hasil akhir sudah memakai stok toko aktif.
    - Menulis harga toko lain hanya lewat model `GoodUnit`. Kode baru jangan menulis `good_units.buy_price` dengan query mentah, karena itu hanya mengubah harga toko 1.
    - Kode baru yang membaca transaksi/loading/stok opname/sidak/retur/piutang dengan `DB::table` atau SQL mentah **harus** menyaring `store_id = tokoAktif()` sendiri (model sudah otomatis).
- **Tahap 3f selesai (15 Des): kolom lama dan `DEFAULT 1` dihapus.** Migrasi baru `2026_12_16_000001_multi_toko_tahap_3f.php` (aman diulang, punya `down()`):
  - **`goods`:** kolom stok (`total_loading, total_transaction, last_stock, last_loading, last_transaction`), kolom obral (`is_clearance, clearance_at, clearance_reason, clearance_by, clearance_stock`), dan indeks `idx_goods_clearance` dihapus. Sebelumnya, barang yang belum punya baris `good_stocks` toko 1 disalin dari kolom lama (baris yang sudah ada tidak diubah). Semua toko, termasuk NTN, membaca stok dan obral dari `good_stocks`: accessor `Good`, `joinStokToko()`, dan `denganStokToko()`.
  - **`transactions.store`** dihapus. Tidak ada pembacanya, dan isinya ('ntn getasan' dan lain-lain) ikut hilang.
  - **`distributors.total_aset / total_profit / total_rugi`** dihapus. Baris `distributor_totals` toko 1 yang belum ada disalin lebih dulu.
  - **`DEFAULT 1` pada `store_id` dicabut** di 19 tabel dokumen: transaksi, loading, jurnal, tutup kasir, cek kecocokan, stok opname, sidak, retur, stok minus, log, catatan stok, piutang, buku besar distributor, neraca, `pos_devices`, dan `cashiers`.
    - Insert tanpa `store_id` sekarang gagal dengan pesan "Field 'store_id' doesn't have a default value". Dulu baris seperti itu diam-diam masuk NTN.
    - Seeder dan pendaftaran kasir (`Cashier\Auth\RegisterController`) kini mengisi `store_id`.
  - **Indeks `idx_td_stock` dan `idx_gld_stock` dihapus.**
    - Dasarnya: EXPLAIN pada 72 query laporan di data lokal. Hanya riwayat barang (`Good::goodTransactionWithTrashed` dan `goodLoadingWithTrashed`) yang masih memakai indeks itu.
    - Kedua query itu kini ikut menyaring `store_id` tabel detail, jadi memakai `idx_*_stock_toko`. Waktunya sama untuk barang tersibuk: ±200 ms (jumlah) dan ±700 ms (halaman).
  - **Kode yang berubah:**
    - `StockService` dan `stock:sync` tidak lagi menulis ke `goods`.
    - Controller loading, transaksi (web, internal, retur) dan stok opname tidak lagi menulis kolom stok atau `store`.
    - Model `Good` membuang atribut stok/obral sebelum menyimpan, jadi kode lama yang masih mengisinya tidak error.
    - `Season::tabelAda()` kini memeriksa `good_stocks.is_clearance`. Ini menutup perangkap yang membuat migrasi lama menambah kolom obral lagi.
    - Migrasi lama `2026_11_26_000002` (stok minus) dan `2026_11_27_000001` (obral & musim) tidak lagi membaca atau menambah kolom lama.
  - **Katalog Kasir HP/PC (`?since=`):** dulu perubahan stok ikut terkirim karena controller menulis kolom stok `goods`, sehingga `goods.updated_at` berubah. Sekarang katalog juga mengirim barang yang `good_stocks.updated_at` di toko perangkat berubah. Penjualan di toko lain tidak ikut mengirim ulang barang itu.
  - **Temuan, tidak diubah:** `Distributor::detailAsset()` tidak dipanggil di mana pun (halaman aset memakai `detailAssetFromGood`). Sejak saringan toko di 3e, query-nya lebih dari 10 menit di data lokal. Kalau mau dipakai lagi, mulai subquery transaksinya dari barang (`STRAIGHT_JOIN goods → good_units → transaction_details`): sudah dicoba, ±3 detik dan hasilnya sama persis. Atau hapus saja fungsinya.
  - Indeks pencarian barang (chatbot) memakai stok toko 1 dari `good_stocks`.
  - **Tes:**
    - Baru: `MultiTokoKolomLamaTest.php` (10 tes). `TabelMultiToko` ikut menjalankan migrasi `2026_12_16_000001`.
    - Tes yang dulu menulis kolom lama kini memakai `aturStokTercatat()` atau `good_stocks`, dan insert mentah di tes mengisi `store_id`.
    - `TabelTutupKasir` melewati isi awal stok minus dari `goods.last_stock`.
  - **Sudah dijalankan di DB lokal `kuncen_multitoko`** (`--path`, 0,4 detik):
    - Isi `good_stocks` dan `distributor_totals` toko 1 sama persis sebelum dan sesudah (md5). Sebelumnya kolom lama `goods` juga sudah sama dengan `good_stocks` toko 1 (selisih 0).
    - `stock:sync --dry-run`: toko 1 berbeda 6 barang, toko 2 berbeda 0. Keenamnya sudah ada sebelum 3f: baris `good_stocks` yang belum dihitung ulang sejak diisi 7 Des dari kolom lama. Bisa dibereskan dengan `stock:sync`, belum dijalankan.
    - Halaman berat dibuka dengan data lokal tanpa error, antara lain: dashboard, detail dan riwayat barang tersibuk, daftar barang, daftar dan detail distributor, Perputaran, Reorder, Owner, Laporan Penjualan, dan Neraca.
  - **Uji naik → turun → naik di salinan DB:**
    - `up` dua kali menghasilkan kondisi yang sama.
    - `down` mengembalikan kolom (urutannya sama), indeks, dan `DEFAULT 1`. Isinya diambil dari `good_stocks`/`distributor_totals` toko 1. Hanya `transactions.store` yang tidak kembali: kolomnya terisi nama toko ('NTN'), bukan teks lama.
    - Barang dan distributor tanpa baris toko 1 disalin persis dari kolom lama sebelum kolomnya dihapus.
  - **Perhatian saat menggabung `main` ke `multi-toko`:**
    - Kode di `main` masih menulis kolom-kolom yang sudah dihapus, misalnya `$good->update(['last_stock' => ...])`, `'store' => 'ntn getasan'`, dan insert tanpa `store_id`.
    - Setiap kali menggabung, cari kode baru yang menulis kolom yang sudah dihapus. Model `Good` membuang atribut stok/obral, tetapi `DB::table('goods')->update([...])`, `transactions.store`, dan insert mentah tanpa `store_id` akan error.
  - **Catatan kecil:** kalau tabel `stock_snapshots` baru dibuat kemudian (Catatan Stok Bulanan menjalankan migrasi 3e), `store_id`-nya kembali ber-`DEFAULT 1`. Ini tidak berbahaya karena kode selalu mengisinya, dan menjalankan ulang migrasi 3f mencabutnya lagi.
  - **Masih ditunda:**
    - `good_units.buy_price / selling_price / clearance_normal_price`: harga toko 1, yang masih dibaca langsung oleh kasir dan loading. Dikerjakan sesudah uji kecepatan kasir & loading toko 1. Ingat perangkap `SkemaCekObral::hargaObralAda()`.
    - `accounts.balance`: dikerjakan bersama halaman saldo awal per toko (tahap 5).
- **Tahap 4 selesai (15 Des): transfer stok antar toko.** Menu Barang > **Transfer Stok** (`/admin/transfer-stok`, hak akses `barang.transfer`, bawaan supervisor ke atas; tampil kalau toko aktif lebih dari satu). Menggantikan "Transfer Barang" lama yang berhenti di `dd()`; `/admin/good/transfer` sekarang dialihkan ke menu baru.
  - **Alur (keputusan user): kirim lalu terima.** Toko asal memilih toko tujuan dan barang (scan barcode / cari nama, pilih satuan). Begitu disimpan, stok asal berkurang. Stok tujuan baru bertambah setelah toko tujuan membuka transfer itu dan menekan **Terima**. Admin semua toko harus memilih toko tujuan di header dulu.
  - **Jumlah datang beda:** penerima mengubah kolom Diterima. Transaksi dan jurnal toko asal ikut disamakan dengan jumlah datang. Barang yang tidak datang dianggap tidak jadi dikirim (stoknya kembali ke toko asal). Kalau benar-benar hilang, selisihnya akan muncul di stok opname toko asal. Jumlah kiriman semula tetap tersimpan di `stock_transfer_details.quantity_sent`.
  - **Pembukuan = kebiasaan lama (Utang Dagang), keputusan user.** Data NTN menunjukkan kiriman antar toko selama ini dicatat sebagai loading kredit 2101 dari distributor "Toko Kuncen" dan transaksi internal 2101 ("hutang dagang <distributor>"). Transfer memakai pola yang sama:
    - toko asal: transaksi internal type `2101` + jurnal `hutang dagang <distributor toko tujuan>` D 2101 / K 1141 (Detail Distributor > pembayaran internal);
    - toko tujuan: loading `type = transfer`, `payment = 2101`, distributor = toko asal, jurnal `good_loading` D 1141 / K 2101 (Detail Distributor > utang dagang).
    - Nilainya harga beli toko asal. Kalau laporan kedua toko digabung, 2101-nya saling hapus.
  - **Distributor wakil toko:** `stores.distributor_id`. Kosong = otomatis distributor "Toko <nama>" (dibuat saat transfer pertama). Superadmin bisa memilih distributor lain di bawah daftar transfer.
    - **Toko Kuncen = Jadigrosir** (info user 15 Des). Migrasi `2026_12_17_000001` otomatis mengisi wakil Jadigrosir (code JG) dengan distributor "Toko Kuncen" kalau ada, jadi utang dagang NTN ↔ Toko Kuncen yang lama menyambung di pembukuan NTN. NTN memakai "Toko NTN" (otomatis).
    - Riwayat pembukuan Jadigrosir lama diarsip, jadi sisa utang Jadigrosir ke NTN di server lama tidak ikut terbawa ke toko 2. Kalau perlu, sisa itu dimasukkan lewat saldo awal akun toko 2 (tahap 6).
  - **Harga (keputusan user: harga beli harus sama):** saat diterima, harga beli satuan itu di toko tujuan disamakan dengan toko asal. Stok lama toko tujuan dinilai ulang dengan aturan loading (naik: D 1141 / K 5215; turun: D 5215 / K 1141), dan perubahan dicatat di riwayat harga toko tujuan. Harga jual toko tujuan tidak diubah. Kalau toko tujuan masih "mengikuti NTN", harganya sudah sama, jadi tidak ada yang ditulis.
  - **Batal:** hanya dari toko asal selama belum diterima. Transaksi dan jurnalnya dihapus, stok kembali, status `batal`.
  - **Kunci:** transaksi dan loading hasil transfer tidak bisa diubah, dihapus, atau dibatalkan dari menu Transaksi/Loading (`TransferStok::tolakTransaksi/tolakLoading`, dipanggil dari `StockOpnameService::tolak*` yang sudah ada di semua jalur edit/hapus).
  - Kode: `App\Services\TransferStok`, model `StockTransfer` / `StockTransferDetail`, `Admin\TransferStokController`, view `admin/transfer-stok/*`. Migrasi `2026_12_17_000001_transfer_stok_antar_toko.php` (aman diulang, punya `down()`), sudah dijalankan di DB lokal `kuncen_multitoko`.
  - Tes: `TransferStokTest.php` (9 tes, termasuk alur lewat halaman admin). Seluruh suite: 352 tes, 3 gagal yang memang sudah gagal sebelumnya (PenataanKategori ×2, ChatbotPencarian cari barang).
  - **Deploy:** jalankan migrasi `--path` di atas. Kalau server memakai cache config (`bootstrap/cache/config.php`), jalankan `php artisan config:clear` supaya menu `barang.transfer` dikenal.
  - **Belum:** transfer dari Kasir HP/PC atau halaman kasir (hanya admin); cetak surat jalan.
- **Tahap 5 selesai (15 Des): alat pencocokan barang.** Menu Pengaturan > **Pencocokan Barang** (`/admin/pencocokan-barang`, superadmin) dan `php artisan pencocokan:barang 2` (`--ulang` = buang keputusan admin). Tidak mengubah barang, stok, atau harga; hasilnya hanya di tabel baru `pencocokan_barang` (migrasi `2026_12_18_000001_pencocokan_barang.php`, aman diulang, sudah dijalankan di `kuncen_multitoko`).
  - **Database Jadigrosir dibaca lewat koneksi `jadigrosir`** (`config/database.php`): `.env` `JG_DB_DATABASE` (bawaan `kuncen_jadigrosir`), host/user/password bawaan sama dengan DB utama (`JG_DB_HOST/USERNAME/PASSWORD` kalau beda). Halaman menampilkan nama DB, jumlah barang berstok, dan waktu transaksi terakhir, supaya terlihat ekspornya yang terbaru.
  - **Yang dicocokkan:** barang Jadigrosir yang belum dihapus dan `goods.last_stock > 0`. Stok minus tidak dibawa (ditampilkan jumlahnya).
  - **Aturan (urut):**
    1. Barcode sama → otomatis. Barcode < 5 karakter **tidak dipakai**, begitu juga barcode yang sama dengan id barangnya sendiri (jaga-jaga kalau id sudah 5 digit) dan barcode yang muncul lebih dari sekali di salah satu toko (`PencocokanBarang::barcodeTerpakai()`).
    2. Nama sama setelah dinormalisasi (huruf kecil, tanda baca/spasi, "350ml" = "350 ml", gram/gr = g, liter/ltr = l, "6.000" = "6000") → otomatis kalau satuannya sama. Nama dibandingkan dengan **nama lengkap NTN (jenis + nama, `Good::formatName`)** dan dengan **nama NTN tanpa jenis**: banyak barang NTN disimpan tanpa jenisnya (jenis "Sapu" + nama "nagata 341"; jenis "Bumbu Dapur" + nama "Masako ayam"). Nama satu kata yang hanya sama tanpa jenis, nama sama tapi satuan beda, dan nama yang dipakai beberapa barang NTN → usulan.
    3. Nama mirip (skor ≥ 0,6: Dice berbobot kata jarang, salah ketik 1 huruf dihitung 0,8, angka/ukuran yang tidak sama sama sekali menjatuhkan skor; nilai tertinggi dari nama lengkap dan nama tanpa jenis) → usulan. Barang NTN yang sudah dipakai hasil otomatis tidak dijadikan usulan utama, tetapi tetap muncul di pilihan calon dengan tanda "sudah dipakai" (bisa saja barang dobel di Jadigrosir yang stoknya memang digabung).
    4. Selain itu → tidak cocok (calon lemah skor ≥ 0,35 tetap bisa dipilih).
  - **Satuan:** stok dikonversi lewat isi satuan dasar (units.quantity + base, gram dihitung kg/1000; satuan dicocokkan lewat isi + dasar, bukan id, karena id satuan kedua toko bisa beda). Dasar beda (pcs vs kg) = tidak bisa dikonversi → usulan, dan admin wajib mengisi stok saat menyetujui (`stok_manual`).
  - **Halaman:** ringkasan angka (otomatis per cara, disetujui, usulan, ditolak, tidak cocok, total = terbawa + tidak terbawa, beserta nilai stok lama), penanda untuk dilihat manusia (satuan dikonversi, beberapa barang lama ke satu barang NTN, stok besar ≥ 100, nilai besar ≥ Rp 1 jt, barcode sama tapi nama jauh berbeda, barang NTN sudah discontinue), saringan status/cara/penanda/skor/teks, setuju/tolak per baris dan centang massal, pilih calon lain atau barang NTN lain (barcode atau #ID, ada kotak cari barang NTN), isi stok manual, batalkan keputusan, unduh CSV.
  - **Jalankan ulang aman:** keputusan setuju/tolak dipertahankan (setuju tetap ke barang NTN pilihan, stok dihitung dari data baru; stok manual dibuang dan kembali jadi usulan kalau stok Jadigrosir berubah; tolak hanya berlaku untuk barang NTN yang sama).
  - **Dibaca alat pemindahan (tahap 6):** baris `status IN ('otomatis','setuju')`, stok = `COALESCE(stok_manual, stok)` ke `good_id` / `good_unit_id` (satuan dasar NTN). Kolom `sumber_*` menyimpan salinan data barang lama (id, barcode, nama, satuan, stok, harga beli/jual) untuk log dan laporan pemeriksaan.
  - **Hasil dengan data asli** (ekspor NTN 14 Des di DB lokal `kuncen_ntn_1412`, ekspor Jadigrosir 15 Des 05:17 di `kuncen_jadigrosir`, transaksi terakhir 14 Des 16:35): 1.506 barang berstok (nilai Rp 224,97 jt) → otomatis 1.065 (barcode 644, nama 421; Rp 172,3 jt), usulan 372 (Rp 42,0 jt), tidak cocok 69 (Rp 10,7 jt). 1,1 detik. Di `kuncen_multitoko` (data NTN lebih lama): otomatis 1.011.
  - **Perhatian:** berkas `Downloads\ntnproj1_ntn_mart.sql` (7 Des) **bukan** Jadigrosir. Ekspor Jadigrosir = `ntnproj1_jadi_grosir.zip` (DB `ntnproj1_jadi_grosir`).
  - Kode: `App\Services\PencocokanBarang`, `Admin\PencocokanBarangController`, view `admin/pencocokan-barang.blade.php`, perintah `pencocokan:barang`. Tes: `PencocokanBarangTest.php` (12 tes; DB toko lama di tes = DB tes dengan awalan tabel `jg_`). Seluruh suite: 364 tes, 3 gagal yang memang sudah gagal sebelumnya.
  - **Deploy:** migrasi `--path` di atas, impor ekspor Jadigrosir ke database terpisah, isi `JG_DB_DATABASE` (dan user/password kalau beda) di `.env`, `php artisan config:clear` kalau server memakai cache config.
- **Tahap 6 bagian stok selesai (15 Des): Pemindahan Toko.** Menu Pengaturan > **Pemindahan Toko** (`/admin/pemindahan-toko`, superadmin) dan `php artisan pemindahan:barang 2` (`--periksa` = laporan saja, `--hapus` = hapus pemindahan, `--yes` = tanpa pertanyaan).
  - **Keputusan user (15 Des):** stok awal dinilai dengan **harga beli toko 2** (salinan/mengikuti NTN), bukan harga lama Jadigrosir; harga toko 2 tidak diubah. Akun lawan jurnal **3001 Modal Pemilik** (D 1141 / K 3001). Member, piutang, dan saldo awal akun menyusul.
  - **Jalankan:** satu loading `type = stok_awal`, bayar `3001`, distributor "Stok awal Jadigrosir", berisi baris pencocokan `otomatis`/`setuju` (stok `COALESCE(stok_manual, stok)` ke `good_unit_id` satuan dasar NTN). Baris tanpa stok, stok 0, atau barang/satuan NTN yang sudah dihapus **dilewati** dan dicatat alasannya. Satu jurnal `good_loading` milik toko 2.
  - **Log:** tabel `pemindahan_toko` (satu baris per pemindahan: loading, jumlah, nilai, nilai lama, ringkasan pencocokan, info DB lama, cek NTN sebelum/sesudah, siapa, lama) dan `pemindahan_barang` (satu baris per barang lama: id/barcode/nama/satuan/stok/harga lama, barang & satuan NTN, konversi, stok ditulis, harga, nilai, nilai lama, cara, status, disetujui oleh/pada, ditulis/dilewati + catatan). Unduh CSV di halaman. Migrasi `2026_12_19_000002_pemindahan_barang.php` (aman diulang).
  - **Pengaman:** satu pemindahan per toko (baris toko dikunci saat menjalankan, klik ganda tidak membuat dua loading). Mengulang = **Hapus pemindahan** (ketik HAPUS): loading, detail, jurnal, dan log dihapus sekaligus, stok toko 2 kembali. Loading pemindahan tidak bisa diubah/dihapus dari menu Loading (`PemindahanBarang::tolakLoading`, lewat `StockOpnameService::tolakLoading`).
  - **Laporan pemeriksaan** (hijau/merah/kuning): DB lama = hasil pencocokan (jumlah & nilai berstok, dibaca ulang dari DB lama); pencocokan tidak berubah sesudah pemindahan; jumlah barang (berstok lama = terbawa + dilewati + tidak terbawa); nilai lama (= terbawa + tidak terbawa); loading (baris & nilai = log, milik toko 2); jurnal (D 1141 / K 3001, nilai = loading); per barang isi loading = log; stok tersimpan (`good_stocks`) = hitungan ulang riwayat; stok toko sekarang = log (kuning kalau barang sudah punya transaksi/loading lain); nilai per barang wajar; NTN tidak berubah (stok `good_stocks` toko 1, harga `good_units` + `good_unit_prices` toko 1, jurnal, loading, dan transaksi toko 1 dibaca sebelum dan sesudah **di transaksi DB yang sama**, jadi penjualan NTN yang terjadi bersamaan tidak membuat merah palsu).
  - **Periksa satuan (temuan gladi):** barang yang nilainya dengan harga toko 2 > 1,5x atau < 0,67x nilai lama, atau harga belinya 0, ditampilkan sebelum menjalankan. Biasanya satuan yang artinya beda di kedua toko: "Buku tulis all star 38" Jadigrosir PCS10 (pak isi 10, Rp 20.500) ke NTN "PCS" Rp 20.000 (sebenarnya pak) → stok 60 pak menjadi 600. Betulkan di Pencocokan Barang > "Pilih barang lain / isi stok" (stok dalam satuan NTN), lalu setujui.
  - **Gladi data asli** (salinan `kuncen_ntn_1412` di `kuncen_gladi` + semua migrasi multi-toko, `kuncen_jadigrosir`): Isi stok awal 6.297 baris, Salin harga 7.422 satuan, pencocokan 1.506 barang (otomatis 1.065), pemindahan **1.065 barang ditulis, ±30 detik**, nilai Rp 192,6 jt dengan harga NTN (nilai lama Rp 172,3 jt; selisih Rp 20,5 jt seluruhnya dari 19 barang di "Periksa satuan"). Semua pemeriksaan hijau. Hapus ±19 detik, lalu jalankan ulang hijau lagi. Ketemu dan dibetulkan: `whereIn` ≥ 1000 id di laporan (MariaDB), dipecah per 500.
  - Kode: `App\Services\PemindahanBarang`, `Admin\PemindahanTokoController`, view `admin/pemindahan-toko.blade.php`, perintah `pemindahan:barang` (`App\Console\Commands\PindahkanBarang`). Tes: `PemindahanBarangTest.php` (8 tes).
  - **Kasir & perangkat toko 2 (fitur yang sudah ada, tidak perlu fitur baru):**
    - Akun kasir: Pengaturan > **Pegawai** > tambah, toko **Jadigrosir**. Akun kasir server lama Jadigrosir tidak ikut (DB terpisah), jadi dibuat ulang. Login kasir web `/cashier/login`; Kasir HP/PC menolak akun yang tokonya beda dengan toko perangkat. Pegawai yang bergantian di NTN dan Jadigrosir: satu akun saja, centang toko lain di "Juga bekerja di".
    - Perangkat: Pengaturan > **Kasir HP** > tambah perangkat, toko **Jadigrosir**, catat kode pasang. Di HP/PC Jadigrosir: Pengaturan > **Pasang ulang perangkat** → alamat `https://newtoko.ntnproject.com` + kode pasang. Pindah server otomatis membuang data barang/member/kasir lama lalu mengunduh dari server baru. Pengaturan struk di perangkat tetap.
    - **Sebelum menyalin DB Jadigrosir lama**, pastikan antrean Kasir HP/PC Jadigrosir kosong (semua transaksi terkirim ke server lama). Transaksi yang masih antre saat pasang ulang akan terkirim ke newtoko sebagai penjualan toko 2.
  - **Urutan hari H di newtoko** (cadangkan DB `ntnproj1_newtoko` dulu): deploy kode + migrasi `2026_12_19_000002` (beserta migrasi sesudahnya sampai `2026_12_27_000001`, lihat daftar hari H di atas) → Stok Toko > Isi stok awal (Jadigrosir) → Harga Toko > Salin harga NTN (Jadigrosir) → kalau Jadigrosir sempat berjualan sesudah salinan DB lama: antrean HP/PC kosong, salin ulang DB, Pencocokan Barang > Jalankan lagi → putuskan usulan + cek "Periksa satuan" → Pemindahan Toko > Jalankan → laporan pemeriksaan hijau → akun kasir & perangkat Jadigrosir → satu transaksi uji.
- **Tampilan semua toko (15 Des, permintaan user: "masih terasa seperti menjalankan 2 sistem").** Berlaku untuk akun admin semua toko (`admins.store_id` kosong) selama toko aktif lebih dari satu (`App\Services\SemuaToko::tampil()`). Akun yang terikat satu toko tidak melihat toko lain.
  - **Data barang memang sudah satu untuk semua toko** sejak tahap 2: kategori, jenis, merek, nama, barcode, dan satuan diubah sekali di Ubah Data Barang (sekarang ada keterangannya di form). Yang per toko hanya stok dan harga.
  - **Daftar Barang** (termasuk hasil pencarian AJAX): chip stok tiap toko di bawah stok toko aktif (toko aktif berbingkai, minus merah). Harga toko lain hanya tampil kalau beda (harga beli hanya untuk `info.laba`). JSON pencarian membawa `stok_semua_toko` dan `good_units[].harga_toko`. Jangan pakai nama `stok_toko`: itu relasi yang disembunyikan model `Good`.
  - **CARI BARANG** (`/search/...`): chip stok tiap toko dan harga jual toko lain yang beda, hanya kalau admin semua toko sedang login.
  - **Detail Barang:** tabel "Di semua toko" (sisa stok, total loading/keluar, loading & transaksi terakhir, harga tiap satuan, tanda "ikut NTN" kalau toko belum punya harga sendiri).
  - **Ubah Harga:** pilihan "Simpan harga baru untuk toko" dan tabel harga sekarang di tiap toko. Toko yang harganya sekarang sama dengan toko aktif sudah dicentang. Simpan dijalankan per toko lewat `TokoAktif::pakai` dalam satu transaksi DB, jadi riwayat harga dan jurnal laba/penyusutan harga beli milik toko masing-masing, dihitung dari stok toko itu.
  - **Laporan > Perbandingan Toko** (`/admin/reports/perbandingan-toko`, menu `laporan.perbandingan_toko`, bawaan superadmin): rentang tanggal + tombol cepat (hari ini, kemarin, 7 hari, bulan ini, bulan lalu; maks 1 tahun). Isinya: kartu per toko; tabel penjualan dari nota (sama dengan Laporan Penjualan), laba rugi dari jurnal, posisi kas/piutang/persediaan/utang dagang di tanggal akhir (sama dengan Ringkasan Pemilik), belanja (loading `normal`; loading lain tanpa `stok_awal`), nilai stok, barang berstok, stok minus; penjualan per hari (per bulan kalau > 62 hari); 20 barang terlaris gabungan dengan terjual, penjualan, dan stok sekarang di tiap toko.
    - Dicek dengan data lokal Nov 2026: semua angka toko 1 sama persis dengan Ringkasan Pemilik dan Laporan Penjualan. Halaman ±0,5 detik.
    - Jumlah terjual memakai `real_quantity` (jumlah × isi satuan), jadi satuannya `units.base` (pcs, kg), bukan kode satuan terkecil.
  - Kode: `App\Services\SemuaToko`, `App\Services\PerbandinganToko`, `Admin\PerbandinganTokoController`, view `admin/perbandingan-toko`, partial `layout/good/{stok,harga,detail}-semua-toko` + `semua-toko-css`. Tes: `SemuaTokoTest.php` (5 tes). Seluruh suite: 383 tes, 3 gagal lama (PenataanKategori ×2, ChatbotPencarian halaman cari barang).
  - **Belum:** loading di satu toko tetap hanya mengubah harga toko itu; laporan lain (Laporan Penjualan, Laba Rugi, dst.) tetap per toko aktif.
  - **Deploy:** tanpa migrasi. Kalau server memakai cache config, jalankan `php artisan config:clear` supaya menu `laporan.perbandingan_toko` dikenal.
- **Perbaikan 15 Des: admin + kasir satu browser, identitas toko di cetakan.**
  - **Admin dan kasir login bersamaan:** `TokoAktif::guard()` memilih akun menurut alamat: `/admin/*` hanya akun admin, `/cashier/*` hanya akun kasir, alamat bersama (`/search`, `/image`) kasir dulu lalu admin (seperti sebelumnya). `id()`, `bisaPilih()`, `idSesi()`, dan `toko.dokumen` ikut aturan ini, jadi owner yang juga login kasir Jadigrosir tetap bekerja di toko pilihannya di halaman admin, dan halaman kasir tidak mendapat hak "admin semua toko" (dokumen toko lain = 404). API perangkat tetap `pos_devices.store_id`.
  - **Identitas cetak:** `Store::identitas()` / `Store::identitasAktif()` (toko yang sedang dipakai, termasuk toko dokumen lewat `toko.dokumen`) untuk struk kasir web, struk transaksi internal, struk transaksi lain, label rak/daftar harga/obral. Toko 1 tetap teks lama (`config('app.name')`, `app.offline_address`, `app.phone_number`, merek "ntnmart"; struk transaksi lain tetap "NTN Mart / Getasan, Semarang / 0823-2292-2654"). Toko lain: `stores.name`, `address`, `phone`, `receipt_footer` (baris tambahan di kaki struk); alamat/telepon kosong = baris disembunyikan. Merek label = nama toko huruf kecil tanpa spasi ("jadigrosir").
  - **Data Toko** (Pengaturan > Data Toko, URL `/admin/warna-toko`): ubah nama/alamat/telepon/kaki struk tiap toko dan tambah toko baru (kode tetap, warna otomatis yang belum dipakai, harga ikut NTN, stok kosong). Belum ada menonaktifkan toko.
  - **Belum:** struk transaksi lain (`/admin/other-transaction/{id}/print`) belum memakai `toko.dokumen`, jadi jurnal toko lain hanya bisa dicetak setelah memilih toko itu.
  - Tes: `MultiTokoIdentitasTest.php` (3 tes).
- Berikutnya: tahap 6 sisanya (gabung member, sisa piutang sebagai saldo awal piutang toko 2, halaman saldo awal akun per toko). Jangan login ke halaman admin produksi.
