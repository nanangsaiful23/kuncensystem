<?php

namespace Tests\Feature\Stock;

use App\Models\Account;
use App\Models\FinancialReportRepository;
use App\Models\GoodLoading;
use App\Models\GoodLoadingDetail;
use App\Models\Journal;
use App\Models\Transaction;
use App\Services\PeriodLock;
use App\Services\TokoAktif;
use App\Services\YearClosing;
use Illuminate\Support\Facades\DB;

/**
 * Multi-toko tahap 3b: jurnal per toko. Jurnal baru menyimpan toko dokumen
 * induknya (atau toko aktif), model Journal hanya melihat jurnal toko aktif,
 * laporan keuangan, tutup buku, dan kunci periode per toko.
 */
class MultiTokoJurnalTest extends StockTestCase
{
    use TabelTutupKasir; // stock_minus_logs

    protected function setUp(): void
    {
        $this->siapkanTabelTutupKasir();
        parent::setUp();
        TokoAktif::reset();
        PeriodLock::forget();
        Account::lupakanSaldoAwal();
    }

    protected function tearDown(): void
    {
        TokoAktif::reset();
        PeriodLock::forget();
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

    private function kasirToko(int $storeId): \App\Cashier
    {
        $kasir = $this->cashier();
        DB::table('cashiers')->where('id', $kasir->id)->update(['store_id' => $storeId]);

        return $kasir->fresh();
    }

    /** Jurnal (semua toko, tanpa scope) bertipe $type bernama "Penjualan tanggal ...", per toko. */
    private function jurnalHarian(string $type): array
    {
        return DB::table('journals')->whereNull('deleted_at')->where('type', $type)->where('name', 'like', 'Penjualan tanggal %')
            ->whereNull('type_id')->orderBy('store_id')->get(['store_id', 'debit'])
            ->map(fn ($j) => [(int) $j->store_id, (float) $j->debit])->all();
    }

    public function test_penjualan_kasir_masuk_jurnal_harian_tokonya_sendiri(): void
    {
        [$good, $pcs] = $this->makeGood('Sabun', 1000, 1500);
        $this->loadingToko(1, $pcs, 20);
        $this->loadingToko(2, $pcs, 20);

        $this->actingAs($this->kasirToko(1), 'cashier')->post('/cashier/transaction/store', $this->saleForm([[$pcs, 2, 1500]]))->assertRedirect();
        $this->actingAs($this->kasirToko(2), 'cashier')->post('/cashier/transaction/store', $this->saleForm([[$pcs, 3, 1500]]))->assertRedirect();
        $this->actingAs($this->kasirToko(2), 'cashier')->post('/cashier/transaction/store', $this->saleForm([[$pcs, 1, 1500]]))->assertRedirect();

        // Satu jurnal penjualan tunai dan satu jurnal HPP per toko per hari.
        $this->assertSame([[1, 3000.0], [2, 6000.0]], $this->jurnalHarian('transaction'));
        $this->assertSame([[1, 2000.0], [2, 4000.0]], $this->jurnalHarian('hpp'));

        // Model Journal hanya melihat toko aktif.
        $penjualan = fn () => (float) Journal::where('type', 'transaction')->sum('debit');
        $this->assertSame(3000.0, TokoAktif::pakai(1, $penjualan));
        $this->assertSame(6000.0, TokoAktif::pakai(2, $penjualan));
    }

    public function test_jurnal_baru_ikut_toko_dokumen_atau_toko_aktif(): void
    {
        [, $pcs] = $this->makeGood('Teh');
        $loading2 = $this->loadingToko(2, $pcs, 5);

        // Admin sedang di toko 1, jurnal loading toko 2 tetap masuk toko 2.
        $j = Journal::create(['type' => 'good_loading', 'type_id' => $loading2->id, 'journal_date' => date('Y-m-d'), 'name' => 'Loading',
            'debit_account_id' => $this->acc['1141'], 'debit' => 5000, 'credit_account_id' => $this->acc['1111'], 'credit' => 5000]);
        $this->assertSame(2, (int) DB::table('journals')->where('id', $j->id)->value('store_id'));

        // Jurnal manual: toko aktif.
        $data = ['type' => 'manual', 'journal_date' => date('Y-m-d'), 'name' => 'Manual',
            'debit_account_id' => $this->acc['5220'], 'debit' => 100, 'credit_account_id' => $this->acc['1111'], 'credit' => 100];
        $m1 = Journal::create($data);
        $m2 = TokoAktif::pakai(2, fn () => Journal::create($data));
        $this->assertSame(1, (int) DB::table('journals')->where('id', $m1->id)->value('store_id'));
        $this->assertSame(2, (int) DB::table('journals')->where('id', $m2->id)->value('store_id'));

        $this->assertNull(Journal::find($m2->id), 'jurnal toko 2 tidak terlihat dari toko 1');
        $this->assertNotNull(TokoAktif::pakai(2, fn () => Journal::find($m2->id)));
    }

    public function test_laporan_keuangan_dan_saldo_awal_per_toko(): void
    {
        DB::table('accounts')->where('id', $this->acc['1111'])->update(['balance' => '1000', 'type' => 'Debet']);
        DB::table('account_balances')->updateOrInsert(['store_id' => 2, 'account_id' => $this->acc['1111']], ['balance' => 250]);
        Account::lupakanSaldoAwal();

        $data = ['type' => 'manual', 'journal_date' => date('Y-m-d'), 'name' => 'Penjualan',
            'debit_account_id' => $this->acc['1111'], 'credit_account_id' => $this->acc['4101']];
        Journal::create($data + ['debit' => 500, 'credit' => 500]);
        TokoAktif::pakai(2, fn () => Journal::create($data + ['debit' => 70, 'credit' => 70]));

        $repo = new FinancialReportRepository();
        $this->assertSame(1500.0, $repo->getAccountBalanceByCode('1111'));
        $this->assertSame(320.0, TokoAktif::pakai(2, fn () => $repo->getAccountBalanceByCode('1111')));

        $penjualan = fn () => (float) $repo->accountTotals('41%', date('Y-01-01'), date('Y-12-31'))->sum('credit');
        $this->assertSame(500.0, $penjualan());
        $this->assertSame(70.0, TokoAktif::pakai(2, $penjualan));

        $kas = fn () => $repo->getCashFlowSummary(date('Y-m-d'), date('Y-m-d'))->firstWhere('kode', '1111');
        $this->assertSame(70.0, TokoAktif::pakai(2, $kas)->masuk);
        $this->assertSame(250.0 + 70.0, TokoAktif::pakai(2, $kas)->saldo_akhir);
        $this->assertSame(500.0, $kas()->masuk);
    }

    public function test_ubah_saldo_awal_akun_di_toko_lain_masuk_neraca_toko_itu(): void
    {
        DB::table('accounts')->where('id', $this->acc['1111'])->update(['balance' => '1000', 'type' => 'Debet']);
        Account::lupakanSaldoAwal();
        $akun = DB::table('accounts')->where('id', $this->acc['1111'])->first();
        $form = ['code' => $akun->code, 'name' => $akun->name, 'type' => 'Debet', 'group' => 'Neraca', 'activa' => 'Aktiva'];

        $this->actingAs($this->admin('superadmin'), 'admin')->withSession([TokoAktif::SESSION => 2])
            ->put('/admin/account/' . $akun->id . '/edit', $form + ['balance' => '750'])->assertRedirect();

        $this->assertSame('1000', (string) DB::table('accounts')->where('id', $akun->id)->value('balance'), 'saldo awal toko 1 tetap');
        $this->assertSame(750.0, (float) DB::table('account_balances')->where('store_id', 2)->where('account_id', $akun->id)->value('balance'));

        Account::lupakanSaldoAwal();
        $neraca = TokoAktif::pakai(2, fn () => (new FinancialReportRepository())->getMonthlyBalanceSheet((int) date('Y')));
        $kas = collect($neraca['sections']['aktiva'])->firstWhere('kode', $akun->code);
        $this->assertSame(750.0, (float) $kas->values[(int) date('n')]);

        $this->withSession([TokoAktif::SESSION => 2])->get('/admin/account/' . $akun->id . '/edit')->assertSee('value="750"', false);

        // Di toko 1 form tetap menulis kolom accounts.balance.
        $this->withSession([TokoAktif::SESSION => 1])
            ->put('/admin/account/' . $akun->id . '/edit', $form + ['balance' => '1200'])->assertRedirect();
        $this->assertSame('1200', (string) DB::table('accounts')->where('id', $akun->id)->value('balance'));
        $this->assertSame(750.0, (float) DB::table('account_balances')->where('store_id', 2)->where('account_id', $akun->id)->value('balance'));
    }

    public function test_tutup_buku_dan_kunci_periode_per_toko(): void
    {
        $last = (int) date('Y') - 1;
        $data = ['type' => 'manual', 'journal_date' => "$last-06-01", 'name' => 'Penjualan lama',
            'debit_account_id' => $this->acc['1111'], 'credit_account_id' => $this->acc['4101']];
        Journal::create($data + ['debit' => 900, 'credit' => 900]);
        TokoAktif::pakai(2, fn () => Journal::create($data + ['debit' => 400, 'credit' => 400]));

        $laba = TokoAktif::pakai(2, fn () => YearClosing::close($last));
        $this->assertSame(400.0, $laba, 'tutup buku toko 2 hanya menghitung jurnal toko 2');
        $this->assertSame([2], DB::table('journals')->where('type', 'closing')->distinct()->pluck('store_id')->map(fn ($v) => (int) $v)->all());

        PeriodLock::forget();
        $this->assertFalse(PeriodLock::isLocked("$last-06-01"), 'toko 1 belum tutup buku');
        $this->assertTrue(TokoAktif::pakai(2, fn () => PeriodLock::isLocked("$last-06-01")));
        $this->assertFalse(YearClosing::isClosed($last));
        $this->assertTrue(TokoAktif::pakai(2, fn () => YearClosing::isClosed($last)));

        // Toko 1 masih boleh menambah jurnal di tahun itu.
        Journal::create($data + ['debit' => 1, 'credit' => 1]);
        $this->assertSame(3, DB::table('journals')->where('type', 'manual')->count());
    }

    public function test_batal_transaksi_toko_lain_membalik_jurnal_dan_stok_toko_itu(): void
    {
        [$good, $pcs] = $this->makeGood('Kopi', 1000, 1500);
        $this->loadingToko(1, $pcs, 10);
        $this->loadingToko(2, $pcs, 10);
        $this->actingAs($this->kasirToko(2), 'cashier')->post('/cashier/transaction/store', $this->saleForm([[$pcs, 4, 1500]]))->assertRedirect();
        $id = (int) Transaction::max('id');
        $this->assertSame(2, (int) DB::table('transactions')->where('id', $id)->value('store_id'));
        $this->assertSame(6.0, (float) DB::table('good_stocks')->where('store_id', 2)->where('good_id', $good)->value('last_stock'));

        // Admin semua toko yang sedang berada di toko 1 membatalkan transaksi toko 2
        // (lupakan login kasir toko 2 dari request sebelumnya).
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin(), 'admin')->withSession([TokoAktif::SESSION => 1])
            ->put('/admin/transaction/' . $id . '/reverse')->assertRedirect();
        $this->assertSame(2, (int) DB::table('good_loadings')->where('note', 'Reverse transaction id ' . $id)->value('store_id'),
            'loading pembalik masuk toko transaksi');

        $this->assertSame(10.0, (float) DB::table('good_stocks')->where('store_id', 2)->where('good_id', $good)->value('last_stock'));
        $this->assertSame(10.0, $this->stock($good), 'stok toko 1 tidak berubah');
        $this->assertSame(0, DB::table('journals')->where('store_id', 1)->whereIn('type', ['transaction', 'hpp'])->count(),
            'jurnal pembalik tidak boleh masuk toko 1');
        // Penjualan dan HPP toko 2 kembali nol setelah dibalik.
        $saldo = fn (string $code) => (float) DB::table('journals')->whereNull('deleted_at')->where('store_id', 2)->where('debit_account_id', $this->acc[$code])->sum('debit')
            - (float) DB::table('journals')->whereNull('deleted_at')->where('store_id', 2)->where('credit_account_id', $this->acc[$code])->sum('credit');
        $this->assertEqualsWithDelta(0, $saldo('4101'), 0.01);
        $this->assertEqualsWithDelta(0, $saldo('5101'), 0.01);
    }
}
