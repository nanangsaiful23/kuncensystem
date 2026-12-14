<?php

namespace Tests\Feature\Stock;

use App\Models\Good;
use App\Models\GoodLoading;
use App\Models\GoodLoadingDetail;
use App\Models\PosDevice;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Services\StokToko;
use App\Services\TokoAktif;
use Illuminate\Support\Facades\DB;

/**
 * Multi-toko tahap 3b: halaman, kasir, API, dan pemeriksaan membaca stok toko
 * aktif dari good_stocks; good_stocks.last_loading / last_transaction diisi;
 * isi awal good_stocks toko baru lewat halaman admin dan perintah.
 */
class MultiTokoGoodStocksTest extends StockTestCase
{
    use TabelTutupKasir; // stock_minus_logs

    protected function setUp(): void
    {
        $this->siapkanTabelTutupKasir();
        parent::setUp();
        TokoAktif::reset();
    }

    protected function tearDown(): void
    {
        TokoAktif::reset();
        parent::tearDown();
    }

    private function loadingToko(int $storeId, int $goodUnitId, float $qty, ?string $tanggal = null): GoodLoading
    {
        return TokoAktif::pakai($storeId, function () use ($goodUnitId, $qty, $tanggal) {
            $loading = new GoodLoading();
            $loading->forceFill([
                'role' => 'admin', 'role_id' => 1, 'checker' => 'test', 'loading_date' => $tanggal ?? date('Y-m-d'),
                'distributor_id' => 1, 'total_item_price' => $qty * 1000, 'payment' => '1111',
            ])->save();
            GoodLoadingDetail::create([
                'good_loading_id' => $loading->id, 'good_unit_id' => $goodUnitId, 'last_stock' => 0,
                'quantity' => $qty, 'real_quantity' => $qty, 'price' => 1000, 'selling_price' => 1500,
            ]);

            return $loading;
        });
    }

    private function jualToko(int $storeId, int $goodUnitId, float $qty, ?string $waktu = null): Transaction
    {
        return TokoAktif::pakai($storeId, function () use ($goodUnitId, $qty, $waktu) {
            $trx = new Transaction();
            $trx->forceFill([
                'type' => 'normal', 'role' => 'admin', 'role_id' => 1, 'member_id' => 1, 'payment' => 'cash',
                'total_item_price' => 1500 * $qty, 'total_sum_price' => 1500 * $qty,
            ] + ($waktu ? ['created_at' => $waktu, 'updated_at' => $waktu] : []))->save();
            TransactionDetail::create([
                'transaction_id' => $trx->id, 'good_unit_id' => $goodUnitId, 'type' => 'normal', 'quantity' => $qty,
                'real_quantity' => $qty, 'last_stock' => 0, 'buy_price' => 1000, 'selling_price' => 1500,
                'discount_price' => 0, 'sum_price' => 1500 * $qty,
            ]);

            return $trx;
        });
    }

    private function baris(int $storeId, int $goodId): ?object
    {
        return DB::table('good_stocks')->where('store_id', $storeId)->where('good_id', $goodId)->first();
    }

    // ------------------------------------------------- last_loading / last_transaction

    public function test_sync_mengisi_tanggal_loading_dan_penjualan_terakhir_per_toko(): void
    {
        [$good, $pcs] = $this->makeGood('Sabun');
        $this->loadingToko(1, $pcs, 10, '2026-12-01');
        $this->loadingToko(2, $pcs, 10, '2026-12-05');
        $l2b = $this->loadingToko(2, $pcs, 3, '2026-12-08');
        $this->jualToko(2, $pcs, 1, '2026-12-09 10:00:00');

        $this->assertSame('2026-12-01', $this->baris(1, $good)->last_loading);
        $this->assertNull($this->baris(1, $good)->last_transaction);
        $this->assertSame('2026-12-08', $this->baris(2, $good)->last_loading);
        $this->assertSame('2026-12-09', $this->baris(2, $good)->last_transaction);

        // Loading terakhir dihapus: tanggalnya mundur ke loading sebelumnya.
        $l2b->delete();
        $this->assertSame('2026-12-05', $this->baris(2, $good)->last_loading);

        // Tampilan membaca tanggal toko aktif.
        $this->assertSame('2026-12-05', TokoAktif::pakai(2, fn () => Good::find($good)->last_loading));
        $this->assertSame('2026-12-09', TokoAktif::pakai(2, fn () => Good::find($good)->last_transaction));
    }

    // ------------------------------------------------------------ isi awal toko 2

