<?php

namespace Tests\Feature\Stock;

use App\Models\Good;
use Illuminate\Support\Facades\DB;

/**
 * Pencarian barang lewat API chatbot (/api/chatbot/*) dan halaman CARI BARANG
 * (/search/{kata}) yang memakai PencarianBarang. Memakai database test MySQL
 * seperti tes stok lain; setiap tes di-rollback.
 */
class ChatbotPencarianTest extends StockTestCase
{
    private int $jerigen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->jerigen = DB::table('types')->insertGetId(['name' => 'Jerigen']);
    }

    /** Barang berjenis Jerigen dengan satu satuan pcs. */
    private function barangJerigen(string $nama, float $stok, array $kolom = []): int
    {
        [$id] = $this->makeGood($nama, 5000, 7500);
        $this->aturStokTercatat($id, ['type_id' => $this->jerigen, 'last_stock' => $stok] + $kolom);

        return $id;
    }

    public function test_cari_lewat_jenis_dan_satuan_ditulis_beda(): void
    {
        $lima = $this->barangJerigen('5 L', 0);
        $this->barangJerigen('25 L', 4);

        $res = $this->getJson('/api/chatbot/search?q=' . urlencode('jerigen 5 liter'))->assertOk();

        $barang = $res->json('barang');
        $this->assertCount(1, $barang);
        $this->assertSame($lima, $barang[0]['id']);
        $this->assertSame('tepat', $barang[0]['cocok']);
        $this->assertSame('Jerigen 5 L', $barang[0]['nama']);
        // Stok 0 tetap ditampilkan sebagai habis, bukan dianggap tidak ada.
        $this->assertSame('habis', $barang[0]['status_stok']);
        $this->assertEquals(7500, $barang[0]['harga_mulai']);
        $this->assertSame([], $res->json('kata_diabaikan'));
    }

    public function test_barang_discontinue_tidak_ditampilkan(): void
    {
        $aktif = $this->barangJerigen('20 L', 3);
        $mati  = $this->barangJerigen('30 L', 5, ['is_discontinued' => 1]);

        $ids = fn ($url) => array_column($this->getJson($url)->assertOk()->json('barang'), 'id');

        $this->assertSame([$aktif], $ids('/api/chatbot/search?q=jerigen'));
        $this->assertSame([$aktif], $ids('/api/chatbot/stock?q=jerigen'));
        $this->assertSame([$aktif], $ids('/api/chatbot/price?q=jerigen'));
        $this->getJson('/api/chatbot/detail/' . $mati)->assertNotFound();
    }

    public function test_salah_ketik_dan_tanya_stok_harga(): void
    {
        $id = $this->barangJerigen('20 L', 3);

        $stok = $this->getJson('/api/chatbot/stock?q=jeringen')->assertOk()->json('barang');
        $this->assertSame($id, $stok[0]['id']);
        $this->assertSame('mirip', $stok[0]['cocok']);
        $this->assertSame('tersedia', $stok[0]['status_stok']);
        $this->assertEquals(3, $stok[0]['stok']);

        $harga = $this->getJson('/api/chatbot/price?q=jerigen+20')->assertOk()->json('barang');
        $this->assertSame('Jerigen 20 L', $harga[0]['nama']);
        $this->assertEquals(7500, $harga[0]['satuan'][0]['harga']);
    }

    public function test_detail_lewat_barcode_angka_dan_nama(): void
    {
        $id = $this->barangJerigen('20 L', 3, ['code' => '8991002103436', 'last_loading' => '2026-11-20', 'last_transaction' => '2026-11-30']);

        $this->getJson('/api/chatbot/detail/8991002103436')->assertOk()
            ->assertJsonPath('barang.id', $id)
            ->assertJsonPath('barang.terakhir_restock', '20 Nov 2026')
            ->assertJsonPath('barang.terakhir_terjual', '30 Nov 2026');
        $this->getJson('/api/chatbot/detail/' . $id)->assertOk()->assertJsonPath('barang.id', $id);
        $this->getJson('/api/chatbot/detail/' . rawurlencode('jerigen 20'))->assertOk()->assertJsonPath('barang.id', $id);
    }

    public function test_barang_baru_langsung_bisa_dicari(): void
    {
        $this->barangJerigen('20 L', 3);
        // Indeks dibuat (dan disimpan di cache) oleh pencarian pertama.
        $this->assertSame([], $this->getJson('/api/chatbot/search?q=kemoceng')->json('barang'));

        $baru = Good::create(['category_id' => 1, 'name' => 'Kemoceng bulu ayam', 'code' => 'KMC-1', 'last_stock' => 2]);

        $this->assertSame([$baru->id], array_column($this->getJson('/api/chatbot/search?q=kemoceng')->json('barang'), 'id'));
    }

    public function test_halaman_cari_barang(): void
    {
        $this->barangJerigen('5 L', 0);
        $this->barangJerigen('25 L', 4);
        $this->barangJerigen('30 L', 5, ['is_discontinued' => 1]);

        $this->get('/search/' . rawurlencode('jerigen 5 liter'))->assertOk()
            ->assertSee('Jerigen 5 L')
            ->assertDontSee('Jerigen 25 L')
            ->assertDontSee('match-badge mirip', false);

        // Salah ketik: semua jerigen aktif tampil dengan label "Mirip"; yang discontinue tidak.
        $this->get('/search/jeringen')->assertOk()
            ->assertSeeInOrder(['Jerigen 25 L', 'Jerigen 5 L'])   // yang ada stoknya di atas
            ->assertSee('match-badge mirip', false)
            ->assertDontSee('Jerigen 30 L');

        $this->get('/search/' . rawurlencode('jerigen zzqx'))->assertOk()
            ->assertSee('kata tidak dikenal', false)
            ->assertSee('zzqx');

        $this->get('/search/zzqx')->assertOk()->assertSee('Produk tidak ditemukan');
    }

    public function test_kata_tidak_dikenal_dilaporkan(): void
    {
        $id = $this->barangJerigen('20 L', 3);

        $res = $this->getJson('/api/chatbot/search?q=' . urlencode('jerigen zzqx'))->assertOk();
        $this->assertSame([$id], array_column($res->json('barang'), 'id'));
        $this->assertSame(['zzqx'], $res->json('kata_diabaikan'));
    }
    public function test_chatbot_memakai_stok_toko_yang_dipilih(): void
    {
        $id = $this->barangJerigen('20 L', 3);              // NTN: 3
        $this->aturStokTercatat($id, ['last_stock' => 0], 2); // Jadigrosir: habis

        $stok = fn ($url) => $this->getJson($url)->assertOk()->json('barang.0');

        // Tanpa toko: NTN, seperti sebelum multi-toko.
        $this->assertEquals(3, $stok('/api/chatbot/stock?q=jerigen')['stok']);

        // Toko lewat alamat (id atau kode, huruf kecil boleh) atau ?toko=.
        foreach (['/api/chatbot/toko/2/stock?q=jerigen', '/api/chatbot/toko/jg/stock?q=jerigen', '/api/chatbot/stock?q=jerigen&toko=JG'] as $url) {
            $b = $stok($url);
            $this->assertEquals(0, $b['stok'], $url);
            $this->assertSame('habis', $b['status_stok'], $url);
        }

        // Detail lewat alamat toko: parameter {toko} tidak tertukar dengan id barang.
        $detail = $this->getJson('/api/chatbot/toko/JG/detail/' . $id)->assertOk()->json('barang');
        $this->assertSame($id, $detail['id']);
        $this->assertEquals(0, $detail['stok']);

        $this->getJson('/api/chatbot/toko/zzz/search?q=jerigen')->assertNotFound();
    }

    public function test_indeks_pencarian_memakai_stok_toko_aktif(): void
    {
        $id = $this->barangJerigen('20 L', 3);
        $this->aturStokTercatat($id, ['last_stock' => 7], 2);

        $stokIndeks = fn (int $toko) => \App\Services\TokoAktif::pakai($toko, fn () => app(\App\Services\PencarianBarang::class)->indeks()['info'][$id][0]);

        $this->assertEquals(3, $stokIndeks(1));
        $this->assertEquals(7, $stokIndeks(2));
    }

    public function test_cari_barang_menyebut_toko_pemilik_stok(): void
    {
        $id = $this->barangJerigen('20 L', 3);
        $this->aturStokTercatat($id, ['last_stock' => 7], 2);

        // Tamu: NTN.
        $this->get('/search/jerigen')->assertOk()
            ->assertSee('Harga &amp; stok: NTN', false)
            ->assertSee('Stok NTN');

        // Kasir Jadigrosir: stok Jadigrosir, berlabel JG.
        $kasir = $this->cashier();
        DB::table('cashiers')->where('id', $kasir->id)->update(['store_id' => 2]);
        $this->actingAs($kasir->fresh(), 'cashier')->get('/search/jerigen')->assertOk()
            ->assertSee('Harga &amp; stok: Jadigrosir', false)
            ->assertSee('Stok JG')
            ->assertSee('7 ', false);
    }

    public function test_cari_barang_pilih_toko_dan_stok_semua_toko_untuk_siapa_saja(): void
    {
        \App\Services\SemuaToko::lupakan();
        \App\Services\TokoAktif::reset();
        // Stok dihitung dari riwayat loading: 7 pcs hanya di Jadigrosir.
        [$id, $pcs] = $this->makeGood('20 L', 5000, 7500);
        $this->aturStokTercatat($id, ['type_id' => $this->jerigen]);
        $loading = $this->load($pcs, 7, 5000);
        DB::table('good_loadings')->where('id', $loading)->update(['store_id' => 2]);
        DB::table('good_loading_details')->where('good_loading_id', $loading)->update(['store_id' => 2]);
        $this->aturStokTercatat($id, ['last_stock' => 7], 2);

        // Tamu memilih toko lewat ?toko= (kode atau id, huruf kecil boleh).
        foreach (['/search/jerigen?toko=JG', '/search/jerigen?toko=jg', '/search/jerigen?toko=2'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('Harga &amp; stok: Jadigrosir', false)
                ->assertSee('Stok JG')
                ->assertSee('7 PCS (7 pcs)', false)
                ->assertDontSee('stok-semua-toko"', false);
        }

        // Toko tidak dikenal: kembali ke toko bawaan.
        $this->get('/search/jerigen?toko=zz')->assertOk()->assertSee('Harga &amp; stok: NTN', false);

        // Stok semua toko untuk tamu: stok tiap toko tampil, harga toko lain tidak.
        $this->get('/search/jerigen?toko=JG&semua=1')->assertOk()
            ->assertSee('Harga &amp; stok: Jadigrosir', false)
            ->assertSee('stok-semua-toko"', false)
            ->assertSee('Stok di NTN', false)
            ->assertSee('Stok di Jadigrosir (toko aktif)', false)
            ->assertDontSee('Harga di ', false)
            // tombol toko tetap membawa ?semua=1
            ->assertSee('/search/jerigen?toko=NTN&amp;semua=1', false);

        // Kasir toko 2 tetap bisa melihat toko lain lewat ?toko=.
        $kasir = $this->cashier();
        DB::table('cashiers')->where('id', $kasir->id)->update(['store_id' => 2]);
        $this->actingAs($kasir->fresh(), 'cashier')->get('/search/jerigen?toko=NTN')->assertOk()
            ->assertSee('Harga &amp; stok: NTN', false)
            ->assertSee('Stok NTN');
        $this->app['auth']->forgetGuards();

        // Admin semua toko: stok semua toko selalu tampil, juga saat memilih toko lain.
        $this->actingAs($this->admin('superadmin'), 'admin')->get('/search/jerigen?toko=JG')->assertOk()
            ->assertSee('Harga &amp; stok: Jadigrosir', false)
            ->assertSee('stok-semua-toko"', false)
            ->assertDontSee('class="pt-semua', false);
    }
}
