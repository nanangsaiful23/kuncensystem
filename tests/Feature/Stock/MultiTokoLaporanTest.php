<?php

namespace Tests\Feature\Stock;

use App\Models\Distributor;
use App\Models\GoodLoading;
use App\Models\GoodLoadingDetail;
use App\Models\ReturItem;
use App\Models\StockOpname;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\Voucher;
use App\Services\BarangSeringHilang;
use App\Services\CatatanStokBulanan;
use App\Services\TokoAktif;
use App\Services\TutupKasir;
use App\Services\VoucherService;
use Illuminate\Support\Facades\DB;

/**
 * Multi-toko tahap 3e: daftar, dokumen, laporan, dan data pendukung per toko.
 * Transaksi, loading, stok opname, sidak, retur, piutang, timbangan dan log
 * hanya terlihat di toko pemiliknya; dokumen toko lain lewat URL hanya untuk
 * admin semua toko (dibuka di toko dokumen itu).
 */
class MultiTokoLaporanTest extends StockTestCase
{
    use TabelTutupKasir; // stock_minus_logs, kolom laci
    use TabelVoucher;
    use TabelCatatanStok;

    protected function setUp(): void
    {
        $this->siapkanTabelTutupKasir();
        $this->siapkanTabelVoucher();
        $this->siapkanTabelCatatanStok();
        parent::setUp();
        TokoAktif::reset();
        ReturItem::lupakanKolomKas();
    }

    protected function tearDown(): void
    {
        TokoAktif::reset();
        parent::tearDown();
    }

