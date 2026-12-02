<?php

namespace Tests\Feature\Stock;

use App\Models\ReturItem;
use App\Services\TutupKasir;
use Illuminate\Support\Facades\DB;

/**
 * Menu Barang Retur (retur barang ke distributor):
 * - retur uang memilih kas tujuan (1111 + laci kasir, 1112, 1113); uang yang
 *   masuk laci ikut menambah perkiraan laci itu di Tutup Kasir.
 * - daftar "sudah diretur" menampilkan pengembalian beserta kas tujuannya.
 */
class ReturDistributorTest extends StockTestCase
{
    use TabelTutupKasir;

    private \App\Admin $owner;
    private \App\Cashier $kasir;
    private int $good;
    private int $pcs;

    protected function setUp(): void
    {
        $this->siapkanTabelTutupKasir();

        parent::setUp();
        ReturItem::lupakanKolomKas();
        \App\Models\Journal::lupakanKolomPembuat();
        \App\Models\GoodLoading::lupakanKolomLaci();

        $this->acc['1113'] = DB::table('accounts')->insertGetId(['code' => '1113', 'name' => 'Kas di Nanang', 'balance' => 0]);
        $this->owner = $this->admin('superadmin');
        $this->kasir = $this->cashier();
        DB::table('cashiers')->where('id', $this->kasir->id)->update(['name' => 'Kasir Retur']);

        [$this->good, $this->pcs] = $this->makeGood('Sabun', 5000, 6000);
        $this->load($this->pcs, 10, 5000);
        DB::table('goods')->where('id', $this->good)->update(['total_loading' => 10, 'last_stock' => 10]);
    }

    private function tambahRetur(int $qty): void
    {
        $this->actingAs($this->owner, 'admin')->post('/admin/retur/store', [
            'distributor_id' => 1, 'names' => [$this->good],
            'units' => [(int) DB::table('good_units')->where('id', $this->pcs)->value('unit_id')], 'quantities' => [$qty],
        ])->assertRedirect();
    }

    private function kembalikan(array $data)
    {
        return $this->actingAs($this->owner, 'admin')->put('/admin/retur/' . $this->pcs, $data + ['distributor_id' => 1]);
    }

    public function test_retur_uang_masuk_laci_kasir_dan_tampil_di_daftar_sudah_diretur(): void
    {
        $this->tambahRetur(3);
        $this->actingAs($this->owner, 'admin')->get('/admin/retur/all/null/20')
             ->assertOk()->assertSee('Uang masuk ke')->assertSee('Kasir Retur');

        $laci = 'cashier:' . $this->kasir->id;
        $this->kembalikan(['type' => 'uang', 'qty' => 2, 'cash_account' => '1111', 'cash_drawer' => $laci])
             ->assertRedirect('/admin/retur/all/uang/20')->assertSessionHasNoErrors();

        $kembali = ReturItem::whereNotNull('returned_date')->get();
        $this->assertCount(2, $kembali);
        $this->assertSame(['uang'], $kembali->pluck('returned_type')->unique()->values()->all());
        $this->assertSame([$laci], $kembali->pluck('cash_drawer')->unique()->values()->all());
        $this->assertSame(1, ReturItem::whereNull('returned_date')->count());

        $jurnal = DB::table('journals')->where('type', 'retur')->first();
        $this->assertEquals($this->acc['1111'], $jurnal->debit_account_id);
        $this->assertEquals($this->acc['1141'], $jurnal->credit_account_id);
        $this->assertEquals(10000, $jurnal->debit);
        $this->assertEquals($jurnal->id, $kembali->first()->journal_id);

        // Tutup Kasir: uang retur menambah perkiraan laci kasir itu.
        $p = TutupKasir::panduanPerKasir(date('Y-m-d'));
        $this->assertEquals(10000, $p[$laci]['retur']);
        $this->assertEquals(10000, $p[$laci]['total']);
        $cek = TutupKasir::cekJumlahLaci(date('Y-m-d'), [['key' => $laci, 'perkiraan' => 10000]], 10000);
        $this->assertSame([], array_values(array_filter($cek['luar'], fn ($l) => $l['jenis'] === 'retur')), 'jurnal retur tidak di luar laci');

        $this->actingAs($this->owner, 'admin')->get('/admin/retur/all/sudah/20')
             ->assertOk()
             ->assertSeeInOrder(['Distributor A', 'Sabun', '2', 'Uang', 'Rp10,000.00', '1111 Kas di Tangan', 'laci Kasir Retur'], false);
    }

    public function test_retur_uang_ke_bank_tanpa_laci_dan_validasi_jumlah(): void
    {
        $this->tambahRetur(2);

        $this->kembalikan(['type' => 'uang', 'qty' => 5, 'cash_account' => '1112'])->assertSessionHasErrors('qty');
        $this->kembalikan(['type' => 'uang', 'qty' => 1, 'cash_account' => '1111', 'cash_drawer' => ''])->assertSessionHasErrors('cash_drawer');
        $this->assertSame(0, DB::table('journals')->where('type', 'retur')->count());

        $this->kembalikan(['type' => 'uang', 'qty' => 2, 'cash_account' => '1112'])->assertSessionHasNoErrors();
        $jurnal = DB::table('journals')->where('type', 'retur')->first();
        $this->assertEquals($this->acc['1112'], $jurnal->debit_account_id);
        $this->assertNull(ReturItem::first()->cash_drawer);

        $this->actingAs($this->owner, 'admin')->get('/admin/retur/all/uang/20')
             ->assertOk()->assertSee('1112 Kas di Bank');
    }

    public function test_retur_barang_tampil_dengan_loading_penggantinya(): void
    {
        $this->tambahRetur(1);
        $this->kembalikan(['type' => 'barang', 'qty' => 1])->assertRedirect('/admin/retur/all/barang/20')->assertSessionHasNoErrors();

        $item = ReturItem::first();
        $this->assertSame('barang', $item->returned_type);
        $this->assertNotNull($item->good_loading_id);
        $this->assertEquals(1, DB::table('good_loadings')->where('id', $item->good_loading_id)->value('distributor_id'));

        $this->actingAs($this->owner, 'admin')->get('/admin/retur/all/sudah/all')
             ->assertOk()->assertSee('Loading barang pengganti #' . $item->good_loading_id);
    }
}
