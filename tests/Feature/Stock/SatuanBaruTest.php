<?php

namespace Tests\Feature\Stock;

use App\Models\Good;
use App\Models\GoodLoading;
use App\Services\HargaToko;
use App\Services\SemuaToko;
use App\Services\TokoAktif;
use Illuminate\Support\Facades\DB;

/**
 * Satuan barang dari halaman Tambah Loading:
 *  - Tambah Barang Baru mengisi beberapa satuan sekaligus (100 g, 1 kg, bal);
 *  - "+ satuan" di tabel: baris dengan satuan yang belum dipunyai barang itu.
 * Satuan berlaku di semua toko; harga beli tiap satuan = harga dasar toko itu x isi.
 */
class SatuanBaruTest extends StockTestCase
{
    use TabelTutupKasir;

    private int $g100;
    private int $kg;
    private int $bal;
    private int $pcs;

    protected function setUp(): void
    {
        $this->siapkanTabelTutupKasir();
        parent::setUp();
        TokoAktif::reset();
        SemuaToko::lupakan();
        HargaToko::lupakan();

        $this->g100 = $this->unit('GR100', '100 Gram', '0.1', 'kg');
        $this->kg   = $this->unit('KG1', '1 Kg', '1', 'kg');
        $this->bal  = $this->unit('KG25', '25 Kg', '25', 'KG');
        $this->pcs  = $this->unit('PCS', 'pcs', '1', 'pcs');
        DB::table('brands')->insertOrIgnore(['id' => 1, 'name' => 'Tanpa merek']);
    }

    protected function tearDown(): void
    {
        TokoAktif::reset();
        SemuaToko::lupakan();
        parent::tearDown();
    }

    private function unit(string $code, string $name, string $qty, string $base): int
    {
        return DB::table('units')->where('code', $code)->value('id')
            ?? DB::table('units')->insertGetId(['code' => $code, 'name' => $name, 'quantity' => $qty, 'base' => $base]);
    }

    private function buat(array $units, int $toko = 1, string $nama = 'Kapulaga')
    {
        $r = $this->actingAs($this->admin('superadmin'), 'admin')->withSession([TokoAktif::SESSION => $toko])
            ->postJson('/admin/good/store', ['role' => 'admin', 'category_id' => 1, 'type_id' => null, 'code' => null,
                'name' => $nama, 'brand_id' => 1, 'units' => $units]);
        $this->app['auth']->forgetGuards();
        TokoAktif::reset();

        return $r;
    }

    private function satuan(int $unit, string $beli, string $jual): array
    {
        return ['unit_id' => $unit, 'price' => $beli, 'selling_price' => $jual];
    }

    /** [unit_id => [beli, jual]] di toko itu. */
    private function harga(int $good, int $toko): array
    {
        $unit  = DB::table('good_units')->where('good_id', $good)->whereNull('deleted_at')->pluck('unit_id', 'id');
        $hasil = [];
        foreach (SemuaToko::harga([$good]) as $id => $perToko) {
            $hasil[(int) $unit[$id]] = [$perToko[$toko]['beli'], $perToko[$toko]['jual']];
        }
        ksort($hasil);

        return $hasil;
    }

    private function loading(int $good, array $baris, int $toko = 1)
    {
        $r = $this->actingAs($this->admin('superadmin'), 'admin')->withSession([TokoAktif::SESSION => $toko])
            ->post('/admin/good-loading/normal/store', [
                'distributor_name' => null, 'distributor_id' => 1, 'loading_date' => date('Y-m-d'), 'payment' => '1112',
                'checker' => 'test', 'note' => 'satuan baru', 'total_item_price' => '0',
                'names' => array_fill(0, count($baris), $good), 'name_temps' => array_fill(0, count($baris), 'Kapulaga'),
                'barcodes' => array_fill(0, count($baris), 'K1'), 'old_stocks' => array_fill(0, count($baris), 0),
                'exp_dates' => array_fill(0, count($baris), null),
                'units' => array_column($baris, 0), 'quantities' => array_column($baris, 1),
                'prices' => array_column($baris, 2), 'sell_prices' => array_column($baris, 3),
            ]);
        $this->app['auth']->forgetGuards();
        TokoAktif::reset();

        return $r;
    }

    public function test_barang_baru_beberapa_satuan_berlaku_di_semua_toko(): void
    {
        foreach ([1 => 'Kapulaga', 2 => 'Cengkeh'] as $toko => $nama) {
            $r = $this->buat([$this->satuan($this->g100, '12.000', '15.000'), $this->satuan($this->kg, '120.000', '140.000'),
                $this->satuan($this->bal, '3.000.000', '3.250.000')], $toko, $nama)->assertSuccessful();
            $good = (int) $r->json('good.id');

            $harap = [$this->g100 => [12000.0, 15000.0], $this->kg => [120000.0, 140000.0], $this->bal => [3000000.0, 3250000.0]];
            $this->assertEquals($harap, $this->harga($good, 1));
            $this->assertEquals($harap, $this->harga($good, 2));
            $this->assertSame($this->kg, (int) Good::find($good)->base_unit()->unit_id);
            $this->assertSame((string) $good, (string) DB::table('goods')->where('id', $good)->value('code'));
            $this->assertSame(3, DB::table('good_prices')->where('reason', 'Harga pertama')->where('store_id', $toko)->count());
        }
    }

