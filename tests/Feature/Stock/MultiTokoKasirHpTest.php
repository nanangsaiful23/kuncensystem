<?php

namespace Tests\Feature\Stock;

use App\Cashier;
use App\Models\Good;
use App\Models\GoodLoading;
use App\Models\GoodLoadingDetail;
use App\Models\PosDevice;
use App\Services\TokoAktif;
use App\Services\TutupKasir;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Multi-toko tahap 3d: API Kasir HP/PC mengikuti toko perangkat (pos_devices.store_id).
 * Info toko di respons pasang/ping, login kasir hanya di perangkat tokonya, transaksi
 * masuk ke toko perangkat, daftar batal/ubah hanya toko perangkat, katalog penuh
 * sesudah toko perangkat diganti, dan perangkat di Tutup Kasir per toko.
 */
class MultiTokoKasirHpTest extends StockTestCase
{
    use TabelTutupKasir; // stock_minus_logs

    protected function setUp(): void
    {
        $this->siapkanTabelTutupKasir();
        parent::setUp();
        TokoAktif::reset();
        DB::table('members')->where('id', 1)->update(['name' => 'Non Member']);
    }

    protected function tearDown(): void
    {
        TokoAktif::reset();
        parent::tearDown();
    }

    /** Perangkat milik toko $storeId. Hasil: [perangkat, token]. */
    private function perangkat(int $storeId, string $code): array
    {
        $device = PosDevice::forceCreate(['store_id' => $storeId, 'name' => 'Perangkat ' . $code, 'code' => $code, 'is_active' => true]);
        DB::table('pos_devices')->where('id', $device->id)->update(['store_id' => $storeId]);
        $device = $device->fresh();
        $token  = $device->issueToken();

        return [$device, $token];
    }

