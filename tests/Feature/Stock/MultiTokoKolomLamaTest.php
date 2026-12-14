<?php

namespace Tests\Feature\Stock;

use App\Models\Distributor;
use App\Models\Good;
use App\Models\GoodLoading;
use App\Models\GoodLoadingDetail;
use App\Models\PosDevice;
use App\Models\Season;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Services\TokoAktif;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-toko tahap 3f: kolom lama dihapus (stok & obral di goods,
 * transactions.store, total di distributors), store_id tanpa DEFAULT 1, dan
 * indeks idx_td_stock / idx_gld_stock dihapus. Semua toko, termasuk toko 1,
 * membaca stok & obral dari good_stocks dan total distributor dari
 * distributor_totals.
 */
class MultiTokoKolomLamaTest extends StockTestCase
{
    use TabelTutupKasir; // stock_minus_logs

    private const MIGRASI = '2026_12_16_000001_multi_toko_tahap_3f.php';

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

    public function test_kolom_dan_indeks_lama_sudah_dihapus(): void
    {
        foreach ([...Good::KOLOM_STOK, ...Good::KOLOM_OBRAL] as $kolom) {
            $this->assertFalse(Schema::hasColumn('goods', $kolom), "goods.$kolom");
        }
        $this->assertFalse(Schema::hasColumn('transactions', 'store'));
        foreach (['total_aset', 'total_profit', 'total_rugi'] as $kolom) {
            $this->assertFalse(Schema::hasColumn('distributors', $kolom), "distributors.$kolom");
        }

        $indeks = fn (string $tabel, string $nama) => DB::select("SHOW INDEX FROM `$tabel` WHERE Key_name = ?", [$nama]);
        $this->assertSame([], $indeks('transaction_details', 'idx_td_stock'));
        $this->assertSame([], $indeks('good_loading_details', 'idx_gld_stock'));
        $this->assertNotSame([], $indeks('transaction_details', 'idx_td_stock_toko'));
        $this->assertNotSame([], $indeks('good_loading_details', 'idx_gld_stock_toko'));
        $this->assertSame([], $indeks('goods', 'idx_goods_clearance'));

        // Tidak ada lagi store_id ber-DEFAULT 1 (admins/vouchers: NULL = semua toko).
        $bawaan = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', DB::raw('DATABASE()'))->where('COLUMN_NAME', 'store_id')
            ->whereNotNull('COLUMN_DEFAULT')->where('COLUMN_DEFAULT', '<>', 'NULL')
            ->pluck('TABLE_NAME')->all();
        $this->assertSame([], $bawaan);
    }

    public function test_migrasi_aman_dijalankan_ulang_tanpa_mengubah_tabel(): void
    {
        $perintah = [];
        DB::listen(function ($q) use (&$perintah) {
            if (preg_match('/^\s*(ALTER|INSERT|UPDATE|DELETE|DROP|CREATE)\b/i', $q->sql)) {
                $perintah[] = $q->sql;
            }
        });

        (require database_path('migrations/' . self::MIGRASI))->up();

        // Sudah dijalankan: hanya membaca skema (DDL di sini akan meng-commit transaksi tes).
        $this->assertSame([], $perintah);
    }

    public function test_dokumen_tanpa_store_id_ditolak(): void
    {
        foreach ([
            'transactions' => ['type' => 'normal', 'role' => 'admin', 'role_id' => 1, 'member_id' => 1, 'payment' => 'cash',
                               'total_item_price' => 0, 'total_sum_price' => 0, 'money_paid' => 0, 'money_returned' => 0],
            'journals'     => ['type' => 'manual', 'journal_date' => date('Y-m-d'), 'name' => 'tanpa toko',
                               'debit_account_id' => $this->acc['5220'], 'debit' => 1000,
                               'credit_account_id' => $this->acc['1111'], 'credit' => 1000],
        ] as $tabel => $baris) {
            try {
                DB::table($tabel)->insert($baris);
                $this->fail("$tabel tanpa store_id seharusnya ditolak");
            } catch (QueryException $e) {
                $this->assertStringContainsString('store_id', $e->getMessage());
            }
        }
    }

    public function test_stok_toko_1_dibaca_dari_good_stocks(): void
    {
        [$good, $pcs] = $this->makeGood('Gula', 1000, 1500);
        [$kosong]     = $this->makeGood('Kosong', 1000, 1500);
        $this->loadingToko(1, $pcs, 10);
        $this->loadingToko(2, $pcs, 4);
        $this->jualToko(1, $pcs, 3);

        $this->assertSame(7.0, $this->stock($good));
        $this->assertEquals(7, Good::find($good)->last_stock);
        $this->assertEquals(10, Good::find($good)->total_loading);
        $this->assertEquals(3, Good::find($good)->total_transaction);
        $this->assertSame(date('Y-m-d'), Good::find($good)->last_loading);
        $this->assertEquals(7, Good::denganStokToko()->find($good)->last_stock);
        $this->assertEquals(4, TokoAktif::pakai(2, fn () => Good::find($good)->last_stock));

        // Belum ada baris good_stocks = stok 0, tanggal kosong.
        $this->assertEquals(0, Good::find($kosong)->last_stock);
        $this->assertNull(Good::find($kosong)->last_loading);
        $this->assertSame([$good], Good::denganStokToko()->whereIn('goods.id', [$good, $kosong])
            ->where('gs.last_stock', '>', 0)->pluck('goods.id')->all());
    }

