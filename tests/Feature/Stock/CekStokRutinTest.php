<?php

namespace Tests\Feature\Stock;

use App\Models\PosDevice;
use App\Models\StockCheckSchedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tugas cek stok rutin: jadwal sekali di admin, tugas harian dibuat saat menu
 * Cek Stok di Kasir HP dibuka, pegawai menghitung buta, owner melihat hasil.
 * Tabel dibuat sekali lewat PDO terpisah (DDL di koneksi tes meng-commit transaksi tes).
 */
class CekStokRutinTest extends StockTestCase
{
    use TabelSidakObral;

    private static bool $tabelSiap = false;

    private string $token;
    private int $rina;
    private int $doni;

    protected function setUp(): void
    {
        $this->siapkanTabelSidakObral();
        if (! self::$tabelSiap) {
            self::$tabelSiap = true;
            try {
                $this->siapkanTabel();
            } catch (\PDOException $e) {
                // Database tes tidak ada: parent::setUp() akan melewati tes.
            }
        }

        parent::setUp();

        $this->rina = DB::table('cashiers')->insertGetId(['store_id' => 1, 'name' => 'Rina', 'email' => 'rina_' . uniqid(), 'password' => 'x', 'is_active' => 1]);
        $this->doni = DB::table('cashiers')->insertGetId(['store_id' => 1, 'name' => 'Doni', 'email' => 'doni_' . uniqid(), 'password' => 'x', 'is_active' => 1]);
        $device = PosDevice::forceCreate(['store_id' => 1, 'name' => 'HP Toko', 'code' => 'HP' . random_int(100, 999), 'is_active' => true, 'menus' => 'kasir']);
        $this->token = $device->issueToken();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function siapkanTabel(): void
    {
        $pdo = new \PDO(
            'mysql:host=' . (getenv('TEST_DB_HOST') ?: '127.0.0.1') . ';port=' . (getenv('TEST_DB_PORT') ?: '3306') . ';dbname=' . (getenv('TEST_DB_DATABASE') ?: 'kuncen_test'),
            getenv('TEST_DB_USERNAME') ?: 'root', getenv('TEST_DB_PASSWORD') ?: ''
        );
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $punya = fn ($tabel, $kolom) => $pdo->query("show columns from `$tabel` like '$kolom'")->fetch() !== false;
        $jalankan = function (string $file, callable $lewati) use ($pdo) {
            $sql = preg_replace('/^--.*$/m', '', file_get_contents(dirname(__DIR__, 3) . '/docs/sql/' . $file));
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
                if (! str_contains($statement, '`migrations`') && ! $lewati($statement)) {
                    $pdo->exec($statement);
                }
            }
        };
        if (! in_array('pos_devices', $pdo->query('show tables')->fetchAll(\PDO::FETCH_COLUMN))) {
            $kolomUuid = $punya('transactions', 'client_uuid');
            $jalankan('2026-11-23-kasir-hp-tahap1.sql', fn ($s) => $kolomUuid && str_starts_with($s, 'ALTER TABLE `transactions`'));
        }
        if (! $punya('cashiers', 'jenis')) {
            $jalankan('2026-12-06-pegawai-dan-menu-perangkat.sql', fn ($s) => false);
        }
        $jalankan('2026-12-23-cek-stok-rutin.sql', fn ($s) => (str_contains($s, 'ALTER TABLE `stock_inspections`') && $punya('stock_inspections', 'stock_check_schedule_id'))
            || (str_contains($s, 'ALTER TABLE `stock_inspection_details`') && $punya('stock_inspection_details', 'cashier_id')));
        if (! $punya('stock_check_schedules', 'name')) {
            $jalankan('2026-12-28-beberapa-tugas-cek-stok.sql', fn ($s) => false);
        }
    }

    private function api(): self
    {
        return $this->withHeader('Authorization', 'Bearer ' . $this->token);
    }

    /** 2 barang tetap + 3 barang berstok lain (calon acak) + 1 barang tanpa stok. */
    private function siapkanBarang(): array
    {
        $ids = [];
        foreach (['Rokok A' => 10, 'Susu B' => 6, 'Kopi C' => 3, 'Teh D' => 4, 'Gula E' => 2] as $nama => $stok) {
            [$good, $pcs] = $this->makeGood($nama);
            $this->load($pcs, $stok, 1000);
            $ids[$nama] = $good;
        }
        [$ids['Habis F']] = $this->makeGood('Habis F');

        return $ids;
    }

