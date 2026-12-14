<?php

namespace Tests\Feature\Stock;

use App\Models\FinancialReportRepository;
use App\Models\GoodLoading;
use App\Models\GoodLoadingDetail;
use App\Models\GoodPrice;
use App\Models\GoodUnit;
use App\Models\PosDevice;
use App\Services\HargaToko;
use App\Services\TokoAktif;
use Illuminate\Support\Facades\DB;

/**
 * Multi-toko tahap 3c: harga beli & jual per toko (good_unit_prices).
 * Toko 1 memakai kolom good_units; toko lain memakai good_unit_prices dengan
 * cadangan harga (normal) toko 1. Form harga, loading, kasir web, katalog
 * Kasir HP, laporan, dan alat salin harga NTN ke toko 2.
 */
class MultiTokoHargaTest extends StockTestCase
{
    use TabelSidakObral; // good_units.clearance_normal_price
    use TabelTutupKasir; // laci kas loading

    protected function setUp(): void
    {
        $this->siapkanTabelSidakObral();
        $this->siapkanTabelTutupKasir();
        parent::setUp();
        TokoAktif::reset();
        HargaToko::lupakan();
    }

    protected function tearDown(): void
    {
        TokoAktif::reset();
        parent::tearDown();
    }

    private function harga(int $storeId, int $goodUnitId): ?object
    {
        return DB::table('good_unit_prices')->where('store_id', $storeId)->where('good_unit_id', $goodUnitId)->first();
    }

