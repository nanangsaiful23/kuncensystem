<?php

namespace Tests\Feature\Stock;

use App\Models\CashClosing;
use App\Models\CashDrawerMove;
use App\Services\TutupKasir;
use Illuminate\Support\Facades\DB;

/**
 * Pindah laci (superadmin, di Resume Transaksi Total): kasir berganti tapi
 * laci fisiknya sama. Kemarin Kasir A menutup dengan sisa 200.000; hari ini
 * Kasir B yang jaga dan menjual 150.000 cash. Setelah laci A dipindah ke B,
 * B satu laci dengan sisa kemarin 200.000 dan perkiraan 350.000.
 */
class TutupKasirPindahLaciTest extends StockTestCase
{
    use TabelTutupKasir;

    private string $today;
    private string $yesterday;
    private \App\Cashier $a;
    private \App\Cashier $b;
    private \App\Admin $owner;

    protected function setUp(): void
    {
        $this->siapkanTabelTutupKasir();

        parent::setUp();
        \App\Models\Journal::lupakanKolomPembuat();

        $this->today = date('Y-m-d');
        $this->yesterday = date('Y-m-d', strtotime('-1 day'));
        foreach (['1113' => 'Kas di Nanang', '5219' => 'Biaya Uang Hilang'] as $code => $name) {
            $this->acc[$code] = DB::table('accounts')->insertGetId(['code' => $code, 'name' => $name, 'balance' => 0]);
        }

        $this->a = $this->cashier();
        $this->b = $this->cashier();
        DB::table('cashiers')->where('id', $this->a->id)->update(['name' => 'Kasir A']);
        DB::table('cashiers')->where('id', $this->b->id)->update(['name' => 'Kasir B']);
        $this->owner = $this->admin('superadmin');

        // Kemarin: Kasir A jual 500.000, ditarik owner 300.000, sisa di laci 200.000.
        $this->jual($this->a->id, 500000, $this->yesterday);
        $this->actingAs($this->owner, 'admin')->post('/admin/cash-closing', [
            'closing_date' => $this->yesterday, 'system_balance_seen' => '500000.00',
            'laci_kasir' => [$this->key($this->a)], 'laci_nama' => [''],
            'laci_uang' => ['500,000'], 'laci_tarik' => ['300,000'],
        ])->assertSessionHasNoErrors();

        // Hari ini: Kasir B jual 150.000.
        $this->jual($this->b->id, 150000, $this->today);
    }

    private function key(\App\Cashier $c): string
    {
        return 'cashier:' . $c->id;
    }

    private function jual(int $cashierId, float $total, string $date): void
    {
        DB::table('transactions')->insert(['store_id' => 1,
            'type' => 'normal', 'role' => 'cashier', 'role_id' => $cashierId, 'member_id' => 1, 'payment' => 'cash',
            'total_item_price' => $total, 'total_sum_price' => $total, 'money_paid' => $total, 'money_returned' => 0,
            'created_at' => $date . ' 10:00:00', 'updated_at' => $date . ' 10:00:00',
        ]);
        DB::table('journals')->insert(['store_id' => 1,
            'type' => 'transaction', 'journal_date' => $date, 'name' => 'Penjualan tanggal ' . displayDate($date),
            'debit_account_id' => $this->acc['1111'], 'debit' => $total, 'credit_account_id' => $this->acc['4101'], 'credit' => $total,
        ]);
    }

    private function pindah(string $dari, string $ke, ?\App\Admin $admin = null)
    {
        return $this->actingAs($admin ?? $this->owner, 'admin')->post('/admin/cash-closing/move-drawer', [
            'move_date' => $this->today, 'from_key' => $dari, 'to_key' => $ke,
        ]);
    }

    private function laci(): array
    {
        return collect(TutupKasir::daftarLaci($this->today))->keyBy('key')->all();
    }

    public function test_tanpa_pindah_sisa_kemarin_tetap_di_kasir_lama(): void
    {
        $laci = $this->laci();
        $this->assertEquals(200000, $laci[$this->key($this->a)]['perkiraan']);
        $this->assertEquals(150000, $laci[$this->key($this->b)]['perkiraan']);
    }

