<?php

namespace Tests\Feature\Stock;

use App\Models\Transaction;
use App\Models\Voucher;
use App\Services\VoucherService;
use Illuminate\Support\Facades\DB;

class VoucherTest extends StockTestCase
{
    use TabelVoucher;

    protected function setUp(): void
    {
        $this->siapkanTabelVoucher();

        parent::setUp();
    }

    private function voucher(array $set = []): Voucher
    {
        return Voucher::create($set + [
            'code' => 'HEMAT', 'name' => 'Voucher tes', 'type' => 'cashback', 'nominal' => 5000,
            'start_period' => date('Y-m-d', strtotime('-1 day')), 'end_period' => date('Y-m-d', strtotime('+1 day')),
            'is_valid' => 1,
        ]);
    }

    /** Barang 10.000 x $qty, dibayar pas setelah voucher. */
    private function sell(int $pcs, int $qty, ?string $code, float $nominal, int $memberId = 1)
    {
        $form = $this->saleForm([[$pcs, $qty, 10000]]);
        $form['voucher'] = $code;
        $form['voucher_nominal'] = $nominal;
        $form['member_id'] = $memberId;
        $form['total_sum_price'] = $form['money_paid'] = $form['total_sum_price'] - $nominal;

        return $this->actingAs($this->cashier(), 'cashier')
                    ->from('/cashier/transaction/create')
                    ->post('/cashier/transaction/store', $form);
    }

    private function goodWithStock(): int
    {
        [, $pcs] = $this->makeGood('Beras ' . uniqid(), 8000, 10000);
        $this->load($pcs, 50, 8000);

        return $pcs;
    }

    public function test_cashback_voucher_is_saved_and_lowers_the_sales_journal(): void
    {
        $this->voucher();
        $pcs = $this->goodWithStock();

        $this->sell($pcs, 3, 'hemat', 5000)->assertRedirect();

        $t = Transaction::firstOrFail();
        $this->assertSame('HEMAT', $t->voucher);
        $this->assertEquals(5000, (float) $t->voucher_nominal);
        $this->assertSame(25000.0, $this->balance('1111'));
        $this->assertSame(-25000.0, $this->balance('4101'));
    }

    public function test_percent_voucher_rounds_down_and_stops_at_the_maximum(): void
    {
        $service = new VoucherService;
        $percent = new Voucher(['type' => 'discount', 'nominal' => 10]);
        $capped  = new Voucher(['type' => 'discount', 'nominal' => 10, 'max_discount' => 2000]);
        $big     = new Voucher(['type' => 'cashback', 'nominal' => 50000]);

        $this->assertSame(3333.0, $service->amount($percent, 33333));
        $this->assertSame(2000.0, $service->amount($capped, 33333));
        $this->assertSame(12000.0, $service->amount($big, 12000)); // never more than the purchase
    }

    public function test_amount_different_from_the_server_is_rejected(): void
    {
        $this->voucher();
        $pcs = $this->goodWithStock();

        $this->sell($pcs, 3, 'HEMAT', 6000)->assertSessionHasErrors('voucher');

        $this->assertSame(0, Transaction::count());
        $this->assertSame(0, DB::table('journals')->where('type', 'transaction')->count());
    }

