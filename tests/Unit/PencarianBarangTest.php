<?php

namespace Tests\Unit;

use App\Services\PencarianBarang;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Mesin pencarian barang (tanpa database): pemecahan kata, salah ketik,
 * satuan, dan urutan hasil. Contoh barang diambil dari pola nama di toko.
 */
class PencarianBarangTest extends TestCase
{
    private static ?array $indeks = null;

    private function indeks(): array
    {
        return self::$indeks ??= PencarianBarang::bangunIndeks([
            ['id' => 1,  'jenis' => 'Jerigen', 'nama' => '5 L', 'kategori' => 'Ember, Bak & Alat Cuci', 'stok' => 3, 'laku' => 10],
            ['id' => 2,  'jenis' => 'Jerigen', 'nama' => '25 L', 'kategori' => 'Ember, Bak & Alat Cuci', 'stok' => 2, 'laku' => 5],
            ['id' => 3,  'jenis' => 'Jerigen', 'nama' => '2.5 liter putih', 'kategori' => 'Ember, Bak & Alat Cuci', 'stok' => 0, 'laku' => 1],
            ['id' => 4,  'jenis' => 'Mie Instan', 'nama' => 'Indomie goreng rendang jumbo', 'kategori' => 'Sembako', 'stok' => 8, 'laku' => 50, 'kode' => '089686043631'],
            ['id' => 5,  'jenis' => 'Mie Instan', 'nama' => 'Indomie goreng', 'kategori' => 'Sembako', 'stok' => 100, 'laku' => 900],
            ['id' => 6,  'jenis' => 'Sabun Mandi Cair', 'nama' => 'biore LIVELY FRESH 170 ml', 'kategori' => 'Sabun Mandi & Perawatan Gigi', 'stok' => 4, 'laku' => 20],
            ['id' => 7,  'jenis' => 'Sabun Mandi Cair', 'nama' => 'biore PURE MILD 100 ml', 'kategori' => 'Sabun Mandi & Perawatan Gigi', 'stok' => 1, 'laku' => 30],
            ['id' => 8,  'jenis' => 'Tisu', 'nama' => 'Nice 360 sheet', 'kategori' => 'Tisu, Pembalut & Kecantikan', 'stok' => 84, 'laku' => 300],
            ['id' => 9,  'jenis' => 'Kopi', 'nama' => 'Good day coolin isi 10', 'kategori' => 'Makanan & Minuman Kemasan', 'stok' => 15, 'laku' => 80],
            ['id' => 10, 'jenis' => 'Nampan', 'nama' => 'Baki/nampan pita 2 diansari', 'kategori' => 'Alat Makan & Minum Tidak Pecah', 'stok' => 1, 'laku' => 3],
            ['id' => 11, 'jenis' => 'Kaos Kaki', 'nama' => 'muslimah dewasa', 'kategori' => 'Pakaian', 'stok' => 87, 'laku' => 40],
            ['id' => 12, 'jenis' => 'Sandal', 'nama' => '{PROMO 25K} Sandal yumeida 5023', 'merek' => 'Yumeida', 'kategori' => 'Sepatu & Sandal', 'stok' => 5, 'laku' => 12],
            ['id' => 13, 'jenis' => 'Hanger & Jepit Jemuran', 'nama' => 'kawat warna', 'kategori' => 'Alat Kebersihan', 'stok' => 9, 'laku' => 7],
            ['id' => 14, 'jenis' => 'Kontainer', 'nama' => 'Container ezzy box 15 L', 'kategori' => 'Box Penyimpanan', 'stok' => 25, 'laku' => 9],
            ['id' => 15, 'jenis' => 'Mangkok', 'nama' => 'polos 9,5" bulat', 'kategori' => 'Pecah Belah Kaca & Keramik', 'stok' => 2, 'laku' => 2],
            ['id' => 16, 'jenis' => 'Ember', 'nama' => 'tutup hijau 4 gl', 'kategori' => 'Ember, Bak & Alat Cuci', 'stok' => 4, 'laku' => 6],
            ['id' => 17, 'jenis' => 'Gula', 'nama' => 'pasir PSM 1 kg', 'kategori' => 'Sembako', 'stok' => 0, 'laku' => 500],
            ['id' => 18, 'jenis' => 'Keripik', 'nama' => 'asin pedas', 'kategori' => 'Snack Kiloan', 'stok' => 10, 'laku' => 900],
            ['id' => 19, 'jenis' => 'Pengering Rambut', 'nama' => 'hair dryer', 'kategori' => 'Elektronik Rumah Tangga', 'stok' => 3, 'laku' => 999],
            ['id' => 20, 'jenis' => 'Air Mineral', 'nama' => 'le minerale 600 ml', 'kategori' => 'Makanan & Minuman Kemasan', 'stok' => 50, 'laku' => 10],
        ]);
    }