    public function test_isi_awal_good_stocks_toko_baru(): void
    {
        [$bergerak, $pcs] = $this->makeGood('Teh');
        [$diam] = $this->makeGood('Kopi');
        [$dihapus] = $this->makeGood('Lama');
        DB::table('goods')->where('id', $dihapus)->update(['deleted_at' => now()]);
        $this->loadingToko(2, $pcs, 4);
        // Baris toko 2 yang salah (mis. dari data lama) ikut disamakan.
        DB::table('good_stocks')->where('store_id', 2)->where('good_id', $bergerak)->update(['last_stock' => 99]);

        $this->assertNull($this->baris(2, $diam));
        $ringkas = collect(StokToko::ringkasan())->firstWhere('id', 2);
        $this->assertSame(1, $ringkas['baris']);
        $this->assertSame($ringkas['barang'] - 1, $ringkas['kurang']);

        $hasil = StokToko::isiAwal(2);
        $this->assertSame(['dibuat' => 1, 'disamakan' => 1], $hasil);
        $this->assertSame(0.0, (float) $this->baris(2, $diam)->last_stock);
        $this->assertSame(4.0, (float) $this->baris(2, $bergerak)->last_stock);
        $this->assertNull($this->baris(2, $dihapus), 'barang terhapus tidak dibuatkan baris');
        $this->assertNull($this->baris(1, $diam), 'toko lain tidak tersentuh');

        // Aman diulang.
        $this->assertSame(['dibuat' => 0, 'disamakan' => 0], StokToko::isiAwal(2));
        $this->assertSame(0, collect(StokToko::ringkasan())->firstWhere('id', 2)['kurang']);
    }

    public function test_isi_awal_lewat_halaman_admin_dan_perintah(): void
    {
        [$good] = $this->makeGood('Gula');

        $this->actingAs($this->admin('admin'), 'admin')->get('/admin/stok-toko')->assertForbidden();

        $owner = $this->admin('superadmin');
        $this->actingAs($owner, 'admin')->get('/admin/stok-toko')->assertOk()->assertSee('Isi stok awal')->assertSee('Jadigrosir');
        $this->actingAs($owner, 'admin')->post('/admin/stok-toko/isi', ['store_id' => 2])
            ->assertRedirect('/admin/stok-toko')->assertSessionHas('stok_toko_ok');
        $this->assertNotNull($this->baris(2, $good));

        DB::table('good_stocks')->where('store_id', 2)->delete();
        $this->artisan('stock:isi-toko', ['toko' => 2])->assertSuccessful();
        $this->assertNotNull($this->baris(2, $good));

        $this->actingAs($owner, 'admin')->post('/admin/stok-toko/isi', ['store_id' => 999])->assertSessionHasErrors('store_id');
    }

    // ------------------------------------------------------------ tampilan per toko

    public function test_tampilan_kasir_dan_api_membaca_stok_toko_masing_masing(): void
    {
        [$good, $pcs] = $this->makeGood('Mie');
        $this->loadingToko(1, $pcs, 10);
        $this->loadingToko(2, $pcs, 3);

        // Model: accessor dan scope denganStokToko.
        $this->assertEquals(10, Good::find($good)->last_stock);
        $this->assertEquals(3, TokoAktif::pakai(2, fn () => Good::find($good)->last_stock));
        $this->assertEquals(3, TokoAktif::pakai(2, fn () => Good::denganStokToko()->find($good)->last_stock));
        $this->assertEquals(3, TokoAktif::pakai(2, fn () => Good::find($good)->total_loading));

        // Kasir web toko 2.
        $kasir = $this->cashier();
        DB::table('cashiers')->where('id', $kasir->id)->update(['store_id' => 2]);
        $this->actingAs($kasir->fresh(), 'cashier')->getJson('/cashier/good/searchByGoodUnit/' . $pcs)
            ->assertOk()->assertJsonPath('good.stock', 3);

        // Kasir HP terikat toko 2.
        $hp = PosDevice::forceCreate(['store_id' => 1, 'name' => 'HP JG', 'code' => 'HPJG', 'is_active' => true]);
        DB::table('pos_devices')->where('id', $hp->id)->update(['store_id' => 2]);
        $stok = collect($this->withHeader('Authorization', 'Bearer ' . $hp->fresh()->issueToken())
            ->getJson('/api/pos/v1/catalog')->assertOk()->json('goods'))->firstWhere('id', $good)['stock_estimate'];
        $this->assertEquals(3, $stok);
    }

