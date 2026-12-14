<?php

namespace Tests\Feature\Stock;

use App\Models\GoodMovementRepository;
use App\Services\CatatanStokBulanan;
use App\Services\EfisiensiBelanja;
use App\Services\StockService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Laporan Efisiensi Belanja: catatan stok akhir bulan yang dihitung mundur
 * dari riwayat, penilaian belanja dari status awal bulan, dan "sudah laku"
 * dengan cara FIFO.
 *
 * Skenario (hari ini 15 Nov 2026):
 *   Laris : loading 40 pcs (1 Agu), terjual 1 pcs x 35 (24 Agu - 31 Okt) → akhir Okt
 *           Fast Moving, stok 5. November: beli 30 pcs (5 Nov), loading sistem 3 pcs
 *           (stock opname, bukan belanja), terjual 12 pcs, harga beli naik 1000 → 1200.
 *   Mati  : loading 50 pcs (1 Mar), terjual sekali (1 Apr) → akhir Okt Dead Stock,
 *           stok 49. November: beli lagi 10 pcs → boros.
 *   Baru  : barang baru dibuat 2 Nov, beli 20 pcs @500 → perlu dipantau.
 */
class EfisiensiBelanjaTest extends StockTestCase
{
    use TabelCatatanStok;

    private int $laris;
    private int $larisUnit;
    private int $mati;
    private int $matiUnit;
    private int $baru;