    private function cari(string $kata): array
    {
        return PencarianBarang::nilai($this->indeks(), $kata);
    }

    private function id(string $kata): array
    {
        return array_column($this->cari($kata)['barang'], 'id');
    }

    public static function pecahan(): array
    {
        return [
            'huruf kecil & tanda baca' => ['Baki/nampan (Pita)', ['baki', 'nampan', 'pita']],
            'angka nempel satuan'      => ['biore 170ml', ['biore', '170', 'ml']],
            'satuan disamakan'         => ['5 Liter 1 Lt 2 ltr', ['5', 'l', '1', 'l', '2', 'l']],
            'gram & kilo'              => ['110gr 1 kilo 2 gram', ['110', 'g', '1', 'kg', '2', 'g']],
            'desimal koma'             => ['9,5" bulat', ['9.5', 'bulat']],
            'desimal titik'            => ['2.5 liter.', ['2.5', 'l']],
            'label promo dibuang'      => ['{PROMO 25K} Sandal', ['sandal']],
            'kode model'               => ['UB-7 6x10', ['ub', '7', '6', 'x', '10']],
            'kosong'                   => ['  ', []],
        ];
    }

    #[DataProvider('pecahan')]
    public function test_pecah_kata(string $teks, array $harap): void
    {
        $this->assertSame($harap, PencarianBarang::pecahKata($teks));
    }

    public function test_jenis_barang_ikut_dicari(): void
    {
        // Nama barangnya hanya "5 L"; "jerigen" adalah jenisnya. "5" tidak cocok dengan "25" atau "2.5".
        $hasil = $this->cari('jerigen 5 liter');
        $this->assertSame([1], array_column($hasil['barang'], 'id'));
        $this->assertSame(PencarianBarang::TEPAT, $hasil['barang'][0]['cocok']);
    }

    public function test_urutan_kata_bebas_dan_kata_di_tengah(): void
    {
        $this->assertSame([4], $this->id('indomie rendang'));
        $this->assertSame([4], $this->id('rendang indomie'));
    }

    public function test_satuan_ditulis_beda(): void
    {
        $this->assertSame([6], $this->id('biore 170ml'));
        $this->assertSame([6], $this->id('BIORE 170 ML'));
    }

    public function test_kata_pelengkap_tidak_wajib_cocok(): void
    {
        // "rasa" tidak ada di nama barang, tetap ketemu dan tetap tepat.
        $hasil = $this->cari('indomie rasa rendang');
        $this->assertSame([4], array_column($hasil['barang'], 'id'));
        $this->assertSame(PencarianBarang::TEPAT, $hasil['barang'][0]['cocok']);
    }

    public function test_salah_ketik_ketemu_sebagai_mirip(): void
    {
        foreach (['tisue' => 8, 'kontener' => 14, 'indomei' => 5] as $kata => $id) {
            $hasil = $this->cari($kata);
            $this->assertContains($id, array_column($hasil['barang'], 'id'), $kata);
            $this->assertSame(PencarianBarang::MIRIP, $hasil['barang'][0]['cocok'], $kata);
        }
    }

    public function test_kata_pendek_yang_dikenal_tidak_dianggap_salah_ketik(): void
    {
        // "baki" ada di katalog, jadi tidak dicocokkan ke "kaki".
        $this->assertSame([10], $this->id('baki'));
    }