    public function test_minimum_purchase_is_checked_after_the_discounts(): void
    {
        $this->voucher(['min_purchase' => 30000]);
        $pcs = $this->goodWithStock();

        $form = $this->saleForm([[$pcs, 3, 10000]]);
        $form['total_discount_price'] = 1000;           // belanja jadi 29.000
        $form['voucher'] = 'HEMAT';
        $form['voucher_nominal'] = 5000;
        $form['total_sum_price'] = $form['money_paid'] = 24000;

        $this->actingAs($this->cashier(), 'cashier')->from('/cashier/transaction/create')
             ->post('/cashier/transaction/store', $form)
             ->assertSessionHasErrors('voucher');
        $this->assertSame(0, Transaction::count());

        $this->sell($pcs, 3, 'HEMAT', 5000)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, Transaction::count());
    }

    public function test_quota_runs_out_and_a_cancelled_sale_gives_it_back(): void
    {
        $voucher = $this->voucher(['quota' => 1]);
        $pcs = $this->goodWithStock();

        $this->sell($pcs, 1, 'HEMAT', 5000)->assertSessionHasNoErrors();
        $this->sell($pcs, 1, 'HEMAT', 5000)->assertSessionHasErrors('voucher');
        $this->assertSame(1, Transaction::count());

        Transaction::query()->update(['type' => 'not valid']);   // transaksi dibatalkan
        $this->assertTrue((new VoucherService)->check('HEMAT', 10000)['ok']);
        $this->assertSame(0, (new VoucherService)->usedCount($voucher));
    }

    public function test_member_limit_needs_a_member_and_counts_per_member(): void
    {
        $this->voucher(['max_per_member' => 1]);
        $pcs = $this->goodWithStock();
        $ani = DB::table('members')->insertGetId(['name' => 'Ani']);
        $budi = DB::table('members')->insertGetId(['name' => 'Budi']);

        $this->sell($pcs, 1, 'HEMAT', 5000, 1)->assertSessionHasErrors('voucher');      // pembeli Umum
        $this->sell($pcs, 1, 'HEMAT', 5000, $ani)->assertSessionHasNoErrors();
        $this->sell($pcs, 1, 'HEMAT', 5000, $ani)->assertSessionHasErrors('voucher');   // Ani sudah memakai
        $this->sell($pcs, 1, 'HEMAT', 5000, $budi)->assertSessionHasNoErrors();

        $this->assertSame(2, Transaction::where('voucher', 'HEMAT')->count());
    }

    public function test_inactive_not_started_and_expired_vouchers_are_refused(): void
    {
        $service = new VoucherService;

        $this->voucher(['code' => 'MATI', 'is_valid' => 0]);
        $this->voucher(['code' => 'NANTI', 'start_period' => date('Y-m-d', strtotime('+1 day')), 'end_period' => date('Y-m-d', strtotime('+5 day'))]);
        $this->voucher(['code' => 'LEWAT', 'start_period' => date('Y-m-d', strtotime('-5 day')), 'end_period' => date('Y-m-d', strtotime('-1 day'))]);
        $this->voucher(['code' => 'HARIINI', 'start_period' => date('Y-m-d'), 'end_period' => date('Y-m-d')]);

        $this->assertStringContainsString('tidak aktif', $service->check('MATI', 10000)['message']);
        $this->assertStringContainsString('baru berlaku', $service->check('NANTI', 10000)['message']);
        $this->assertStringContainsString('sudah berakhir', $service->check('LEWAT', 10000)['message']);
        $this->assertStringContainsString('tidak ditemukan', $service->check('TIDAKADA', 10000)['message']);
        $this->assertTrue($service->check('hariini', 10000)['ok']);
    }

    public function test_voucher_amount_without_a_code_is_rejected(): void
    {
        $pcs = $this->goodWithStock();

        $this->sell($pcs, 1, null, 2000)->assertSessionHasErrors('voucher');
        $this->assertSame(0, Transaction::count());

        $this->sell($pcs, 1, '', 0)->assertSessionHasNoErrors();
        $this->assertNull(Transaction::firstOrFail()->voucher);
    }

    public function test_cashier_can_check_a_voucher_for_the_current_cart(): void
    {
        $this->voucher(['type' => 'discount', 'nominal' => 10, 'max_discount' => 2000, 'min_purchase' => 10000]);

        $this->actingAs($this->cashier(), 'cashier')
             ->getJson('/cashier/voucher/searchByCode/hemat?base=15000&member_id=1')
             ->assertOk()
             ->assertJson(['ok' => true, 'nominal' => 1500, 'voucher' => ['code' => 'HEMAT', 'type' => 'discount', 'max_discount' => 2000]]);

        $this->actingAs($this->cashier(), 'cashier')
             ->getJson('/cashier/voucher/searchByCode/HEMAT?base=9000&member_id=1')
             ->assertOk()
             ->assertJson(['ok' => false, 'nominal' => 0, 'voucher' => null]);
    }

    public function test_admin_form_checks_the_rules_and_saves_the_code_in_capitals(): void
    {
        $admin = $this->admin('supervisor');
        $form = ['code' => ' akhir-tahun ', 'name' => 'Promo akhir tahun', 'type' => 'discount', 'nominal' => '10',
                 'max_discount' => '20,000', 'min_purchase' => '50.000', 'start_period' => date('Y-m-d'),
                 'end_period' => date('Y-m-d', strtotime('+7 day')), 'quota' => '100', 'max_per_member' => '', 'is_valid' => '1'];

        $this->actingAs($admin, 'admin')->post('/admin/voucher/store', $form)->assertRedirect()->assertSessionHasNoErrors();

        $v = Voucher::firstOrFail();
        $this->assertSame('AKHIR-TAHUN', $v->code);
        $this->assertEquals(20000, (float) $v->max_discount);
        $this->assertEquals(50000, (float) $v->min_purchase);
        $this->assertNull($v->max_per_member);

        // kode kembar, diskon lebih dari 100%, tanggal terbalik
        $this->actingAs($admin, 'admin')->from('/admin/voucher/create')
             ->post('/admin/voucher/store', ['nominal' => '120', 'end_period' => date('Y-m-d', strtotime('-1 day'))] + $form)
             ->assertSessionHasErrors(['code', 'nominal', 'end_period']);
        $this->assertSame(1, Voucher::count());
    }

    public function test_code_of_a_used_voucher_cannot_be_changed(): void
    {
        $voucher = $this->voucher();
        $pcs = $this->goodWithStock();
        $this->sell($pcs, 1, 'HEMAT', 5000)->assertSessionHasNoErrors();

        $this->actingAs($this->admin('supervisor'), 'admin')->from('/admin/voucher/' . $voucher->id . '/edit')
             ->put('/admin/voucher/' . $voucher->id . '/edit', ['code' => 'GANTI'] + $voucher->only(['name', 'type', 'nominal', 'start_period', 'end_period', 'is_valid']))
             ->assertSessionHasErrors('code');

        $this->assertSame('HEMAT', $voucher->fresh()->code);
    }
}
