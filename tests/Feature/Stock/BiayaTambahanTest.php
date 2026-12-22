<?php

namespace Tests\Feature\Stock;

use App\Models\Transaction;
use App\Services\BiayaTambahan;
use App\Services\JurnalSumber;
use Illuminate\Support\Facades\DB;

/**
 * Biaya tambahan di nota (kantong plastik, jasa kado): ikut Total Akhir & laci,
 * dijurnal ke 6101 Pendapatan Lain-lain, tercetak di nota.
 */
class BiayaTambahanTest extends StockTestCase
{
    private function goodWithStock(): int
    {
        [, $pcs] = $this->makeGood('Gula ' . uniqid(), 8000, 10000);
        $this->load($pcs, 50, 8000);

        return $pcs;
    }

    /** Barang 10.000 x $qty + biaya tambahan, dibayar pas. */
    private function sell(int $pcs, int $qty, array $biaya, string $payment = 'cash', ?\App\Cashier $kasir = null)
    {
        $form = $this->saleForm([[$pcs, $qty, 10000]], [], $payment);
        $form['extra_names'] = array_keys($biaya);
        $form['extra_nominals'] = array_values($biaya);
        $extra = array_sum(array_map(fn ($v) => (float) str_replace(',', '', (string) $v), $biaya));
        $form['total_sum_price'] = $form['money_paid'] = $form['total_sum_price'] + $extra;

        return $this->actingAs($kasir ?? $this->cashier(), 'cashier')
                    ->from('/cashier/transaction/create')
                    ->post('/cashier/transaction/store', $form);
    }

    private function jurnalBiaya(string $kas): float
    {
        return (float) DB::table('journals')->whereNull('deleted_at')->where('type', BiayaTambahan::JURNAL)
            ->where('debit_account_id', $this->acc[$kas])->where('credit_account_id', $this->acc['6101'])->sum('debit');
    }

    public function test_extra_charge_is_saved_added_to_total_and_journaled_to_other_income(): void
    {
        $pcs = $this->goodWithStock();

        $this->sell($pcs, 2, ['Kantong plastik x2' => '1,000', 'Jasa bungkus kado' => 5000])->assertRedirect();

        $t = Transaction::firstOrFail();
        $this->assertSame(6000.0, (float) $t->extra_charge);
        $this->assertSame([['name' => 'Kantong plastik x2', 'nominal' => 1000], ['name' => 'Jasa bungkus kado', 'nominal' => 5000]], $t->extra_charges);
        $this->assertSame(26000.0, (float) $t->total_sum_price);

        // Penjualan (4101) hanya barang; biaya tambahan ke 6101; kas = semuanya.
        $this->assertSame(-20000.0, $this->balance('4101'));
        $this->assertSame(-6000.0, $this->balance('6101'));
        $this->assertSame(26000.0, $this->balance('1111'));
        $this->assertSame(20000.0, JurnalSumber::nilaiPenjualan($t));
    }

    public function test_cash_extra_charges_of_one_day_share_one_journal_and_transfer_goes_to_bank(): void
    {
        $pcs = $this->goodWithStock();

        $this->sell($pcs, 1, ['Kantong plastik' => 500])->assertRedirect();
        $this->sell($pcs, 1, ['Kantong plastik' => 500])->assertRedirect();
        $this->sell($pcs, 1, ['Jasa kado' => 3000], 'transfer')->assertRedirect();

        $this->assertSame(1, DB::table('journals')->where('type', BiayaTambahan::JURNAL)->where('debit_account_id', $this->acc['1111'])->count());
        $this->assertSame(1000.0, $this->jurnalBiaya('1111'));
        $this->assertSame(3000.0, $this->jurnalBiaya('1112'));
        $this->assertSame(-4000.0, $this->balance('6101'));
    }

    public function test_sale_without_extra_charge_creates_no_journal(): void
    {
        $pcs = $this->goodWithStock();

        $this->sell($pcs, 1, [])->assertRedirect();

        $this->assertSame(0.0, (float) Transaction::firstOrFail()->extra_charge);
        $this->assertSame(0, DB::table('journals')->where('type', BiayaTambahan::JURNAL)->count());
    }