    public function test_awal_kata_dan_kata_disambung(): void
    {
        $this->assertSame(PencarianBarang::MIRIP, $this->cari('indomi')['barang'][0]['cocok']);
        $this->assertEqualsCanonicalizing([4, 5], $this->id('indomi'));

        $hasil = $this->cari('goodday');
        $this->assertSame([9], array_column($hasil['barang'], 'id'));
        $this->assertSame(PencarianBarang::TEPAT, $hasil['barang'][0]['cocok']);
    }

    public function test_ejaan_lain_yang_panjang_tetap_ketemu(): void
    {
        // Jenis "Kontainer", nama "Container": dua-duanya ketemu dengan ejaan mana pun.
        $this->assertSame([14], $this->id('container'));
        $this->assertSame([14], $this->id('kontainer'));
    }

    public function test_merek_dan_kode_ikut_dicari(): void
    {
        $this->assertSame([12], $this->id('yumeida'));

        $hasil = $this->cari('089686043631');
        $this->assertSame([4], array_column($hasil['barang'], 'id'));
        $this->assertSame(PencarianBarang::TEPAT, $hasil['barang'][0]['cocok']);
    }

    public function test_kata_tidak_dikenal_diabaikan(): void
    {
        $hasil = $this->cari('biore zzqx');
        $this->assertSame(['zzqx'], $hasil['kata_diabaikan']);
        $this->assertEqualsCanonicalizing([6, 7], array_column($hasil['barang'], 'id'));

        $this->assertSame([], $this->cari('odol')['barang']);
    }

    public function test_cocok_sebagian_hanya_kalau_tidak_ada_yang_lengkap(): void
    {
        // Tidak ada jerigen hijau: kembalikan jerigen, bukan semua barang lain.
        $hasil = $this->cari('jerigen hijau');
        $this->assertEqualsCanonicalizing([1, 2, 3], array_column($hasil['barang'], 'id'));
        $this->assertSame([PencarianBarang::SEBAGIAN], array_values(array_unique(array_column($hasil['barang'], 'cocok'))));

        // Kata pertama (inti barang) lebih menentukan: sandal didahulukan daripada jepit jemuran.
        $this->assertSame(12, $this->cari('sendal jepit')['barang'][0]['id']);
    }

    public function test_urutan_tepat_dulu_lalu_stok_dan_laku(): void
    {
        // Sama-sama tepat: yang ada stoknya & paling laku di atas.
        $this->assertSame([1, 2, 3], $this->id('jerigen'));
        // "sabun" cocok persis di jenis; barang lain hanya di kategori (mirip) dan ditaruh di bawah.
        $hasil = $this->cari('sabun');
        $this->assertSame([7, 6], array_slice(array_column($hasil['barang'], 'id'), 0, 2));
    }

    public function test_potongan_teks_seperti_pencarian_lama(): void
    {
        // Potongan di tengah kata / melewati batas jenis-nama: gula pasir di atas,
        // di atas "asin" yang hanya tebakan salah ketik (meski lebih laku & ada stok).
        foreach (['asir', 'la pas', 'gula pa'] as $kata) {
            $hasil = $this->cari($kata);
            $this->assertSame(17, $hasil['barang'][0]['id'], $kata);
            $this->assertSame(PencarianBarang::MIRIP, $hasil['barang'][0]['cocok'], $kata);
            $this->assertSame([], $hasil['kata_diabaikan'], $kata);
        }

        // Ketikannya ada apa adanya di nama barang, jadi bukan salah ketik: "asin" & "air" tidak ikut.
        $this->assertSame([17], $this->id('asir'));

        // Potongan barcode.
        $this->assertSame([4], $this->id('6043631'));
    }

    public function test_kata_utuh_tetap_di_atas_potongan_teks(): void
    {
        // "air" cocok persis di Air Mineral; "hair" hanya potongan teks: di bawahnya walau lebih laku.
        $hasil = $this->cari('air');
        $this->assertSame([20, 19], array_slice(array_column($hasil['barang'], 'id'), 0, 2));
        $this->assertSame([PencarianBarang::TEPAT, PencarianBarang::MIRIP], array_slice(array_column($hasil['barang'], 'cocok'), 0, 2));
    }

    public function test_indeks_kosong(): void
    {
        $hasil = PencarianBarang::nilai(PencarianBarang::bangunIndeks([]), 'apa saja');
        $this->assertSame([], $hasil['barang']);
    }
}
