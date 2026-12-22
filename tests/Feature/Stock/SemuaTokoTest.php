<?php

namespace Tests\Feature\Stock;

use App\Models\GoodLoading;
use App\Models\GoodLoadingDetail;
use App\Services\HargaToko;
use App\Services\PerbandinganToko;
use App\Services\SemuaToko;
use App\Services\TokoAktif;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tampilan semua toko untuk admin semua toko: stok & harga tiap toko di
 * Daftar Barang / Detail Barang, Ubah Harga untuk beberapa toko sekaligus,
 * dan laporan Perbandingan Toko.
 */
class SemuaTokoTest extends StockTestCase
{
    use TabelTutupKasir; // laci kas loading & stok minus

    protected function setUp(): void
    {
        $this->siapkanTabelTutupKasir();
        parent::setUp();
        TokoAktif::reset();
        SemuaToko::lupakan();
        HargaToko::lupakan();
    }

    protected function tearDown(): void
    {
        TokoAktif::reset();
        SemuaToko::lupakan();
        parent::tearDown();
    }

    private function selesai(): void
    {
        $this->app['auth']->forgetGuards();
        TokoAktif::reset();
    }

    private function loadingToko(int $storeId, int $goodUnitId, float $qty, float $harga = 1000): void
    {
        TokoAktif::pakai($storeId, function () use ($goodUnitId, $qty, $harga) {
            $loading = new GoodLoading();
            $loading->forceFill([
                'role' => 'admin', 'role_id' => 1, 'checker' => 'test', 'loading_date' => date('Y-m-d'), 'type' => 'normal',
                'distributor_id' => 1, 'total_item_price' => $qty * $harga, 'payment' => '1111',
            ])->save();
            GoodLoadingDetail::create([
                'good_loading_id' => $loading->id, 'good_unit_id' => $goodUnitId, 'last_stock' => 0,
                'quantity' => $qty, 'real_quantity' => $qty, 'price' => $harga, 'selling_price' => 1500,
            ]);
        });
    }