    private function simpanJadwal(array $barang, array $pegawai, array $extra = [])
    {
        return $this->actingAs($this->admin('superadmin'), 'admin')->post('/admin/kasir-hp/cek-stok', $extra + [
            'store_id' => 1, 'is_active' => 1, 'check_time' => '20:30', 'days' => [1, 2, 3, 4, 5, 6],
            'fixed_good_ids' => [$barang['Susu B'], $barang['Rokok A']], 'random_count' => 2, 'cashier_ids' => $pegawai,
        ]);
    }

    public function test_jadwal_sekali_tugas_harian_dikerjakan_pegawai_dan_terlihat_owner(): void
    {
        $barang = $this->siapkanBarang();
        $this->simpanJadwal($barang, [$this->rina, $this->doni])->assertRedirect();

        $jadwal = StockCheckSchedule::semuaToko(1)->first();
        $this->assertSame([$barang['Susu B'], $barang['Rokok A']], $jadwal->barangTetap());
        $this->assertSame('1,2,3,4,5,6', $jadwal->days);

        // HP menerima jadwal lewat ping (menu & pengingat)
        $this->api()->getJson('/api/pos/v1/ping')->assertOk()
            ->assertJsonPath('device.cek_stok.time', '20:30')
            ->assertJsonPath('device.cek_stok.cashier_ids', [$this->doni, $this->rina]); // urut nama

        // Senin 20:00: belum waktunya, belum ada sesi
        Carbon::setTestNow('2026-12-21 20:00:00');
        $this->api()->getJson('/api/pos/v1/stock-check/today?cashier_id=' . $this->rina)->assertOk()
            ->assertJsonPath('status', 'belum')->assertJsonPath('task', null);
        $this->assertSame(0, DB::table('stock_inspections')->whereNotNull('stock_check_schedule_id')->count());

        // 20:35: sesi hari ini dibuat: 2 tetap (urut) + 2 acak berstok, tanpa stok sistem
        Carbon::setTestNow('2026-12-21 20:35:00');
        $r = $this->api()->getJson('/api/pos/v1/stock-check/today?cashier_id=' . $this->rina)->assertOk()
            ->assertJsonPath('status', 'ada')->assertJsonPath('task.total', 4)->assertJsonPath('task.counted', 0);
        $items = $r->json('task.items');
        $this->assertSame([$barang['Susu B'], $barang['Rokok A']], [$items[0]['good_id'], $items[1]['good_id']]);
        $acak = [$items[2]['good_id'], $items[3]['good_id']];
        $this->assertEmpty(array_diff($acak, [$barang['Kopi C'], $barang['Teh D'], $barang['Gula E']]), 'acak hanya dari barang berstok di luar barang tetap');
        $this->assertArrayNotHasKey('system_stock', $items[0]);
        $taskId = $r->json('task.id');

        // Pegawai lain (siapa saja yang jaga) mendapat sesi yang sama
        $this->api()->getJson('/api/pos/v1/stock-check/today?cashier_id=' . $this->doni)->assertOk()->assertJsonPath('task.id', $taskId);

        // Pegawai yang tidak dicentang ditolak (422, bukan 403)
        $lain = $this->cashier();
        $this->api()->getJson('/api/pos/v1/stock-check/today?cashier_id=' . $lain->id)->assertStatus(422)
            ->assertJsonPath('code', 'cek_stok_denied');

        // Rina menghitung Susu (sistem 6, fisik 5), Doni sisanya
        $this->api()->postJson("/api/pos/v1/stock-check/$taskId/count", ['cashier_id' => $this->rina, 'good_id' => $barang['Susu B'], 'real_stock' => 5])
            ->assertOk()->assertJsonPath('task.counted', 1)->assertJsonPath('task.items.0.real_stock', 5)->assertJsonPath('task.items.0.by', 'Rina');
        $d = DB::table('stock_inspection_details')->where('stock_inspection_id', $taskId)->where('good_id', $barang['Susu B'])->first();
        $this->assertEquals(6, $d->system_stock);
        $this->assertEquals(-1, $d->difference);
        $this->assertSame($this->rina, (int) $d->cashier_id);

        // Barang di luar daftar ditolak
        $this->api()->postJson("/api/pos/v1/stock-check/$taskId/count", ['cashier_id' => $this->doni, 'good_id' => $barang['Habis F'], 'real_stock' => 1])
            ->assertStatus(422);

        // Belum semua dihitung: belum bisa selesai
        $this->api()->postJson("/api/pos/v1/stock-check/$taskId/finish", ['cashier_id' => $this->doni])->assertStatus(422);

        foreach (array_slice($items, 1) as $item) {
            $this->api()->postJson("/api/pos/v1/stock-check/$taskId/count", ['cashier_id' => $this->doni, 'good_id' => $item['good_id'], 'real_stock' => 2])->assertOk();
        }
        $this->api()->postJson("/api/pos/v1/stock-check/$taskId/finish", ['cashier_id' => $this->doni])->assertOk()
            ->assertJsonPath('task.counted', 4)->assertJsonPath('task.counted_by', 'Doni, Rina');

        $sesi = DB::table('stock_inspections')->where('id', $taskId)->first();
        $this->assertNotNull($sesi->finished_at);
        $this->assertSame('cashier', $sesi->role);
        $this->assertSame(1, (int) $sesi->store_id);

        // Sudah selesai: tidak bisa diubah lagi
        $this->api()->postJson("/api/pos/v1/stock-check/$taskId/count", ['cashier_id' => $this->rina, 'good_id' => $barang['Susu B'], 'real_stock' => 6])
            ->assertStatus(422);
        // Stok tidak diubah
        $this->assertEquals(6, $this->stock($barang['Susu B']));

        // Owner melihat hasil hari ini dan hari jadwal yang tidak dikerjakan (Sabtu kemarin dulu; Minggu libur)
        $this->actingAs($this->admin('superadmin'), 'admin')->get('/admin/kasir-hp/cek-stok?toko=1&tugas=' . $jadwal->id)->assertOk()
            ->assertSee('Selesai')->assertSee('Doni, Rina')->assertSee('Susu B');

        // Buka biasa: tab Hasil dulu. Ubah tugas: tab Atur Tugas.
        $this->get('/admin/kasir-hp/cek-stok?toko=1')->assertOk()->assertViewHas('tab', 'hasil');
        $this->get('/admin/kasir-hp/cek-stok?toko=1&tugas=' . $jadwal->id)->assertOk()->assertViewHas('tab', 'atur');

        // Kotak di Beranda: hari ini, dan besok paginya sebagai Kemarin
        $r = $this->get('/admin')->assertOk()->assertSee('Cek Stok Rutin')->assertSeeInOrder(['Hari ini', '1 dari 1 tugas selesai', 'Doni, Rina', 'detail', 'Kemarin', 'tidak ada tugas']);
        $hariIni = $r->viewData('cekStok')['Hari ini'];
        $ringkas = \App\Models\StockInspection::find($taskId)->summary();
        $this->assertGreaterThan(0, $ringkas['minus']);
        $this->assertSame($ringkas['minus'], $hariIni['minus']);
        $this->assertEqualsWithDelta(abs($ringkas['minus_value']), $hariIni['minus_value'], 0.001);
        Carbon::setTestNow('2026-12-22 08:00:00');
        $this->get('/admin')->assertOk()->assertSeeInOrder(['Hari ini', '0 dari 1 tugas selesai', 'Belum waktunya', 'mulai jam 20:30', 'Kemarin', '1 dari 1 tugas selesai', 'Doni, Rina']);
        Carbon::setTestNow('2026-12-22 21:00:00');
        StockCheckSchedule::whereKey($jadwal->id)->update(['created_at' => '2026-12-20 08:00:00']); // dibuat sebelum hari jadwal
        $this->get('/admin')->assertOk()->assertSee('Belum dikerjakan');
        StockCheckSchedule::whereKey($jadwal->id)->update(['is_active' => false]);
        $this->get('/admin')->assertOk()->assertDontSee('Belum dikerjakan')->assertSee('1 dari 1 tugas selesai');
        StockCheckSchedule::whereKey($jadwal->id)->update(['is_active' => true]);
        $this->actingAs($this->admin(), 'admin')->get('/admin')->assertOk()->assertDontSee('Lihat semua hasil');

        // Minggu (bukan hari jadwal): libur
        Carbon::setTestNow('2026-12-27 21:00:00');
        $this->api()->getJson('/api/pos/v1/stock-check/today?cashier_id=' . $this->rina)->assertOk()->assertJsonPath('status', 'libur');
    }

