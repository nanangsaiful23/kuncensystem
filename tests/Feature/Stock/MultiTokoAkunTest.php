<?php

namespace Tests\Feature\Stock;

use App\Cashier;
use App\Models\PosDevice;
use App\Services\TokoAktif;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Multi-toko tahap 3a: toko aktif (App\Services\TokoAktif) dan isian toko di
 * Pengaturan > Pegawai, Kasir HP, dan Akun Admin.
 * Toko 1 = NTN, toko 2 = Jadigrosir (diisi oleh migrasi multi-toko).
 */
class MultiTokoAkunTest extends StockTestCase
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

    private function supervisorToko(int $storeId)
    {
        $admin = $this->admin('supervisor');
        DB::table('admins')->where('id', $admin->id)->update(['store_id' => $storeId, 'is_active' => 1]);

        return $admin->fresh();
    }

    public function test_superadmin_memilih_toko_dan_supervisor_terikat_tokonya(): void
    {
        $super = $this->admin('superadmin');

        $this->actingAs($super, 'admin')->get('/admin/pegawai')
            ->assertOk()
            ->assertSee('name="store_id" onchange="this.form.submit()"', false); // pilihan toko di header

        $this->actingAs($super, 'admin')->post('/admin/toko-aktif', ['store_id' => 2])
            ->assertRedirect()
            ->assertSessionHas(TokoAktif::SESSION, 2);

        $html = $this->actingAs($super, 'admin')->get('/admin/pegawai')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="2"\s+selected\s*>Jadigrosir<\/option>/', $html);

        // Supervisor yang terikat toko 2: tidak ada pilihan, hanya nama toko, dan tidak bisa pindah.
        TokoAktif::reset();
        $spv = $this->supervisorToko(2);
        Auth::guard('admin')->setUser($spv);
        $this->assertSame(2, TokoAktif::id());
        $this->assertFalse(TokoAktif::bisaPilih());

        $this->actingAs($spv, 'admin')->withSession([TokoAktif::SESSION => 1])
            ->post('/admin/toko-aktif', ['store_id' => 1])
            ->assertForbidden();

        $html = $this->actingAs($spv, 'admin')->withSession([TokoAktif::SESSION => 1])->get('/admin')->getContent();
        $this->assertStringNotContainsString('onchange="this.form.submit()" title="Ganti toko"', $html);
        $this->assertStringContainsString('<i class="fa fa-building" aria-hidden="true"></i> Jadigrosir', $html);
    }

    public function test_toko_kasir_dan_perangkat(): void
    {
        $kasir = $this->cashier();
        DB::table('cashiers')->where('id', $kasir->id)->update(['store_id' => 2]);
        Auth::guard('cashier')->setUser($kasir->fresh());
        $this->assertSame(2, TokoAktif::id());
        Auth::guard('cashier')->logout();

        $device = PosDevice::forceCreate(['store_id' => 1, 'name' => 'HP Toko 2', 'code' => 'HP9', 'is_active' => true]);
        $device->store_id = 2;
        $device->save();
        request()->attributes->set('pos_device', $device);
        $this->assertSame(2, TokoAktif::id());
        request()->attributes->remove('pos_device');

        $this->assertSame(1, TokoAktif::id()); // tanpa akun: toko 1
        $this->assertSame(2, TokoAktif::pakai(2, fn () => TokoAktif::id()));
    }

    public function test_pegawai_wajib_memilih_toko(): void
    {
        $super = $this->admin('superadmin');

        $this->actingAs($super, 'admin')->post('/admin/pegawai', [
            'name' => 'Kasir Jadigrosir', 'jenis' => 'kasir', 'email' => 'kasir_jg@test', 'password' => 'rahasia1',
        ])->assertSessionHasErrors('store_id');
        $this->assertNull(Cashier::where('email', 'kasir_jg@test')->first());

        $this->actingAs($super, 'admin')->post('/admin/pegawai', [
            'name' => 'Kasir Jadigrosir', 'jenis' => 'kasir', 'email' => 'kasir_jg@test', 'password' => 'rahasia1', 'store_id' => 2,
        ])->assertRedirect(route('admin.pegawai.index'))->assertSessionHasNoErrors();
        $kasir = Cashier::where('email', 'kasir_jg@test')->firstOrFail();
        $this->assertSame(2, (int) $kasir->store_id);

        // Toko nonaktif ditolak.
        DB::table('stores')->insert(['id' => 99, 'code' => 'TTP', 'name' => 'Toko Tutup', 'is_active' => 0]);
        $this->actingAs($super, 'admin')->post('/admin/pegawai/' . $kasir->id . '/ubah', [
            'name' => 'Kasir Jadigrosir', 'jenis' => 'kasir', 'email' => 'kasir_jg@test', 'store_id' => 99,
        ])->assertSessionHasErrors('store_id');

        $this->actingAs($super, 'admin')->post('/admin/pegawai/' . $kasir->id . '/ubah', [
            'name' => 'Kasir Jadigrosir', 'jenis' => 'kasir', 'email' => 'kasir_jg@test', 'store_id' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, (int) $kasir->fresh()->store_id);

        // Non-kasir juga terikat toko.
        $this->actingAs($super, 'admin')->post('/admin/pegawai', [
            'name' => 'Sopir JG', 'jenis' => 'non_kasir', 'store_id' => 2,
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, (int) Cashier::where('name', 'Sopir JG')->value('store_id'));

        $this->actingAs($super, 'admin')->get('/admin/pegawai')
            ->assertOk()
            ->assertSeeInOrder(['<th>Toko</th>', 'Sopir JG', 'Jadigrosir'], false);
    }

    public function test_perangkat_kasir_hp_wajib_terikat_toko(): void
    {
        $super = $this->admin('superadmin');

        $this->actingAs($super, 'admin')->post('/admin/kasir-hp', ['name' => 'PC Jadigrosir', 'jenis' => 'pc'])
            ->assertSessionHasErrors('store_id');
        $this->assertNull(PosDevice::where('name', 'PC Jadigrosir')->first());

        $this->actingAs($super, 'admin')->post('/admin/kasir-hp', ['name' => 'PC Jadigrosir', 'jenis' => 'pc', 'store_id' => 2])
            ->assertSessionHasNoErrors();
        $device = PosDevice::where('name', 'PC Jadigrosir')->firstOrFail();
        $this->assertSame(2, (int) $device->store_id);

        $this->actingAs($super, 'admin')->get('/admin/kasir-hp')
            ->assertOk()
            ->assertSeeInOrder(['<th>Toko</th>', 'PC Jadigrosir', 'Jadigrosir'], false);

        $this->actingAs($super, 'admin')->post('/admin/kasir-hp/' . $device->id . '/ubah', [
            'name' => 'PC Jadigrosir', 'menus' => ['kasir'],
        ])->assertSessionHasErrors('store_id');

        $this->actingAs($super, 'admin')->post('/admin/kasir-hp/' . $device->id . '/ubah', [
            'name' => 'PC NTN', 'menus' => ['kasir'], 'store_id' => 1,
        ])->assertSessionHasNoErrors()->assertSessionHas('kasir_hp_ok', fn ($pesan) => str_contains($pesan, 'sekarang milik NTN'));
        $this->assertSame(1, (int) $device->fresh()->store_id);
    }

    public function test_akun_admin_toko_hanya_diatur_superadmin(): void
    {
        $super = $this->admin('superadmin');
        $spv   = $this->admin('supervisor');

        $this->actingAs($spv, 'admin')->get('/admin/akun-admin')->assertForbidden();
        $this->actingAs($spv, 'admin')->post('/admin/akun-admin/' . $spv->id . '/toko', ['store_id' => ''])->assertForbidden();

        $this->actingAs($super, 'admin')->get('/admin/akun-admin')->assertOk()->assertSee('Hanya Jadigrosir');

        $this->actingAs($super, 'admin')->post('/admin/akun-admin/' . $spv->id . '/toko', ['store_id' => 2])
            ->assertSessionHasNoErrors()->assertSessionHas('akun_admin_ok');
        $this->assertSame(2, (int) $spv->fresh()->store_id);

        $this->actingAs($super, 'admin')->post('/admin/akun-admin/' . $spv->id . '/toko', ['store_id' => 77])
            ->assertSessionHasErrors('store_id');
        $this->assertSame(2, (int) $spv->fresh()->store_id);

        $this->actingAs($super, 'admin')->post('/admin/akun-admin/' . $spv->id . '/toko', ['store_id' => ''])
            ->assertSessionHasNoErrors();
        $this->assertNull($spv->fresh()->store_id);
    }

    public function test_superadmin_membuat_dan_mengubah_akun_admin(): void
    {
        $super = $this->admin('superadmin');
        $spv   = $this->admin('supervisor');
        $login = 'spv_jg_' . uniqid();

        // Supervisor tidak boleh membuat akun.
        $this->actingAs($spv, 'admin')->post('/admin/akun-admin', [
            'name' => 'X', 'email' => 'x_' . uniqid(), 'role' => 'admin', 'password' => 'rahasia1',
        ])->assertForbidden();

        $this->actingAs($super, 'admin')->get('/admin/akun-admin')->assertOk()->assertSee('Buat akun admin');

        // Akun baru wajib password.
        $this->actingAs($super, 'admin')->post('/admin/akun-admin', [
            '_akun' => 'baru', 'name' => 'SPV Jadigrosir', 'email' => $login, 'role' => 'supervisor', 'store_id' => 2,
        ])->assertSessionHasErrors('password');

        $this->actingAs($super, 'admin')->post('/admin/akun-admin', [
            '_akun' => 'baru', 'name' => 'SPV Jadigrosir', 'email' => $login, 'role' => 'supervisor', 'store_id' => 2, 'password' => 'rahasia1',
        ])->assertSessionHasNoErrors()->assertSessionHas('akun_admin_ok');

        $baru = \App\Admin::where('email', $login)->firstOrFail();
        $this->assertSame('supervisor', $baru->role);
        $this->assertSame(2, (int) $baru->store_id);
        $this->assertSame(1, (int) $baru->is_active);

        // Login yang sama tidak boleh dipakai dua kali.
        $this->actingAs($super, 'admin')->post('/admin/akun-admin', [
            'name' => 'Dobel', 'email' => $login, 'role' => 'admin', 'password' => 'rahasia1',
        ])->assertSessionHasErrors('email');

        // Akun baru bisa login dengan password itu.
        Auth::guard('admin')->logout();
        $this->post('/admin/login', ['email' => $login, 'password' => 'rahasia1']);
        $this->assertSame($baru->id, Auth::guard('admin')->id());
        Auth::guard('admin')->logout();

        // Ubah tanpa password: password lama tetap.
        $hashLama = $baru->password;
        $this->actingAs($super, 'admin')->post('/admin/akun-admin/' . $baru->id . '/ubah', [
            'name' => 'Supervisor JG', 'email' => $login, 'role' => 'admin', 'store_id' => '',
        ])->assertSessionHasNoErrors();
        $baru->refresh();
        $this->assertSame('Supervisor JG', $baru->name);
        $this->assertSame('admin', $baru->role);
        $this->assertNull($baru->store_id);
        $this->assertSame($hashLama, $baru->password);

        // Superadmin tidak bisa menurunkan role-nya sendiri.
        $this->actingAs($super, 'admin')->post('/admin/akun-admin/' . $super->id . '/ubah', [
            'name' => 'Owner', 'email' => $super->email, 'role' => 'supervisor',
        ])->assertSessionHasErrors('role');
        $this->assertSame('superadmin', $super->fresh()->role);
    }

    public function test_akun_admin_nonaktif_tidak_bisa_login(): void
    {
        $super = $this->admin('superadmin');
        $login = 'spv_off_' . uniqid();
        $this->actingAs($super, 'admin')->post('/admin/akun-admin', [
            'name' => 'SPV Off', 'email' => $login, 'role' => 'supervisor', 'password' => 'rahasia1',
        ])->assertSessionHasNoErrors();
        $spv = \App\Admin::where('email', $login)->firstOrFail();

        // Superadmin tidak bisa dinonaktifkan.
        $this->actingAs($super, 'admin')->post('/admin/akun-admin/' . $super->id . '/aktif')->assertStatus(422);

        // Supervisor sedang login, lalu dinonaktifkan: halaman berikutnya keluar.
        $this->actingAs($spv, 'admin')->get('/admin/akun-admin')->assertForbidden();
        $this->actingAs($super, 'admin')->post('/admin/akun-admin/' . $spv->id . '/aktif')
            ->assertSessionHas('akun_admin_ok', fn ($pesan) => str_contains($pesan, 'dinonaktifkan'));
        $this->assertSame(0, (int) $spv->fresh()->is_active);

        $this->actingAs($spv->fresh(), 'admin')->get('/admin/pegawai')
            ->assertRedirect('admin/login')->assertSessionHasErrors('email');
        $this->assertNull(Auth::guard('admin')->id());

        // Login dengan password benar ditolak dengan pesan nonaktif.
        $this->post('/admin/login', ['email' => $login, 'password' => 'rahasia1'])
            ->assertSessionHasErrors(['email' => \App\Admin::PESAN_NONAKTIF]);
        $this->assertNull(Auth::guard('admin')->id());

        // Password salah: pesan biasa, tidak membocorkan status akun.
        $this->post('/admin/login', ['email' => $login, 'password' => 'salah123'])
            ->assertSessionHasErrors('email');
        $this->assertNotSame(\App\Admin::PESAN_NONAKTIF, session('errors')->first('email'));

        // Superadmin dengan is_active 0 tetap bisa membuka halaman.
        DB::table('admins')->where('id', $super->id)->update(['is_active' => 0]);
        $this->actingAs($super->fresh(), 'admin')->get('/admin/akun-admin')->assertOk();

        // Diaktifkan lagi: bisa login.
        $this->actingAs($super->fresh(), 'admin')->post('/admin/akun-admin/' . $spv->id . '/aktif')
            ->assertSessionHas('akun_admin_ok', fn ($pesan) => str_contains($pesan, 'diaktifkan'));
        Auth::guard('admin')->logout();
        $this->post('/admin/login', ['email' => $login, 'password' => 'rahasia1']);
        $this->assertSame($spv->id, Auth::guard('admin')->id());
    }
}