    private function api(string $token): self
    {
        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    private function kasirToko(int $storeId, ?string $email = null): Cashier
    {
        $id = DB::table('cashiers')->insertGetId([
            'name' => 'Kasir Toko ' . $storeId, 'email' => $email ?? 'kasir_' . uniqid() . '@test',
            'password' => Hash::make('rahasia' . Cashier::PASSWORD_SUFFIX), 'is_active' => 1, 'store_id' => $storeId,
        ]);

        return Cashier::find($id);
    }

    private function loadingToko(int $storeId, int $goodUnitId, float $qty): void
    {
        TokoAktif::pakai($storeId, function () use ($goodUnitId, $qty) {
            $loading = new GoodLoading();
            $loading->forceFill([
                'role' => 'admin', 'role_id' => 1, 'checker' => 'test', 'loading_date' => date('Y-m-d'),
                'distributor_id' => 1, 'total_item_price' => $qty * 1000, 'payment' => '1111',
            ])->save();
            GoodLoadingDetail::create([
                'good_loading_id' => $loading->id, 'good_unit_id' => $goodUnitId, 'last_stock' => 0,
                'quantity' => $qty, 'real_quantity' => $qty, 'price' => 1000, 'selling_price' => 1500,
            ]);
        });
    }

    /** Satu transaksi HP: $qty x $price satuan $goodUnitId. */
    private function jualan(int $cashierId, int $goodUnitId, float $qty, float $price, string $nota): array
    {
        $total = $qty * $price;

        return [
            'client_uuid' => (string) Str::uuid(), 'receipt_no' => $nota, 'sold_at' => now()->subMinutes(5)->toIso8601String(),
            'cashier_id' => $cashierId, 'member_id' => null, 'payment' => 'cash',
            'items' => [['good_unit_id' => $goodUnitId, 'quantity' => $qty, 'price' => $price, 'discount' => 0]],
            'total_discount' => 0, 'total' => $total, 'money_paid' => $total, 'money_returned' => 0, 'note' => null,
        ];
    }

    /** Kirim transaksi; hasil: id transaksi per kiriman. */
    private function kirim(string $token, array ...$sales): array
    {
        $results = $this->api($token)->postJson('/api/pos/v1/transactions', ['transactions' => $sales])->assertOk()->json('results');
        $this->assertSame(array_fill(0, count($sales), 'saved'), array_column($results, 'status'), json_encode($results));

        return array_column($results, 'transaction_id');
    }

    public function test_pasang_dan_ping_mengirim_toko_perangkat(): void
    {
        DB::table('stores')->where('id', 2)->update(['address' => 'Jl. Pasar 2', 'phone' => '0812', 'receipt_footer' => 'Terima kasih, Jadigrosir']);
        [$device] = $this->perangkat(2, 'HPJG');
        $code = $device->newPairCode();

        $token = $this->postJson('/api/pos/v1/pair', ['pair_code' => $code])->assertOk()
            ->assertJsonPath('device.code', 'HPJG')
            ->assertJsonPath('device.store', [
                'id' => 2, 'code' => 'JG', 'name' => 'Jadigrosir', 'address' => 'Jl. Pasar 2', 'phone' => '0812',
                'receipt_footer' => 'Terima kasih, Jadigrosir',
            ])->json('token');

        $this->api($token)->getJson('/api/pos/v1/ping')->assertOk()
            ->assertJsonPath('device.store.id', 2)->assertJsonPath('device.store.name', 'Jadigrosir');

        [, $token1] = $this->perangkat(1, 'HPNTN');
        $this->api($token1)->getJson('/api/pos/v1/ping')->assertOk()
            ->assertJsonPath('device.store.id', 1)->assertJsonPath('device.store.code', 'NTN');
    }

    public function test_login_kasir_hanya_di_perangkat_tokonya(): void
    {
        $kasir = $this->kasirToko(1, 'rina@test');
        [, $tokenJg]  = $this->perangkat(2, 'HPJG');
        [, $tokenNtn] = $this->perangkat(1, 'HPNTN');
        $login = ['email' => 'rina@test', 'password' => 'rahasia'];

        $this->api($tokenNtn)->postJson('/api/pos/v1/login', $login)->assertOk()->assertJsonPath('cashier.id', $kasir->id);

        $tolak = $this->api($tokenJg)->postJson('/api/pos/v1/login', $login)->assertForbidden()->assertJsonPath('code', 'store_mismatch');
        $this->assertStringContainsString('terdaftar di toko NTN', $tolak->json('message'));
        $this->assertStringContainsString('perangkat ini milik toko Jadigrosir', $tolak->json('message'));

        // Password salah tetap dijawab "salah" (toko tidak dibocorkan sebelum password benar).
        $this->api($tokenJg)->postJson('/api/pos/v1/login', ['email' => 'rina@test', 'password' => 'x'])->assertStatus(422);

        // Pegawai dipindah ke Jadigrosir: sekarang hanya bisa di perangkat Jadigrosir.
        DB::table('cashiers')->where('id', $kasir->id)->update(['store_id' => 2]);
        $this->api($tokenJg)->postJson('/api/pos/v1/login', $login)->assertOk();
        $this->api($tokenNtn)->postJson('/api/pos/v1/login', $login)->assertForbidden();
    }

    public function test_transaksi_hp_masuk_toko_perangkat(): void
    {
        [$good, $pcs] = $this->makeGood('Mie', 1000, 1500);
        DB::table('good_unit_prices')->updateOrInsert(['store_id' => 2, 'good_unit_id' => $pcs],
            ['buy_price' => 1100, 'selling_price' => 1700, 'created_at' => now(), 'updated_at' => now()]);
        $this->loadingToko(1, $pcs, 10);
        $this->loadingToko(2, $pcs, 5);

        [$device, $token] = $this->perangkat(2, 'HPJG');
        $kasirJg  = $this->kasirToko(2);
        // Kasir NTN yang sudah login di perangkat sebelum dipindah: transaksinya tetap diterima
        // (penjualan sudah terjadi di toko perangkat) dan masuk ke toko perangkat.
        $kasirNtn = $this->kasirToko(1);

        [$id1, $id2] = $this->kirim($token,
            $this->jualan($kasirJg->id, $pcs, 2, 1700, 'HPJG-' . date('Ymd') . '-0001'),
            $this->jualan($kasirNtn->id, $pcs, 1, 1700, 'HPJG-' . date('Ymd') . '-0002'));

        foreach ([$id1, $id2] as $id) {
            $trx = DB::table('transactions')->find($id);
            $this->assertSame([2, $device->id], [(int) $trx->store_id, (int) $trx->pos_device_id]);
            $detail = DB::table('transaction_details')->where('transaction_id', $id)->first();
            $this->assertSame(2, (int) $detail->store_id);
            $this->assertEquals(1100, $detail->buy_price); // HPP memakai harga beli toko perangkat
        }

        // Stok toko 2 berkurang, toko 1 tidak.
        $this->assertEquals(2, DB::table('good_stocks')->where('store_id', 2)->where('good_id', $good)->value('last_stock'));
        $this->assertEquals(10, DB::table('good_stocks')->where('store_id', 1)->where('good_id', $good)->value('last_stock'));
        $this->assertEquals(10, TokoAktif::pakai(1, fn () => Good::find($good)->last_stock));

        // Jurnal penjualan & HPP harian milik toko perangkat.
        $this->assertSame([2], DB::table('journals')->whereIn('type', ['transaction', 'hpp'])->pluck('store_id')->map(fn ($s) => (int) $s)->unique()->values()->all());
        $this->assertEquals(5100, DB::table('journals')->where('store_id', 2)->where('type', 'transaction')->sum('debit'));
    }

    public function test_daftar_batal_dan_ubah_hanya_transaksi_toko_perangkat(): void
    {
        [, $pcs] = $this->makeGood('Mie', 1000, 1500);
        $this->loadingToko(1, $pcs, 10);
        $this->loadingToko(2, $pcs, 10);

        [$hpA, $tokenA] = $this->perangkat(1, 'HPA');
        [, $tokenB]     = $this->perangkat(2, 'HPB');
        $kasir1 = $this->kasirToko(1);
        $kasir2 = $this->kasirToko(2);

        $a1 = $this->jualan($kasir1->id, $pcs, 1, 1500, 'HPA-1');
        $a2 = $this->jualan($kasir1->id, $pcs, 2, 1500, 'HPA-2');
        $b1 = $this->jualan($kasir2->id, $pcs, 1, 1500, 'HPB-1');
        $b2 = $this->jualan($kasir2->id, $pcs, 2, 1500, 'HPB-2');
        [$idA1] = $this->kirim($tokenA, $a1, $a2);
        [$idB1] = $this->kirim($tokenB, $b1, $b2);

        // Admin menghapus A1 dan B1 di web.
        DB::table('transactions')->whereIn('id', [$idA1, $idB1])->update(['deleted_at' => now(), 'updated_at' => now()]);

        $uuid = fn (string $token, string $path) => array_column($this->api($token)->getJson('/api/pos/v1/transactions/' . $path)->assertOk()->json($path), 'client_uuid');

        $this->assertSame([$a1['client_uuid']], $uuid($tokenA, 'cancelled'));
        $this->assertSame([$a2['client_uuid']], $uuid($tokenA, 'changed'));
        $this->assertSame([$b1['client_uuid']], $uuid($tokenB, 'cancelled'));
        $this->assertSame([$b2['client_uuid']], $uuid($tokenB, 'changed'));

        // Perangkat A dipindah ke toko 2: transaksi lamanya sendiri tetap ikut, ditambah transaksi toko 2.
        $hpA->store_id = 2;
        $hpA->save();
        $this->assertEqualsCanonicalizing([$a1['client_uuid'], $b1['client_uuid']], $uuid($tokenA, 'cancelled'));
        $this->assertEqualsCanonicalizing([$a2['client_uuid'], $b2['client_uuid']], $uuid($tokenA, 'changed'));
        $this->assertSame([$b1['client_uuid']], $uuid($tokenB, 'cancelled'));
    }

    public function test_ganti_toko_perangkat_mengirim_katalog_penuh(): void
    {
        [$good, $pcs] = $this->makeGood('Mie', 1000, 1500);
        [$lain]       = $this->makeGood('Kopi', 1000, 2000);
        DB::table('good_unit_prices')->updateOrInsert(['store_id' => 2, 'good_unit_id' => $pcs],
            ['buy_price' => 1100, 'selling_price' => 1700, 'created_at' => now(), 'updated_at' => now()]);
        $this->loadingToko(2, $pcs, 5);
        DB::table('goods')->update(['updated_at' => now()->subDay()]);
        DB::table('good_units')->update(['updated_at' => now()->subDay()]);
        DB::table('good_unit_prices')->update(['updated_at' => now()->subDay()]);

        [$device, $token] = $this->perangkat(1, 'HP1');
        $full = $this->api($token)->getJson('/api/pos/v1/catalog')->assertOk()->assertJsonPath('full', true);
        $this->assertEquals(1500, collect($full->json('goods'))->firstWhere('id', $good)['units'][0]['selling_price']);
        $since = $full->json('server_time');
        $this->api($token)->getJson('/api/pos/v1/catalog?since=' . urlencode($since))->assertOk()
            ->assertJsonPath('full', false)->assertJsonCount(0, 'goods');

        // Mengganti nama saja tidak membuat katalog dikirim penuh.
        $super = $this->admin('superadmin');
        $this->travel(1)->minutes();
        $this->actingAs($super, 'admin')->post('/admin/kasir-hp/' . $device->id . '/ubah', ['name' => 'HP Kasir', 'menus' => ['kasir'], 'store_id' => 1])
            ->assertSessionHasNoErrors();
        $this->assertNull($device->fresh()->store_changed_at);

        // Admin memindah perangkat ke Jadigrosir.
        $this->actingAs($super, 'admin')->post('/admin/kasir-hp/' . $device->id . '/ubah', ['name' => 'HP Kasir', 'menus' => ['kasir'], 'store_id' => 2])
            ->assertSessionHasNoErrors()->assertSessionHas('kasir_hp_ok', fn ($pesan) => str_contains($pesan, 'diunduh ulang semua'));
        $this->assertNotNull($device->fresh()->store_changed_at);
        $this->app['auth']->forgetGuards();

        // Tarikan perubahan dari HP (since sebelum pindah) dijawab penuh dengan harga & stok toko 2.
        $this->travel(1)->minutes();
        $baru = $this->api($token)->getJson('/api/pos/v1/catalog?since=' . urlencode($since))->assertOk()->assertJsonPath('full', true);
        $this->assertEqualsCanonicalizing([$good, $lain], array_column($baru->json('goods'), 'id'));
        $mie = collect($baru->json('goods'))->firstWhere('id', $good);
        $this->assertEquals([1700, 5], [$mie['units'][0]['selling_price'], $mie['stock_estimate']]);
        $this->api($token)->getJson('/api/pos/v1/ping')->assertJsonPath('device.store.name', 'Jadigrosir');

        // Sesudah itu kembali hanya perubahan.
        $this->api($token)->getJson('/api/pos/v1/catalog?since=' . urlencode($baru->json('server_time')))->assertOk()
            ->assertJsonPath('full', false)->assertJsonCount(0, 'goods');
    }

    public function test_halaman_kasir_hp_dan_tutup_kasir_menyebut_toko_perangkat(): void
    {
        $super = $this->admin('superadmin');
        $this->actingAs($super, 'admin')->post('/admin/kasir-hp', ['name' => 'PC Jadigrosir', 'jenis' => 'pc', 'store_id' => 2])
            ->assertSessionHas('kasir_hp_pair', fn ($p) => $p['toko'] === 'Jadigrosir');
        $pc = PosDevice::where('name', 'PC Jadigrosir')->firstOrFail();
        $this->followingRedirects()->actingAs($super, 'admin')->post('/admin/kasir-hp/' . $pc->id . '/kode-pasang')
            ->assertOk()->assertSee('Kode pasang untuk PC Jadigrosir (' . $pc->code . ')</b> <span class="kh-muted">· toko Jadigrosir</span>', false);

        // Transaksi ditolak dari perangkat toko 2: daftar menyebut tokonya.
        $token = $pc->issueToken();
        $this->app['auth']->forgetGuards();
        $sale = $this->jualan($this->kasirToko(2)->id, 999999, 1, 1500, $pc->code . '-1');
        $this->api($token)->postJson('/api/pos/v1/transactions', ['transactions' => [$sale]])->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->actingAs($super, 'admin')->get('/admin/kasir-hp')->assertOk()->assertSee($pc->code . ' <span class="kh-muted">· Jadigrosir</span>', false);

        // Tutup Kasir: hanya perangkat toko aktif.
        $this->perangkat(1, 'HPNTN');
        $this->assertSame(['HPNTN'], TokoAktif::pakai(1, fn () => array_column(TutupKasir::devices(), 'code')));
        $this->assertSame([$pc->code], TokoAktif::pakai(2, fn () => array_column(TutupKasir::devices(), 'code')));
    }
}