    public function test_pengecek_non_kasir_di_hp_pribadi_tanpa_menu_kasir(): void
    {
        $barang = $this->siapkanBarang();
        $gudang = DB::table('cashiers')->insertGetId(['store_id' => 1, 'name' => 'Agus Gudang', 'jenis' => 'non_kasir', 'email' => null, 'password' => null, 'is_active' => 1]);
        $hp = PosDevice::forceCreate(['store_id' => 1, 'name' => 'HP Agus', 'code' => 'HP' . random_int(1000, 9999), 'is_active' => true, 'menus' => 'absen', 'cashier_id' => $gudang]);
        $tokenAgus = $hp->issueToken();

        // Pegawai non-kasir tampil dan bisa dicentang
        $this->actingAs($this->admin('superadmin'), 'admin')->get('/admin/kasir-hp/cek-stok?toko=1')->assertOk()->assertSee('Agus Gudang (non-kasir)');
        $this->simpanJadwal($barang, [$this->rina, $gudang])->assertRedirect();
        $this->assertEqualsCanonicalizing([$this->rina, $gudang], StockCheckSchedule::semuaToko(1)->first()->pegawai());

        Carbon::setTestNow('2026-12-21 20:35:00');
        $agus = fn () => $this->withHeader('Authorization', 'Bearer ' . $tokenAgus);
        $agus()->getJson('/api/pos/v1/ping')->assertOk()->assertJsonPath('device.menus', ['absen'])
            ->assertJsonPath('device.cek_stok.pegawai', [['id' => $gudang, 'name' => 'Agus Gudang'], ['id' => $this->rina, 'name' => 'Rina']]);

        // HP pribadi tanpa menu Kasir: pemiliknya bisa mengerjakan sampai selesai
        $r = $agus()->getJson('/api/pos/v1/stock-check/today?cashier_id=' . $gudang)->assertOk()->assertJsonPath('task.total', 4);
        $id = $r->json('task.id');
        foreach ($r->json('task.items') as $item) {
            $agus()->postJson("/api/pos/v1/stock-check/$id/count", ['cashier_id' => $gudang, 'good_id' => $item['good_id'], 'real_stock' => 2])->assertOk();
        }

        // ... tetapi tidak atas nama pegawai lain
        $agus()->postJson("/api/pos/v1/stock-check/$id/finish", ['cashier_id' => $this->rina])->assertStatus(422)->assertJsonPath('code', 'cek_stok_denied');
        $agus()->postJson("/api/pos/v1/stock-check/$id/finish", ['cashier_id' => $gudang])->assertOk()->assertJsonPath('task.counted_by', 'Agus Gudang');

        // Data kasir tetap tertutup untuk HP pribadi
        $agus()->getJson('/api/pos/v1/catalog')->assertStatus(403)->assertJsonPath('code', 'menu_off');

        // HP bersama (menu Kasir): pegawai non-kasir juga boleh dipilih sebagai pengecek
        $this->api()->getJson('/api/pos/v1/stock-check/today?cashier_id=' . $gudang)->assertOk()->assertJsonPath('task.id', $id);
    }

