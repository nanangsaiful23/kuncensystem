<?php

namespace Tests\Feature\Stock;

use App\Services\MenuAkses;
use App\Services\MenuSidebar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Sidebar, tab, dan tombol "Tambah ..." dari App\Services\MenuSidebar. */
class MenuSidebarTest extends StockTestCase
{
    protected function tearDown(): void
    {
        MenuAkses::lupakan();
        parent::tearDown();
    }

    private function buka(string $path): void
    {
        $request = Request::create('/' . ltrim($path, '/'));
        $request->setLaravelSession($this->app['session']->driver());
        $this->app->instance('request', $request);
    }

    /** Role 'admin' hanya boleh menu ini. */
    private function hanyaBoleh(array $kunci): void
    {
        $semua = array_fill_keys(array_keys(MenuAkses::menus()), false);
        (new \ReflectionProperty(MenuAkses::class, 'tersimpan'))->setValue(null, ['admin' => array_replace($semua, array_fill_keys($kunci, true))]);
    }

    /** @return array<int, array> menu di sidebar, 'grup' = grupnya (null = tanpa grup) */
    private function menu(string $awalan = 'admin'): array
    {
        $hasil = [];
        foreach (MenuSidebar::untuk($awalan) as $bagian) {
            foreach ($bagian['isi'] as $baris) {
                foreach ($baris['anak'] ?? [$baris] as $m) {
                    $hasil[] = $m + ['grup' => isset($baris['anak']) ? $baris : null, 'aktif' => false];
                }
            }
        }

        return $hasil;
    }

    private function path(string $url): string
    {
        return trim((string) parse_url($url, PHP_URL_PATH), '/');
    }

    private function adaHalaman(string $path): bool
    {
        try {
            app('router')->getRoutes()->match(Request::create('/' . $path));

            return true;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
            return false;
        }
    }

    /** @return string[] nama semua menu yang punya tab / tombol */
    private function menuBernama(): array
    {
        $nama = [];
        foreach ((new \ReflectionMethod(MenuSidebar::class, 'susunan'))->invoke(null) as $daftar) {
            foreach ($daftar as $baris) {
                array_push($nama, ...array_filter(array_column($baris['anak'] ?? [$baris], 'nama')));
            }
        }

        return $nama;
    }

    public function test_setiap_tautan_ada_halamannya_dan_menyalakan_tepat_satu_menu(): void
    {
        $this->actingAs($this->admin('superadmin'), 'admin');
        $this->buka('admin');
        $tautan = array_map(fn ($m) => [$m['label'], $this->path($m['url']), $m['tabBaru'] && ! str_contains($m['url'], '/admin/')], $this->menu());
        $this->assertGreaterThan(50, count($tautan));

        foreach ($tautan as [$label, $path, $diLuarAdmin]) {
            $this->assertTrue($this->adaHalaman($path), "$label: $path tidak ada halamannya");
            if ($diLuarAdmin) {
                continue; // Cari Barang: halaman tanpa sidebar
            }
            $this->buka($path);
            $nyala = array_values(array_filter($this->menu(), fn ($m) => $m['aktif']));
            $this->assertSame([$label], array_column($nyala, 'label'), $path);
            if ($nyala[0]['grup']) {
                $this->assertTrue($nyala[0]['grup']['aktif'], "grup $label tidak terbuka");
            }
        }
    }

