<?php

namespace Tests\Feature\Stock;

use App\Models\GoodMovementRepository;
use App\Services\TokoAktif;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Multi-toko tahap 3c: obral per toko. Status obral di good_stocks toko itu,
 * harga normal selama obral di good_unit_prices toko itu; kolom obral di
 * goods/good_units tetap cache toko 1. Discontinue tetap untuk semua toko.
 */
class MultiTokoObralTest extends StockTestCase
{
    use TabelObralMusim;
    use TabelSidakObral;

    protected function setUp(): void
    {
        $this->siapkanTabelObralMusim();
        $this->siapkanTabelSidakObral();
        parent::setUp();
        TokoAktif::reset();
    }

    protected function tearDown(): void
    {
        TokoAktif::reset();
        parent::tearDown();
    }

    /** Barang lama dengan stok tercatat per toko: [toko => stok]. */
    private function good(string $name, array $stok, int $boxQty = 0): array
    {
        [$good, $pcs, $box] = $this->makeGood($name, 1000, 1500, $boxQty);
        foreach ($stok as $toko => $jumlah) {
            $this->aturStokTercatat($good, ['last_stock' => $jumlah, 'last_loading' => Carbon::now()->subDays(200)->toDateString()], $toko);
        }

        return [$good, $pcs, $box];
    }

    private function stokToko(int $toko, int $good): object
    {
        return DB::table('good_stocks')->where('store_id', $toko)->where('good_id', $good)->first();
    }

    private function harga(int $toko, int $gu): ?object
    {
        return DB::table('good_unit_prices')->where('store_id', $toko)->where('good_unit_id', $gu)->first();
    }