    protected function setUp(): void
    {
        $this->siapkanTabelCatatanStok();

        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-15 10:00:00'));
        $this->skenario();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function skenario(): void
    {
        [$this->laris, $this->larisUnit] = $this->makeGood('Laris');
        [$this->mati, $this->matiUnit]   = $this->makeGood('Mati');
        [$this->baru, $baruUnit]         = $this->makeGood('Baru', 500, 800);
        DB::table('goods')->whereIn('id', [$this->laris, $this->mati])->update(['created_at' => '2026-01-01 08:00:00']);
        DB::table('goods')->where('id', $this->baru)->update(['created_at' => '2026-11-02 08:00:00']);

        $this->loading($this->larisUnit, 40, 1000, '2026-08-01');
        for ($i = 0; $i < 35; $i++) {
            $this->jual($this->larisUnit, 1, Carbon::parse('2026-08-24 12:00:00')->addDays($i * 2));
        }
        $this->loading($this->larisUnit, 30, 1000, '2026-11-05', '2101');
        $this->loading($this->larisUnit, 3, 1000, '2026-11-07', 'by system', 'so');
        for ($i = 0; $i < 12; $i++) {
            $this->jual($this->larisUnit, 1, Carbon::parse('2026-11-06 12:00:00')->addDays($i % 8));
        }
        // Harga beli naik sesudah akhir Oktober.
        DB::table('good_prices')->insert(['store_id' => 1, 'role' => 'admin', 'role_id' => 1, 'good_unit_id' => $this->larisUnit,
            'old_buy_price' => '1000.00', 'recent_buy_price' => '1200', 'old_price' => '1500', 'recent_price' => '1500',
            'created_at' => '2026-11-03 09:00:00', 'updated_at' => '2026-11-03 09:00:00']);
        DB::table('good_units')->where('id', $this->larisUnit)->update(['buy_price' => 1200]);

        $this->loading($this->matiUnit, 50, 1000, '2026-03-01');
        $this->jual($this->matiUnit, 1, Carbon::parse('2026-04-01 12:00:00'));
        $this->loading($this->matiUnit, 10, 1000, '2026-11-03', '2101');

        $this->loading($baruUnit, 20, 500, '2026-11-02');

        foreach ([$this->laris, $this->mati, $this->baru] as $g) {
            StockService::sync($g);
        }
        foreach ([$this->laris, $this->mati] as $id) {
            $this->aturStokTercatat($id, ['last_loading' => '2026-11-05']);
        }
    }

    private function loading(int $goodUnitId, float $qty, float $price, string $tanggal, string $bayar = '1111', string $checker = 'test'): void
    {
        $id = DB::table('good_loadings')->insertGetId(['store_id' => 1, 
            'role' => 'admin', 'role_id' => 1, 'checker' => $checker, 'loading_date' => $tanggal, 'distributor_id' => 1,
            'total_item_price' => $qty * $price, 'payment' => $bayar, 'type' => 'normal',
            'created_at' => $tanggal . ' 08:00:00', 'updated_at' => $tanggal . ' 08:00:00',
        ]);
        DB::table('good_loading_details')->insert(['store_id' => 1, 
            'good_loading_id' => $id, 'good_unit_id' => $goodUnitId, 'last_stock' => 0, 'quantity' => $qty,
            'real_quantity' => $qty, 'price' => $price, 'selling_price' => $price * 1.5,
            'created_at' => $tanggal . ' 08:00:00', 'updated_at' => $tanggal . ' 08:00:00',
        ]);
    }

    private function jual(int $goodUnitId, float $qty, Carbon $at): void
    {
        $trx = DB::table('transactions')->insertGetId(['store_id' => 1, 
            'type' => 'normal', 'role' => 'admin', 'role_id' => 1, 'member_id' => 1,
            'total_item_price' => 1500 * $qty, 'total_sum_price' => 1500 * $qty, 'created_at' => $at, 'updated_at' => $at,
        ]);
        DB::table('transaction_details')->insert(['store_id' => 1, 
            'transaction_id' => $trx, 'good_unit_id' => $goodUnitId, 'quantity' => $qty, 'real_quantity' => $qty,
            'buy_price' => 1000, 'selling_price' => 1500, 'sum_price' => 1500 * $qty, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    public function test_kondisi_akhir_bulan_dihitung_mundur_dari_riwayat(): void
    {
        $okt = CatatanStokBulanan::kondisiPada(CatatanStokBulanan::akhirBulan('2026-10'));

        $this->assertSame('fast', $okt[$this->laris]['status']);
        $this->assertEqualsWithDelta(5, $okt[$this->laris]['stock'], 0.001, 'stok sekarang 26 dikurangi (33 masuk - 12 terjual) sesudah Oktober');
        $this->assertEqualsWithDelta(1000, $okt[$this->laris]['buy_price'], 0.001, 'harga sebelum naik');
        $this->assertEqualsWithDelta(5000, $okt[$this->laris]['value'], 0.001);

        $this->assertSame('dead', $okt[$this->mati]['status']);
        $this->assertEqualsWithDelta(49, $okt[$this->mati]['stock'], 0.001);
        $this->assertArrayNotHasKey($this->baru, $okt, 'barang yang dibuat sesudah Oktober belum ada');

        $kini = CatatanStokBulanan::kondisiPada();
        $this->assertEqualsWithDelta(26, $kini[$this->laris]['stock'], 0.001);
        $this->assertEqualsWithDelta(26 * 1200, $kini[$this->laris]['value'], 0.001);
    }

    public function test_kondisi_hari_ini_sama_dengan_perputaran_barang(): void
    {
        $kini = CatatanStokBulanan::kondisiPada();
        $movement = (new GoodMovementRepository())->getMovementData(
            Carbon::now()->subDays(90)->toDateString(), Carbon::now()->toDateString(), null, 'all'
        );

        foreach ($movement['goods'] as $g) {
            $this->assertSame($g->status, $kini[$g->good_id]['status'], 'status ' . $g->nama);
            $this->assertEqualsWithDelta($g->nilai_stok, $kini[$g->good_id]['value'], 0.01, 'nilai ' . $g->nama);
        }
    }

    public function test_belanja_dinilai_dari_status_awal_bulan_dan_laku_fifo(): void
    {
        CatatanStokBulanan::catat('2026-10');

        $data = EfisiensiBelanja::data('2026-11', CatatanStokBulanan::kondisiPada());
        $total = $data['detail']['total'];

        $this->assertTrue($data['berjalan']);
        $this->assertEqualsWithDelta(50000, $total['nilai'], 0.01, 'loading sistem (stock opname) bukan belanja');
        $this->assertEqualsWithDelta(30000, $total['tepat'], 0.01);
        $this->assertEqualsWithDelta(10000, $total['boros'], 0.01);
        $this->assertEqualsWithDelta(10000, $total['pantau'], 0.01);

        $item = collect($data['detail']['item'])->keyBy('good_id');
        $this->assertSame('fast', $item[$this->laris]['status_awal']);
        // FIFO: 12 terjual sejak awal November, 5 di antaranya stok lama → 7 dari 30 yang dibeli.
        $this->assertSame(23, $item[$this->laris]['laku_pct']);
        $this->assertSame('boros', $item[$this->mati]['kelompok']);
        $this->assertSame('belum_ada', $item[$this->baru]['status_awal']);
        $this->assertSame('pantau', $item[$this->baru]['kelompok']);
        $this->assertSame('boros', $data['detail']['item'][0]['kelompok'], 'boros di urutan pertama');

        $this->assertStringContainsString('Boros: Rp10.000 (20%)', $data['teksWa']);
    }

    public function test_fast_moving_yang_stoknya_masih_banyak_perlu_dipantau(): void
    {
        $awal = ['status' => 'fast', 'stock' => 100, 'avg_daily' => 1, 'value' => 0];
        $this->assertSame('pantau', EfisiensiBelanja::nilai($awal)[0]);
        $this->assertSame('tepat', EfisiensiBelanja::nilai(['stock' => 10] + $awal)[0]);
        $this->assertSame('boros', EfisiensiBelanja::nilai(['status' => 'slow'] + $awal)[0]);
        $this->assertSame('pantau', EfisiensiBelanja::nilai(['status' => 'slow', 'stock' => 10] + $awal)[0]);
        $this->assertSame('boros', EfisiensiBelanja::nilai(['status' => 'slow', 'avg_daily' => 0] + $awal)[0], 'stok ada tapi tidak laku');
        $this->assertSame('pantau', EfisiensiBelanja::nilai(['status' => 'slow', 'stock' => 1, 'avg_daily' => 0.011] + $awal)[0], 'stok 1 unit barang lambat');
    }

    public function test_halaman_menyiapkan_catatan_lalu_menampilkan_laporan(): void
    {
        $admin = $this->admin('superadmin');
        $periode = CatatanStokBulanan::periodeDibutuhkan();
        $this->assertSame(['2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10'], $periode);

        $this->actingAs($admin, 'admin')->get('/admin/reports/purchase-efficiency')
            ->assertOk()->assertSee('Menyiapkan catatan bulanan')->assertSee('Akhir Oktober 2026');

        $this->actingAs($admin, 'admin')->postJson('/admin/reports/purchase-efficiency/catat', ['period' => '2026-11'])
            ->assertStatus(422);

        foreach ($periode as $p) {
            $this->actingAs($admin, 'admin')->postJson('/admin/reports/purchase-efficiency/catat', ['period' => $p])
                ->assertOk()->assertJson(['ok' => true, 'period' => $p, 'is_estimate' => true]);
        }
        $this->assertSame([], CatatanStokBulanan::periodeBelumAda());

        $this->actingAs($admin, 'admin')->get('/admin/reports/purchase-efficiency?bulan=2026-11&segar=1')
            ->assertOk()->assertSee('Rincian belanja November 2026')->assertSee('Dead Stock saat dibeli')->assertSee('Mati');

        $this->actingAs($this->admin('admin'), 'admin')->get('/admin/reports/purchase-efficiency')->assertForbidden();
    }
}
