<?php

namespace Tests\Feature\Stock;

use App\Models\GoodLoading;
use App\Models\GoodLoadingDetail;
use App\Models\Journal;
use Illuminate\Support\Facades\DB;

/**
 * Potongan nota: potongan di bawah total nota, bukan per barang. Harga beli
 * barang tetap seperti di nota; total yang dibayar = jumlah barang - potongan,
 * selisihnya masuk jurnal good_loading_rounding ke 6101 Pendapatan Lain-lain.
 */
class GoodLoadingPotonganTest extends StockTestCase
{
    use TabelTutupKasir;

    protected function setUp(): void
    {
        $this->siapkanTabelTutupKasir(); // kolom good_loadings.discount & cash_drawer
        parent::setUp();
        GoodLoading::lupakanKolomLaci();
    }

    /** $rows: [good_id, good_unit_id, qty, buy, sell] */
    private function form(array $rows, string $total, string $discount, string $payment): array
    {
        $f = ['distributor_name' => null, 'distributor_id' => 1, 'loading_date' => date('Y-m-d'), 'payment' => $payment,
              'checker' => 'test', 'note' => 'uji potongan', 'total_item_price' => $total, 'discount' => $discount,
              'cash_drawer' => 'cashier:' . $this->cashier()->id];
        foreach ($rows as [$good, $unit, $qty, $buy, $sell]) {
            $f['names'][] = $good;
            $f['name_temps'][] = DB::table('goods')->where('id', $good)->value('name');
            $f['barcodes'][] = DB::table('goods')->where('id', $good)->value('code');
            $f['units'][] = DB::table('good_units')->where('id', $unit)->value('unit_id');
            $f['quantities'][] = $qty;
            $f['prices'][] = $buy;
            $f['sell_prices'][] = $sell;
            $f['old_stocks'][] = 0;
            $f['exp_dates'][] = null;
        }

        return $f;
    }

    private function jurnal(GoodLoading $loading, string $type): ?Journal
    {
        return Journal::where('type', $type)->where('type_id', $loading->id)->first();
    }

    public function test_potongan_nota_mengurangi_total_tanpa_mengubah_harga_beli(): void
    {
        [$sabun, $sabunPcs] = $this->makeGood('Sabun', 10000, 12000);
        $this->load($sabunPcs, 1, 10000); // store membandingkan dengan loading terakhir

        $this->actingAs($this->admin('supervisor'), 'admin')
             ->post('/admin/good-loading/normal/store', $this->form([[$sabun, $sabunPcs, '2', '10.000', '12.000']], '20.000', '5.000', '1112'))
             ->assertRedirect()->assertSessionHasNoErrors();

        $loading = GoodLoading::latest('id')->first();
        $this->assertEquals(15000, (float) $loading->total_item_price);
        $this->assertEquals(5000, $loading->potonganNota());
        $this->assertEquals(10000, (float) GoodLoadingDetail::where('good_loading_id', $loading->id)->value('price'));
        $this->assertEquals(10000, (float) DB::table('good_units')->where('id', $sabunPcs)->value('buy_price'));

        $utama = $this->jurnal($loading, 'good_loading');
        $this->assertEquals(20000, (float) $utama->debit); // persediaan senilai barang
        $this->assertSame($this->acc['1112'], (int) $utama->credit_account_id);

        $potongan = $this->jurnal($loading, 'good_loading_rounding');
        $this->assertSame('Potongan nota loading ID ' . $loading->id, $potongan->name);
        $this->assertEquals(5000, (float) $potongan->debit);
        $this->assertSame($this->acc['1112'], (int) $potongan->debit_account_id);
        $this->assertSame($this->acc['6101'], (int) $potongan->credit_account_id);
    }