    public function test_pindah_laci_ke_kasir_baru_lalu_tutup_kasir_pas(): void
    {
        $this->pindah($this->key($this->a), $this->key($this->b))->assertSessionHasNoErrors()->assertRedirect();

        $laci = $this->laci();
        $this->assertSame([$this->key($this->b)], array_keys($laci));
        $this->assertEquals(200000, $laci[$this->key($this->b)]['sisa']);
        $this->assertEquals(350000, $laci[$this->key($this->b)]['perkiraan']);
        $this->assertSame(['Kasir A'], $laci[$this->key($this->b)]['pindahan']);

        $cek = TutupKasir::cekJumlahLaci($this->today, array_values($laci), TutupKasir::saldoKasDiTangan($this->today));
        $this->assertTrue($cek['cocok']);
        $this->assertSame([], $cek['luar']);

        $this->actingAs($this->owner, 'admin')->get('/admin/transaction/resumeTotal/' . $this->today . '/' . $this->today)
            ->assertOk()->assertSee('Pindah laci')->assertSee('+ laci Kasir A');

        $this->actingAs($this->owner, 'admin')->post('/admin/cash-closing', [
            'closing_date' => $this->today, 'system_balance_seen' => '350000.00',
            'laci_kasir' => [$this->key($this->b)], 'laci_nama' => [''],
            'laci_uang' => ['350,000'], 'laci_tarik' => [''],
        ])->assertSessionHasNoErrors();
        $closing = CashClosing::whereDate('closing_date', $this->today)->firstOrFail();
        $this->assertEquals(0, $closing->difference);
        $this->assertSame([$this->key($this->b)], array_column($closing->drawers, 'key'));

        // Besok sisa laci tercatat di Kasir B.
        $besok = TutupKasir::laciKemarin(date('Y-m-d', strtotime('+1 day')));
        $this->assertEquals(['cashier:' . $this->b->id => 350000.0], array_map(fn ($l) => $l['sisa'], $besok));

        // Sudah ditutup: tidak bisa dipindah/dibatalkan lagi.
        $this->pindah($this->key($this->b), $this->key($this->a))->assertSessionHasErrors('pindah_laci');
        $move = CashDrawerMove::firstOrFail();
        $this->actingAs($this->owner, 'admin')->post('/admin/cash-closing/move-drawer/' . $move->id . '/cancel')
            ->assertSessionHasErrors('pindah_laci');
    }

    public function test_penjualan_kasir_lama_hari_ini_ikut_digabung(): void
    {
        $this->jual($this->a->id, 40000, $this->today); // pagi Kasir A, siang ganti Kasir B
        $this->pindah($this->key($this->a), $this->key($this->b))->assertSessionHasNoErrors();

        $b = $this->laci()[$this->key($this->b)];
        $this->assertEquals(190000, $b['p']['penjualan']);
        $this->assertSame(2, $b['p']['jumlah']);
        $this->assertEquals(390000, $b['perkiraan']);
    }

    public function test_batal_dan_pindah_balik(): void
    {
        $this->pindah($this->key($this->a), $this->key($this->b))->assertSessionHasNoErrors();
        // Pindah balik B -> A: yang berlaku hanya B -> A.
        $this->pindah($this->key($this->b), $this->key($this->a))->assertSessionHasNoErrors();
        $this->assertSame([$this->key($this->b) => $this->key($this->a)], TutupKasir::petaLaci($this->today));
        $this->assertEquals(350000, $this->laci()[$this->key($this->a)]['perkiraan']);

        $move = CashDrawerMove::firstOrFail();
        $this->actingAs($this->owner, 'admin')->post('/admin/cash-closing/move-drawer/' . $move->id . '/cancel')
            ->assertSessionHasNoErrors();
        $this->assertSame([], TutupKasir::petaLaci($this->today));
        $this->assertCount(2, $this->laci());
    }

    public function test_hanya_superadmin_dan_tujuan_harus_dikenal(): void
    {
        $this->pindah($this->key($this->a), $this->key($this->b), $this->admin('admin'))->assertForbidden();
        $this->pindah($this->key($this->a), 'cashier:999999')->assertSessionHasErrors('pindah_laci');
        $this->pindah('cashier:999999', $this->key($this->b))->assertSessionHasErrors('pindah_laci');
        $this->assertSame(0, CashDrawerMove::count());

        $this->actingAs($this->admin('admin'), 'admin')->get('/admin/transaction/resumeTotal/' . $this->today . '/' . $this->today)
            ->assertOk()->assertDontSee('pindah ke');
    }
}
