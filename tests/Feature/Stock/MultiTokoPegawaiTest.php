<?php

namespace Tests\Feature\Stock;

use App\Cashier;
use App\Models\GoodLoading;
use App\Models\GoodLoadingDetail;
use App\Models\PosDevice;
use App\Models\Transaction;
use App\Services\TokoAktif;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Multi-toko: satu akun pegawai untuk beberapa toko. cashiers.store_id = toko
 * utama, cashier_stores = toko tambahan (Pengaturan > Pegawai). Kasir HP/PC
 * menerima akun di perangkat toko mana pun milik pegawai itu; kasir web masuk
 * ke toko utama dan bisa berpindah toko di header.
 */
class MultiTokoPegawaiTest extends StockTestCase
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

    private function selesai(): void
    {
        $this->app['auth']->forgetGuards();
        TokoAktif::reset();
    }

    private function kasir(int $toko, array $tambahan = [], string $email = 'rina@test'): Cashier
    {
        $id = DB::table('cashiers')->insertGetId([
            'name' => 'Rina', 'email' => $email, 'jenis' => 'kasir',
            'password' => Hash::make('rahasia' . Cashier::PASSWORD_SUFFIX), 'is_active' => 1, 'store_id' => $toko,
        ]);
        foreach ($tambahan as $s) {
            DB::table('cashier_stores')->insert(['cashier_id' => $id, 'store_id' => $s]);
        }

        return Cashier::find($id);
    }

    private function superadmin()
    {
        $admin = $this->admin('superadmin');
        DB::table('admins')->where('id', $admin->id)->update(['store_id' => null, 'is_active' => 1]);

        return $admin->fresh();
    }

    private function stokToko(int $storeId, int $goodUnitId, float $qty): void
    {
        TokoAktif::pakai($storeId, function () use ($goodUnitId, $qty) {
            $loading = new GoodLoading();
            $loading->forceFill([
                'role' => 'admin', 'role_id' => 1, 'checker' => 'test', 'loading_date' => date('Y-m-d'), 'type' => 'normal',
                'distributor_id' => 1, 'total_item_price' => $qty * 1000, 'payment' => '1111',
            ])->save();
            GoodLoadingDetail::create([
                'good_loading_id' => $loading->id, 'good_unit_id' => $goodUnitId, 'last_stock' => 0,
                'quantity' => $qty, 'real_quantity' => $qty, 'price' => 1000, 'selling_price' => 1500,
            ]);
        });
        TokoAktif::reset();
    }

    public function test_halaman_pegawai_menyimpan_toko_tambahan(): void
    {
        $super = $this->superadmin();
        $html  = $this->actingAs($super, 'admin')->get('/admin/pegawai')->assertOk()->getContent();
        $this->assertStringContainsString('name="toko_lain[]"', $html);
        $this->selesai();

        // Toko utama yang ikut dicentang diabaikan.
        $this->actingAs($super, 'admin')->post('/admin/pegawai', [
            'name' => 'Rina', 'jenis' => 'kasir', 'store_id' => 1, 'toko_lain' => [1, 2],
            'email' => 'rina@test', 'password' => 'rahasia',
        ])->assertRedirect();
        $this->selesai();

        $rina = Cashier::where('email', 'rina@test')->first();
        $this->assertSame([1, 2], $rina->tokoIds());
        $this->assertSame([2], DB::table('cashier_stores')->where('cashier_id', $rina->id)->pluck('store_id')->map(fn ($v) => (int) $v)->all());

        $html = $this->actingAs($super, 'admin')->get('/admin/pegawai')->assertOk()->getContent();
        $this->assertStringContainsString('+ Jadigrosir', $html);
        $this->selesai();

        // Centang dilepas: kembali satu toko.
        $this->actingAs($super, 'admin')->post('/admin/pegawai/' . $rina->id . '/ubah', [
            'name' => 'Rina', 'jenis' => 'kasir', 'store_id' => 1, 'email' => 'rina@test',
        ])->assertRedirect();
        $this->selesai();
        $this->assertSame([1], Cashier::find($rina->id)->tokoIds());

        // Toko tambahan harus toko aktif.
        DB::table('stores')->where('id', 2)->update(['is_active' => 0]);
        $this->actingAs($super, 'admin')->post('/admin/pegawai/' . $rina->id . '/ubah', [
            'name' => 'Rina', 'jenis' => 'kasir', 'store_id' => 1, 'toko_lain' => [2], 'email' => 'rina@test',
        ])->assertSessionHasErrors('toko_lain.0');
    }

    public function test_kasir_hp_menerima_toko_tambahan(): void
    {
        $perangkat = function (int $storeId, string $code) {
            $device = PosDevice::forceCreate(['store_id' => $storeId, 'name' => 'HP ' . $code, 'code' => $code, 'is_active' => true]);
            DB::table('pos_devices')->where('id', $device->id)->update(['store_id' => $storeId]);

            return $device->fresh()->issueToken();
        };
        $tokenNtn = $perangkat(1, 'HPNTN');
        $tokenJg  = $perangkat(2, 'HPJG');
        $login    = ['email' => 'rina@test', 'password' => 'rahasia'];
        $rina     = $this->kasir(1);

        $tolak = $this->withHeader('Authorization', 'Bearer ' . $tokenJg)->postJson('/api/pos/v1/login', $login)
            ->assertForbidden()->assertJsonPath('code', 'store_mismatch');
        $this->assertStringContainsString('terdaftar di toko NTN', $tolak->json('message'));

        DB::table('cashier_stores')->insert(['cashier_id' => $rina->id, 'store_id' => 2]);
        $this->withHeader('Authorization', 'Bearer ' . $tokenJg)->postJson('/api/pos/v1/login', $login)
            ->assertOk()->assertJsonPath('cashier.id', $rina->id);
        $this->withHeader('Authorization', 'Bearer ' . $tokenNtn)->postJson('/api/pos/v1/login', $login)->assertOk();
    }

    public function test_kasir_web_berpindah_toko_milik_pegawai(): void
    {
        [, $pcs] = $this->makeGood('Gula', 1000, 1500);
        $this->stokToko(1, $pcs, 10);
        $this->stokToko(2, $pcs, 10);
        $rina = $this->kasir(1, [2]);

        // Masuk pertama: toko utama, dengan pilihan toko di header.
        $html = $this->actingAs($rina, 'cashier')->get('/cashier')->assertOk()->getContent();
        $this->assertStringContainsString('action="' . route('cashier.toko-aktif') . '"', $html);
        $this->assertMatchesRegularExpression('/<option value="1"\s+selected\s*>NTN<\/option>/', $html);
        $this->selesai();

        $this->actingAs($rina, 'cashier')->post('/cashier/toko-aktif', ['store_id' => 2])
            ->assertRedirect()->assertSessionHas(TokoAktif::SESSION_KASIR, 2);
        $this->selesai();

        $this->actingAs($rina, 'cashier')->withSession([TokoAktif::SESSION_KASIR => 2])
            ->post('/cashier/transaction/store', $this->saleForm([[$pcs, 1, 1500]]))->assertRedirect();
        $this->selesai();
        $id = (int) Transaction::withoutGlobalScopes()->max('id');
        $this->assertSame(2, (int) DB::table('transactions')->where('id', $id)->value('store_id'));
        $goodId = (int) DB::table('good_units')->where('id', $pcs)->value('good_id');
        $this->assertSame(9.0, $this->stock($goodId, 2));
        $this->assertSame(10.0, $this->stock($goodId, 1));

        // Kasir beberapa toko tetap bukan admin semua toko.
        $this->actingAs($rina, 'cashier')->withSession([TokoAktif::SESSION_KASIR => 2])->get('/cashier');
        $this->assertFalse(TokoAktif::bisaPilih());
        $this->selesai();

        // Toko tambahan dicabut: pilihan lama di session diabaikan, kembali ke toko utama.
        DB::table('cashier_stores')->where('cashier_id', $rina->id)->delete();
        $html = $this->actingAs(Cashier::find($rina->id), 'cashier')->withSession([TokoAktif::SESSION_KASIR => 2])
            ->get('/cashier')->assertOk()->getContent();
        $this->assertSame(1, TokoAktif::id());
        $this->assertStringNotContainsString(route('cashier.toko-aktif'), $html);
        $this->selesai();

        // Kasir satu toko tidak bisa memilih toko lain.
        $this->actingAs(Cashier::find($rina->id), 'cashier')->post('/cashier/toko-aktif', ['store_id' => 2])->assertForbidden();
        $this->selesai();

        // Toko di luar daftar pegawai ditolak.
        DB::table('stores')->insert(['id' => 3, 'code' => 'T3', 'name' => 'Toko Tiga', 'is_active' => 1]);
        DB::table('cashier_stores')->insert(['cashier_id' => $rina->id, 'store_id' => 2]);
        $this->actingAs(Cashier::find($rina->id), 'cashier')->post('/cashier/toko-aktif', ['store_id' => 3])->assertNotFound();
    }
}
