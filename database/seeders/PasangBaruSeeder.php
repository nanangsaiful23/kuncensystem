<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data awal untuk pemasangan baru (klien baru), dipakai oleh
 * database/install/buat-sql-pasang-baru.php. Tidak berisi data NTN:
 * nama toko, admin, dan nama akun dibuat netral, bisa diubah dari halaman admin.
 *
 * Kode akun di bawah dipakai langsung oleh kode program (cari "where('code'"),
 * jadi jangan dihapus. Akun 1111 harus id 1 (Journal memakai credit_account_id = 1).
 */
class PasangBaruSeeder extends Seeder
{
    /** Password awal admin; wajib diganti setelah login pertama. */
    public const PASSWORD_AWAL = 'gantipassword';

    public function run(): void
    {
        $now = now();

        DB::table('stores')->insert([
            'id' => 1, 'code' => 'TOKO1', 'name' => 'Toko Utama', 'is_active' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        DB::table('admins')->insert([
            'name' => 'Pemilik', 'email' => 'admin', 'role' => 'superadmin', 'is_active' => 1,
            'password' => bcrypt(self::PASSWORD_AWAL), 'created_at' => $now, 'updated_at' => $now,
        ]);

        DB::table('members')->insert([
            'id' => 1, 'name' => 'Non Member', 'created_at' => $now, 'updated_at' => $now,
        ]);

        $akun = [
            ['1111', 'Kas di Tangan', 'Debet', 'Neraca', 'aktiva'],
            ['1112', 'Kas di Bank', 'Debet', 'Neraca', 'aktiva'],
            ['1113', 'Kas di Pemilik', 'Debet', 'Neraca', 'aktiva'],
            ['1114', 'Kas Uang Tukar', 'Debet', 'Neraca', 'aktiva'],
            ['1116', 'Kas Saldo Digital', 'Debet', 'Neraca', 'aktiva'],
            ['1131', 'Piutang Dagang', 'Debet', 'Neraca', 'aktiva'],
            ['1132', 'Cadangan Kerugian Piutang', 'Debet', 'Neraca', 'aktiva'],
            ['1133', 'Piutang Karyawan', 'Debet', 'Neraca', 'aktiva'],
            ['1134', 'Piutang Lain-lain', 'Debet', 'Neraca', 'aktiva'],
            ['1141', 'Persediaan Barang', 'Debet', 'Neraca', 'aktiva'],
            ['1151', 'Persekot Biaya Perjalanan', 'Debet', 'Neraca', 'aktiva'],
            ['1201', 'Investasi Jangka Panjang', 'Debet', 'Neraca', 'aktiva'],
            ['1311', 'Tanah', 'Debet', 'Neraca', 'aktiva'],
            ['1312', 'Peralatan Toko', 'Debet', 'Neraca', 'aktiva'],
            ['1313', 'Kendaraan', 'Debet', 'Neraca', 'aktiva'],
            ['1322', 'Akumulasi Penyusutan Peralatan Toko', 'Debet', 'Neraca', 'aktiva'],
            ['1323', 'Akumulasi Penyusutan Kendaraan', 'Debet', 'Neraca', 'aktiva'],
            ['2101', 'Utang Dagang', 'Kredit', 'Neraca', 'pasiva'],
            ['2102', 'Utang Gaji', 'Kredit', 'Neraca', 'pasiva'],
            ['2104', 'Utang Jangka Pendek Lain-lain', 'Kredit', 'Neraca', 'pasiva'],
            ['3001', 'Modal Pemilik', 'Kredit', 'Neraca', 'pasiva'],
            ['3002', 'Laba Periode Berjalan', 'Kredit', 'Neraca', 'pasiva'],
            ['4101', 'Penjualan', 'Kredit', 'Laba Rugi', ''],
            ['5101', 'Harga Pokok Penjualan', 'Debet', 'Laba Rugi', ''],
            ['5211', 'Biaya Gaji', 'Debet', 'Laba Rugi', ''],
            ['5212', 'Biaya Pemasaran', 'Debet', 'Laba Rugi', ''],
            ['5213', 'Biaya Penyusutan Peralatan Toko', 'Debet', 'Laba Rugi', ''],
            ['5214', 'Biaya Pengiriman', 'Debet', 'Laba Rugi', ''],
            ['5215', 'Biaya Penyusutan Barang', 'Debet', 'Laba Rugi', ''],
            ['5216', 'Biaya Sewa', 'Debet', 'Laba Rugi', ''],
            ['5217', 'Biaya Penyusutan Kendaraan', 'Debet', 'Laba Rugi', ''],
            ['5218', 'Biaya Perjalanan', 'Debet', 'Laba Rugi', ''],
            ['5219', 'Biaya Uang Hilang', 'Debet', 'Laba Rugi', ''],
            ['5220', 'Biaya Operasional Toko', 'Debet', 'Laba Rugi', ''],
            ['5221', 'Biaya Charity', 'Debet', 'Laba Rugi', ''],
            ['5222', 'Biaya Zakat', 'Debet', 'Laba Rugi', ''],
            ['5223', 'Biaya Lain-lain', 'Debet', 'Laba Rugi', ''],
            ['5225', 'Biaya Dapur & Pasar', 'Debet', 'Laba Rugi', ''],
            ['6101', 'Pendapatan Lain-lain', 'Kredit', 'Laba Rugi', ''],
            ['0000', 'Sistem Error', 'Debet', 'Laba Rugi', ''],
        ];
        DB::table('accounts')->insert(array_map(fn ($a) => [
            'code' => $a[0], 'name' => $a[1], 'type' => $a[2], 'group' => $a[3], 'activa' => $a[4],
            'created_at' => $now, 'updated_at' => $now,
        ], $akun));
    }
}
