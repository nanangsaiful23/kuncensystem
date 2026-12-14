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
}
