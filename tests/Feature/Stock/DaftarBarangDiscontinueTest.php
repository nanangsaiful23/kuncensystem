<?php

namespace Tests\Feature\Stock;

use App\Services\PencarianBarang;
use Illuminate\Support\Facades\DB;

/**
 * Barang discontinue tetap bisa dicari di Daftar Barang, tetapi diberi label
 * dan selalu di bawah barang aktif. Halaman Cari Barang tidak menampilkannya.
 */
class DaftarBarangDiscontinueTest extends StockTestCase
{
    use TabelTutupKasir;

    protected function setUp(): void
    {
        $this->siapkanTabelTutupKasir();
        parent::setUp();
    }

    /** Dua barang aktif dan satu discontinue yang namanya paling awal menurut abjad. */
    private function kerokan(): array
    {
        [$degan]  = $this->makeGood('Kerokan degan');
        [$bulat]  = $this->makeGood('Kerokan bulat');
        [$blewah] = $this->makeGood('Kerokan cepat');
        DB::table('goods')->where('id', $bulat)->update(['is_discontinued' => 1]);

        return [$blewah, $degan, $bulat];
    }

    public function test_hasil_cari_daftar_barang_menaruh_discontinue_paling_bawah(): void
    {
        [$blewah, $degan, $bulat] = $this->kerokan();

        $barang = $this->actingAs($this->admin('superadmin'), 'admin')
            ->getJson('/admin/good/searchByKeyword/kerokan')->assertOk()->json('goods');

        $this->assertSame([$blewah, $degan, $bulat], array_column($barang, 'id'));
        // Dipakai tampilan untuk memberi label.
        $this->assertSame([0, 0, 1], array_map('intval', array_column($barang, 'is_discontinued')));
    }

    public function test_discontinue_tidak_menggeser_barang_aktif_dari_batas_hasil(): void
    {
        [$blewah, $degan] = $this->kerokan();

        $hasil = app(PencarianBarang::class)->cari('kerokan', 2, true, true)['barang'];

        $this->assertSame([$blewah, $degan], array_column($hasil, 'id'));
    }

    public function test_barcode_persis_tetap_paling_atas_walau_discontinue(): void
    {
        [, , $bulat] = $this->kerokan();
        DB::table('goods')->where('id', $bulat)->update(['code' => '8991']);
        [$lain] = $this->makeGood('Sabun');
        DB::table('goods')->where('id', $lain)->update(['code' => '89912']); // ikut cocok sebagai potongan barcode

        $hasil = app(PencarianBarang::class)->cari('8991', 10, true, true)['barang'];

        $this->assertSame([$bulat, $lain], array_column($hasil, 'id'));
    }

    public function test_halaman_cari_barang_tidak_menampilkan_discontinue(): void
    {
        $this->kerokan();

        $this->get('/search/kerokan')->assertOk()
            ->assertSee('Kerokan degan')
            ->assertDontSee('Kerokan bulat');
    }

    public function test_daftar_barang_memberi_label_dengan_dan_tanpa_filter(): void
    {
        $this->kerokan();
        $owner = $this->admin('superadmin');

        foreach (['all', '1'] as $kategori) {
            $html = $this->actingAs($owner, 'admin')
                ->get("/admin/good/$kategori/all/all/goods.id/desc/20")->assertOk()->getContent();

            // Kartu dari server saja (sebelum skrip hasil cari).
            $kartu = explode('<div class="product-card">', explode('function ajaxFunction', $html)[0]);
            array_shift($kartu);
            $this->assertCount(3, $kartu, "kategori $kategori");
            foreach ($kartu as $k) {
                $this->assertSame(str_contains($k, 'Kerokan bulat'), str_contains($k, 'category-badge discontinue'), "kategori $kategori");
            }
        }
    }
}