    public function test_daftar_stok_habis_dan_stok_minus_per_toko(): void
    {
        [$ada, $pcsAda] = $this->makeGood('Ada');
        [$minus, $pcsMinus] = $this->makeGood('Minus');
        $this->loadingToko(1, $pcsAda, 5);
        $this->loadingToko(1, $pcsMinus, 5);
        $this->jualToko(2, $pcsMinus, 2); // toko 2 minus, toko 1 masih 5

        $habis = fn () => Good::denganStokToko()->whereRaw(Good::sqlStok() . ' <= 0')->pluck('goods.id')->sort()->values()->all();
        $this->assertSame([], $habis());
        $this->assertSame([$ada, $minus], TokoAktif::pakai(2, $habis));

        $repo = new \App\Models\GoodMovementRepository();
        $this->assertSame(0, $repo->countNegativeStock());
        $this->assertSame(1, TokoAktif::pakai(2, fn () => $repo->countNegativeStock()));
        $this->assertSame([$minus], TokoAktif::pakai(2, fn () => $repo->getNegativeStockGoods()->pluck('good_id')->all()));

        // Halaman stok opname: jumlah dan daftar barang minus toko aktif.
        $owner = $this->admin('superadmin');
        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 2])
            ->getJson('/admin/stock-opname/minus-goods')->assertOk()->assertJsonPath('goods.0.good_id', $minus);
        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 1])
            ->getJson('/admin/stock-opname/minus-goods')->assertOk()->assertJsonCount(0, 'goods');
    }

    public function test_halaman_daftar_barang_dan_stok_habis_toko_2(): void
    {
        [$good, $pcs] = $this->makeGood('Sirup');
        DB::table('goods')->where('id', $good)->update(['name' => 'Sirup Merah']);
        $this->loadingToko(1, $pcs, 8);
        $this->loadingToko(2, $pcs, 2);

        $owner = $this->admin('superadmin');
        $toko2 = $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 2]);
        $toko2->get('/admin/good/all/all/all/last_stock/desc/15')->assertOk()->assertSee('Sirup Merah');
        $toko2->get('/admin/good/1/all/all/goods.name/asc/15')->assertOk()->assertSee('Sirup Merah');
        $toko2->get('/admin/good/zeroStock/all/all/all/all/2')->assertOk()->assertSee('Sirup Merah');

        // Di toko 1 stoknya 8: tidak termasuk stok <= 2.
        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 1])
            ->get('/admin/good/zeroStock/all/all/all/all/2')->assertOk()->assertDontSee('Sirup Merah');
    }

    // ------------------------------------------------- pemeriksaan per toko

    public function test_stock_sync_dan_audit_per_toko(): void
    {
        [$good, $pcs] = $this->makeGood('Kecap');
        $this->loadingToko(1, $pcs, 6);
        $this->loadingToko(2, $pcs, 4);
        DB::table('good_stocks')->where('store_id', 2)->where('good_id', $good)->update(['last_stock' => 50]);
        DB::table('good_stocks')->where('store_id', 1)->where('good_id', $good)->update(['last_stock' => 70]);

        $this->artisan('stock:sync', ['--toko' => 2, '--dry-run' => true])->expectsOutputToContain('1 berbeda')->assertSuccessful();
        $this->assertSame(50.0, (float) $this->baris(2, $good)->last_stock, 'dry-run tidak mengubah');

        $this->artisan('stock:sync', ['--toko' => 2])->assertSuccessful();
        $this->assertSame(4.0, (float) $this->baris(2, $good)->last_stock);
        $this->assertSame(70.0, (float) $this->baris(1, $good)->last_stock, 'toko 1 tidak ikut disamakan');

        $this->artisan('kuncen:audit', ['--toko' => 1])->expectsOutputToContain('stok tercatat berbeda')->assertSuccessful();
        $this->artisan('kuncen:audit', ['--toko' => 2])->expectsOutputToContain('Stok semua barang sama')->assertSuccessful();
    }

    public function test_cek_kecocokan_stok_memakai_good_stocks_toko_aktif(): void
    {
        [$good, $pcs] = $this->makeGood('Garam');
        $this->loadingToko(1, $pcs, 6);
        $this->loadingToko(2, $pcs, 4);
        DB::table('good_stocks')->where('store_id', 2)->where('good_id', $good)->update(['last_stock' => 9]);

        $stok = fn () => collect(\App\Services\CekKecocokan::periksa(date('Y-m-d')))->firstWhere('key', 'stok');
        $this->assertTrue($stok()['ok'], 'toko 1 cocok');
        $hasil2 = TokoAktif::pakai(2, $stok);
        $this->assertFalse($hasil2['ok']);
        $this->assertSame([$good], $hasil2['good_ids']);
        $this->assertStringContainsString('stok tercatat 9, hitungan dari loading & transaksi 4', $hasil2['rincian'][0]['teks']);
    }
}