    public function test_halaman_tab_tombol_dan_detail_menyalakan_menu_induknya(): void
    {
        $this->actingAs($this->admin('superadmin'), 'admin');
        foreach ($this->menuBernama() as $nama) {
            $this->buka('admin');
            $h = MenuSidebar::halaman($nama, 'admin');
            foreach (array_merge($h['tab'], $h['tombol']) as $t) {
                $path = $this->path($t['url']);
                $this->assertTrue($this->adaHalaman($path), "$nama: $path tidak ada halamannya");
                $this->buka($path);
                $this->assertCount(1, array_filter($this->menu(), fn ($m) => $m['aktif']), $path);
            }
            foreach ($h['tab'] as $t) {
                $this->buka($this->path($t['url']));
                $aktif = array_filter(MenuSidebar::halaman($nama, 'admin')['tab'], fn ($x) => $x['aktif']);
                $this->assertSame([$t['label']], array_column($aktif, 'label'));
            }
        }

        // Yang dulu salah atau tidak menyala
        foreach ([
            'admin/cashFlow/2026-12-01/2026-12-29/15'                        => 'Tutup Kasir & Resume',
            'admin/journal/all/all/2026-12-01/2026-12-29/id/asc/15'          => 'Jurnal',
            'admin/good-loading/excel'                                       => 'Daftar Loading Barang',
            'admin/loading-alias'                                            => 'Daftar Loading Barang',
            'admin/good/zeroStock/all/all/all/all/-1'                        => 'Stok Habis & Minus',
            'admin/stock-opname/create'                                      => 'Stock Opname',
            'admin/ubah-harga-massal/riwayat'                                => 'Ubah Harga Massal',
            'admin/harga-beli-tidak-cocok'                                   => 'Cek Harga',
            'admin/kasir-hp/cek-stok'                                        => 'Cek Stok Rutin',
            'admin/kasir-hp'                                                 => 'Kasir HP & PC',
            'admin/member/umur-piutang'                                      => 'Umur Piutang',
            'admin/good/5/detail'                                            => 'Daftar Barang',
            'admin/transaction/5/detail'                                     => 'Daftar Transaksi',
        ] as $path => $label) {
            $this->buka($path);
            $this->assertSame([$label], array_column(array_filter($this->menu(), fn ($m) => $m['aktif']), 'label'), $path);
        }
    }

    public function test_setiap_izin_punya_jalan_masuk_dan_tidak_membuka_yang_lain(): void
    {
        $this->actingAs($this->admin('admin'), 'admin');
        $this->buka('admin');
        $butuhBeberapaToko = ['barang.transfer', 'laporan.perbandingan_toko'];
        $letak = MenuSidebar::letakKunci();

        foreach (MenuAkses::menus() as $kunci => $menu) {
            if (preg_match('/^(info|aksi)\.|^kas\.(tutup|cek_kecocokan)$/', $kunci)) {
                $this->assertArrayNotHasKey($kunci, $letak);
                continue;
            }
            $this->assertArrayHasKey($kunci, $letak, "$kunci tidak ada di sidebar");
            if (in_array($kunci, $butuhBeberapaToko, true)) {
                continue;
            }
            $this->hanyaBoleh([$kunci, 'info.harga_beli']);
            $isi = $this->menu();
            $this->assertCount(2, $isi, "$kunci: Beranda + satu menu");
            $this->assertSame('Beranda', $isi[0]['label']);
            $path = $this->path($isi[1]['url']);
            foreach (MenuAkses::menuUntukPath(preg_replace('#^admin/#', '', $path)) as $penjaga) {
                $this->assertTrue(MenuAkses::boleh($penjaga), "$kunci: sidebar membuka $path yang ditolak");
            }
        }

        // Tab & tombol ikut izin: hanya kategori.daftar dan jenis.tambah
        $this->hanyaBoleh(['kategori.daftar', 'jenis.tambah']);
        $h = MenuSidebar::halaman('kategori', 'admin');
        $this->assertSame([], $h['tab'], 'satu halaman saja tidak perlu tab');
        $this->assertSame(['Tambah Jenis Barang'], array_column($h['tombol'], 'label'));

        // Tidak ada izin sama sekali, dan harga beli tertutup menutup ubah harga massal
        $this->hanyaBoleh(['barang.ubah_harga_massal']);
        $this->assertSame(['Beranda'], array_column($this->menu(), 'label'));
    }

    public function test_sidebar_kasir_hanya_halaman_yang_ada(): void
    {
        $this->actingAs($this->admin('superadmin'), 'admin'); // browser yang juga login superadmin
        $this->actingAs($this->cashier(), 'cashier');
        $this->buka('cashier');
        $menu = $this->menu('cashier');
        $this->assertContains('Daftar Transaksi', array_column($menu, 'label'));
        // Kasir memakai Tambah Transaksi yang biasa; versi lain jadi tombol di Daftar Transaksi.
        $this->assertSame(['Tambah Transaksi'], array_values(preg_grep('/^Tambah Transaksi/', array_column($menu, 'label'))));
        $hari = date('Y-m-d');
        $this->get("/cashier/transaction/all/all/$hari/$hari/20")->assertOk()
            ->assertSee('/cashier/transaction/createGpt"', false)->assertSee('/cashier/transaction/createMobile"', false);
        $this->buka('cashier');
        foreach ($menu as $m) {
            $this->assertTrue($this->adaHalaman($this->path($m['url'])), $m['label'] . ' tidak ada halamannya');
        }
        $this->assertEmpty(array_intersect(['Cek Stok Rutin', 'Hak Akses Menu', 'Data Pegawai', 'Jurnal'], array_column($menu, 'label')));
    }