    public function test_extra_charge_without_name_stops_the_sale(): void
    {
        $pcs = $this->goodWithStock();

        $this->sell($pcs, 1, ['' => 500])->assertSessionHasErrors('extra_charge');
        $this->sell($pcs, 1, ['Kantong plastik' => 0])->assertSessionHasErrors('extra_charge');

        $this->assertSame(0, Transaction::count());
    }

    public function test_cancelled_sale_gives_the_extra_charge_back(): void
    {
        $this->bolehEditHapus();
        $pcs = $this->goodWithStock();
        $this->sell($pcs, 1, ['Jasa kado' => 5000])->assertRedirect();
        $id = Transaction::max('id');

        $this->actingAs($this->admin(), 'admin')->put('/admin/transaction/' . $id . '/reverse')->assertRedirect();
        // dobel klik: tidak dikembalikan dua kali
        $this->actingAs($this->admin(), 'admin')->put('/admin/transaction/' . $id . '/reverse')->assertRedirect();

        $this->assertSame(0.0, $this->balance('6101'));
        $this->assertSame(0.0, $this->balance('4101'));
        $this->assertSame(0.0, $this->balance('1111'));
    }

    public function test_changing_payment_moves_the_extra_charge_journal(): void
    {
        $pcs = $this->goodWithStock();
        $this->sell($pcs, 1, ['Jasa kado' => 5000])->assertRedirect();
        $t = Transaction::firstOrFail();

        DB::transaction(fn () => JurnalSumber::ubahPembayaranTransaksi($t, 'transfer'));

        $this->assertSame(0.0, $this->jurnalBiaya('1111'));
        $this->assertSame(5000.0, $this->jurnalBiaya('1112'));
        $this->assertSame(0.0, $this->balance('1111'));
        $this->assertSame(15000.0, $this->balance('1112'));
    }

    public function test_receipt_and_detail_show_the_extra_charges(): void
    {
        $pcs = $this->goodWithStock();
        $kasir = $this->cashier();
        $this->sell($pcs, 1, ['Kantong plastik' => 500, 'Jasa bungkus kado' => 5000], 'cash', $kasir)->assertRedirect();
        $id = Transaction::max('id');

        $nota = $this->actingAs($kasir, 'cashier')->get('/cashier/transaction/' . $id . '/print')->assertOk();
        $nota->assertSee('Kantong plastik')->assertSee('Jasa bungkus kado')->assertSee(showRupiah(15500));

        $this->actingAs($this->admin('superadmin'), 'admin')->get('/admin/transaction/' . $id . '/detail')
             ->assertOk()->assertSee('Jasa bungkus kado');
    }

    public function test_admin_sets_quick_options_shown_on_the_cashier_page(): void
    {
        $admin = $this->admin('superadmin');

        $this->actingAs($admin, 'admin')->post('/admin/biaya-tambahan', [
            'names' => ['Kantong plastik', 'Jasa bungkus kado', ''], 'nominals' => ['500', '', ''],
        ])->assertRedirect('/admin/biaya-tambahan');

        $this->assertSame([['name' => 'Kantong plastik', 'nominal' => 500.0], ['name' => 'Jasa bungkus kado', 'nominal' => 0.0]],
            array_map(fn ($p) => ['name' => $p['name'], 'nominal' => $p['nominal']], BiayaTambahan::pilihan()));

        $this->actingAs($admin, 'admin')->get('/admin/biaya-tambahan')->assertOk()->assertSee('Kantong plastik');

        foreach (['create', 'createGpt', 'createMobile'] as $page) {
            $this->actingAs($this->cashier(), 'cashier')->get('/cashier/transaction/' . $page)
                 ->assertOk()->assertSee('data-name="Kantong plastik"', false)->assertSee('extra_names[]', false);
        }

        // admin biasa: menu ini bawaannya hanya superadmin
        $this->actingAs($this->admin('admin'), 'admin')->get('/admin/biaya-tambahan')->assertForbidden();
    }
}