    /** Selesai satu request: lupakan login dan toko pilihan request itu. */
    private function selesai(): void
    {
        $this->app['auth']->forgetGuards();
        TokoAktif::reset();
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

    private function kasirToko(int $storeId): \App\Cashier
    {
        $kasir = $this->cashier();
        DB::table('cashiers')->where('id', $kasir->id)->update(['store_id' => $storeId]);

        return $kasir->fresh();
    }

    /** Jual lewat kasir web toko $storeId; id transaksinya. */
    private function jual(\App\Cashier $kasir, int $pcs, int $qty): int
    {
        $this->actingAs($kasir, 'cashier')->post('/cashier/transaction/store', $this->saleForm([[$pcs, $qty, 1500]]))->assertRedirect();
        $this->selesai();

        return (int) DB::table('transactions')->orderByDesc('id')->value('id');
    }

    public function test_transaksi_loading_dan_detailnya_milik_toko_masing_masing(): void
    {
        [, $pcs] = $this->makeGood('Sabun', 1000, 1500);
        $l1 = $this->loadingToko(1, $pcs, 20);
        $l2 = $this->loadingToko(2, $pcs, 20);
        $kasir1 = $this->kasirToko(1);
        $t1 = $this->jual($kasir1, $pcs, 2);
        $kasir2 = $this->kasirToko(2);
        $t2 = $this->jual($kasir2, $pcs, 3);

        $this->assertSame(2, (int) DB::table('transaction_details')->where('transaction_id', $t2)->value('store_id'));
        $this->assertSame(2, (int) DB::table('good_loading_details')->where('good_loading_id', $l2->id)->value('store_id'));

        // Lewat model hanya terlihat milik toko aktif.
        $this->assertSame([$t1], Transaction::pluck('id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([$t2], TokoAktif::pakai(2, fn () => Transaction::pluck('id')->map(fn ($v) => (int) $v)->all()));
        $this->assertSame([$l1->id], GoodLoading::pluck('id')->map(fn ($v) => (int) $v)->all());
        $this->assertEquals(2, TransactionDetail::sum('quantity'));
        $this->assertEquals(3, TokoAktif::pakai(2, fn () => TransactionDetail::sum('quantity')));
        $this->assertNull(Transaction::find($t2));

        // Induk <-> detail tetap tersambung walau dibaca dari toko lain.
        $trx2 = Transaction::withoutGlobalScope('toko')->find($t2);
        $this->assertCount(1, $trx2->details);
        $this->assertSame($t2, (int) $trx2->details->first()->transaction->id);

        // Ringkasan transaksi (resume) per toko.
        $today = date('Y-m-d');
        $ringkas = fn () => (new class { use \App\Http\Controllers\Base\TransactionControllerBase; })->resumeTotalTransactionBase($today, $today)['normal_cash'];
        $this->assertSame(3000.0, $ringkas());
        $this->assertSame(4500.0, TokoAktif::pakai(2, $ringkas));

        // Tutup Kasir: panduan per kasir hanya penjualan toko aktif.
        $this->assertSame(['cashier:' . $kasir1->id], array_keys(TutupKasir::panduanPerKasir($today)));
        $this->assertSame(['cashier:' . $kasir2->id], array_keys(TokoAktif::pakai(2, fn () => TutupKasir::panduanPerKasir($today))));
    }

    public function test_dokumen_toko_lain_lewat_url_hanya_untuk_admin_semua_toko(): void
    {
        [, $pcs] = $this->makeGood('Kopi', 1000, 1500);
        $this->loadingToko(1, $pcs, 10);
        $this->loadingToko(2, $pcs, 10);
        $kasir1 = $this->kasirToko(1);
        $kasir2 = $this->kasirToko(2);
        $t2 = $this->jual($kasir2, $pcs, 1);

        // Kasir toko lain: tidak ditemukan.
        $this->actingAs($kasir1, 'cashier')->get('/cashier/transaction/' . $t2 . '/detail')->assertNotFound();
        $this->selesai();
        $this->actingAs($kasir2, 'cashier')->get('/cashier/transaction/' . $t2 . '/detail')->assertOk()->assertSee('Kopi');
        $this->selesai();

        // Admin semua toko (sedang memilih toko 1): dokumen toko 2 dibuka di toko 2.
        $admin = $this->admin('superadmin');
        $this->actingAs($admin, 'admin')->withSession([TokoAktif::SESSION => 1])
             ->get('/admin/transaction/' . $t2 . '/detail')->assertOk()->assertSee('Kopi');
        $this->selesai();

        // Admin yang terikat toko 1: tidak ditemukan.
        $spv = $this->admin('admin');
        DB::table('admins')->where('id', $spv->id)->update(['store_id' => 1, 'is_active' => 1]);
        $this->actingAs($spv->fresh(), 'admin')->get('/admin/transaction/' . $t2 . '/detail')->assertNotFound();
        $this->selesai();
    }

    public function test_stok_opname_dan_laporan_barang_hilang_per_toko(): void
    {
        [$good, $pcs] = $this->makeGood('Rokok', 1000, 1500);
        $unit = (int) DB::table('good_units')->where('id', $pcs)->value('unit_id');
        $this->loadingToko(1, $pcs, 10);
        $this->loadingToko(2, $pcs, 10);

        $admin = $this->admin('superadmin');
        $this->actingAs($admin, 'admin')->withSession([TokoAktif::SESSION => 2])->post('/admin/stock-opname/store', [
            'note' => 'SO toko 2', 'checker' => 'Rina',
            'names' => [$good, null], 'units' => [$unit], 'old_stocks' => [999], 'new_stocks' => [7],
        ])->assertRedirect();
        $this->selesai();

        $so = DB::table('stock_opnames')->orderByDesc('id')->first();
        $this->assertSame(2, (int) $so->store_id);
        $this->assertSame([2], DB::table('journals')->where('type', 'stock_opname')->where('type_id', $so->id)
            ->pluck('store_id')->map(fn ($v) => (int) $v)->unique()->values()->all(), 'jurnal SO ikut toko SO');

        $this->assertSame(0, StockOpname::count());
        $this->assertSame(1, TokoAktif::pakai(2, fn () => StockOpname::count()));

        $today = date('Y-m-d');
        $this->assertCount(0, BarangSeringHilang::data($today, $today)['rows']);
        $this->assertSame([$good], TokoAktif::pakai(2, fn () => BarangSeringHilang::data($today, $today)['rows']->pluck('id')->map(fn ($v) => (int) $v)->all()));
    }

    public function test_retur_dan_nilai_kotak_retur_per_toko(): void
    {
        [$good, $pcs] = $this->makeGood('Teh', 1000, 1500);
        $unit = (int) DB::table('good_units')->where('id', $pcs)->value('unit_id');
        $this->loadingToko(1, $pcs, 10);
        $this->loadingToko(2, $pcs, 10);

        $admin = $this->admin('superadmin');
        $this->actingAs($admin, 'admin')->withSession([TokoAktif::SESSION => 2])->post('/admin/retur/store', [
            'distributor_id' => 1, 'names' => [$good], 'units' => [$unit], 'quantities' => [3],
        ])->assertRedirect();
        $this->selesai();

        $this->assertSame([2], DB::table('retur_items')->pluck('store_id')->map(fn ($v) => (int) $v)->unique()->values()->all());
        $this->assertSame(0, ReturItem::count());
        $this->assertSame(3, TokoAktif::pakai(2, fn () => ReturItem::count()));

        $kotak = fn () => (new \App\Models\FinancialReportRepository())->getInventoryAssetTotal()['nilai_kotak_retur'];
        $this->assertEquals(0, $kotak());
        $this->assertEquals(3000, TokoAktif::pakai(2, $kotak));
    }

    public function test_aset_untung_rugi_distributor_per_toko(): void
    {
        [$good, $pcs] = $this->makeGood('Gula', 1000, 1500);
        DB::table('goods')->where('id', $good)->update(['last_distributor_id' => 1]);
        $this->loadingToko(1, $pcs, 10);
        $this->loadingToko(2, $pcs, 10);
        $this->jual($this->kasirToko(2), $pcs, 4);
        $this->aturStokTercatat($good, ['last_stock' => 10], 1);
        $this->aturStokTercatat($good, ['last_stock' => 6], 2);

        Distributor::hitungTotalToko(1);
        Distributor::hitungTotalToko(2);

        $total = fn () => Distributor::denganTotalToko()->where('distributors.id', 1)->first();
        $this->assertEquals(10000, $total()->total_aset);
        $this->assertEquals(0, $total()->total_profit);
        $this->assertEquals(6000, TokoAktif::pakai(2, $total)->total_aset);
        $this->assertEquals(2000, TokoAktif::pakai(2, $total)->total_profit);

        // Kolom lama di distributors = toko 1 (sampai tahap 3f).
        $this->assertEquals(10000, DB::table('distributors')->where('id', 1)->value('total_aset'));
    }

    public function test_voucher_terbatas_toko_dan_kuota_dihitung_semua_toko(): void
    {
        $voucher = Voucher::create([
            'code' => 'JG', 'name' => 'Khusus Jadigrosir', 'type' => 'cashback', 'nominal' => 1000, 'quota' => 1,
            'start_period' => date('Y-m-d', strtotime('-1 day')), 'end_period' => date('Y-m-d', strtotime('+1 day')),
            'is_valid' => 1, 'store_id' => 2,
        ]);

        $service = new VoucherService();
        $this->assertStringContainsString('hanya berlaku di', $service->check('JG', 10000)['message']);
        $this->assertTrue(TokoAktif::pakai(2, fn () => $service->check('JG', 10000)['ok']));

        // Dipakai sekali di toko 2: kuota habis, juga terlihat dari toko 1.
        DB::table('transactions')->insert(['store_id' => 2, 'type' => 'normal', 'voucher' => 'JG', 'voucher_nominal' => 1000,
            'member_id' => 1, 'total_sum_price' => 9000, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(1, $service->usedCount($voucher));
        $this->assertStringContainsString('Kuota', TokoAktif::pakai(2, fn () => $service->check('JG', 10000)['message']));

        // Voucher semua toko (store_id kosong) berlaku di toko mana pun.
        Voucher::create(['code' => 'SEMUA', 'name' => 'Semua toko', 'type' => 'cashback', 'nominal' => 500,
            'start_period' => date('Y-m-d', strtotime('-1 day')), 'end_period' => date('Y-m-d', strtotime('+1 day')), 'is_valid' => 1]);
        $this->assertTrue($service->check('SEMUA', 10000)['ok']);
        $this->assertTrue(TokoAktif::pakai(2, fn () => $service->check('SEMUA', 10000)['ok']));
    }

    public function test_catatan_stok_bulanan_per_toko(): void
    {
        $this->assertTrue(CatatanStokBulanan::pastikanTabel());
        [, $pcs] = $this->makeGood('Beras', 1000, 1500);
        $this->loadingToko(1, $pcs, 5);

        $period = date('Y-m', strtotime('first day of last month'));
        CatatanStokBulanan::catat($period);
        TokoAktif::pakai(2, fn () => CatatanStokBulanan::catat($period));
        CatatanStokBulanan::catat($period); // mencatat ulang hanya mengganti catatan toko 1

        $this->assertSame([1, 2], DB::table('stock_snapshots')->where('period', $period)->orderBy('store_id')
            ->pluck('store_id')->map(fn ($v) => (int) $v)->all());
        $this->assertNotContains($period, CatatanStokBulanan::periodeBelumAda());
        $this->assertNotContains($period, TokoAktif::pakai(2, fn () => CatatanStokBulanan::periodeBelumAda()));
    }
}
