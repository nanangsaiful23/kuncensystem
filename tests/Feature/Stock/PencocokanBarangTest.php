<?php

namespace Tests\Feature\Stock;

use App\Services\PencocokanBarang as PB;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Multi-toko tahap 5: pencocokan barang toko lama (Jadigrosir) ke barang NTN.
 *
 * Database toko lama di tes = database tes yang sama dengan awalan tabel jg_
 * (koneksi `jadigrosir`). Koneksi itu terpisah dari transaksi tes, jadi
 * tabelnya dikosongkan sendiri di setiap tes.
 */
class PencocokanBarangTest extends StockTestCase
{
    private int $jgId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $utama = config('database.connections.mysql');
        config(['database.connections.jadigrosir' => array_merge($utama, ['prefix' => 'jg_', 'strict' => false])]);
        DB::purge('jadigrosir');
        $this->siapkanSumber();
        PB::lupakanTabel();
    }

    protected function tearDown(): void
    {
        DB::disconnect('jadigrosir');
        parent::tearDown();
    }

    private function siapkanSumber(): void
    {
        $jg = DB::connection('jadigrosir');
        $jg->statement('CREATE TABLE IF NOT EXISTS jg_units (id bigint unsigned AUTO_INCREMENT PRIMARY KEY, code varchar(255), name varchar(255),
            quantity decimal(12,4), base varchar(255), deleted_at timestamp NULL)');
        $jg->statement('CREATE TABLE IF NOT EXISTS jg_types (id bigint unsigned AUTO_INCREMENT PRIMARY KEY, name varchar(255))');
        $jg->statement('CREATE TABLE IF NOT EXISTS jg_goods (id bigint unsigned AUTO_INCREMENT PRIMARY KEY, code varchar(255), name varchar(255),
            type_id bigint NULL, base_unit_id bigint unsigned NULL, last_stock decimal(12,2) NULL, deleted_at timestamp NULL)');
        $jg->statement('CREATE TABLE IF NOT EXISTS jg_good_units (id bigint unsigned AUTO_INCREMENT PRIMARY KEY, good_id bigint unsigned, unit_id bigint unsigned,
            buy_price decimal(14,2), selling_price decimal(14,2), deleted_at timestamp NULL)');
        $jg->statement('CREATE TABLE IF NOT EXISTS jg_transactions (id bigint unsigned AUTO_INCREMENT PRIMARY KEY, created_at timestamp NULL)');
        foreach (['units', 'types', 'goods', 'good_units', 'transactions'] as $t) {
            $jg->table($t)->truncate();
        }
        foreach ([['PCS', 1, 'pcs'], ['DOZ', 12, 'pcs'], ['PCS10', 10, 'pcs'], ['KG1', 1, 'kg'], ['GR500', 500, 'gr']] as [$code, $qty, $base]) {
            $jg->table('units')->insert(['code' => $code, 'name' => $code, 'quantity' => $qty, 'base' => $base]);
        }
        $this->jgId = 100;
    }

    /** Barang toko lama. Satuan dasar = $unit (kode di jg_units). Mengembalikan id barang lama. */
    private function jg(string $name, ?string $code, float $stock, string $unit = 'PCS', float $buy = 1000, ?int $id = null, ?string $jenis = null): int
    {
        $jg = DB::connection('jadigrosir');
        $id ??= ++$this->jgId;
        $typeId = $jenis ? $jg->table('types')->insertGetId(['name' => $jenis]) : null;
        $jg->table('goods')->insert(['id' => $id, 'code' => $code ?? (string) $id, 'name' => $name, 'type_id' => $typeId, 'last_stock' => $stock]);
        $gu = $jg->table('good_units')->insertGetId([
            'good_id' => $id, 'unit_id' => $jg->table('units')->where('code', $unit)->value('id'), 'buy_price' => $buy, 'selling_price' => $buy * 1.2,
        ]);
        $jg->table('goods')->where('id', $id)->update(['base_unit_id' => $gu]);

        return $id;
    }

    /** Barang NTN dengan satuan dasar $unit. Mengembalikan good_id. */
    private function ntn(string $name, ?string $code = null, string $unit = 'PCS', ?string $jenis = null): int
    {
        $qty = ['PCS' => [1, 'pcs'], 'DOZ' => [12, 'pcs'], 'PCS10' => [10, 'pcs'], 'KG1' => [1, 'kg'], 'GR500' => [0.5, 'kg']][$unit];
        $unitId = DB::table('units')->where('code', $unit)->value('id')
            ?? DB::table('units')->insertGetId(['code' => $unit, 'name' => $unit, 'quantity' => (string) $qty[0], 'base' => $qty[1]]);
        $typeId = $jenis ? DB::table('types')->insertGetId(['name' => $jenis]) : null;
        $good = DB::table('goods')->insertGetId(['category_id' => 1, 'name' => $name, 'type_id' => $typeId, 'last_distributor_id' => 1]);
        DB::table('goods')->where('id', $good)->update(['code' => $code ?? (string) $good]);
        $gu = DB::table('good_units')->insertGetId(['good_id' => $good, 'unit_id' => $unitId, 'buy_price' => 1000, 'selling_price' => 1200]);
        DB::table('goods')->where('id', $good)->update(['base_unit_id' => $gu]);

        return $good;
    }

    private function hasil(int $jgId): ?object
    {
        return DB::table('pencocokan_barang')->where('store_id', 2)->where('sumber_good_id', $jgId)->first();
    }

    public function test_barcode_panjang_cocok_otomatis_dan_barcode_pendek_atau_id_tidak_dipakai(): void
    {
        $gula = $this->ntn('Gula pasir premium 1 kg', '8991234567890');
        $pendek = $this->ntn('Barang NTN berkode pendek', '4321');
        $idPanjang = $this->ntn('Barang NTN berkode 50001', '50001');

        $a = $this->jg('Gula pasir 1kg kemasan lama', '8991234567890', 7);
        $b = $this->jg('Sapu ijuk lantai', '4321', 3);                    // kode pendek sama dengan kode NTN
        $c = $this->jg('Keset kaki bulu', '50001', 2, 'PCS', 1000, 50001); // kode = id barangnya sendiri

        PB::jalankan(2);

        $this->assertSame([PB::CARA_BARCODE, PB::OTOMATIS, $gula, 7.0], [$this->hasil($a)->cara, $this->hasil($a)->status, (int) $this->hasil($a)->good_id, (float) $this->hasil($a)->stok]);
        $this->assertNotEquals($pendek, (int) $this->hasil($b)->good_id, 'barcode < 5 karakter tidak boleh dipakai');
        $this->assertSame(PB::TIDAK, $this->hasil($b)->status);
        $this->assertNotEquals($idPanjang, (int) $this->hasil($c)->good_id, 'barcode = id barang tidak boleh dipakai');
        $this->assertSame(PB::TIDAK, $this->hasil($c)->status);
        $this->assertFalse(PB::barcodeTerpakai('1234', 99));
        $this->assertFalse(PB::barcodeTerpakai('12345', 12345));
        $this->assertTrue(PB::barcodeTerpakai('12345', 6));
    }

    public function test_barcode_dobel_tidak_dipakai(): void
    {
        $this->ntn('Teh celup melati', '8990000000001');
        $a = $this->jg('Teh celup', '8990000000001', 5);
        $this->jg('Teh celup lain', '8990000000001 ', 5); // sama setelah spasi dibuang

        PB::jalankan(2);

        $this->assertNotSame(PB::CARA_BARCODE, $this->hasil($a)->cara);
        $this->assertStringContainsString('lebih dari satu barang', (string) $this->hasil($a)->catatan);
    }

    public function test_nama_sama_otomatis_termasuk_nama_ntn_tanpa_jenis(): void
    {
        $kopi = $this->ntn('Kopi Kapal Api 165 Gram');
        $masako = $this->ntn('Masako ayam 100 g', null, 'PCS', 'Bumbu Dapur');
        $espana = $this->ntn('espana', null, 'PCS', 'Kursi Plastik');

        $a = $this->jg('kopi  kapal api 165gr', '12', 4);
        $b = $this->jg('Masako Ayam 100 gram', '13', 9);
        $c = $this->jg('Espana', '14', 1);

        PB::jalankan(2);

        $this->assertSame([PB::CARA_NAMA, PB::OTOMATIS, $kopi], [$this->hasil($a)->cara, $this->hasil($a)->status, (int) $this->hasil($a)->good_id]);
        $this->assertSame([PB::CARA_NAMA, PB::OTOMATIS, $masako], [$this->hasil($b)->cara, $this->hasil($b)->status, (int) $this->hasil($b)->good_id]);
        // Satu kata yang hanya sama tanpa jenisnya: usulan.
        $this->assertSame([PB::CARA_NAMA, PB::USULAN, $espana], [$this->hasil($c)->cara, $this->hasil($c)->status, (int) $this->hasil($c)->good_id]);
    }

    public function test_satuan_dikonversi_dan_satuan_tidak_jelas_jadi_usulan(): void
    {
        $spidol = $this->ntn('Spidol snowman hitam', '8990000000100', 'PCS');
        $sendok = $this->ntn('Sendok makan stainless', null, 'DOZ');
        $beras = $this->ntn('Beras pandan wangi', '8990000000200', 'KG1');
        $tepung = $this->ntn('Tepung segitiga', null, 'KG1');

        $a = $this->jg('Spidol snowman hitam', '8990000000100', 3, 'PCS10');   // 3 pak isi 10 = 30 pcs
        $b = $this->jg('Sendok makan stainless', '20', 24, 'PCS');           // 24 pcs = 2 lusin
        $c = $this->jg('Beras pandan wangi 5 kg', '8990000000200', 4, 'PCS'); // pcs vs kg
        $d = $this->jg('Tepung segitiga', '21', 6, 'GR500');                 // 6 x 500 g = 3 kg

        PB::jalankan(2);

        $ra = $this->hasil($a);
        $this->assertSame([PB::OTOMATIS, $spidol, 30.0], [$ra->status, (int) $ra->good_id, (float) $ra->stok]);
        $this->assertStringContainsString('satuan', (string) $ra->penanda);

        $rb = $this->hasil($b);
        $this->assertSame([PB::CARA_NAMA, PB::USULAN, $sendok, 2.0], [$rb->cara, $rb->status, (int) $rb->good_id, (float) $rb->stok]);

        $rc = $this->hasil($c);
        $this->assertSame([PB::CARA_BARCODE, PB::USULAN, $beras], [$rc->cara, $rc->status, (int) $rc->good_id]);
        $this->assertNull($rc->stok);

        $this->assertSame(3.0, (float) $this->hasil($d)->stok);
        $this->assertSame($tepung, (int) $this->hasil($d)->good_id);

        // Satuan tidak jelas: wajib isi stok saat menyetujui.
        try {
            PB::setujui((int) $rc->id, null, null, 1);
            $this->fail('Harus minta stok.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stok', $e->errors());
        }
        $setuju = PB::setujui((int) $rc->id, null, '20', 1);
        $this->assertSame([PB::SETUJU, 20.0], [$setuju->status, (float) $setuju->stok_manual]);
    }

    public function test_nama_mirip_jadi_usulan_dan_ukuran_beda_tidak_diusulkan(): void
    {
        $sapu = $this->ntn('nagata 341', null, 'PCS', 'Sapu');
        $this->ntn('Vita pudding rasa mangga 250g');

        $a = $this->jg('Sapu nagata 341 (biru)', '30', 2);
        $b = $this->jg('Vita pudding rasa mangga 105g', '31', 5);
        $c = $this->jg('Busi denso spark plug', '32', 1);

        PB::jalankan(2);

        $ra = $this->hasil($a);
        $this->assertSame([PB::CARA_MIRIP, PB::USULAN, $sapu], [$ra->cara, $ra->status, (int) $ra->good_id]);
        $this->assertGreaterThanOrEqual(PB::SKOR_USULAN, (float) $ra->skor);
        $this->assertSame(PB::TIDAK, $this->hasil($b)->status, '105g dan 250g bukan barang yang sama');
        $this->assertSame(PB::TIDAK, $this->hasil($c)->status);
        $this->assertNull($this->hasil($c)->good_id);
    }

    public function test_barang_ntn_yang_sudah_cocok_otomatis_tidak_diusulkan_lagi(): void
    {
        $sendy = $this->ntn('sendy isi 6', null, 'PCS', 'Hanger');
        $a = $this->jg('Hanger sendy isi 6', '90', 3);
        $b = $this->jg('Hanger mahkota isi 6', '91', 2);

        PB::jalankan(2);

        $this->assertSame([PB::OTOMATIS, $sendy], [$this->hasil($a)->status, (int) $this->hasil($a)->good_id]);
        $rb = $this->hasil($b);
        $this->assertNotEquals($sendy, (int) $rb->good_id);
        $this->assertStringContainsString('sudah cocok otomatis', (string) $rb->catatan);
        // Tetap ada di pilihan calon (bisa saja barang dobel di toko lama), dengan tanda.
        $calon = collect(json_decode($rb->kandidat, true))->firstWhere('good_id', $sendy);
        $this->assertTrue($calon['terpakai'] ?? false);
    }

    public function test_hanya_barang_berstok_yang_belum_dihapus(): void
    {
        $this->ntn('Lilin putih', '8990000000300');
        $ada = $this->jg('Lilin putih', '8990000000300', 2);
        $nol = $this->jg('Korek api', '40', 0);
        $minus = $this->jg('Plastik klip', '41', -3);
        $hapus = $this->jg('Lakban coklat', '42', 5);
        DB::connection('jadigrosir')->table('goods')->where('id', $hapus)->update(['deleted_at' => now()]);

        $hasil = PB::jalankan(2);

        $this->assertSame(1, $hasil['jumlah']);
        $this->assertNotNull($this->hasil($ada));
        foreach ([$nol, $minus, $hapus] as $id) {
            $this->assertNull($this->hasil($id));
        }
    }

    public function test_keputusan_dipertahankan_saat_dijalankan_ulang(): void
    {
        $sapu = $this->ntn('nagata 341', null, 'PCS', 'Sapu');
        $sikat = $this->ntn('Sikat WC bulat', '8990000000400');
        $lap = $this->ntn('Lap microfiber biru', '8990000000500', 'KG1');

        $a = $this->jg('Sapu nagata 341 (biru)', '50', 2);
        $b = $this->jg('Sikat WC', '8990000000400', 4);
        $c = $this->jg('Lap microfiber', '8990000000500', 6);

        PB::jalankan(2);
        PB::setujui((int) $this->hasil($a)->id, null, null, 1);
        PB::tolak((int) $this->hasil($b)->id, 1);
        PB::setujui((int) $this->hasil($c)->id, null, '1.5', 1);

        // Stok lama berubah untuk barang yang stoknya diisi manual.
        DB::connection('jadigrosir')->table('goods')->where('id', $c)->update(['last_stock' => 9]);
        $hasil = PB::jalankan(2);

        $this->assertSame(2, $hasil['dipertahankan']);
        $this->assertSame([PB::SETUJU, $sapu], [$this->hasil($a)->status, (int) $this->hasil($a)->good_id]);
        $this->assertSame([PB::TOLAK, $sikat], [$this->hasil($b)->status, (int) $this->hasil($b)->good_id]);
        $rc = $this->hasil($c);
        $this->assertSame([PB::USULAN, $lap], [$rc->status, (int) $rc->good_id]);
        $this->assertNull($rc->stok_manual);
        $this->assertStringContainsString('berubah', (string) $rc->catatan);

        // Batalkan keputusan: kembali ke hasil hitungan.
        $batal = PB::batalkan((int) $this->hasil($b)->id);
        $this->assertSame(PB::OTOMATIS, $batal->status);
        $this->assertNull($batal->diputuskan_oleh);

        // Ulang dari awal: semua keputusan dibuang.
        PB::jalankan(2, true);
        $this->assertSame(PB::USULAN, $this->hasil($a)->status);
    }

    public function test_pilih_barang_lain_dan_penanda_dobel(): void
    {
        $minyak = $this->ntn('Minyak goreng bimoli 1 L', '8990000000600');
        $lain = $this->ntn('Minyak goreng sania 1 L', '8990000000700');

        $a = $this->jg('Minyak goreng bimoli 1L', '8990000000600', 10);
        $b = $this->jg('Kecap manis botol', '60', 3);

        PB::jalankan(2);
        $rb = PB::setujui((int) $this->hasil($b)->id, $minyak, null, 1);

        $this->assertSame([PB::CARA_MANUAL, PB::SETUJU, $minyak, 3.0], [$rb->cara, $rb->status, (int) $rb->good_id, (float) $rb->stok]);
        $this->assertStringContainsString('dobel', (string) $this->hasil($a)->penanda);
        $this->assertStringContainsString('dobel', (string) $rb->penanda);

        PB::setujui((int) $rb->id, $lain, null, 1);
        $this->assertStringNotContainsString('dobel', (string) $this->hasil($a)->penanda);
    }

    public function test_ringkasan_jumlahnya_pas(): void
    {
        $this->ntn('Lilin putih', '8990000000300');
        $this->ntn('nagata 341', null, 'PCS', 'Sapu');
        $this->jg('Lilin putih', '8990000000300', 2, 'PCS', 5000);
        $this->jg('Sapu nagata 341 (biru)', '70', 1, 'PCS', 20000);
        $this->jg('Busi denso spark plug', '71', 4, 'PCS', 15000);

        PB::jalankan(2);
        $r = PB::ringkasan(2);

        $this->assertSame(3, $r['total']);
        $this->assertSame($r['total'], $r['terbawa']['jumlah'] + $r['tidak_terbawa']['jumlah']);
        $this->assertEquals(10000 + 20000 + 60000, $r['nilai']);
        $this->assertEquals(10000, $r['terbawa']['nilai']);
        $this->assertSame(1, $r['status'][PB::USULAN]['jumlah']);
        $this->assertSame(1, $r['status'][PB::TIDAK]['jumlah']);
    }

    public function test_toko_1_ditolak(): void
    {
        $this->expectException(ValidationException::class);
        PB::jalankan(1);
    }

    public function test_halaman_admin(): void
    {
        $this->ntn('nagata 341', null, 'PCS', 'Sapu');
        $a = $this->jg('Sapu nagata 341 (biru)', '80', 2);
        $owner = $this->admin('superadmin');

        $this->actingAs($this->admin('admin'), 'admin')->get('/admin/pencocokan-barang')->assertForbidden();

        $this->actingAs($owner, 'admin')->post('/admin/pencocokan-barang/jalankan', ['store_id' => 2])->assertRedirect();
        $this->actingAs($owner, 'admin')->get('/admin/pencocokan-barang?status=usulan')
            ->assertOk()->assertSee('Sapu nagata 341 (biru)')->assertSee('Sapu nagata 341')->assertSee('Usulan, perlu keputusan');

        $id = (int) $this->hasil($a)->id;
        $this->actingAs($owner, 'admin')->post("/admin/pencocokan-barang/massal", ['ids' => [$id], 'aksi' => 'setuju'])->assertRedirect();
        $this->assertSame(PB::SETUJU, $this->hasil($a)->status);
        $this->assertSame($owner->id, (int) $this->hasil($a)->diputuskan_oleh);

        $this->actingAs($owner, 'admin')->post("/admin/pencocokan-barang/$id/batal")->assertRedirect();
        $this->assertSame(PB::USULAN, $this->hasil($a)->status);

        $csv = $this->actingAs($owner, 'admin')->get('/admin/pencocokan-barang/unduh?toko=2')->assertOk()->streamedContent();
        $this->assertStringContainsString('Sapu nagata 341 (biru)', $csv);
    }
}