    private function aturHarga(int $storeId, int $goodUnitId, ?float $beli, ?float $jual): void
    {
        DB::table('good_unit_prices')->updateOrInsert(['store_id' => $storeId, 'good_unit_id' => $goodUnitId],
            ['buy_price' => $beli, 'selling_price' => $jual, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function loadingToko(int $storeId, int $goodUnitId, float $qty): void
    {
        TokoAktif::pakai($storeId, function () use ($goodUnitId, $qty) {
            $loading = new GoodLoading();
            $loading->forceFill([
                'role' => 'admin', 'role_id' => 1, 'checker' => 'test', 'loading_date' => date('Y-m-d'),
                'distributor_id' => 1, 'total_item_price' => $qty * 1000, 'payment' => '1111',
            ])->save();
            GoodLoadingDetail::create([
                'good_loading_id' => $loading->id, 'good_unit_id' => $goodUnitId, 'last_stock' => 0,
                'quantity' => $qty, 'real_quantity' => $qty, 'price' => 1000, 'selling_price' => 1500,
            ]);
        });
    }

    /** Harga $kolom satuan $gu lewat query mentah (GoodUnit::sqlHarga) di toko $storeId. */
    private function sql(string $kolom, int $gu, int $storeId)
    {
        return DB::table('good_units')->where('id', $gu)->value(DB::raw(GoodUnit::sqlHarga($kolom, 'good_units', $storeId)));
    }

    // ------------------------------------------------------------ aturan baca/tulis

    public function test_toko_lain_mengikuti_harga_normal_ntn_sampai_punya_harga_sendiri(): void
    {
        [, $pcs] = $this->makeGood('Teh', 1000, 1500);
        $unit = fn () => GoodUnit::find($pcs);

        $this->assertEquals(1500, $unit()->selling_price);
        $this->assertEquals(1500, TokoAktif::pakai(2, fn () => $unit()->selling_price));
        $this->assertEquals(1000, TokoAktif::pakai(2, fn () => $unit()->buy_price));
        $this->assertEquals(1500, $this->sql('selling_price', $pcs, 2));

        // NTN sedang obral: toko 2 tetap mengikuti harga normal NTN, bukan harga obralnya.
        DB::table('good_units')->where('id', $pcs)->update(['selling_price' => 1200, 'clearance_normal_price' => 1500]);
        $this->assertEquals(1200, $unit()->selling_price);
        $this->assertEquals(1500, TokoAktif::pakai(2, fn () => $unit()->selling_price));
        $this->assertNull(TokoAktif::pakai(2, fn () => $unit()->clearance_normal_price));
        $this->assertEquals(1500, $this->sql('selling_price', $pcs, 2));
        $this->assertNull($this->sql('clearance_normal_price', $pcs, 2));
        $this->assertEquals(1200, $this->sql('selling_price', $pcs, 1));

        // Toko 2 punya harga sendiri; kolom yang kosong tetap mengikuti NTN.
        $this->aturHarga(2, $pcs, null, 1700);
        $this->assertEquals(1700, TokoAktif::pakai(2, fn () => $unit()->selling_price));
        $this->assertEquals(1000, TokoAktif::pakai(2, fn () => $unit()->buy_price));
        $this->assertEquals(1700, $this->sql('selling_price', $pcs, 2));
        $this->assertEquals(1700, TokoAktif::pakai(2, fn () => GoodUnit::with('hargaPerToko')->find($pcs)->selling_price));
        $this->assertEquals(1700, TokoAktif::pakai(2, fn () => GoodUnit::query()->select('good_units.*')
            ->addSelect(GoodUnit::kolomHargaToko())->find($pcs)->selling_price));
        $this->assertEquals(1700, TokoAktif::pakai(2, fn () => $unit()->toArray()['selling_price']));
    }

    public function test_mengubah_harga_di_toko_2_tidak_mengubah_harga_ntn(): void
    {
        [$good, $pcs] = $this->makeGood('Kopi', 1000, 1500);

        TokoAktif::pakai(2, fn () => GoodUnit::find($pcs)->update(['buy_price' => 1100, 'selling_price' => 1700]));
        $this->assertEquals(1000, DB::table('good_units')->where('id', $pcs)->value('buy_price'));
        $this->assertEquals(1500, DB::table('good_units')->where('id', $pcs)->value('selling_price'));
        $this->assertEquals(1100, $this->harga(2, $pcs)->buy_price);
        $this->assertEquals(1700, $this->harga(2, $pcs)->selling_price);

        // Harga toko 2 disamakan dengan harga NTN juga tersimpan (bukan dianggap "tidak berubah").
        TokoAktif::pakai(2, fn () => GoodUnit::find($pcs)->update(['selling_price' => 1500]));
        $this->assertEquals(1500, $this->harga(2, $pcs)->selling_price);

        // Toko 1: kolom good_units, dan baris toko 1 ikut disalin.
        GoodUnit::find($pcs)->update(['selling_price' => 1600]);
        $this->assertEquals(1600, DB::table('good_units')->where('id', $pcs)->value('selling_price'));
        $this->assertEquals(1600, $this->harga(1, $pcs)->selling_price);
        $this->assertEquals(1500, TokoAktif::pakai(2, fn () => GoodUnit::find($pcs)->selling_price));

        // Satuan baru di toko 2: harganya juga harga awal NTN, dan toko 2 punya barisnya.
        $box = DB::table('units')->insertGetId(['code' => 'BOX5', 'name' => '5 pcs', 'quantity' => '5', 'base' => 'pcs']);
        $baru = TokoAktif::pakai(2, fn () => GoodUnit::create(['good_id' => $good, 'unit_id' => $box, 'buy_price' => 5000, 'selling_price' => 7000]));
        $this->assertEquals(7000, DB::table('good_units')->where('id', $baru->id)->value('selling_price'));
        $this->assertEquals(7000, $this->harga(2, $baru->id)->selling_price);
        $this->assertEquals(7000, $this->harga(1, $baru->id)->selling_price);
    }

    // ------------------------------------------------------------ form harga barang

    public function test_ubah_harga_lewat_form_untuk_toko_aktif_dengan_riwayat_dan_jurnal_toko_itu(): void
    {
        [$good, $pcs] = $this->makeGood('Gula', 1000, 1500);
        $this->loadingToko(1, $pcs, 4);
        $this->loadingToko(2, $pcs, 10);
        $owner = $this->admin('superadmin');

        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 2])
            ->get('/admin/good/' . $good . '/editPrice')->assertOk()->assertSee('Jadigrosir');

        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 2])
            ->put('/admin/good/' . $good . '/editPrice', [
                'good_unit_ids' => [$pcs], 'buy_prices' => ['1.200'], 'selling_prices' => ['1.800'], 'reason' => 'Naik',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEquals(1000, DB::table('good_units')->where('id', $pcs)->value('buy_price'));
        $this->assertEquals(1500, DB::table('good_units')->where('id', $pcs)->value('selling_price'));
        $this->assertEquals(1200, $this->harga(2, $pcs)->buy_price);
        $this->assertEquals(1800, $this->harga(2, $pcs)->selling_price);

        // Riwayat harga dicatat untuk toko 2.
        $riwayat = DB::table('good_prices')->where('good_unit_id', $pcs)->get();
        $this->assertCount(1, $riwayat);
        $this->assertSame(2, (int) $riwayat[0]->store_id);
        $this->assertEquals(1000, $riwayat[0]->old_buy_price);
        $this->assertEquals(1200, $riwayat[0]->recent_buy_price);
        $this->assertSame(0, TokoAktif::pakai(1, fn () => GoodPrice::where('good_unit_id', $pcs)->count())); // toko 1 tidak melihatnya
        $this->assertSame(1, TokoAktif::pakai(2, fn () => GoodPrice::where('good_unit_id', $pcs)->count()));

        // Jurnal laba kenaikan harga: stok toko 2 (10) x selisih harga toko 2 (200), milik toko 2.
        $jurnal = DB::table('journals')->where('name', 'like', 'Laba kenaikan harga barang%')->get();
        $this->assertCount(1, $jurnal);
        $this->assertEquals(2000, $jurnal[0]->debit);
        $this->assertSame(2, (int) $jurnal[0]->store_id);
        $this->assertSame($this->acc['1141'], (int) $jurnal[0]->debit_account_id);

        // Ubah lagi di toko 2: harga lama = harga toko 2, jurnal penyusutan dari harga toko 2.
        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 2])
            ->put('/admin/good/' . $good . '/editPrice', [
                'good_unit_ids' => [$pcs], 'buy_prices' => ['1.150'], 'selling_prices' => ['1.800'], 'reason' => 'Turun',
            ])->assertRedirect();
        $this->assertEquals(1200, DB::table('good_prices')->where('good_unit_id', $pcs)->orderByDesc('id')->value('old_buy_price'));
        $susut = DB::table('journals')->where('name', 'like', '%penyusutan harga barang%')->first();
        $this->assertEquals(500, $susut->debit); // 10 x 50
        $this->assertSame(2, (int) $susut->store_id);
    }

    // ------------------------------------------------------------ loading

    public function test_harga_dari_loading_memperbarui_harga_toko_loading_itu(): void
    {
        [$good, $pcs] = $this->makeGood('Sabun', 10000, 12000);
        $unitId = (int) DB::table('good_units')->where('id', $pcs)->value('unit_id');
        $kasir = $this->cashier();
        DB::table('cashiers')->where('id', $kasir->id)->update(['store_id' => 2]);
        $this->loadingToko(2, $pcs, 1); // simpan loading membandingkan dengan loading terakhir

        $form = ['distributor_name' => null, 'distributor_id' => 1, 'loading_date' => date('Y-m-d'), 'payment' => '1111',
            'checker' => 'test', 'note' => 'loading toko 2', 'total_item_price' => '22.000', 'cash_drawer' => 'cashier:' . $kasir->id,
            'names' => [$good], 'name_temps' => ['Sabun'], 'barcodes' => ['T-Sabun'], 'units' => [$unitId], 'quantities' => ['2'],
            'prices' => ['11.000'], 'sell_prices' => ['13.500'], 'old_stocks' => [0], 'exp_dates' => [null]];

        $this->actingAs($this->admin('superadmin'), 'admin')->withSession([TokoAktif::SESSION => 2])
            ->post('/admin/good-loading/normal/store', $form)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(2, (int) GoodLoading::withoutGlobalScopes()->latest('id')->value('store_id'));
        $this->assertEquals(11000, $this->harga(2, $pcs)->buy_price);
        $this->assertEquals(13500, $this->harga(2, $pcs)->selling_price);
        $this->assertEquals(10000, DB::table('good_units')->where('id', $pcs)->value('buy_price'));
        $this->assertEquals(12000, DB::table('good_units')->where('id', $pcs)->value('selling_price'));
        $this->assertSame(2, (int) DB::table('good_prices')->where('good_unit_id', $pcs)->value('store_id'));
    }

    // ------------------------------------------------------------ kasir web & Kasir HP

    public function test_kasir_web_dan_katalog_kasir_hp_memakai_harga_toko_masing_masing(): void
    {
        [$good, $pcs] = $this->makeGood('Mie', 1000, 1500);
        $this->aturHarga(2, $pcs, 1100, 1700);
        $this->loadingToko(2, $pcs, 10);

        // Kasir web toko 2: harga di pencarian dan HPP penjualan.
        $kasir = $this->cashier();
        DB::table('cashiers')->where('id', $kasir->id)->update(['store_id' => 2]);
        $kasir = $kasir->fresh();
        $this->actingAs($kasir, 'cashier')->getJson('/cashier/good/searchByKeywordGoodUnit/Mie')
            ->assertOk()->assertJsonPath('good_units.0.selling_price', '1700.00');
        $this->actingAs($kasir, 'cashier')->getJson('/cashier/good/searchByGoodUnit/' . $pcs)
            ->assertOk()->assertJsonPath('good.getPcsSellingPrice.selling_price', '1700.00');

        $this->actingAs($kasir, 'cashier')->post('/cashier/transaction/store', $this->saleForm([[$pcs, 2, 1700]]))->assertRedirect();
        $detail = DB::table('transaction_details')->where('good_unit_id', $pcs)->first();
        $this->assertSame(2, (int) $detail->store_id);
        $this->assertEquals(1100, $detail->buy_price); // HPP memakai harga beli toko 2

        // Kasir HP terikat toko 2: katalog mengirim harga toko 2, tarikan berikutnya
        // memuat barang yang harga toko 2-nya berubah.
        $this->app['auth']->forgetGuards();
        $hp = PosDevice::forceCreate(['store_id' => 1, 'name' => 'HP JG', 'code' => 'HPJG', 'is_active' => true]);
        DB::table('pos_devices')->where('id', $hp->id)->update(['store_id' => 2]);
        $token = $hp->fresh()->issueToken();
        $katalog = $this->withHeader('Authorization', 'Bearer ' . $token)->getJson('/api/pos/v1/catalog')->assertOk();
        $this->assertEquals(1700, collect($katalog->json('goods'))->firstWhere('id', $good)['units'][0]['selling_price']);

        DB::table('goods')->where('id', $good)->update(['updated_at' => now()->subDay()]);
        DB::table('good_units')->where('id', $pcs)->update(['updated_at' => now()->subDay()]);
        DB::table('good_unit_prices')->where('store_id', 2)->where('good_unit_id', $pcs)
            ->update(['selling_price' => 1750, 'updated_at' => now()->addMinute()]);
        $baru = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/pos/v1/catalog?since=' . urlencode($katalog->json('server_time')))->assertOk();
        $this->assertEquals(1750, collect($baru->json('goods'))->firstWhere('id', $good)['units'][0]['selling_price']);

        // Kasir HP toko 1 tetap menerima harga NTN.
        $hp1 = PosDevice::forceCreate(['store_id' => 1, 'name' => 'HP NTN', 'code' => 'HPNTN', 'is_active' => true]);
        DB::table('pos_devices')->where('id', $hp1->id)->update(['store_id' => 1]);
        $this->assertEquals(1500, collect($this->withHeader('Authorization', 'Bearer ' . $hp1->fresh()->issueToken())
            ->getJson('/api/pos/v1/catalog')->json('goods'))->firstWhere('id', $good)['units'][0]['selling_price']);
    }

    public function test_harga_grosir_dan_nilai_persediaan_memakai_harga_toko_aktif(): void
    {
        [$good, $pcs, $box] = $this->makeGood('Biskuit', 1000, 1500, 10);
        // Toko 2: harga dus lebih mahal dari 10 x harga pcs → muncul di daftar harga grosir toko 2 saja.
        $this->aturHarga(2, $box, 10000, 16000);
        $this->loadingToko(1, $pcs, 4);
        $this->loadingToko(2, $pcs, 5);
        $this->aturHarga(2, $pcs, 1200, 1500);

        $owner = $this->admin('superadmin');
        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 2])
            ->get('/admin/good/wholesalePrice')->assertOk()->assertSee('Biskuit');
        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 1])
            ->get('/admin/good/wholesalePrice')->assertOk()->assertDontSee('Biskuit');

        $repo = new FinancialReportRepository();
        $this->assertEquals(4000, $repo->getInventoryAssetTotal()['nilai_rak']);                        // 4 x 1000
        $this->assertEquals(6000, TokoAktif::pakai(2, fn () => $repo->getInventoryAssetTotal()['nilai_rak'])); // 5 x 1200
    }

    // ------------------------------------------------------------ salin harga NTN

    public function test_salin_harga_ntn_ke_toko_2_aman_diulang_dan_tidak_menimpa(): void
    {
        [, $teh] = $this->makeGood('Teh', 1000, 1500);
        [, $kopi] = $this->makeGood('Kopi', 2000, 2500);
        [, $obral] = $this->makeGood('Obral', 3000, 4000);
        DB::table('good_units')->where('id', $obral)->update(['selling_price' => 3500, 'clearance_normal_price' => 4000]);
        $this->aturHarga(2, $kopi, 2100, 2700); // sudah diubah di toko 2

        $this->assertSame(2, HargaToko::salinDariToko1(2)['disalin']);
        $this->assertEquals(1500, $this->harga(2, $teh)->selling_price);
        $this->assertEquals(1000, $this->harga(2, $teh)->buy_price);
        $this->assertEquals(2700, $this->harga(2, $kopi)->selling_price);   // tidak ditimpa
        $this->assertEquals(4000, $this->harga(2, $obral)->selling_price);  // harga normal NTN
        $this->assertNull($this->harga(2, $obral)->clearance_normal_price);
        $this->assertEquals(1500, $this->harga(1, $teh)->selling_price);    // baris toko 1 disamakan

        // Sesudah disalin, harga toko 2 tidak lagi ikut perubahan NTN.
        GoodUnit::find($teh)->update(['selling_price' => 1600]);
        $this->assertEquals(1500, TokoAktif::pakai(2, fn () => GoodUnit::find($teh)->selling_price));

        $this->assertSame(0, HargaToko::salinDariToko1(2)['disalin']);
        $this->assertEquals(1500, $this->harga(2, $teh)->selling_price);

        $ringkasan = collect(HargaToko::ringkasan())->firstWhere('id', 2);
        $this->assertSame(0, $ringkasan['ikut']);
        $this->assertSame(2, $ringkasan['beda']); // teh (NTN naik) dan kopi
    }

    public function test_salin_harga_lewat_halaman_admin_dan_perintah(): void
    {
        [, $teh] = $this->makeGood('Teh', 1000, 1500);

        $this->actingAs($this->admin('admin'), 'admin')->get('/admin/harga-toko')->assertForbidden();

        $owner = $this->admin('superadmin');
        $this->actingAs($owner, 'admin')->get('/admin/harga-toko')->assertOk()->assertSee('Salin harga NTN')->assertSee('Jadigrosir');
        $this->actingAs($owner, 'admin')->post('/admin/harga-toko/salin', ['store_id' => 2])
            ->assertRedirect('/admin/harga-toko')->assertSessionHas('harga_toko_ok');
        $this->assertEquals(1500, $this->harga(2, $teh)->selling_price);

        $this->actingAs($owner, 'admin')->post('/admin/harga-toko/salin', ['store_id' => 1])->assertSessionHasErrors('store_id');
        $this->actingAs($owner, 'admin')->post('/admin/harga-toko/salin', ['store_id' => 999])->assertSessionHasErrors('store_id');

        DB::table('good_unit_prices')->where('store_id', 2)->delete();
        $this->artisan('harga:salin-toko', ['toko' => 2])->assertSuccessful();
        $this->assertEquals(1500, $this->harga(2, $teh)->selling_price);
        $this->artisan('harga:salin-toko', ['toko' => 1])->assertFailed();
    }
}
