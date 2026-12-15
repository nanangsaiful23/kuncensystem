<?php

namespace Tests\Feature\Stock;

use App\Services\PemindahanBarang as PM;
use App\Services\PencocokanBarang as PB;
use App\Services\StockOpnameService;
use App\Services\TokoAktif;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Multi-toko tahap 6: pemindahan stok Jadigrosir lama ke toko 2 dari hasil
 * pencocokan (App\Services\PemindahanBarang). Database toko lama di tes = DB
 * tes dengan awalan tabel jg_, seperti PencocokanBarangTest.
 */
class PemindahanBarangTest extends StockTestCase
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
        PM::lupakanTabel();
        TokoAktif::reset();
    }

    protected function tearDown(): void
    {
        DB::disconnect('jadigrosir');
        TokoAktif::reset();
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
        foreach ([['PCS', 1, 'pcs'], ['DOZ', 12, 'pcs'], ['PCS10', 10, 'pcs']] as [$code, $qty, $base]) {
            $jg->table('units')->insert(['code' => $code, 'name' => $code, 'quantity' => $qty, 'base' => $base]);
        }
        $this->jgId = 100;
    }

    private function jg(string $name, ?string $code, float $stock, string $unit = 'PCS', float $buy = 1000): int
    {
        $jg = DB::connection('jadigrosir');
        $id = ++$this->jgId;
        $jg->table('goods')->insert(['id' => $id, 'code' => $code ?? (string) $id, 'name' => $name, 'last_stock' => $stock]);
        $gu = $jg->table('good_units')->insertGetId([
            'good_id' => $id, 'unit_id' => $jg->table('units')->where('code', $unit)->value('id'), 'buy_price' => $buy, 'selling_price' => $buy * 1.2,
        ]);
        $jg->table('goods')->where('id', $id)->update(['base_unit_id' => $gu]);

        return $id;
    }

    /** Barang NTN satuan PCS. Mengembalikan [good_id, good_unit_id]. */
    private function ntn(string $name, string $code, float $buy = 1000): array
    {
        [$good, $pcs] = $this->makeGood($name, $buy, $buy * 1.2);
        DB::table('goods')->where('id', $good)->update(['code' => $code]);

        return [$good, $pcs];
    }

    private function hasil(int $jgId): object
    {
        return DB::table('pencocokan_barang')->where('store_id', 2)->where('sumber_good_id', $jgId)->first();
    }

    /** Pencocokan contoh: 2 otomatis (satu lewat dus), 1 usulan disetujui, 1 usulan dibiarkan, 1 tidak cocok. */
    private function siapkanPencocokan(): array
    {
        [$gula, $gulaPcs] = $this->ntn('Gula pasir 1 kg', '8991111111111', 14000);
        [$teh, $tehPcs] = $this->ntn('Teh celup melati', '8992222222222', 5000);
        [$sabun, $sabunPcs] = $this->ntn('Sabun cuci piring jeruk nipis 800 ml', '8993333333333', 9000);
        [$kopi, $kopiPcs] = $this->ntn('Kopi bubuk robusta 250 gram', '8994444444444', 20000);

        // Harga toko 2 sudah disalin dan gula diubah di toko 2: nilai stok awal memakai harga toko 2.
        \App\Services\HargaToko::salinDariToko1(2);
        DB::table('good_unit_prices')->where('store_id', 2)->where('good_unit_id', $gulaPcs)->update(['buy_price' => 14500]);

        // NTN punya stok sendiri; harus tidak berubah.
        $this->load($gulaPcs, 40, 14000);

        $a = $this->jg('Gula pasir kemasan lama', '8991111111111', 10, 'PCS', 13000);
        $b = $this->jg('Teh celup melati dus', '8992222222222', 2, 'DOZ', 55000);   // 2 dus = 24 pcs
        $c = $this->jg('Sabun cuci piring jeruk nipis 800ml refill', '777001', 5, 'PCS', 8500); // usulan
        $d = $this->jg('Kopi robusta bubuk 250gr sachet besar', '777002', 3, 'PCS', 19000);    // usulan, dibiarkan
        $e = $this->jg('Barang aneh tidak ada di NTN', '777003', 7, 'PCS', 2000);             // tidak cocok

        PB::jalankan(2);
        $owner = $this->admin('superadmin');
        $idC = (int) $this->hasil($c)->id;
        if ($this->hasil($c)->status !== PB::USULAN) {
            DB::table('pencocokan_barang')->where('id', $idC)->update(['status' => PB::USULAN]);
        }
        PB::setujui($idC, $sabun, null, $owner->id);
        DB::table('pencocokan_barang')->where('id', $this->hasil($d)->id)->update(['status' => PB::USULAN, 'good_id' => $kopi, 'good_unit_id' => $kopiPcs, 'stok' => 3]);
        DB::table('pencocokan_barang')->where('id', $this->hasil($e)->id)->update(['status' => PB::TIDAK, 'good_id' => null, 'good_unit_id' => null, 'stok' => null]);

        return compact('gula', 'gulaPcs', 'teh', 'tehPcs', 'sabun', 'sabunPcs', 'kopi', 'kopiPcs', 'a', 'b', 'c', 'd', 'e', 'owner');
    }

    private function semuaHijau(array $periksa): void
    {
        $merah = array_filter($periksa['cek'], fn ($c) => $c['ok'] === false);
        $this->assertSame([], array_values($merah), 'Laporan pemeriksaan ada yang merah: ' . json_encode(array_values($merah), JSON_UNESCAPED_UNICODE));
    }

    public function test_jalankan_menulis_satu_loading_stok_awal_di_toko_2(): void
    {
        $x = $this->siapkanPencocokan();
        $ntnSebelum = PM::cekNtn();
        $hargaNtn = DB::table('good_units')->pluck('buy_price', 'id')->all();

        $p = PM::jalankan(2, 'admin', $x['owner']->id);

        $this->assertSame(3, (int) $p->jumlah_ditulis);
        $this->assertSame(0, (int) $p->jumlah_dilewati);

        // Stok toko 2: gula 10, teh 2 dus = 24 pcs, sabun 5 (disetujui). Kopi (usulan) dan barang aneh tidak.
        $this->assertEquals(10, $this->stock($x['gula'], 2));
        $this->assertEquals(24, $this->stock($x['teh'], 2));
        $this->assertEquals(5, $this->stock($x['sabun'], 2));
        $this->assertEquals(0, $this->stock($x['kopi'], 2));
        // NTN tidak berubah.
        $this->assertEquals(40, $this->stock($x['gula'], 1));
        $this->assertEquals(0, $this->stock($x['teh'], 1));
        $this->assertSame($hargaNtn, DB::table('good_units')->pluck('buy_price', 'id')->all());
        $this->assertSame($ntnSebelum, PM::cekNtn());

        // Satu loading di toko 2, harga beli toko 2 (gula 14.500, bukan harga lama 13.000).
        $loading = DB::table('good_loadings')->find($p->good_loading_id);
        $this->assertSame(2, (int) $loading->store_id);
        $this->assertSame(PM::JENIS_LOADING, $loading->type);
        $this->assertSame('3001', $loading->payment);
        $nilai = 10 * 14500 + 24 * 5000 + 5 * 9000;
        $this->assertEquals($nilai, (float) $loading->total_item_price);
        $this->assertEquals($nilai, (float) $p->nilai);
        $this->assertEquals(10 * 13000 + 2 * 55000 + 5 * 8500, (float) $p->nilai_lama);
        $this->assertSame(3, DB::table('good_loading_details')->where('good_loading_id', $loading->id)->where('store_id', 2)->count());
        $this->assertEquals(14500, (float) DB::table('good_unit_prices')->where('store_id', 2)->where('good_unit_id', $x['gulaPcs'])->value('buy_price'));

        // Jurnal D 1141 / K 3001 milik toko 2.
        $j = DB::table('journals')->where('type', 'good_loading')->where('type_id', $loading->id)->whereNull('deleted_at')->get();
        $this->assertCount(1, $j);
        $this->assertSame(2, (int) $j[0]->store_id);
        $this->assertSame($this->acc['1141'], (int) $j[0]->debit_account_id);
        $this->assertSame($this->acc['3001'], (int) $j[0]->credit_account_id);
        $this->assertEquals($nilai, (float) $j[0]->debit);

        // Log: satu baris per barang terbawa, dengan siapa yang menyetujui.
        $log = DB::table('pemindahan_barang')->where('pemindahan_id', $p->id)->get()->keyBy('sumber_good_id');
        $this->assertCount(3, $log);
        $this->assertEquals(24, (float) $log[$x['b']]->stok);
        $this->assertEquals(2, (float) $log[$x['b']]->sumber_stock);
        $this->assertSame(PB::SETUJU, $log[$x['c']]->status);
        $this->assertSame($x['owner']->id, (int) $log[$x['c']]->diputuskan_oleh);
        $this->assertSame(PB::OTOMATIS, $log[$x['a']]->status);

        $this->semuaHijau(PM::periksa(2));
    }

    public function test_tidak_bisa_dua_kali_lalu_hapus_dan_ulangi(): void
    {
        $x = $this->siapkanPencocokan();
        $p = PM::jalankan(2, 'admin', 1);

        try {
            PM::jalankan(2, 'admin', 1);
            $this->fail('Pemindahan kedua harus ditolak');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('sudah dijalankan', $e->getMessage());
        }
        $this->assertSame(1, DB::table('good_loadings')->where('store_id', 2)->whereNull('deleted_at')->count());

        // Loading pemindahan terkunci dari menu Loading.
        try {
            StockOpnameService::tolakLoading($p->good_loading_id);
            $this->fail('Loading pemindahan harus terkunci');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Pemindahan Toko #' . $p->id, $e->getMessage());
        }

        $h = PM::hapus(2, 'admin', 1);
        $this->assertSame(3, $h['detail']);
        $this->assertEquals(0, $this->stock($x['gula'], 2));
        $this->assertEquals(40, $this->stock($x['gula'], 1));
        $this->assertNotNull(DB::table('good_loadings')->find($p->good_loading_id)->deleted_at);
        $this->assertSame(0, DB::table('journals')->where('type', 'good_loading')->where('type_id', $p->good_loading_id)->whereNull('deleted_at')->count());
        $this->assertSame(0, DB::table('pemindahan_barang')->count());
        $this->assertNull(PM::aktif(2));

        $p2 = PM::jalankan(2, 'admin', 1);
        $this->assertNotEquals($p->good_loading_id, $p2->good_loading_id);
        $this->assertEquals(10, $this->stock($x['gula'], 2));
        $this->semuaHijau(PM::periksa(2));
    }

    public function test_baris_bermasalah_dilewati_dan_dicatat(): void
    {
        $x = $this->siapkanPencocokan();
        // Stok hasil konversi kosong dan barang NTN tujuan dihapus sesudah pencocokan.
        DB::table('pencocokan_barang')->where('id', $this->hasil($x['b'])->id)->update(['stok' => null, 'stok_manual' => null]);
        DB::table('goods')->where('id', $x['sabun'])->update(['deleted_at' => now()]);

        $p = PM::jalankan(2, 'admin', 1);

        $this->assertSame(1, (int) $p->jumlah_ditulis);
        $this->assertSame(2, (int) $p->jumlah_dilewati);
        $lewat = DB::table('pemindahan_barang')->where('pemindahan_id', $p->id)->where('ditulis', 0)->pluck('catatan', 'sumber_good_id');
        $this->assertStringContainsString('Stok belum diisi', $lewat[$x['b']]);
        $this->assertStringContainsString('dihapus', $lewat[$x['c']]);
        $this->assertEquals(0, $this->stock($x['teh'], 2));
        $this->semuaHijau(PM::periksa(2));
    }

    public function test_laporan_merah_kalau_pencocokan_atau_loading_berubah(): void
    {
        $x = $this->siapkanPencocokan();
        $p = PM::jalankan(2, 'admin', 1);

        DB::table('pencocokan_barang')->where('id', $this->hasil($x['a'])->id)->update(['stok_manual' => 11]);
        DB::table('good_loading_details')->where('good_loading_id', $p->good_loading_id)->where('good_unit_id', $x['tehPcs'])->update(['real_quantity' => 20]);

        $cek = collect(PM::periksa(2)['cek'])->keyBy('judul');
        $this->assertFalse($cek['Hasil pencocokan tidak berubah sesudah pemindahan']['ok']);
        $this->assertFalse($cek['Per barang: isi loading = log pemindahan']['ok']);
        $this->assertTrue($cek['Jumlah barang: berstok lama = terbawa + tidak terbawa']['ok']);
        $this->assertTrue($cek['NTN (toko 1) tidak berubah: stok, harga, jurnal, loading, transaksi']['ok']);

        // Database lama berubah sesudah pencocokan.
        DB::connection('jadigrosir')->table('goods')->where('id', $x['e'])->update(['last_stock' => 9]);
        $cek = collect(PM::periksa(2)['cek'])->keyBy('judul');
        $this->assertFalse($cek['Database lama Jadigrosir = hasil pencocokan']['ok']);
    }

    public function test_penjualan_sesudah_pemindahan_hanya_info(): void
    {
        $x = $this->siapkanPencocokan();
        PM::jalankan(2, 'admin', 1);

        TokoAktif::pakai(2, function () use ($x) {
            $trx = \App\Models\Transaction::create(['type' => 'normal', 'role' => 'admin', 'role_id' => 1, 'member_id' => 1,
                'total_item_price' => 14500, 'total_discount_price' => 0, 'total_sum_price' => 14500, 'money_paid' => 14500, 'money_returned' => 0, 'payment' => 'cash']);
            \App\Models\TransactionDetail::create(['transaction_id' => $trx->id, 'good_unit_id' => $x['gulaPcs'], 'type' => 'normal',
                'quantity' => 1, 'real_quantity' => 1, 'buy_price' => 14500, 'selling_price' => 17000, 'discount_price' => 0, 'sum_price' => 17000]);
        });
        $this->assertEquals(9, $this->stock($x['gula'], 2));

        $cek = collect(PM::periksa(2)['cek'])->keyBy('judul');
        $this->assertNull($cek['Stok toko sekarang = stok di log pemindahan']['ok']);
        $this->semuaHijau(PM::periksa(2));
    }

    public function test_satuan_beda_arti_ditandai_lewat_harga(): void
    {
        $x = $this->siapkanPencocokan();
        // NTN menyimpan satu pak isi 10 sebagai "PCS" (harga Rp 20.000), Jadigrosir sebagai PCS10.
        [$buku] = $this->ntn('Buku tulis all star 38', '8995555555555', 20000);
        $b = $this->jg('Buku tulis all star 38', '8995555555555', 6, 'PCS10', 20500);
        PB::jalankan(2);
        $this->assertEquals(60, (float) $this->hasil($b)->stok);

        $tak = PM::hargaTakWajar(2);
        $this->assertSame([$b], array_map(fn ($r) => (int) $r->sumber_good_id, $tak));
        $this->assertStringContainsString('nilainya jauh beda', implode(' ', PM::peringatan(2)));

        // Admin membetulkan stoknya di Pencocokan Barang: tidak ditandai lagi, dan stok 6 yang ditulis.
        PB::setujui((int) $this->hasil($b)->id, $buku, 6, $x['owner']->id);
        $this->assertSame([], PM::hargaTakWajar(2));
        PM::jalankan(2, 'admin', 1);
        $this->assertEquals(6, $this->stock($buku, 2));
        $cek = collect(PM::periksa(2)['cek'])->keyBy('judul');
        $this->assertTrue($cek['Nilai per barang wajar (harga toko dibanding harga lama)']['ok']);
    }

    public function test_toko_1_ditolak(): void
    {
        $this->expectException(ValidationException::class);
        PM::jalankan(1, 'admin', 1);
    }

    public function test_halaman_admin_dan_artisan(): void
    {
        $x = $this->siapkanPencocokan();
        $owner = $x['owner'];

        $this->actingAs($this->admin('admin'), 'admin')->get('/admin/pemindahan-toko')->assertForbidden();
        $this->actingAs($owner, 'admin')->get('/admin/pemindahan-toko')->assertOk()
            ->assertSee('Belum dijalankan')->assertSee('usulan belum diputuskan');

        $this->actingAs($owner, 'admin')->post('/admin/pemindahan-toko/jalankan', ['store_id' => 2])
            ->assertRedirect()->assertSessionHas('pemindahan_ok');
        $this->assertEquals(24, $this->stock($x['teh'], 2));
        $this->actingAs($owner, 'admin')->post('/admin/pemindahan-toko/jalankan', ['store_id' => 2])->assertSessionHasErrors();

        $this->actingAs($owner, 'admin')->get('/admin/pemindahan-toko')->assertOk()
            ->assertSee('Laporan pemeriksaan')->assertSee('Gula pasir kemasan lama')->assertDontSee('✘ SELISIH');
        $csv = $this->actingAs($owner, 'admin')->get('/admin/pemindahan-toko/unduh?toko=2')->assertOk()->streamedContent();
        $this->assertStringContainsString('Teh celup melati dus', $csv);

        $this->artisan('pemindahan:barang', ['toko' => 2, '--periksa' => true])->assertExitCode(0);

        $this->actingAs($owner, 'admin')->post('/admin/pemindahan-toko/hapus', ['store_id' => 2, 'konfirmasi' => 'hapus'])->assertSessionHasErrors('konfirmasi');
        $this->assertNotNull(PM::aktif(2));
        $this->actingAs($owner, 'admin')->post('/admin/pemindahan-toko/hapus', ['store_id' => 2, 'konfirmasi' => 'HAPUS'])->assertSessionHas('pemindahan_ok');
        $this->assertNull(PM::aktif(2));
        $this->assertEquals(0, $this->stock($x['teh'], 2));

        $this->artisan('pemindahan:barang', ['toko' => 2, '--yes' => true])->assertExitCode(0);
        $this->assertEquals(24, $this->stock($x['teh'], 2));
    }
}
