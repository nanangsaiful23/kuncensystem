<?php

namespace Tests\Feature\Stock;

use App\Models\GoodLoading;
use App\Models\Journal;
use Illuminate\Support\Facades\DB;

/**
 * Edit jurnal di Daftar Jurnal ikut mengubah loading / transaksi asalnya:
 * akun pembayaran jurnal loading = good_loadings.payment, akun debit jurnal
 * penjualan transfer = transactions.payment.
 */
class JurnalSumberTest extends StockTestCase
{
    private function ubahJurnal(Journal $j, array $ubah = []): \Illuminate\Testing\TestResponse
    {
        $form = [
            'type' => $j->type, 'journal_date' => $j->journal_date, 'name' => $j->name,
            'debit_account_id' => $j->debit_account_id, 'credit_account_id' => $j->credit_account_id,
            'debit' => number_format((float) $j->debit, 0, '.', ','),
        ];

        return $this->actingAs($this->admin('superadmin'), 'admin')->put('/admin/journal/' . $j->id . '/edit', array_merge($form, $ubah));
    }

    private function loadingDenganJurnal(string $payment, float $nilai, float $total): GoodLoading
    {
        [, $pcs] = $this->makeGood('Kopi', 1000, 1500);
        $id = $this->load($pcs, $nilai / 1000, 1000);
        DB::table('good_loadings')->where('id', $id)->update(['payment' => $payment, 'total_item_price' => $total]);
        $akun = $this->acc[$payment];
        Journal::create(['type' => 'good_loading', 'type_id' => $id, 'journal_date' => date('Y-m-d'), 'name' => 'Loading barang ID ' . $id,
            'debit_account_id' => $this->acc['1141'], 'debit' => $nilai, 'credit_account_id' => $akun, 'credit' => $nilai]);
        if ($total > $nilai) {
            Journal::create(['type' => 'good_loading_rounding', 'type_id' => $id, 'journal_date' => date('Y-m-d'), 'name' => 'Selisih pembulatan loading ID ' . $id,
                'debit_account_id' => $this->acc['5223'], 'debit' => $total - $nilai, 'credit_account_id' => $akun, 'credit' => $total - $nilai]);
        }

        return GoodLoading::find($id);
    }

    public function test_ganti_akun_kredit_jurnal_loading_mengubah_pembayaran_loading(): void
    {
        $loading = $this->loadingDenganJurnal('1111', 10000, 10500);
        $jurnal = Journal::where('type', 'good_loading')->where('type_id', $loading->id)->first();

        $this->ubahJurnal($jurnal, ['credit_account_id' => $this->acc['2101']])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('2101', (string) $loading->fresh()->payment);
        $pembulatan = Journal::where('type', 'good_loading_rounding')->where('type_id', $loading->id)->first();
        $this->assertSame($this->acc['2101'], (int) $pembulatan->credit_account_id);
        $this->assertSame($this->acc['5223'], (int) $pembulatan->debit_account_id);
        $this->assertEquals(0, $this->balance('1111'));
        $this->assertEquals(-10500, $this->balance('2101'));
    }

    public function test_ganti_tanggal_jurnal_loading_mengubah_tanggal_loading(): void
    {
        $loading = $this->loadingDenganJurnal('1112', 10000, 10000);
        $jurnal = Journal::where('type', 'good_loading')->where('type_id', $loading->id)->first();
        $kemarin = date('Y-m-d', strtotime('-1 day'));

        $this->ubahJurnal($jurnal, ['journal_date' => $kemarin])->assertSessionHasNoErrors();

        $this->assertSame($kemarin, date('Y-m-d', strtotime($loading->fresh()->loading_date)));
        $this->assertSame('1112', (string) $loading->fresh()->payment);
    }

    public function test_akun_kredit_persediaan_ditolak(): void
    {
        $loading = $this->loadingDenganJurnal('1111', 10000, 10000);
        $jurnal = Journal::where('type', 'good_loading')->where('type_id', $loading->id)->first();

        $this->ubahJurnal($jurnal, ['credit_account_id' => $this->acc['1141']])->assertSessionHasErrors('credit_account_id');
    }

