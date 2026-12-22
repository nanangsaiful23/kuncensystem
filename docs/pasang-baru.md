# Pasang baru (klien baru / salinan baru)

`php artisan migrate` dari database kosong **tidak bisa**. Migrasi 2022–2023 tidak sama
dengan struktur yang dipakai: beberapa tabel (types, main_categories, sub_categories,
stock_opnames, distributor_ledgers, scale_ledgers, vouchers, ...) dan kolom dulu dibuat manual.
Karena itu pemasangan baru memakai satu file SQL:

`database/install/kuncen-pasang-baru.sql` = struktur lengkap + semua migrasi tercatat sudah
jalan + data awal bersih (toko 1, admin, Non Member, daftar akun, satuan, warna). Tanpa data NTN.

## Langkah pasang

1. Unggah kode seperti deploy biasa, lalu `composer install --no-dev`.
2. Buat database **kosong** (utf8mb4_unicode_ci), lalu phpMyAdmin → Import →
   `kuncen-pasang-baru.sql`. File ini tidak berisi `DROP TABLE`, jadi kalau salah pilih
   database yang sudah berisi, import akan gagal ("table exists"), bukan menghapus data.
3. `.env` dari `.env.example`: `APP_KEY` baru (`php artisan key:generate`, atau buat di lokal
   lalu salin), `APP_URL`, `DB_*`, dan identitas toko `APP_NAME`, `APP_OFFADD`, `APP_PHONE`.
   `APP_ENV=production`, `APP_DEBUG=false`.
4. `php artisan storage:link` (kalau tidak ada terminal: buat symlink `public/storage` lewat
   File Manager/skrip hosting).
5. Kalau kodenya lebih baru dari file SQL: `php artisan migrate --force`. Kalau tidak ada
   yang baru, jawabannya "Nothing to migrate".
6. Masuk di `/admin/login` dengan user `admin`, password awal `gantipassword`
   (`PasangBaruSeeder::PASSWORD_AWAL`), lalu:
   - ganti password admin (menu Akun Admin);
   - ganti nama/kode/logo toko di menu Data Toko (toko 1 bawaan "Toko Utama", kode TOKO1);
   - ganti logo bawaan `public/assets/icon/logo.png` (masih logo NTN);
   - periksa nama akun (Kas di Pemilik, Kas Saldo Digital, dst.) bila perlu. **Kode akun jangan
     diubah atau dihapus**: 0000, 1111–1116, 1131, 1141, 2101, 3001, 4101, 5101, 5215, 5220,
     5223, 5225, 6101 dipakai langsung oleh program;
   - buat Area/kategori, kasir, dan data barang.

Update berikutnya untuk klien itu cukup deploy kode + `php artisan migrate`.

## Membuat ulang file SQL

Sesekali (misalnya sesudah beberapa migrasi baru), di lokal dengan MySQL XAMPP menyala:

```
C:\php84\php database/install/buat-sql-pasang-baru.php
```

Skrip mengambil struktur dari database lokal `kuncen_multitoko` (tabel `bak_*` dilewati),
menyalin data `units` dan `colors`, menjalankan migrasi yang aman diulang, mengisi
`PasangBaruSeeder`, lalu menulis file SQL. Database sumber lain:
`php database/install/buat-sql-pasang-baru.php nama_db C:/xampp/mysql/bin`.

Struktur diambil dari database lokal. Sebelum dipakai untuk klien, pastikan lokal sudah
memuat semua perubahan manual yang ada di produksi.

## Aturan migrasi baru

- Setiap migrasi baru **wajib** memakai pengecekan `Schema::hasTable` / `hasColumn` /
  pengecekan index, supaya aman dijalankan di atas struktur yang sudah ada (skrip di atas
  menjalankannya ulang).
- Data contoh/awal untuk klien masuk ke `PasangBaruSeeder`, bukan ke migrasi.
- `DatabaseSeeder` berisi data NTN (password, akun pribadi); jangan dipakai untuk klien.