    private function hargaToko(int $storeId, int $goodUnitId, float $beli, float $jual): void
    {
        DB::table('good_unit_prices')->updateOrInsert(['store_id' => $storeId, 'good_unit_id' => $goodUnitId],
            ['buy_price' => $beli, 'selling_price' => $jual, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function adminToko(?int $storeId, string $role = 'superadmin'): \App\Admin
    {
        $admin = $this->admin($role);
        DB::table('admins')->where('id', $admin->id)->update(['store_id' => $storeId]);

        return $admin->fresh();
    }

    private function jual(int $storeId, int $pcs, int $qty, float $harga = 1500): void
    {
        $kasir = $this->cashier();
        DB::table('cashiers')->where('id', $kasir->id)->update(['store_id' => $storeId]);
        $this->actingAs($kasir->fresh(), 'cashier')->post('/cashier/transaction/store', $this->saleForm([[$pcs, $qty, $harga]]))->assertRedirect();
        $this->selesai();
    }

    public function test_stok_dan_harga_semua_toko_dibaca_sekaligus(): void
    {
        [$good, $pcs] = $this->makeGood('Sabun', 1000, 1500);
        [$good2, $pcs2] = $this->makeGood('Sampo', 2000, 2500);
        $this->loadingToko(1, $pcs, 20);
        $this->loadingToko(2, $pcs, 5);
        $this->hargaToko(2, $pcs, 1000, 1700);

        $stok = SemuaToko::stok([$good, $good2]);
        $this->assertEquals(20, $stok[$good][1]->last_stock);
        $this->assertEquals(5, $stok[$good][2]->last_stock);
        $this->assertArrayNotHasKey($good2, $stok); // belum ada stok di toko mana pun

        $harga = SemuaToko::harga([$good, $good2]);
        $this->assertEquals(['beli' => 1000.0, 'jual' => 1500.0, 'ikut' => false], $harga[$pcs][1]);
        $this->assertEquals(['beli' => 1000.0, 'jual' => 1700.0, 'ikut' => false], $harga[$pcs][2]);
        $this->assertEquals(['beli' => 2000.0, 'jual' => 2500.0, 'ikut' => true], $harga[$pcs2][2]); // mengikuti NTN

        $beda = SemuaToko::bedaDari($harga[$pcs], 1);
        $this->assertCount(1, $beda);
        $this->assertSame(2, (int) $beda[0]['toko']->id);
        $this->assertTrue($beda[0]['beda_jual']);
        $this->assertFalse($beda[0]['beda_beli']);
        $this->assertSame([], SemuaToko::bedaDari($harga[$pcs2], 1));
    }

    public function test_daftar_dan_detail_barang_menampilkan_semua_toko_hanya_untuk_admin_semua_toko(): void
    {
        [$good, $pcs] = $this->makeGood('Sabun', 1000, 1500);
        $this->loadingToko(1, $pcs, 20);
        $this->loadingToko(2, $pcs, 5);
        $this->hargaToko(2, $pcs, 1000, 1700);

        $owner = $this->adminToko(null);
        $this->actingAs($owner, 'admin')->get('/admin/good/all/all/all/goods.id/desc/20')->assertOk()
            ->assertSee('stok-semua-toko', false)
            ->assertSee('Stok di Jadigrosir', false)
            ->assertSee('Harga di Jadigrosir', false); // harga toko 2 beda
        $this->selesai();

        $this->actingAs($owner, 'admin')->get('/admin/good/' . $good . '/detail')->assertOk()
            ->assertSee('Di semua toko')
            ->assertSee('Jadigrosir');
        $this->selesai();

        // Pencarian di Daftar Barang (JSON). Nama kolomnya bukan stok_toko:
        // itu nama relasi yang disembunyikan model Good.
        $cari = $this->actingAs($owner, 'admin')->getJson('/admin/good/searchByKeyword/Sabun')->assertOk();
        $this->assertSame(['NTN' => 20.0, 'JG' => 5.0], collect($cari->json('goods.0.stok_semua_toko'))->pluck('stok', 'kode')->map(fn ($v) => (float) $v)->all());
        $this->assertSame('Rp1,700.00', $cari->json('goods.0.good_units.0.harga_toko.0.jual')); // harga toko 2 yang beda
        $this->selesai();

        // Admin yang terikat ke satu toko tidak melihat toko lain.
        $supervisor = $this->adminToko(1, 'supervisor');
        $this->actingAs($supervisor, 'admin')->get('/admin/good/all/all/all/goods.id/desc/20')->assertOk()
            ->assertDontSee('Stok di Jadigrosir', false);
        $this->selesai();
        $this->actingAs($supervisor, 'admin')->get('/admin/good/' . $good . '/detail')->assertOk()
            ->assertDontSee('Di semua toko');
    }

    public function test_ubah_harga_sekaligus_untuk_toko_yang_dicentang(): void
    {
        [$good, $pcs] = $this->makeGood('Sabun', 1000, 1500);
        $this->loadingToko(1, $pcs, 10);
        $this->loadingToko(2, $pcs, 4);
        $this->hargaToko(2, $pcs, 1000, 1500);
        $owner = $this->adminToko(null);

        // Form: toko 2 harganya sama dengan toko aktif -> dicentang.
        $form = $this->actingAs($owner, 'admin')->get('/admin/good/' . $good . '/editPrice')->assertOk()
            ->assertSee('Simpan harga baru untuk toko')->getContent();
        $this->assertMatchesRegularExpression('/value="2" class="pilih-toko-harga"\s+checked/', $form);
        $this->selesai();

        $this->actingAs($owner, 'admin')->put('/admin/good/' . $good . '/editPrice', [
            'semua_toko' => 1, 'toko_ids' => [1, 2],
            'good_unit_ids' => [$pcs], 'buy_prices' => ['1,200'], 'selling_prices' => ['1,800'], 'reason' => 'naik',
        ])->assertRedirect('/admin/good/' . $good . '/detail');
        $this->selesai();

        $this->assertEquals(1200, DB::table('good_units')->where('id', $pcs)->value('buy_price'));
        $this->assertEquals(1800, DB::table('good_units')->where('id', $pcs)->value('selling_price'));
        $this->assertEquals(1200, DB::table('good_unit_prices')->where(['store_id' => 2, 'good_unit_id' => $pcs])->value('buy_price'));
        $this->assertEquals(1800, DB::table('good_unit_prices')->where(['store_id' => 2, 'good_unit_id' => $pcs])->value('selling_price'));

        // Riwayat harga dan jurnal laba kenaikan harga beli milik masing-masing toko, dari stok toko itu.
        $this->assertSame([1, 2], DB::table('good_prices')->orderBy('store_id')->pluck('store_id')->map(fn ($v) => (int) $v)->all());
        $laba = DB::table('journals')->where('name', 'like', 'Laba kenaikan harga barang%')->orderBy('store_id')->get(['store_id', 'debit']);
        $this->assertSame([1, 2], $laba->pluck('store_id')->map(fn ($v) => (int) $v)->all());
        $this->assertEquals([2000.0, 800.0], $laba->pluck('debit')->map(fn ($v) => (float) $v)->all()); // 10 x 200, 4 x 200

        // Hanya toko 2: harga NTN tetap.
        $this->actingAs($owner, 'admin')->put('/admin/good/' . $good . '/editPrice', [
            'semua_toko' => 1, 'toko_ids' => [2],
            'good_unit_ids' => [$pcs], 'buy_prices' => ['1,200'], 'selling_prices' => ['2,000'], 'reason' => 'beda',
        ])->assertRedirect();
        $this->selesai();
        $this->assertEquals(1800, DB::table('good_units')->where('id', $pcs)->value('selling_price'));
        $this->assertEquals(2000, DB::table('good_unit_prices')->where(['store_id' => 2, 'good_unit_id' => $pcs])->value('selling_price'));

        // Tanpa toko dicentang: ditolak, tidak ada yang berubah.
        $this->actingAs($owner, 'admin')->put('/admin/good/' . $good . '/editPrice', [
            'semua_toko' => 1,
            'good_unit_ids' => [$pcs], 'buy_prices' => ['1,200'], 'selling_prices' => ['9,000'], 'reason' => 'x',
        ])->assertSessionHasErrors('toko_ids');
        $this->selesai();
        $this->assertEquals(1800, DB::table('good_units')->where('id', $pcs)->value('selling_price'));
    }

    private function formLoading(int $good, int $pcs, string $beli, string $jual, string $note, array $extra = []): array
    {
        $kasir = $this->cashier();
        DB::table('cashiers')->where('id', $kasir->id)->update(['store_id' => 1]);

        return $extra + ['distributor_name' => null, 'distributor_id' => 1, 'loading_date' => date('Y-m-d'), 'payment' => '1111',
            'checker' => 'test', 'note' => $note, 'total_item_price' => '2.400', 'cash_drawer' => 'cashier:' . $kasir->id,
            'names' => [$good], 'name_temps' => ['Sabun'], 'barcodes' => ['T-Sabun'],
            'units' => [(int) DB::table('good_units')->where('id', $pcs)->value('unit_id')], 'quantities' => ['2'],
            'prices' => [$beli], 'sell_prices' => [$jual], 'old_stocks' => [10], 'exp_dates' => [null]];
    }

    public function test_harga_loading_diterapkan_juga_ke_toko_yang_dicentang(): void
    {
        [$good, $pcs] = $this->makeGood('Sabun', 1000, 1500);
        $this->loadingToko(1, $pcs, 10);
        $this->loadingToko(2, $pcs, 4);
        $this->hargaToko(2, $pcs, 1000, 1500);
        $owner = $this->adminToko(null);

        // Form loading menampilkan pilihan toko lain (bukan toko aktif).
        $form = $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 1])
            ->get('/admin/good-loading/normal/createnew')->assertOk()->assertSee('Terapkan harga baru juga ke toko')->getContent();
        $this->assertStringContainsString('name="harga_toko_ids[]" value="2"', $form);
        $this->assertStringNotContainsString('name="harga_toko_ids[]" value="1"', $form);
        $this->selesai();

        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 1])
            ->post('/admin/good-loading/normal/store', $this->formLoading($good, $pcs, '1.200', '1.800', 'naik', ['harga_toko_ids' => [2]]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->selesai();

        // Toko 1 (loading) dan toko 2 (dicentang) berharga baru.
        $this->assertEquals(1200, DB::table('good_units')->where('id', $pcs)->value('buy_price'));
        $this->assertEquals(1800, DB::table('good_units')->where('id', $pcs)->value('selling_price'));
        $this->assertEquals(1200, DB::table('good_unit_prices')->where(['store_id' => 2, 'good_unit_id' => $pcs])->value('buy_price'));
        $this->assertEquals(1800, DB::table('good_unit_prices')->where(['store_id' => 2, 'good_unit_id' => $pcs])->value('selling_price'));

        // Riwayat harga dan jurnal laba kenaikan harga beli per toko, dari stok toko itu.
        $this->assertSame([1, 2], DB::table('good_prices')->orderBy('store_id')->pluck('store_id')->map(fn ($v) => (int) $v)->all());
        $laba = DB::table('journals')->where('name', 'like', 'Laba kenaikan harga barang%')->orderBy('store_id')->get(['store_id', 'debit']);
        $this->assertSame([1, 2], $laba->pluck('store_id')->map(fn ($v) => (int) $v)->all());
        $this->assertEquals([2000.0, 800.0], $laba->pluck('debit')->map(fn ($v) => (float) $v)->all()); // 10 x 200, 4 x 200

        // Stok toko 2 tidak berubah; loading hanya milik toko 1.
        $this->assertEquals(4, TokoAktif::pakai(2, fn () => \App\Models\Good::find($good)->getStock()));
        $this->assertEquals(12, TokoAktif::pakai(1, fn () => \App\Models\Good::find($good)->getStock()));

        // Tanpa centang: hanya toko loading yang berubah.
        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 1])
            ->post('/admin/good-loading/normal/store', $this->formLoading($good, $pcs, '1.200', '2.000', 'tanpa centang'))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->selesai();
        $this->assertEquals(2000, DB::table('good_units')->where('id', $pcs)->value('selling_price'));
        $this->assertEquals(1800, DB::table('good_unit_prices')->where(['store_id' => 2, 'good_unit_id' => $pcs])->value('selling_price'));
    }

    public function test_admin_terikat_toko_tidak_bisa_menerapkan_harga_loading_ke_toko_lain(): void
    {
        [$good, $pcs] = $this->makeGood('Sabun', 1000, 1500);
        $this->loadingToko(1, $pcs, 10);
        $this->hargaToko(2, $pcs, 1000, 1500);
        $admin = $this->adminToko(1, 'superadmin');

        $this->actingAs($admin, 'admin')->post('/admin/good-loading/normal/store',
            $this->formLoading($good, $pcs, '1.000', '1.800', 'terikat', ['harga_toko_ids' => [2]]))->assertRedirect();

        $this->assertEquals(1800, DB::table('good_units')->where('id', $pcs)->value('selling_price'));
        $this->assertEquals(1500, DB::table('good_unit_prices')->where(['store_id' => 2, 'good_unit_id' => $pcs])->value('selling_price'));
    }

    public function test_hapus_barang_berlaku_semua_toko_dan_ditolak_bila_toko_lain_masih_berstok(): void
    {
        [$good, $pcs] = $this->makeGood('Sabun', 1000, 1500);
        $this->loadingToko(2, $pcs, 4);
        $owner = $this->adminToko(null);

        // Stok toko 1 = 0, tapi toko 2 masih 4: ditolak.
        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 1])
            ->delete('/admin/good/' . $good . '/delete')->assertRedirect();
        $this->selesai();
        $this->assertNull(DB::table('goods')->where('id', $good)->value('deleted_at'));

        // Stok semua toko 0: terhapus untuk semua toko sekaligus.
        DB::table('good_stocks')->where('good_id', $good)->update(['last_stock' => 0]);
        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 1])
            ->delete('/admin/good/' . $good . '/delete')->assertRedirect();
        $this->selesai();
        $this->assertNotNull(DB::table('goods')->where('id', $good)->value('deleted_at'));
        $this->assertNull(TokoAktif::pakai(2, fn () => \App\Models\Good::find($good)));
    }

    public function test_admin_terikat_toko_tetap_hanya_mengubah_tokonya(): void
    {
        [$good, $pcs] = $this->makeGood('Sabun', 1000, 1500);
        $supervisor = $this->adminToko(2, 'superadmin');

        $this->actingAs($supervisor, 'admin')->put('/admin/good/' . $good . '/editPrice', [
            'semua_toko' => 1, 'toko_ids' => [1, 2],
            'good_unit_ids' => [$pcs], 'buy_prices' => ['1,000'], 'selling_prices' => ['1,900'], 'reason' => 'x',
        ])->assertRedirect();

        $this->assertEquals(1500, DB::table('good_units')->where('id', $pcs)->value('selling_price'));
        $this->assertEquals(1900, DB::table('good_unit_prices')->where(['store_id' => 2, 'good_unit_id' => $pcs])->value('selling_price'));
    }

    public function test_laporan_perbandingan_toko(): void
    {
        [$good, $pcs] = $this->makeGood('Sabun', 1000, 1500);
        $this->loadingToko(1, $pcs, 20);
        $this->loadingToko(2, $pcs, 10);
        $this->jual(1, $pcs, 4);   // 6.000
        $this->jual(2, $pcs, 2);   // 3.000
        $this->jual(2, $pcs, 1);   // 1.500

        $hari = Carbon::today();
        $data = app(PerbandinganToko::class)->hitung($hari->copy(), $hari->copy());

        $this->assertEquals(6000, $data['per'][1]['omzet_bersih']);
        $this->assertEquals(4500, $data['per'][2]['omzet_bersih']);
        $this->assertSame(1, $data['per'][1]['nota']);
        $this->assertSame(2, $data['per'][2]['nota']);
        $this->assertEquals(10500, $data['total']['omzet_bersih']);
        $this->assertEquals(2250, $data['per'][2]['rata_nota']);
        $this->assertEquals(2000, $data['per'][1]['laba_kotor']);   // 6.000 - 4 x 1.000
        $this->assertEquals(57.1, $data['per'][1]['porsi']);
        $this->assertEquals(20000, $data['per'][1]['belanja']);
        $this->assertEquals(10000, $data['per'][2]['belanja']);
        $this->assertEquals(16 * 1000, $data['per'][1]['nilai_stok']);
        $this->assertEquals(7 * 1000, $data['per'][2]['nilai_stok']);
        // Jurnal penjualan & persediaan per toko. Loading di tes ini dibuat lewat
        // model (tanpa jurnal loading), jadi persediaan hanya berisi HPP penjualan.
        $this->assertEquals(4500, $data['per'][2]['j_penjualan']);
        $this->assertEquals(3000, $data['per'][2]['j_hpp']);
        $this->assertEquals(-3000, $data['per'][2]['persediaan']);
        $this->assertEquals(-4000, $data['per'][1]['persediaan']);

        $this->assertCount(1, $data['terlaris']);
        $this->assertEquals([1 => 4.0, 2 => 3.0], $data['terlaris'][0]->qty);
        $this->assertEquals([1 => 16.0, 2 => 7.0], $data['terlaris'][0]->stok);
        $this->assertEquals(10500, $data['harian'][$hari->toDateString()]['total']);

        $owner = $this->adminToko(null);
        $this->actingAs($owner, 'admin')->get('/admin/reports/perbandingan-toko?cepat=hari-ini')->assertOk()
            ->assertSee('Perbandingan Toko')
            ->assertSee('Rp 4.500')
            ->assertSee('Rp 10.500');
        $this->selesai();

        $this->actingAs($this->adminToko(1), 'admin')->get('/admin/reports/perbandingan-toko')->assertForbidden();
    }
    public function test_laporan_penjualan_dan_keuangan_bisa_semua_toko(): void
    {
        [$good, $pcs] = $this->makeGood('Sabun', 1000, 1500);
        $this->loadingToko(1, $pcs, 20);
        $this->loadingToko(2, $pcs, 10);
        $this->hargaToko(2, $pcs, 1200, 1600); // harga beli toko 2 beda: nilai stok dihitung per toko
        $this->jual(1, $pcs, 4);   // 6.000, HPP 4.000
        $this->jual(2, $pcs, 2, 1500);   // 3.000, HPP 2 x 1.200
        $this->jual(2, $pcs, 1, 1500);   // 1.500, HPP 1.200

        $hari  = Carbon::today()->toDateString();
        $sales = app(\App\Models\SalesReportRepository::class);
        $keu   = app(\App\Models\FinancialReportRepository::class);

        // Gabungan = jumlah tiap toko, dan omzet = total Perbandingan Toko.
        $ringkas = fn () => $sales->getSalesSummary($hari, $hari);
        $semua   = TokoAktif::semua($ringkas);
        $t1      = TokoAktif::pakai(1, $ringkas);
        $t2      = TokoAktif::pakai(2, $ringkas);
        $banding = app(PerbandinganToko::class)->hitung(Carbon::today(), Carbon::today());
        $this->assertEquals(10500, $semua['omzetBersih']);
        $this->assertEquals($banding['total']['omzet_bersih'], $semua['omzetBersih']);
        $this->assertEquals($t1['totalLaba'] + $t2['totalLaba'], $semua['totalLaba']);
        $this->assertSame(3, (int) $semua['totalTransaksi']);
        $this->assertEquals(6000, $ringkas()['omzetBersih']); // di luar semua(): tetap toko aktif

        // Nilai stok: stok & harga beli tiap toko (16 x 1.000 + 7 x 1.200).
        $stok = TokoAktif::semua(fn () => $sales->getCurrentStockValuation());
        $this->assertCount(1, $stok);
        $this->assertEquals(23, $stok[0]->stok_akhir);
        $this->assertEquals(16000 + 8400, $stok[0]->nilai_hpp);

        // Laba Rugi & Neraca Bulanan: jurnal semua toko dijumlah.
        $lr = fn () => $keu->getProfitLossReport($hari, $hari);
        $lrSemua = TokoAktif::semua($lr);
        $this->assertEquals(TokoAktif::pakai(1, $lr)['total_pendapatan'] + TokoAktif::pakai(2, $lr)['total_pendapatan'], $lrSemua['total_pendapatan']);
        $this->assertEquals(TokoAktif::pakai(1, $lr)['laba_bersih'] + TokoAktif::pakai(2, $lr)['laba_bersih'], $lrSemua['laba_bersih']);
        $this->assertEquals(10500, $lrSemua['total_pendapatan']);
        $neraca = TokoAktif::semua(fn () => $keu->getMonthlyBalanceSheet((int) date('Y')));
        $this->assertFalse($neraca['closed']);

        // Halaman: pilihan Semua Toko hanya untuk admin semua toko.
        $owner = $this->adminToko(null);
        $this->actingAs($owner, 'admin')->get("/admin/reports/sales?toko=semua&start_date=$hari&end_date=$hari")->assertOk()
            ->assertSee('Semua Toko (2)')->assertSee('10.500')->assertSee('name="toko" value="semua"', false);
        $this->selesai();
        foreach (['labarugi', 'neraca_bulanan', 'kas'] as $tab) {
            $this->actingAs($owner, 'admin')->get("/admin/reports/financial?toko=semua&tab=$tab&start_date=$hari&end_date=$hari")->assertOk()
                ->assertSee('Semua Toko (2)')->assertDontSee('Tutup buku ' . date('Y'));
            $this->selesai();
        }
        // Admin terikat satu toko: ?toko=semua diabaikan, tetap tokonya.
        $this->actingAs($this->adminToko(2), 'admin')->get("/admin/reports/sales?toko=semua&start_date=$hari&end_date=$hari")->assertOk()
            ->assertDontSee('Semua Toko (')->assertSee('4.500');
        $this->selesai();
        // Di dalam semua() tidak ada toko tunggal: kode yang lupa diubah gagal, bukan angka satu toko.
        try {
            TokoAktif::semua(fn () => tokoAktif());
            $this->fail('tokoAktif() di dalam semua() seharusnya ditolak');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('toko tunggal', $e->getMessage());
        }
    }
}