    public function test_jurnal_transfer_diganti_kas_menjadikan_transaksi_cash(): void
    {
        [, $pcs] = $this->makeGood('Teh', 1000, 1500);
        $this->load($pcs, 10, 1000);
        $kasir = $this->cashier();
        $this->actingAs($kasir, 'cashier')->post('/cashier/transaction/store', $this->saleForm([[$pcs, 2, 1500]]))->assertRedirect();
        $this->actingAs($kasir, 'cashier')->post('/cashier/transaction/store', $this->saleForm([[$pcs, 1, 1500]], [], 'transfer'))->assertRedirect();
        $trx = DB::table('transactions')->where('payment', 'transfer')->first();
        $jurnal = Journal::where('type', 'transaction')->where('type_id', $trx->id)->first();
        $this->assertSame($this->acc['1112'], (int) $jurnal->debit_account_id);

        $this->ubahJurnal($jurnal, ['debit_account_id' => $this->acc['1111']])->assertSessionHasNoErrors();

        $this->assertSame('cash', DB::table('transactions')->where('id', $trx->id)->value('payment'));
        $this->assertNull(Journal::where('type', 'transaction')->where('type_id', $trx->id)->first());
        $tunai = Journal::where('type', 'transaction')->whereNull('type_id')->where('debit_account_id', $this->acc['1111'])->get();
        $this->assertCount(1, $tunai);
        $this->assertEquals(4500, (float) $tunai[0]->debit);
        $this->assertEquals(4500, $this->balance('1111'));
        $this->assertEquals(0, $this->balance('1112'));
    }

    public function test_transaksi_cash_dipindah_ke_transfer_dari_jurnal_tunai_harian(): void
    {
        [, $pcs] = $this->makeGood('Gula', 1000, 1500);
        $this->load($pcs, 10, 1000);
        $kasir = $this->cashier();
        $this->actingAs($kasir, 'cashier')->post('/cashier/transaction/store', $this->saleForm([[$pcs, 2, 1500]]))->assertRedirect();
        $this->actingAs($kasir, 'cashier')->post('/cashier/transaction/store', $this->saleForm([[$pcs, 1, 1500]]))->assertRedirect();
        $ids = DB::table('transactions')->orderBy('id')->pluck('id');
        $tunai = Journal::where('type', 'transaction')->whereNull('type_id')->first();
        $this->assertEquals(4500, (float) $tunai->debit);

        // akun debit jurnal harian tidak boleh diganti langsung
        $this->ubahJurnal($tunai, ['debit_account_id' => $this->acc['1112']])->assertSessionHasErrors('debit_account_id');
        $this->assertSame($this->acc['1111'], (int) $tunai->fresh()->debit_account_id);

        $this->ubahJurnal($tunai, ['pindah_transfer' => (string) $ids[1]])->assertSessionHasNoErrors();

        $this->assertSame('transfer', DB::table('transactions')->where('id', $ids[1])->value('payment'));
        $this->assertSame('cash', DB::table('transactions')->where('id', $ids[0])->value('payment'));
        $this->assertEquals(3000, (float) $tunai->fresh()->debit);
        $transfer = Journal::where('type', 'transaction')->where('type_id', $ids[1])->first();
        $this->assertSame($this->acc['1112'], (int) $transfer->debit_account_id);
        $this->assertEquals(1500, (float) $transfer->debit);
        $this->assertEquals(3000, $this->balance('1111'));
        $this->assertEquals(1500, $this->balance('1112'));
    }

    public function test_halaman_ubah_jurnal_menampilkan_asal(): void
    {
        $loading = $this->loadingDenganJurnal('1111', 10000, 10000);
        $jurnal = Journal::where('type', 'good_loading')->where('type_id', $loading->id)->first();

        $this->actingAs($this->admin('superadmin'), 'admin')->get('/admin/journal/' . $jurnal->id . '/edit')
             ->assertOk()->assertSee('loading ID ' . $loading->id, false);
    }
}