    public function test_simpan_barang_dengan_atribut_stok_atau_obral_tidak_error(): void
    {
        [$good, $pcs] = $this->makeGood('Teh', 1000, 1500);
        $this->loadingToko(1, $pcs, 5);

        $barang = Good::find($good);
        $barang->name = 'Teh Celup';
        $barang->last_stock = 99;
        $barang->is_clearance = 1;
        $barang->save();

        $this->assertSame('Teh Celup', DB::table('goods')->where('id', $good)->value('name'));
        $this->assertSame(5.0, $this->stock($good), 'stok tetap dihitung dari riwayat');
        $this->assertSame(0, (int) DB::table('good_stocks')->where('store_id', 1)->where('good_id', $good)->value('is_clearance'));

        Good::create(['category_id' => 1, 'name' => 'Barang Baru', 'code' => 'BB-1', 'last_stock' => 3]);
        $this->assertSame('Barang Baru', DB::table('goods')->where('code', 'BB-1')->value('name'));
    }

    public function test_cek_tabel_musim_tidak_menambah_kolom_obral_di_goods(): void
    {
        Season::lupakanTabel();

        $this->assertTrue(Season::tabelAda());
        $this->assertTrue(Season::pastikanTabel());
        $this->assertFalse(Schema::hasColumn('goods', 'is_clearance'));
    }

    public function test_riwayat_barang_hanya_dari_toko_aktif(): void
    {
        [$good, $pcs] = $this->makeGood('Kopi', 1000, 1500);
        $this->loadingToko(1, $pcs, 10);
        $this->loadingToko(2, $pcs, 4);
        $this->jualToko(1, $pcs, 3);
        $this->jualToko(2, $pcs, 1);
        $hari = date('Y-m-d');

        $barang = Good::find($good);
        $this->assertEquals([10], $barang->goodLoadingWithTrashed('all')->pluck('real_quantity')->all());
        $this->assertEquals([3], $barang->goodTransactionWithTrashed($hari, $hari, 'all')->pluck('real_quantity')->all());
        $this->assertSame(1, $barang->goodLoadingWithTrashed(15)->total());

        TokoAktif::pakai(2, function () use ($barang, $hari) {
            $this->assertEquals([4], $barang->goodLoadingWithTrashed('all')->pluck('real_quantity')->all());
            $this->assertEquals([1], $barang->goodTransactionWithTrashed($hari, $hari, 'all')->pluck('real_quantity')->all());
            $this->assertSame(1, $barang->goodTransactionWithTrashed($hari, $hari, 15)->total());
        });
    }

    public function test_katalog_kasir_hp_mengirim_barang_yang_stoknya_berubah(): void
    {
        [$good, $pcs] = $this->makeGood('Mie', 1000, 1500);
        [$lain]       = $this->makeGood('Sabun', 1000, 2000);
        $this->loadingToko(1, $pcs, 10);
        foreach (['goods', 'good_units', 'good_unit_prices', 'good_stocks'] as $tabel) {
            DB::table($tabel)->update(['updated_at' => now()->subDay()]);
        }
        $diubah = DB::table('goods')->where('id', $good)->value('updated_at');

        $device = PosDevice::forceCreate(['store_id' => 1, 'name' => 'HP NTN', 'code' => 'HPNTN', 'is_active' => true]);
        $token  = $device->issueToken();
        $api    = fn (string $url) => $this->withHeader('Authorization', 'Bearer ' . $token)->getJson($url)->assertOk();

        $since = $api('/api/pos/v1/catalog')->assertJsonPath('full', true)->json('server_time');
        $this->travel(1)->minutes();
        $api('/api/pos/v1/catalog?since=' . urlencode($since))->assertJsonPath('full', false)->assertJsonCount(0, 'goods');

        // Penjualan di toko 1 hanya mengubah good_stocks, bukan goods.updated_at.
        $this->jualToko(1, $pcs, 4);
        $this->assertSame($diubah, DB::table('goods')->where('id', $good)->value('updated_at'));

        $baru = $api('/api/pos/v1/catalog?since=' . urlencode($since))->assertJsonPath('full', false);
        $this->assertSame([$good], array_column($baru->json('goods'), 'id'));
        $this->assertEquals(6, $baru->json('goods.0.stock_estimate'));
        $this->assertNotContains($lain, array_column($baru->json('goods'), 'id'));
    }

    public function test_transaksi_kasir_web_tersimpan_tanpa_kolom_store(): void
    {
        [$good, $pcs] = $this->makeGood('Roti', 1000, 1500);
        $this->load($pcs, 10, 1000);
        $kasir = $this->cashier();

        $this->actingAs($kasir, 'cashier')->post('/cashier/transaction/store', $this->saleForm([[$pcs, 2, 1500]]))
            ->assertRedirect();
        $this->app['auth']->forgetGuards();

        $trx = DB::table('transactions')->orderByDesc('id')->first();
        $this->assertSame(1, (int) $trx->store_id);
        $this->assertSame(1, (int) DB::table('transaction_details')->where('transaction_id', $trx->id)->value('store_id'));
        $this->assertSame(8.0, $this->stock($good));
    }

    public function test_total_distributor_toko_1_di_distributor_totals(): void
    {
        [$good, $pcs] = $this->makeGood('Beras', 1000, 1500);
        $this->loadingToko(1, $pcs, 10);

        Distributor::hitungTotalToko(1);

        $this->assertEquals(10000, DB::table('distributor_totals')->where('store_id', 1)->where('distributor_id', 1)->value('total_aset'));
        $this->assertEquals(10000, Distributor::denganTotalToko()->where('distributors.id', 1)->first()->total_aset);
        $this->assertEquals(0, TokoAktif::pakai(2, fn () => Distributor::denganTotalToko()->where('distributors.id', 1)->first()->total_aset));
    }
}
