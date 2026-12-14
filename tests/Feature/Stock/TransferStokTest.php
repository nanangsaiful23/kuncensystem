<?php

namespace Tests\Feature\Stock;

use App\Models\GoodUnit;
use App\Models\StockTransfer;
use App\Services\TokoAktif;
use App\Services\TransferStok;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Multi-toko tahap 4: transfer stok antar toko (App\Services\TransferStok).
 * Kirim (toko asal: transaksi internal 2101, D 2101 / K 1141) lalu terima
 * (toko tujuan: loading kredit 2101 dari distributor toko asal, D 1141 / K 2101).
 */
class TransferStokTest extends StockTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        TokoAktif::reset();
        TransferStok::lupakanTabel();
    }

    protected function tearDown(): void
    {
        TokoAktif::reset();
        parent::tearDown();
    }

    /** Debit - kredit akun $code di jurnal toko $storeId. */
    private function saldo(string $code, int $storeId): float
    {
        $id = $this->acc[$code];

        return round((float) DB::table('journals')->whereNull('deleted_at')->where('store_id', $storeId)->where('debit_account_id', $id)->sum('debit')
             - (float) DB::table('journals')->whereNull('deleted_at')->where('store_id', $storeId)->where('credit_account_id', $id)->sum('credit'), 2);
    }

    private function loadingToko(int $storeId, int $goodUnitId, float $qty, float $price): void
    {
        TokoAktif::pakai($storeId, function () use ($goodUnitId, $qty, $price) {
            $loading = new \App\Models\GoodLoading();
            $loading->forceFill([
                'role' => 'admin', 'role_id' => 1, 'checker' => 'test', 'loading_date' => date('Y-m-d'),
                'distributor_id' => 1, 'total_item_price' => $qty * $price, 'payment' => '1111',
            ])->save();
            \App\Models\GoodLoadingDetail::create([
                'good_loading_id' => $loading->id, 'good_unit_id' => $goodUnitId, 'last_stock' => 0,
                'quantity' => $qty, 'real_quantity' => $qty, 'price' => $price, 'selling_price' => $price,
            ]);
        });
    }

    private function kirim(int $goodUnitId, float $qty, int $dari = 1, int $ke = 2): StockTransfer
    {
        return TokoAktif::pakai($dari, fn () => TransferStok::kirim($ke, [['good_unit_id' => $goodUnitId, 'quantity' => $qty]], 'tes', 'admin', 1));
    }

    private function terima(StockTransfer $t, array $diterima = []): StockTransfer
    {
        return TokoAktif::pakai((int) $t->to_store_id, fn () => TransferStok::terima($t, $diterima, null, 'admin', 1));
    }

    public function test_kirim_mengurangi_stok_asal_dan_mencatat_utang_dagang(): void
    {
        [$good, $pcs] = $this->makeGood('Gula', 10000, 12000);
        $this->load($pcs, 50, 10000);

        $t = $this->kirim($pcs, 20);

        $this->assertSame(StockTransfer::DIKIRIM, $t->status);
        $this->assertEquals(200000, (float) $t->total_sent);
        $this->assertEquals(30, $this->stock($good, 1));
        $this->assertEquals(0, $this->stock($good, 2));

        $trx = DB::table('transactions')->find($t->transaction_id);
        $this->assertSame('2101', $trx->type);
        $this->assertSame(1, (int) $trx->store_id);
        $this->assertEquals(200000, (float) $trx->total_sum_price);

        // Jurnal toko asal: D 2101 / K 1141, terlihat sebagai pembayaran internal ke distributor toko tujuan.
        $wakilJg = (int) DB::table('stores')->where('id', 2)->value('distributor_id');
        $this->assertSame('Toko Jadigrosir', DB::table('distributors')->where('id', $wakilJg)->value('name'));
        $j = DB::table('journals')->whereNull('deleted_at')->where('type_id', $t->transaction_id)->where('type', 'hutang dagang ' . $wakilJg)->first();
        $this->assertNotNull($j);
        $this->assertSame(1, (int) $j->store_id);
        $this->assertEquals(200000, $this->saldo('2101', 1));
        $this->assertEquals(-200000, $this->saldo('1141', 1)); // loading tes tanpa jurnal
        $this->assertEquals(0, $this->saldo('1141', 2));
    }

    public function test_terima_menambah_stok_tujuan_lewat_loading_kredit(): void
    {
        [$good, $pcs] = $this->makeGood('Beras', 10000, 12000);
        $this->load($pcs, 50, 10000);
        $t = $this->kirim($pcs, 20);

        $t = $this->terima($t);

        $this->assertSame(StockTransfer::DITERIMA, $t->status);
        $this->assertEquals(30, $this->stock($good, 1));
        $this->assertEquals(20, $this->stock($good, 2));

        $loading = DB::table('good_loadings')->find($t->good_loading_id);
        $this->assertSame(2, (int) $loading->store_id);
        $this->assertSame('2101', $loading->payment);
        $this->assertSame(TransferStok::JENIS_LOADING, $loading->type);
        $wakilNtn = (int) DB::table('stores')->where('id', 1)->value('distributor_id');
        $this->assertSame($wakilNtn, (int) $loading->distributor_id);
        $this->assertSame('Toko NTN', DB::table('distributors')->where('id', $wakilNtn)->value('name'));

        // Toko tujuan: D 1141 / K 2101 (utang ke NTN). Toko asal tidak berubah.
        $this->assertEquals(200000, $this->saldo('1141', 2));
        $this->assertEquals(-200000, $this->saldo('2101', 2));
        $this->assertEquals(200000, $this->saldo('2101', 1));
        $this->assertEquals(0, $this->saldo('2101', 1) + $this->saldo('2101', 2)); // digabung: saling hapus

        // Utang dagang di Detail Distributor toko tujuan.
        $utang = TokoAktif::pakai(2, fn () => \App\Models\Distributor::find($wakilNtn)->totalHutangDagangLoading('all')->sum('total_item_price'));
        $this->assertEquals(200000, $utang);

        // Tidak bisa diterima dua kali.
        $this->expectException(ValidationException::class);
        $this->terima($t);
    }

    public function test_jumlah_diterima_kurang_menyamakan_transaksi_dan_jurnal_asal(): void
    {
        [$good, $pcs, $box] = $this->makeGood('Mie', 3000, 3500, 40);
        $this->load($pcs, 200, 3000);

        $t = TokoAktif::pakai(1, fn () => TransferStok::kirim(2, [
            ['good_unit_id' => $box, 'quantity' => 3],
            ['good_unit_id' => $pcs, 'quantity' => '10'],
        ], null, 'admin', 1));
        $this->assertEquals(3 * 120000 + 10 * 3000, (float) $t->total_sent);
        $this->assertEquals(200 - 130, $this->stock($good, 1));

        $dBox = $t->details()->where('good_unit_id', $box)->first();
        $t = $this->terima($t, [$dBox->id => '2']); // 1 dus tidak datang; pcs tidak disebut = sesuai kiriman

        $this->assertEquals(2 * 120000 + 10 * 3000, (float) $t->total_received);
        $this->assertEquals(200 - 90, $this->stock($good, 1)); // 1 dus kembali ke NTN
        $this->assertEquals(90, $this->stock($good, 2));

        $trx = DB::table('transactions')->find($t->transaction_id);
        $this->assertEquals(270000, (float) $trx->total_sum_price);
        $this->assertEquals(270000, $this->saldo('2101', 1));
        $this->assertEquals(-270000, $this->saldo('2101', 2));
        $this->assertEquals(3, (float) $dBox->fresh()->quantity_sent);
        $this->assertEquals(2, (float) $dBox->fresh()->quantity_received);
    }

    public function test_harga_beli_tujuan_disamakan_dan_stok_lama_dinilai_ulang(): void
    {
        [$good, $pcs] = $this->makeGood('Minyak', 15000, 18000);
        $this->load($pcs, 30, 15000);

        // Jadigrosir punya harga sendiri (beli 14.000, jual 17.000) dan stok 10.
        TokoAktif::pakai(2, function () use ($pcs) {
            $gu = GoodUnit::find($pcs);
            $gu->buy_price = 14000;
            $gu->selling_price = 17000;
            $gu->save();
        });
        $this->loadingToko(2, $pcs, 10, 14000);
        $this->assertEquals(10, $this->stock($good, 2));

        $t = $this->terima($this->kirim($pcs, 5));

        $harga = TokoAktif::pakai(2, fn () => [(float) GoodUnit::find($pcs)->buy_price, (float) GoodUnit::find($pcs)->selling_price]);
        $this->assertSame([15000.0, 17000.0], $harga); // beli ikut NTN, jual tetap
        $this->assertEquals(15000, (float) GoodUnit::find($pcs)->buy_price); // NTN tidak berubah

        // Stok lama 10 x (15.000 - 14.000) = laba kenaikan harga 10.000 di toko 2.
        $this->assertEquals(10000 + 75000, $this->saldo('1141', 2));
        $this->assertEquals(-10000, $this->saldo('5215', 2));
        $this->assertSame(1, DB::table('good_prices')->where('store_id', 2)->where('good_unit_id', $pcs)
            ->where('reason', 'like', 'Transfer stok #' . $t->id . '%')->count());
    }

    public function test_batal_mengembalikan_stok_dan_menghapus_jurnal(): void
    {
        [$good, $pcs] = $this->makeGood('Kopi', 1000, 1500);
        $this->load($pcs, 10, 1000);
        $t = $this->kirim($pcs, 4);
        $this->assertEquals(6, $this->stock($good, 1));

        // Toko tujuan tidak bisa membatalkan.
        try {
            TokoAktif::pakai(2, fn () => TransferStok::batal($t, 'admin', 1));
            $this->fail('Toko tujuan seharusnya tidak bisa membatalkan.');
        } catch (ValidationException $e) {
        }

        $t = TokoAktif::pakai(1, fn () => TransferStok::batal($t, 'admin', 1));

        $this->assertSame(StockTransfer::BATAL, $t->status);
        $this->assertEquals(10, $this->stock($good, 1));
        $this->assertEquals(0, $this->saldo('2101', 1));
        $this->assertNotNull(DB::table('transactions')->find($t->transaction_id)->deleted_at);

        $this->expectException(ValidationException::class);
        $this->terima($t);
    }

    public function test_hanya_toko_tujuan_yang_bisa_menerima(): void
    {
        [, $pcs] = $this->makeGood('Teh', 1000, 1500);
        $this->load($pcs, 10, 1000);
        $t = $this->kirim($pcs, 2);

        $this->expectException(ValidationException::class);
        TokoAktif::pakai(1, fn () => TransferStok::terima($t, [], null, 'admin', 1));
    }

    public function test_kirim_ke_toko_sendiri_atau_tanpa_barang_ditolak(): void
    {
        [, $pcs] = $this->makeGood('Garam', 1000, 1500);

        foreach ([[1, [['good_unit_id' => $pcs, 'quantity' => 1]]], [2, [['good_unit_id' => $pcs, 'quantity' => 0]]]] as [$ke, $baris]) {
            try {
                TokoAktif::pakai(1, fn () => TransferStok::kirim($ke, $baris, null, 'admin', 1));
                $this->fail('Seharusnya ditolak.');
            } catch (ValidationException $e) {
                $this->assertTrue(true);
            }
        }
        $this->assertSame(0, StockTransfer::count());
    }

    public function test_transaksi_dan_loading_hasil_transfer_terkunci(): void
    {
        [, $pcs] = $this->makeGood('Susu', 1000, 1500);
        $this->load($pcs, 10, 1000);
        $t = $this->terima($this->kirim($pcs, 3));

        foreach ([fn () => \App\Services\StockOpnameService::tolakTransaksi($t->transaction_id),
                  fn () => \App\Services\StockOpnameService::tolakLoading($t->good_loading_id)] as $cek) {
            try {
                $cek();
                $this->fail('Seharusnya terkunci.');
            } catch (ValidationException $e) {
                $this->assertStringContainsString('Transfer Stok #' . $t->id, $e->getMessage());
            }
        }
    }

    public function test_alur_lewat_halaman_admin(): void
    {
        [$good, $pcs] = $this->makeGood('Sabun', 2000, 2500);
        $this->load($pcs, 10, 2000);
        $owner = $this->admin('superadmin');

        $this->actingAs($owner, 'admin')->get('/admin/transfer-stok/kirim')->assertOk()->assertSee('Kirim barang dari');
        $this->actingAs($owner, 'admin')->post('/admin/transfer-stok/kirim', [
            'to_store_id' => 2, 'note' => 'sore', 'good_unit_ids' => [$pcs], 'quantities' => ['4'],
        ])->assertRedirect();
        $t = StockTransfer::latest('id')->first();
        $this->assertEquals(6, $this->stock($good, 1));

        // Masih di NTN: halaman detail tanpa tombol terima.
        $this->actingAs($owner, 'admin')->get('/admin/transfer-stok/' . $t->id)->assertOk()->assertSee('Batalkan transfer')->assertDontSee('Terima kiriman');

        // Pindah ke Jadigrosir lewat header, lalu terima.
        $this->app['auth']->forgetGuards();
        TokoAktif::reset();
        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 2])
            ->get('/admin/transfer-stok')->assertOk()->assertSee('menunggu diterima');
        $d = $t->details()->first();
        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 2])
            ->post('/admin/transfer-stok/' . $t->id . '/terima', ['diterima' => [$d->id => '4']])->assertRedirect();

        $this->assertSame(StockTransfer::DITERIMA, $t->fresh()->status);
        $this->assertEquals(4, $this->stock($good, 2));
    }
}