    public function test_halaman_daftar_menampilkan_tombol_tambah_dan_tab(): void
    {
        $this->actingAs($this->admin('superadmin'), 'admin');
        $hari = date('Y-m-d');
        $this->makeGood('Barang ' . uniqid());
        DB::table('categories')->where('id', 1)->update(['unit_id' => DB::table('units')->where('code', 'PCS')->value('id')]);
        foreach ([
            'account/15' => 'account/create', 'brand/15' => 'brand/create', 'unit/all' => 'unit/create', 'delivery-fee/15' => 'delivery-fee/create',
            'distributor/total_aset/desc/20' => 'distributor/create', "member/2020-01-01/$hari/name/asc/15" => 'member/create',
            "other-payment/$hari/$hari/20" => 'other-payment/create', "other-transaction/$hari/$hari/20" => 'other-transaction/create',
            "internal-transaction/all/all/$hari/$hari/20" => 'internal-transaction/create', "stock-opname/$hari/$hari/20" => 'stock-opname/create',
            "transaction/all/all/$hari/$hari/20" => 'transaction/createGpt',
            'category/15' => 'category/create', 'type/name/asc/30' => 'type/create', 'category/rangkuman' => 'type/create',
            "good-loading/$hari/$hari/all/50" => 'good-loading/internal/create',
            'good/zeroStock/all/all/all/all/0' => 'good/zeroStock/all/all/all/all/-1', 'good/wholesalePrice' => 'harga-beli-tidak-cocok',
            "cashFlow/$hari/$hari/15" => "transaction/resumeTotal/$hari/$hari", 'reports/sales' => 'salesGraph/month/',
        ] as $halaman => $tujuan) {
            $html = $this->get('/admin/' . $halaman)->assertOk()->getContent();
            $isi  = substr($html, (int) strpos($html, 'class="content-wrapper'));
            $this->assertStringContainsString('mh-bar', $isi, $halaman);
            $this->assertStringContainsString('/admin/' . $tujuan, $isi, $halaman);
        }
    }

    public function test_stok_habis_dibagi_per_halaman_dan_kembali_ke_halaman_yang_ada(): void
    {
        for ($i = 0; $i < 3; $i++) {
            [$ids[]] = $this->makeGood('Habis ' . uniqid());
        }
        $this->actingAs($this->admin('superadmin'), 'admin');

        $this->get('/admin/good/zeroStock/all/all/all/all/0')->assertOk()->assertSee('Stok Habis')
            ->assertViewHas('goods', fn ($g) => $g instanceof \Illuminate\Pagination\LengthAwarePaginator && $g->perPage() === 100);
        // Dengan saringan: semua sekaligus, seperti sebelumnya (untuk Export per distributor)
        $this->get('/admin/good/zeroStock/all/all/all/1/0')->assertOk()
            ->assertViewHas('goods', fn ($g) => ! $g instanceof \Illuminate\Pagination\LengthAwarePaginator);
        $this->get('/admin/good/zeroStock/all/all/all/all/-1')->assertOk()->assertSee('Stok Minus');

        $dari = '/admin/good/zeroStock/all/all/all/1/3';
        $this->from($dari)->post('/admin/good/zeroStock/export', ['type' => 'delete', 'deletes' => [$ids[0]]])->assertRedirect($dari);
        $this->assertNotNull(DB::table('goods')->where('id', $ids[0])->value('deleted_at'));
    }

    public function test_tautan_mati_sudah_tidak_ada(): void
    {
        $this->actingAs($this->admin('superadmin'), 'admin')->get('/admin/brand/15')->assertOk()->assertDontSee('/profile"', false);
        $this->assertStringNotContainsString("/journal/' . \$item->id . '/detail", file_get_contents(resource_path('views/layout/distributor/detail.blade.php')));
    }
}