    public function test_barang_baru_ditolak_kalau_satuannya_salah(): void
    {
        $kasus = [
            'harga beli tidak cocok' => [$this->satuan($this->g100, '20.000', '25.000'), $this->satuan($this->kg, '120.000', '140.000')],
            'satuan kembar'          => [$this->satuan($this->kg, '120.000', '140.000'), $this->satuan($this->kg, '120.000', '140.000')],
            'campur kg dan pcs'      => [$this->satuan($this->kg, '120.000', '140.000'), $this->satuan($this->pcs, '120.000', '140.000')],
            'jual di bawah beli'     => [$this->satuan($this->g100, '12.000', '11.000'), $this->satuan($this->kg, '120.000', '140.000')],
            'satuan kosong'          => [$this->satuan($this->kg, '120.000', '140.000'), ['unit_id' => '', 'price' => '1', 'selling_price' => '2']],
        ];
        foreach ($kasus as $nama => $units) {
            $this->assertSame(422, $this->buat($units)->status(), $nama);
        }
        $this->assertSame(0, DB::table('goods')->where('name', 'Kapulaga')->count());
    }

    public function test_satuan_baru_di_loading_dibuat_untuk_semua_toko_dengan_harga_dasar_toko_itu(): void
    {
        $good = (int) $this->buat([$this->satuan($this->bal, '3.000.000', '3.250.000')])->json('good.id');
        $gu   = (int) DB::table('good_units')->where('good_id', $good)->value('id');
        // Toko 2 punya harga beli sendiri: 2.500.000 per bal = 100.000 per kg
        DB::table('good_unit_prices')->updateOrInsert(['store_id' => 2, 'good_unit_id' => $gu], ['buy_price' => 2500000, 'selling_price' => 3000000]);

        // 1 bal datang, sekalian menambah 1 Kg (jumlah 0)
        $this->loading($good, [[$this->bal, 1, '3.000.000', '3.250.000'], [$this->kg, 0, '120.000', '140.000']])
             ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEquals([$this->kg => [120000.0, 140000.0], $this->bal => [3000000.0, 3250000.0]], $this->harga($good, 1));
        $this->assertEquals([$this->kg => [100000.0, 140000.0], $this->bal => [2500000.0, 3000000.0]], $this->harga($good, 2));
        $this->assertSame($this->kg, (int) Good::find($good)->base_unit()->unit_id);
        $this->assertEquals(25, $this->stock($good));
        $this->assertSame(0, DB::table('journals')->where('name', 'like', '%kenaikan harga%')->orWhere('name', 'like', '%penyusutan harga%')->count());
    }

    public function test_satuan_baru_dari_toko_2_tidak_mengubah_harga_dasar_toko_1(): void
    {
        $good = (int) $this->buat([$this->satuan($this->kg, '120.000', '140.000')])->json('good.id');
        $gu   = (int) DB::table('good_units')->where('good_id', $good)->value('id');
        DB::table('good_unit_prices')->updateOrInsert(['store_id' => 2, 'good_unit_id' => $gu], ['buy_price' => 100000, 'selling_price' => 130000]);

        $this->loading($good, [[$this->kg, 2, '100.000', '130.000'], [$this->g100, 5, '10.000', '14.000']], 2)
             ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEquals([$this->g100 => [12000.0, 14000.0], $this->kg => [120000.0, 140000.0]], $this->harga($good, 1));
        $this->assertEquals([$this->g100 => [10000.0, 14000.0], $this->kg => [100000.0, 130000.0]], $this->harga($good, 2));
        $this->assertEquals(2.5, $this->stock($good, 2));
        $this->assertEquals(0, $this->stock($good, 1));
    }

    public function test_satuan_baru_beda_jenis_ditolak(): void
    {
        $good = (int) $this->buat([$this->satuan($this->kg, '120.000', '140.000')])->json('good.id');

        $this->loading($good, [[$this->kg, 1, '120.000', '140.000'], [$this->pcs, 1, '120.000', '140.000']])->assertSessionHasErrors('units');
        $this->assertSame(0, GoodLoading::count());
        $this->assertSame(1, DB::table('good_units')->where('good_id', $good)->count());
    }

    public function test_form_loading_satuan_hanya_tampilan(): void
    {
        $html = $this->actingAs($this->admin('superadmin'), 'admin')->get('/admin/good-loading/normal/createnew')->assertOk()->getContent();

        $this->assertStringContainsString('<input type="hidden" name="units[]" id="unit-1">', $html);
        $this->assertDoesNotMatchRegularExpression('/<select[^>]*name="units\[\]"/', $html);
        $this->assertStringContainsString('id="ng-units"', $html);
        $this->assertStringContainsString('berlaku untuk semua toko', $html);
    }
}