    public function test_potongan_nota_tunai_tetap_dibulatkan(): void
    {
        [$teh, $tehPcs] = $this->makeGood('Teh', 10000, 12000);
        $this->load($tehPcs, 1, 10000);

        $this->actingAs($this->admin('supervisor'), 'admin')
             ->post('/admin/good-loading/normal/store', $this->form([[$teh, $tehPcs, '2', '10.000', '12.000']], '20.000', '1.300', '1111'))
             ->assertRedirect()->assertSessionHasNoErrors();

        $loading = GoodLoading::latest('id')->first();
        $this->assertEquals(19000, (float) $loading->total_item_price); // 18.700 dibulatkan ke 19.000
        $jurnal = $this->jurnal($loading, 'good_loading_rounding');
        $this->assertSame('Potongan nota & selisih pembulatan loading ID ' . $loading->id, $jurnal->name);
        $this->assertEquals(1000, (float) $jurnal->debit); // 20.000 barang, dibayar 19.000
        $this->assertSame($this->acc['6101'], (int) $jurnal->credit_account_id);
    }

    public function test_potongan_tidak_boleh_sebesar_total_barang(): void
    {
        [$gula, $gulaPcs] = $this->makeGood('Gula', 10000, 12000);
        $this->load($gulaPcs, 1, 10000);
        $sebelum = GoodLoading::count();

        $this->actingAs($this->admin('supervisor'), 'admin')
             ->post('/admin/good-loading/normal/store', $this->form([[$gula, $gulaPcs, '1', '10.000', '12.000']], '10.000', '10.000', '1112'))
             ->assertSessionHasErrors('discount');

        $this->assertSame($sebelum, GoodLoading::count());
    }

    public function test_ubah_loading_mengganti_potongan(): void
    {
        [$kopi, $kopiPcs] = $this->makeGood('Kopi', 10000, 12000);
        $this->load($kopiPcs, 1, 10000);
        $admin = $this->admin('supervisor');
        $this->actingAs($admin, 'admin')
             ->post('/admin/good-loading/normal/store', $this->form([[$kopi, $kopiPcs, '2', '10.000', '12.000']], '20.000', '5.000', '1112'))
             ->assertRedirect();
        $loading = GoodLoading::latest('id')->first();
        $detail = GoodLoadingDetail::where('good_loading_id', $loading->id)->first();

        $this->bolehEditHapus();
        $this->actingAs($admin, 'admin')
             ->put('/admin/good-loading/' . $loading->id . '/edit', [
                 'distributor_id' => 1, 'loading_date' => date('Y-m-d'), 'payment' => '1112', 'checker' => 'test', 'note' => 'uji potongan',
                 'change' => '', 'ids' => [$detail->id], 'name_temps' => ['Kopi'], 'barcodes' => ['T-Kopi'],
                 'quantities' => ['2'], 'prices' => ['10.000'], 'sell_prices' => ['12.000'],
                 'total_item_price' => '20.000', 'discount' => '2.000',
             ])
             ->assertRedirect()->assertSessionHasNoErrors();

        $loading->refresh();
        $this->assertEquals(18000, (float) $loading->total_item_price);
        $this->assertEquals(2000, $loading->potonganNota());
        $this->assertEquals(2000, (float) $this->jurnal($loading, 'good_loading_rounding')->debit);

        // potongan dihapus: jurnal selisihnya ikut hilang
        $this->actingAs($admin, 'admin')
             ->put('/admin/good-loading/' . $loading->id . '/edit', [
                 'distributor_id' => 1, 'loading_date' => date('Y-m-d'), 'payment' => '1112', 'checker' => 'test', 'note' => 'uji potongan',
                 'change' => '', 'ids' => [$detail->id], 'name_temps' => ['Kopi'], 'barcodes' => ['T-Kopi'],
                 'quantities' => ['2'], 'prices' => ['10.000'], 'sell_prices' => ['12.000'],
                 'total_item_price' => '20.000', 'discount' => '',
             ])
             ->assertRedirect()->assertSessionHasNoErrors();

        $loading->refresh();
        $this->assertEquals(20000, (float) $loading->total_item_price);
        $this->assertNull($this->jurnal($loading, 'good_loading_rounding'));
    }
}