    public function test_obral_dan_harga_obral_toko_2_tidak_menyentuh_ntn(): void
    {
        $owner = $this->admin('superadmin');
        [$good, $pcs, $box] = $this->good('Biskuit Lama', [1 => 8, 2 => 6], 10);
        $toko2 = fn () => $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 2]);

        $toko2()->post('/admin/reports/movement/obral', [
            'ids' => [$good], 'reason' => 'Dead stock JG', 'prices' => [$pcs => 1200, $box => 12000],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(1, (int) $this->stokToko(2, $good)->is_clearance);
        $this->assertEquals(6, $this->stokToko(2, $good)->clearance_stock);
        $this->assertSame($owner->id, (int) $this->stokToko(2, $good)->clearance_by);
        $this->assertSame(0, (int) $this->stokToko(1, $good)->is_clearance);
        $this->assertSame(0, (int) DB::table('goods')->where('id', $good)->value('is_clearance'));

        $this->assertEquals(1200, $this->harga(2, $pcs)->selling_price);
        $this->assertEquals(1500, $this->harga(2, $pcs)->clearance_normal_price);
        $this->assertEquals(12000, $this->harga(2, $box)->selling_price);
        $this->assertEquals(1500, DB::table('good_units')->where('id', $pcs)->value('selling_price'));
        $this->assertNull(DB::table('good_units')->where('id', $pcs)->value('clearance_normal_price'));
        $this->assertSame([2, 2], DB::table('good_prices')->where('reason', 'Obral: Dead stock JG')->pluck('store_id')->map(fn ($v) => (int) $v)->all());

        $repo = new GoodMovementRepository();
        $this->assertSame(0, TokoAktif::pakai(1, fn () => $repo->countClearance()));
        $this->assertSame(1, TokoAktif::pakai(2, fn () => $repo->countClearance()));
        $this->assertTrue(TokoAktif::pakai(2, fn () => $repo->clearanceGoods([$good])[0]['is_obral']));
        $this->assertFalse(TokoAktif::pakai(1, fn () => $repo->clearanceGoods([$good])[0]['is_obral']));

        // Data jendela obral / teks WA per toko.
        $toko2()->getJson('/admin/reports/movement/obral/barang?ids[]=' . $good)->assertOk()
            ->assertJsonPath('goods.0.units.0.normal_price', 1500)->assertJsonPath('goods.0.units.0.selling_price', 1200);
        $this->actingAs($owner, 'admin')->withSession([TokoAktif::SESSION => 1])
            ->getJson('/admin/reports/movement/obral/barang?ids[]=' . $good)->assertOk()
            ->assertJsonPath('goods.0.units.0.normal_price', null)->assertJsonPath('goods.0.units.0.selling_price', 1500);

        // Perputaran toko 2: status obral dari good_stocks toko 2.
        $data = TokoAktif::pakai(2, fn () => $repo->getMovementData(Carbon::now()->subDays(90)->toDateString(), Carbon::now()->toDateString(), null, 'all'));
        $this->assertSame('obral', $data['goods']->firstWhere('good_id', $good)->status);
        $data = TokoAktif::pakai(1, fn () => $repo->getMovementData(Carbon::now()->subDays(90)->toDateString(), Carbon::now()->toDateString(), null, 'all'));
        $this->assertNotSame('obral', $data['goods']->firstWhere('good_id', $good)->status);

        // Batal obral di toko 2: harga toko 2 kembali normal.
        $toko2()->post('/admin/reports/movement/' . $good . '/batal-obral')->assertRedirect();
        $this->assertEquals(1500, $this->harga(2, $pcs)->selling_price);
        $this->assertNull($this->harga(2, $pcs)->clearance_normal_price);
        $this->assertSame(0, (int) $this->stokToko(2, $good)->is_clearance);
        $this->assertNull($this->stokToko(2, $good)->clearance_at);
    }

    public function test_obral_toko_1_tetap_mengisi_kolom_goods(): void
    {
        [$good] = $this->good('Permen', [1 => 5]);
        $repo = new GoodMovementRepository();

        $this->assertSame(1, $repo->markClearance([$good], 'Habiskan', 1));
        $this->assertSame(1, (int) $this->stokToko(1, $good)->is_clearance);
        $this->assertSame(1, (int) DB::table('goods')->where('id', $good)->value('is_clearance'));
        $this->assertEquals(5, DB::table('goods')->where('id', $good)->value('clearance_stock'));

        $this->assertTrue($repo->cancelClearance($good, 1));
        $this->assertSame(0, (int) DB::table('goods')->where('id', $good)->value('is_clearance'));
        $this->assertNull(DB::table('goods')->where('id', $good)->value('clearance_at'));
    }

    public function test_habis_obral_di_satu_toko_menunggu_stok_toko_lain_habis(): void
    {
        [$good, $pcs] = $this->good('Sirup', [1 => 5, 2 => 3]);
        $repo = new GoodMovementRepository();
        $admin = $this->admin('superadmin');

        TokoAktif::pakai(2, function () use ($repo, $good, $pcs, $admin) {
            $this->assertSame(1, $repo->markClearance([$good], 'Kedaluwarsa dekat', $admin->id));
            $this->assertSame(1, $repo->applyClearancePrices([$good], [$pcs => 1200], 'Kedaluwarsa dekat', $admin->id));
        });

        // Toko 2 habis, NTN masih punya stok: belum di-discontinue, obral toko 2 tetap tercatat.
        $this->aturStokTercatat($good, ['last_stock' => 0], 2);
        $this->assertSame(0, TokoAktif::pakai(2, fn () => $repo->finishSoldOutClearance()));
        $this->assertSame(0, (int) DB::table('goods')->where('id', $good)->value('is_discontinued'));
        $this->assertSame(1, (int) $this->stokToko(2, $good)->is_clearance);

        // Stok NTN juga habis: discontinue, harga toko 2 kembali normal.
        $this->aturStokTercatat($good, ['last_stock' => 0], 1);
        $this->assertSame(1, TokoAktif::pakai(2, fn () => $repo->finishSoldOutClearance()));
        $g = DB::table('goods')->find($good);
        $this->assertSame(1, (int) $g->is_discontinued);
        $this->assertStringStartsWith('Habis obral', $g->discontinued_reason);
        $this->assertStringContainsString('Kedaluwarsa dekat', $g->discontinued_reason);
        $this->assertSame($admin->id, (int) $g->discontinued_by);
        $this->assertSame(0, (int) $this->stokToko(2, $good)->is_clearance);
        $this->assertNotNull($this->stokToko(2, $good)->clearance_at); // riwayat obral disimpan
        $this->assertEquals(1500, $this->harga(2, $pcs)->selling_price);
        $this->assertNull($this->harga(2, $pcs)->clearance_normal_price);
        $this->assertSame(2, (int) DB::table('good_prices')->where('good_unit_id', $pcs)
            ->where('reason', 'like', 'Obral selesai (stok habis)%')->value('store_id'));
    }

    public function test_discontinue_mengakhiri_obral_di_semua_toko(): void
    {
        [$good, $pcs] = $this->good('Kecap', [1 => 4, 2 => 4]);
        $repo = new GoodMovementRepository();

        $repo->markClearance([$good], 'Obral NTN', 1);
        $repo->applyClearancePrices([$good], [$pcs => 1100], 'Obral NTN', 1);
        TokoAktif::pakai(2, function () use ($repo, $good, $pcs) {
            $repo->markClearance([$good], 'Obral JG', 1);
            $repo->applyClearancePrices([$good], [$pcs => 1200], 'Obral JG', 1);
        });
        $this->assertEquals(1100, DB::table('good_units')->where('id', $pcs)->value('selling_price'));
        $this->assertEquals(1200, $this->harga(2, $pcs)->selling_price);

        $this->assertTrue($repo->markDiscontinued($good, 'Tidak dijual lagi', 1));

        $this->assertSame(1, (int) DB::table('goods')->where('id', $good)->value('is_discontinued'));
        $this->assertSame(0, (int) DB::table('goods')->where('id', $good)->value('is_clearance'));
        $this->assertSame(0, (int) $this->stokToko(1, $good)->is_clearance);
        $this->assertSame(0, (int) $this->stokToko(2, $good)->is_clearance);
        $this->assertEquals(1500, DB::table('good_units')->where('id', $pcs)->value('selling_price'));
        $this->assertEquals(1500, $this->harga(2, $pcs)->selling_price);
        $this->assertNull($this->harga(2, $pcs)->clearance_normal_price);
    }
}