    public function test_jadwal_nonaktif_dan_daftar_kosong(): void
    {
        $barang = $this->siapkanBarang();

        $this->simpanJadwal($barang, [$this->rina], ['fixed_good_ids' => [], 'random_count' => 0])
            ->assertSessionHasErrors('random_count');

        $this->simpanJadwal($barang, [$this->rina], ['is_active' => 0])->assertRedirect();
        Carbon::setTestNow('2026-12-22 21:00:00');
        $this->api()->getJson('/api/pos/v1/stock-check/today?cashier_id=' . $this->rina)->assertOk()->assertJsonPath('status', 'off');
        $this->api()->getJson('/api/pos/v1/ping')->assertOk()->assertJsonPath('device.cek_stok', null);
    }

    /** Admin menekan "Selesai Sidak" saat belum ada yang dihitung: tugas hari itu harus tetap bisa dibuka di HP. */
    public function test_selesai_sidak_kosong_tidak_mengunci_tugas_hari_ini(): void
    {
        $barang = $this->siapkanBarang();
        $this->simpanJadwal($barang, [$this->rina])->assertRedirect();
        Carbon::setTestNow('2026-12-21 20:35:00');
        $buka = fn () => $this->api()->getJson('/api/pos/v1/stock-check/today?cashier_id=' . $this->rina);
        $id   = $buka()->assertOk()->json('task.id');

        $this->actingAs($this->admin('superadmin'), 'admin')->post("/admin/sidak-stok/$id/selesai")->assertRedirect();
        $buka()->assertOk()->assertJsonPath('status', 'ada')->assertJsonPath('task.id', $id)->assertJsonPath('task.finished_at', null);

        // Sesi yang telanjur dibuang oleh versi lama (penyebab "jadwal tidak bisa dibuka lagi") dipulihkan
        DB::table('stock_inspections')->where('id', $id)->update(['deleted_at' => now()]);
        $buka()->assertOk()->assertJsonPath('task.id', $id)->assertJsonPath('task.total', 4);
    }

