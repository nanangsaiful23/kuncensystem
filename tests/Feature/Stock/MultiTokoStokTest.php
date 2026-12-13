<?php

namespace Tests\Feature\Stock;

use App\Models\Good;
use App\Models\GoodLoading;
use App\Models\GoodLoadingDetail;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Services\StockService;
use App\Services\TokoAktif;
use Illuminate\Support\Facades\DB;

/**
 * Multi-toko tahap 3b: stok per toko. Loading dan transaksi menyimpan toko aktif,
 * detailnya menyalin toko induk, StockService menghitung per toko dan mengisi
 * good_stocks. goods.last_stock tetap = stok toko 1 (kode lama).
 */
class MultiTokoStokTest extends StockTestCase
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

    /** Loading lewat model, di toko aktif saat itu. */
    private function loadingToko(int $storeId, int $goodUnitId, float $qty): GoodLoading
    {
        return TokoAktif::pakai($storeId, function () use ($goodUnitId, $qty) {
            $loading = new GoodLoading();
            $loading->forceFill([
                'role' => 'admin', 'role_id' => 1, 'checker' => 'test', 'loading_date' => date('Y-m-d'),
                'distributor_id' => 1, 'total_item_price' => $qty * 1000, 'payment' => '1111',
            ])->save();
            GoodLoadingDetail::create([
                'good_loading_id' => $loading->id, 'good_unit_id' => $goodUnitId, 'last_stock' => 0,
                'quantity' => $qty, 'real_quantity' => $qty, 'price' => 1000, 'selling_price' => 1500,
            ]);

            return $loading;
        });
    }

    /** Penjualan lewat model, di toko aktif saat itu. */
    private function jualToko(int $storeId, int $goodUnitId, float $qty): Transaction
    {
        return TokoAktif::pakai($storeId, function () use ($goodUnitId, $qty) {
            $trx = new Transaction();
            $trx->forceFill([
                'type' => 'normal', 'role' => 'admin', 'role_id' => 1, 'member_id' => 1, 'payment' => 'cash',
                'total_item_price' => 1500 * $qty, 'total_sum_price' => 1500 * $qty,
            ])->save();
            TransactionDetail::create([
                'transaction_id' => $trx->id, 'good_unit_id' => $goodUnitId, 'type' => 'normal', 'quantity' => $qty,
                'real_quantity' => $qty, 'last_stock' => 0, 'buy_price' => 1000, 'selling_price' => 1500,
                'discount_price' => 0, 'sum_price' => 1500 * $qty,
            ]);

            return $trx;
        });
    }

    private function cache(int $storeId, int $goodId): ?float
    {
        $v = DB::table('good_stocks')->where('store_id', $storeId)->where('good_id', $goodId)->value('last_stock');

        return $v === null ? null : (float) $v;
    }

    public function test_stok_dihitung_per_toko_dan_disimpan_di_good_stocks(): void
    {
        [$good, $pcs] = $this->makeGood('Sabun');

        $l1 = $this->loadingToko(1, $pcs, 10);
        $l2 = $this->loadingToko(2, $pcs, 4);
        $t2 = $this->jualToko(2, $pcs, 1);

        // Dokumen dan detailnya menyimpan toko.
        $this->assertSame(1, (int) DB::table('good_loadings')->where('id', $l1->id)->value('store_id'));
        $this->assertSame(2, (int) DB::table('good_loadings')->where('id', $l2->id)->value('store_id'));
        $this->assertSame(2, (int) DB::table('good_loading_details')->where('good_loading_id', $l2->id)->value('store_id'));
        $this->assertSame(2, (int) DB::table('transactions')->where('id', $t2->id)->value('store_id'));
        $this->assertSame(2, (int) DB::table('transaction_details')->where('transaction_id', $t2->id)->value('store_id'));

        $g = Good::find($good);
        $this->assertSame([10.0, 0.0], StockService::history($good, 1));
        $this->assertSame([4.0, 1.0], StockService::history($good, 2));
        $this->assertSame(10.0, StockService::stock($g, 1));
        $this->assertSame(3.0, StockService::stock($g, 2));
        $this->assertSame(3.0, TokoAktif::pakai(2, fn () => StockService::stock($g))); // tanpa parameter: toko aktif

        $this->assertSame(10.0, $this->cache(1, $good));
        $this->assertSame(3.0, $this->cache(2, $good));
        $this->assertSame(10.0, $this->stock($good), 'goods.last_stock tetap stok toko 1');

        $many = StockService::countersMany([$good], 2);
        $this->assertSame(['total_loading' => 4.0, 'total_transaction' => 1.0, 'last_stock' => 3.0], $many[$good]);
    }

    public function test_detail_mengikuti_toko_induk_bukan_toko_aktif(): void
    {
        [$good, $pcs] = $this->makeGood('Teh');

        // Loading toko 2 yang detailnya ditambah saat admin sedang di toko 1 (mis. edit loading).
        $loading = $this->loadingToko(2, $pcs, 5);
        GoodLoadingDetail::create([
            'good_loading_id' => $loading->id, 'good_unit_id' => $pcs, 'last_stock' => 0,
            'quantity' => 2, 'real_quantity' => 2, 'price' => 1000, 'selling_price' => 1500,
        ]);

        $this->assertSame([2], DB::table('good_loading_details')->where('good_loading_id', $loading->id)->distinct()->pluck('store_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(7.0, $this->cache(2, $good));
        $this->assertNull($this->cache(1, $good), 'toko 1 tidak tersentuh');
        $this->assertSame(0.0, $this->stock($good));
    }

    public function test_hapus_dokumen_hanya_mengubah_stok_tokonya(): void
    {
        [$good, $pcs] = $this->makeGood('Kopi');
        $this->loadingToko(1, $pcs, 6);
        $l2 = $this->loadingToko(2, $pcs, 8);
        $t2 = $this->jualToko(2, $pcs, 3);
        $this->assertSame(5.0, $this->cache(2, $good));

        $t2->delete();
        $this->assertSame(8.0, $this->cache(2, $good));
        $l2->delete();
        $this->assertSame(0.0, $this->cache(2, $good));

        $this->assertSame(6.0, $this->cache(1, $good));
        $this->assertSame(6.0, $this->stock($good));
    }

    public function test_stok_minus_dicatat_per_toko(): void
    {
        [$good, $pcs] = $this->makeGood('Gula');
        $this->loadingToko(1, $pcs, 5);

        $this->jualToko(2, $pcs, 2); // toko 2 belum punya stok

        $this->assertSame(-2.0, $this->cache(2, $good));
        $this->assertSame(1, DB::table('stock_minus_logs')->where('store_id', 2)->where('good_id', $good)->whereNull('ended_at')->count());
        $this->assertSame(0, DB::table('stock_minus_logs')->where('store_id', 1)->where('good_id', $good)->count());
        $this->assertTrue(\App\Models\StockMinusLog::terbukaUntuk([$good], 2)->has($good));
        $this->assertFalse(\App\Models\StockMinusLog::terbukaUntuk([$good], 1)->has($good));

        $this->loadingToko(2, $pcs, 2);
        $this->assertSame(0, DB::table('stock_minus_logs')->where('store_id', 2)->where('good_id', $good)->whereNull('ended_at')->count());
    }

    public function test_ganti_satuan_dasar_menghitung_ulang_semua_toko(): void
    {
        [$good, $pcs, $box] = $this->makeGood('Mie', 1000, 1500, 10);
        $this->loadingToko(1, $pcs, 20);
        $this->loadingToko(2, $pcs, 30);
        $this->assertSame(30.0, $this->cache(2, $good));

        Good::find($good)->update(['base_unit_id' => $box]); // stok dihitung dalam box isi 10

        $this->assertSame(2.0, $this->cache(1, $good));
        $this->assertSame(3.0, $this->cache(2, $good));
        $this->assertSame(2.0, $this->stock($good));
    }
}
