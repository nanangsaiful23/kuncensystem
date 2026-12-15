<?php

namespace Tests\Feature\Stock;

use App\Models\Store;
use App\Services\TokoAktif;
use Illuminate\Support\Facades\DB;

/**
 * Pengaturan > Warna Toko: warna header dashboard per toko, kode toko di judul
 * tab, dan penjaga "toko sudah diganti di tab lain".
 * Toko 1 = NTN (biru), toko 2 = Jadigrosir (hijau), diisi migrasi 2026_12_19_000001.
 */
class MultiTokoWarnaTest extends StockTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        TokoAktif::reset();
    }

    protected function tearDown(): void
    {
        TokoAktif::reset();
        parent::tearDown();
    }

    public function test_warna_bawaan_dan_warna_tulisan(): void
    {
        $this->assertSame('#1E6FD9', Store::find(1)->warna());
        $this->assertSame('#15803D', Store::find(2)->warna());

        // Warna kosong atau rusak: warna bawaan menurut id.
        $this->assertSame('#EA580C', (new Store(['color' => null]))->forceFill(['id' => 3])->warna());
        $this->assertSame('#1E6FD9', (new Store(['color' => 'merah']))->forceFill(['id' => 11])->warna());

        $this->assertSame('#FFFFFF', Store::teksUntuk('#1E6FD9'));
        $this->assertSame('#111111', Store::teksUntuk('#EAB308')); // kuning: tulisan hitam
    }

    public function test_superadmin_menyimpan_warna_dan_warna_kembar_ditolak(): void
    {
        $super = $this->admin('superadmin');

        $this->actingAs($super, 'admin')->get('/admin/warna-toko')
            ->assertOk()
            ->assertSee('Simpan warna Jadigrosir')
            ->assertSee('dipakai JG');

        $this->actingAs($super, 'admin')->post('/admin/warna-toko/1', ['color' => '#ea580c'])
            ->assertRedirect(route('admin.warna-toko.index'))
            ->assertSessionHasNoErrors();
        $this->assertSame('#EA580C', DB::table('stores')->where('id', 1)->value('color'));

        // Warna yang sudah dipakai toko lain ditolak.
        $this->actingAs($super, 'admin')->from('/admin/warna-toko')->post('/admin/warna-toko/2', ['color' => '#EA580C'])
            ->assertSessionHasErrors('color');
        $this->assertSame('#15803D', DB::table('stores')->where('id', 2)->value('color'));

        $this->actingAs($super, 'admin')->post('/admin/warna-toko/2', ['color' => 'hijau'])
            ->assertSessionHasErrors('color');

        // Selain superadmin tidak boleh.
        $this->actingAs($this->admin('admin'), 'admin')->get('/admin/warna-toko')->assertForbidden();
        $this->actingAs($this->admin('admin'), 'admin')->post('/admin/warna-toko/2', ['color' => '#7C3AED'])->assertForbidden();
    }

    public function test_header_memakai_warna_toko_aktif_dan_penjaga_tab(): void
    {
        $super = $this->admin('superadmin');

        $html = $this->actingAs($super, 'admin')->withSession([TokoAktif::SESSION => 2])->get('/admin/pegawai')->assertOk()->getContent();
        $this->assertStringContainsString('.main-header .navbar { background-color: #15803D !important; }', $html);
        $this->assertMatchesRegularExpression('/<title>JG ·\s+Pegawai/', $html);
        $this->assertStringContainsString('id="toko-berganti"', $html);
        $this->assertStringContainsString('"nama":"Jadigrosir"', $html);
        // Sidebar dan logo ikut warna dan nama toko.
        $this->assertStringContainsString('.sidebar-menu > li.header { background-color: #15803D; color: #FFFFFF !important; }', $html);
        $this->assertStringContainsString('.main-sidebar { border-left: 5px solid #15803D !important; }', $html);
        $this->assertStringContainsString('<span class="logo-toko">Jadigrosir</span>', $html);
        $this->assertSame('#D0E6D8', Store::find(2)->warnaMuda());

        // Supervisor terikat toko: warna tokonya, tanpa penjaga tab (tidak bisa berganti toko).
        TokoAktif::reset();
        $spv = $this->admin('supervisor');
        DB::table('admins')->where('id', $spv->id)->update(['store_id' => 1, 'is_active' => 1]);
        $html = $this->actingAs($spv->fresh(), 'admin')->get('/admin')->getContent();
        $this->assertStringContainsString('.main-header .navbar { background-color: #1E6FD9 !important; }', $html);
        $this->assertStringNotContainsString('id="toko-berganti"', $html);
    }

    public function test_unggah_ganti_dan_hapus_logo_toko(): void
    {
        $super = $this->admin('superadmin');
        $berkas = [];

        try {
            // Belum ada logo: logo bawaan.
            $this->assertStringEndsWith(Store::LOGO_BAWAAN, Store::find(2)->logoUrl());

            $this->actingAs($super, 'admin')
                ->post('/admin/warna-toko/2/logo', ['logo' => \Illuminate\Http\UploadedFile::fake()->image('jg.png', 200, 200)])
                ->assertRedirect(route('admin.warna-toko.index'))
                ->assertSessionHasNoErrors();
            $logo1 = DB::table('stores')->where('id', 2)->value('logo');
            $berkas[] = $logo1;
            $this->assertStringStartsWith('assets/toko/logo-2-', $logo1);
            $this->assertFileExists(public_path($logo1));

            // Logo tampil di header dan sebagai ikon tab saat bekerja di toko 2.
            $html = $this->actingAs($super, 'admin')->withSession([TokoAktif::SESSION => 2])->get('/admin/pegawai')->getContent();
            $this->assertStringContainsString('<link rel="icon" href="' . asset($logo1) . '"', $html);

            // Ganti logo: berkas lama dihapus.
            sleep(1); // nama berkas memakai detik
            $this->actingAs($super, 'admin')
                ->post('/admin/warna-toko/2/logo', ['logo' => \Illuminate\Http\UploadedFile::fake()->image('baru.jpg', 120, 120)])
                ->assertSessionHasNoErrors();
            $logo2 = DB::table('stores')->where('id', 2)->value('logo');
            $berkas[] = $logo2;
            $this->assertNotSame($logo1, $logo2);
            $this->assertFileDoesNotExist(public_path($logo1));

            // Bukan gambar (mis. SVG) ditolak.
            $this->actingAs($super, 'admin')
                ->post('/admin/warna-toko/2/logo', ['logo' => \Illuminate\Http\UploadedFile::fake()->create('logo.svg', 5, 'image/svg+xml')])
                ->assertSessionHasErrors('logo');

            // Hapus logo: kembali ke bawaan.
            $this->actingAs($super, 'admin')->post('/admin/warna-toko/2/logo/hapus')->assertSessionHasNoErrors();
            $this->assertNull(DB::table('stores')->where('id', 2)->value('logo'));
            $this->assertFileDoesNotExist(public_path($logo2));

            $this->actingAs($this->admin('admin'), 'admin')
                ->post('/admin/warna-toko/2/logo', ['logo' => \Illuminate\Http\UploadedFile::fake()->image('x.png')])
                ->assertForbidden();
        } finally {
            foreach (array_filter($berkas) as $p) {
                @unlink(public_path($p));
            }
        }
    }

    public function test_id_sesi_mengabaikan_toko_dokumen(): void
    {
        $super = $this->admin('superadmin');
        $this->actingAs($super, 'admin')->withSession([TokoAktif::SESSION => 2]);
        $this->app['request']->setLaravelSession($this->app['session.store']);

        $this->assertSame(2, TokoAktif::idSesi());
        $this->assertSame([1, 2], TokoAktif::pakai(1, fn () => [TokoAktif::id(), TokoAktif::idSesi()]));
    }
}