    /** Tugas yang keliru diselesaikan bisa dibuka lagi (hari ini) atau dibuang (hari lalu); tidak kalau sudah jadi opname. */
    public function test_tugas_keliru_selesai_bisa_dibatalkan_admin(): void
    {
        $barang = $this->siapkanBarang();
        $this->simpanJadwal($barang, [$this->rina], ['random_count' => 0])->assertRedirect();
        Carbon::setTestNow('2026-12-21 20:35:00');
        $buka = fn () => $this->api()->getJson('/api/pos/v1/stock-check/today?cashier_id=' . $this->rina)->assertOk();
        $id   = $buka()->json('task.id');
        $isi  = function () use ($id, $barang) {
            foreach (['Susu B', 'Rokok A'] as $nama) {
                $this->api()->postJson("/api/pos/v1/stock-check/$id/count", ['cashier_id' => $this->rina, 'good_id' => $barang[$nama], 'real_stock' => 0])->assertOk();
            }
            $this->api()->postJson("/api/pos/v1/stock-check/$id/finish", ['cashier_id' => $this->rina])->assertOk();
        };
        $admin = fn () => $this->actingAs($this->admin('superadmin'), 'admin');

        $isi();
        $admin()->get("/admin/sidak-stok/$id")->assertOk()->assertSee('Buka lagi, lanjutkan hitungan');
        $admin()->post("/admin/sidak-stok/$id/buka-lagi")->assertRedirect();
        $buka()->assertJsonPath('task.id', $id)->assertJsonPath('task.finished_at', null)->assertJsonPath('task.counted', 2);

        $this->api()->postJson("/api/pos/v1/stock-check/$id/finish", ['cashier_id' => $this->rina])->assertOk();
        $admin()->post("/admin/sidak-stok/$id/buka-lagi", ['ulang' => 1])->assertRedirect();
        $buka()->assertJsonPath('task.id', $id)->assertJsonPath('task.counted', 0)->assertJsonPath('task.total', 2);

        // Sudah dijadikan Stock Opname: tidak bisa dibatalkan
        $isi();
        DB::table('stock_inspections')->where('id', $id)->update(['stock_opname_id' => 1]);
        $admin()->post("/admin/sidak-stok/$id/buka-lagi", ['ulang' => 1])->assertStatus(409);
        $this->assertSame(2, DB::table('stock_inspection_details')->where('stock_inspection_id', $id)->count());
        DB::table('stock_inspections')->where('id', $id)->update(['stock_opname_id' => null]);

        // Besoknya: hasil keliru hanya bisa dibuang, tugas hari baru tidak terganggu
        Carbon::setTestNow('2026-12-22 20:35:00');
        $admin()->get("/admin/sidak-stok/$id")->assertOk()->assertSee('Buang hasil ini')->assertDontSee('Buka lagi, lanjutkan hitungan');
        $admin()->post("/admin/sidak-stok/$id/buka-lagi")->assertRedirect(route('admin.sidak.index'));
        $this->assertNotNull(DB::table('stock_inspections')->where('id', $id)->value('deleted_at'));
        $this->assertNotSame($id, $buka()->json('task.id'));
        $this->assertEquals(10, $this->stock($barang['Rokok A'])); // stok tidak pernah berubah

        // Sidak biasa (bukan tugas rutin) tidak ikut bisa dibuka lagi
        $biasa = DB::table('stock_inspections')->insertGetId(['store_id' => 1, 'role' => 'admin', 'role_id' => 1, 'finished_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $admin()->post("/admin/sidak-stok/$biasa/buka-lagi")->assertStatus(409);
    }

    public function test_beberapa_tugas_sehari_pegawai_memilih_dan_bisa_diganti(): void
    {
        $barang = $this->siapkanBarang();
        $this->simpanJadwal($barang, [$this->rina], ['name' => 'Rokok', 'fixed_good_ids' => [$barang['Rokok A']], 'random_count' => 1, 'check_time' => '08:00'])->assertRedirect();
        $this->simpanJadwal($barang, [$this->rina, $this->doni], ['name' => 'Minuman', 'fixed_good_ids' => [$barang['Susu B'], $barang['Kopi C']], 'random_count' => 1, 'check_time' => '09:00'])->assertRedirect();
        $this->simpanJadwal($barang, [$this->rina, $this->doni], ['name' => 'Malam', 'fixed_good_ids' => [$barang['Teh D']], 'random_count' => 0, 'check_time' => '20:30'])->assertRedirect();
        $semua = StockCheckSchedule::semuaToko(1);
        $this->assertSame(['Rokok', 'Minuman', 'Malam'], $semua->pluck('name')->all());
        // Pegawai sama untuk semua tugas, termasuk tugas yang dibuat lebih dulu
        $this->assertEqualsCanonicalizing([$this->rina, $this->doni], $semua[0]->pegawai());
        [$rokok, $minuman, $malam] = $semua->pluck('id')->all();

        Carbon::setTestNow('2026-12-21 10:00:00');
        $daftar = fn ($siapa) => $this->api()->getJson('/api/pos/v1/stock-check/tasks?cashier_id=' . $siapa)->assertOk()->json('tasks');
        $buka   = fn ($siapa, $tugas = null) => $this->api()->getJson('/api/pos/v1/stock-check/today?cashier_id=' . $siapa . ($tugas ? '&schedule_id=' . $tugas : ''))->assertOk();

        $this->assertSame([['Rokok', 'siap', 2, 0], ['Minuman', 'siap', 3, 0], ['Malam', 'belum', 1, 0]],
            array_map(fn ($t) => [$t['name'], $t['status'], $t['total'], $t['counted']], $daftar($this->rina)));
        $this->assertSame(0, DB::table('stock_inspections')->whereNotNull('stock_check_schedule_id')->count(), 'melihat daftar belum membuat sesi');

        // Rina memilih Minuman; acaknya bukan barang tetap tugas lain (sisa hanya Gula E)
        $r  = $buka($this->rina, $minuman)->assertJsonPath('task.total', 3);
        $id = $r->json('task.id');
        $this->assertSame([$barang['Susu B'], $barang['Kopi C'], $barang['Gula E']], array_column($r->json('task.items'), 'good_id'));
        $this->api()->postJson("/api/pos/v1/stock-check/$id/count", ['cashier_id' => $this->rina, 'good_id' => $barang['Susu B'], 'real_stock' => 6])->assertOk();

        // Rina batal: Doni melihat kemajuannya dan melanjutkan sesi yang sama
        $t = $daftar($this->doni)[1];
        $this->assertSame(['berjalan', 1, 3, 'Rina'], [$t['status'], $t['counted'], $t['total'], $t['by']]);
        $buka($this->doni, $minuman)->assertJsonPath('task.id', $id)->assertJsonPath('task.items.0.by', 'Rina');
        foreach (['Kopi C', 'Gula E'] as $nama) {
            $this->api()->postJson("/api/pos/v1/stock-check/$id/count", ['cashier_id' => $this->doni, 'good_id' => $barang[$nama], 'real_stock' => 1])->assertOk();
        }
        $this->api()->postJson("/api/pos/v1/stock-check/$id/finish", ['cashier_id' => $this->doni])->assertOk()->assertJsonPath('task.counted_by', 'Doni, Rina');

        // Tugas lain tidak ikut selesai. Gula E sudah dicek hari ini, jadi Rokok tidak mendapat barang acak lagi
        $this->assertSame(['siap', 'selesai', 'belum'], array_column($daftar($this->doni), 'status'));
        $buka($this->doni, $rokok)->assertJsonPath('task.total', 1);
        $buka($this->doni, $malam)->assertJsonPath('status', 'belum')->assertJsonPath('task', null);

        // Ping: tiap tugas + tanda selesai; time/days gabungan untuk aplikasi lama
        $cek = $this->api()->getJson('/api/pos/v1/ping')->assertOk()->json('device.cek_stok');
        $this->assertSame('08:00', $cek['time']);
        $this->assertSame([[$rokok, null], [$minuman, '2026-12-21'], [$malam, null]], array_map(fn ($t) => [$t['id'], $t['selesai']], $cek['tugas']));

        // Aplikasi lama (tanpa schedule_id) mendapat tugas yang belum selesai
        $lama = $buka($this->rina)->assertJsonPath('task.total', 1)->json('task.items.0.good_id');
        $this->assertSame($barang['Rokok A'], $lama);

        // Ubah satu tugas tidak menyentuh tugas lain; riwayat menampilkan nama tugas
        $this->simpanJadwal($barang, [$this->rina], ['id' => $malam, 'name' => 'Tutup toko', 'fixed_good_ids' => [$barang['Teh D']], 'random_count' => 0])->assertRedirect();
        $this->assertSame(['Rokok', 'Minuman', 'Tutup toko'], StockCheckSchedule::semuaToko(1)->pluck('name')->all());
        $this->actingAs($this->admin('superadmin'), 'admin')->get('/admin/kasir-hp/cek-stok?toko=1')->assertOk()
            ->assertSee('Tutup toko')->assertSee('+ Tugas baru')->assertDontSee('Simpan tugas');

        // Tugas dihapus: hasilnya tetap ada, HP mendapat pesan jelas
        $this->actingAs($this->admin('superadmin'), 'admin')->post("/admin/kasir-hp/cek-stok/$minuman/hapus")->assertRedirect();
        $this->assertNotNull(DB::table('stock_inspections')->where('id', $id)->whereNull('deleted_at')->first());
        $this->api()->getJson('/api/pos/v1/stock-check/today?cashier_id=' . $this->rina . '&schedule_id=' . $minuman)->assertStatus(422);
    }

    public function test_bagi_satu_tugas_menjadi_beberapa(): void
    {
        $barang = $this->siapkanBarang();
        $isi    = array_values(array_intersect_key($barang, array_flip(['Rokok A', 'Susu B', 'Kopi C', 'Teh D', 'Gula E'])));
        $this->simpanJadwal($barang, [$this->rina], ['name' => 'Harian', 'fixed_good_ids' => $isi, 'random_count' => 3])->assertRedirect();
        $id = StockCheckSchedule::semuaToko(1)->first()->id;

        $this->post("/admin/kasir-hp/cek-stok/$id/bagi", ['jumlah' => 6])->assertSessionHasErrors('jumlah');
        $this->post("/admin/kasir-hp/cek-stok/$id/bagi", ['jumlah' => 2])->assertRedirect()->assertSessionHas('cek_stok_ok');

        $semua = StockCheckSchedule::semuaToko(1);
        $this->assertSame(['Harian 1', 'Harian 2'], $semua->pluck('name')->all());
        $this->assertSame([array_slice($isi, 0, 3), array_slice($isi, 3)], $semua->map(fn ($s) => $s->barangTetap())->all());
        $this->assertSame([2, 1], $semua->pluck('random_count')->all());
        $this->assertSame([[$this->rina], [$this->rina]], $semua->map(fn ($s) => $s->pegawai())->all());
        $this->assertSame($id, $semua[0]->id);
    }
}
