<?php

namespace Tests\Feature\Stock;

use App\Cashier;
use App\Models\AttendanceLog;
use App\Models\AttendancePlace;
use App\Models\PosDevice;
use App\Services\RekapAbsen;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Absensi pegawai dari HP pribadi (menu Absen): API, hitungan rekap, dan halaman owner.
 * Tabel dibuat sekali dari docs/sql lewat PDO terpisah (DDL di koneksi tes meng-commit transaksi tes).
 */
class AbsensiTest extends StockTestCase
{
    private static bool $tabelSiap = false;

    private string $token;
    private PosDevice $device;
    private int $budi;

    protected function setUp(): void
    {
        if (! self::$tabelSiap) {
            self::$tabelSiap = true;
            try {
                $this->siapkanTabel();
            } catch (\PDOException $e) {
                // Database tes tidak ada: parent::setUp() akan melewati tes.
            }
        }

        parent::setUp();

        $this->budi   = DB::table('cashiers')->insertGetId(['store_id' => 1, 'name' => 'Budi', 'jenis' => 'non_kasir', 'is_active' => 1]);
        $this->device = PosDevice::forceCreate(['store_id' => 1, 'name' => 'HP Budi', 'code' => 'HP' . random_int(100, 999), 'is_active' => true, 'menus' => 'absen', 'cashier_id' => $this->budi]);
        $this->token  = $this->device->issueToken();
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
        if (! in_array('transactions', $pdo->query('show tables')->fetchAll(\PDO::FETCH_COLUMN))) {
            $pdo->exec(file_get_contents(dirname(__DIR__, 3) . '/database/schema/kuncen-schema.sql'));
        }
        $jalankan = function (string $file, callable $lewati) use ($pdo) {
            $sql = preg_replace('/^--.*$/m', '', file_get_contents(dirname(__DIR__, 3) . '/docs/sql/' . $file));
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
                if (! str_contains($statement, '`migrations`') && ! $lewati($statement)) {
                    $pdo->exec($statement);
                }
            }
        };
        $kolomUuid = $pdo->query("show columns from transactions like 'client_uuid'")->fetch() !== false;
        $jalankan('2026-11-23-kasir-hp-tahap1.sql', fn ($s) => $kolomUuid && str_starts_with($s, 'ALTER TABLE `transactions`'));
        if ($pdo->query("show columns from cashiers like 'jenis'")->fetch() === false) {
            $jalankan('2026-12-06-pegawai-dan-menu-perangkat.sql', fn ($s) => false);
        }
        $jalankan('2026-12-08-absensi-pegawai.sql', fn ($s) => false);
    }

    private function api(): self
    {
        return $this->withHeader('Authorization', 'Bearer ' . $this->token);
    }

    private function kirim(array $logs, ?string $sentAt = null)
    {
        return $this->api()->postJson('/api/pos/v1/attendance', ['sent_at' => $sentAt ?? now()->toIso8601String(), 'logs' => $logs]);
    }

    private function log(string $type, ?string $tapped = null, array $extra = []): array
    {
        return ['client_uuid' => (string) Str::uuid(), 'type' => $type, 'tapped_at' => $tapped ?? now()->toIso8601String()] + $extra;
    }

    /** Catatan untuk hitungan rekap (tidak disimpan). */
    private function c(string $type, string $at, array $extra = []): AttendanceLog
    {
        $l = new AttendanceLog(['type' => $type, 'at' => Carbon::parse($at), 'source' => 'hp', 'cashier_id' => 1] + $extra);
        $l->id = random_int(1, 1000000);

        return $l;
    }

    public function test_absen_tersimpan_atas_nama_pemilik_hp_dengan_jam_server(): void
    {
        Carbon::setTestNow('2026-12-08 08:00:00');
        $masuk = $this->log('masuk', null, ['lat' => -7.7956, 'lng' => 110.3695, 'accuracy' => 12]);

        $this->kirim([$masuk])->assertOk()
             ->assertJsonPath('results.0.status', 'saved')
             ->assertJsonPath('today.0.type', 'masuk');

        $log = AttendanceLog::where('client_uuid', $masuk['client_uuid'])->first();
        $this->assertSame($this->budi, $log->cashier_id);
        $this->assertSame($this->device->id, (int) $log->pos_device_id);
        $this->assertSame('2026-12-08 08:00:00', $log->at->format('Y-m-d H:i:s'));
        $this->assertFalse($log->offline);
        $this->assertEqualsWithDelta(-7.7956, $log->lat, 0.00001);
        $this->assertSame(12, $log->accuracy);

        // Kirim ulang (mis. jawaban server hilang di jalan): tidak dobel.
        $this->kirim([$masuk])->assertOk()->assertJsonPath('results.0.status', 'duplicate');
        $this->assertSame(1, AttendanceLog::where('cashier_id', $this->budi)->count());

        $this->api()->getJson('/api/pos/v1/attendance/today')->assertOk()->assertJsonCount(1, 'today');
    }

    public function test_catatan_offline_memakai_lama_tertahan_bukan_jam_hp(): void
    {
        Carbon::setTestNow('2026-12-08 12:30:00');

        // Jam HP lebih cepat 2 jam, catatan tertahan 25 menit di HP (offline).
        $hpSekarang = now()->addHours(2);
        $istirahat  = $this->log('istirahat', $hpSekarang->copy()->subMinutes(25)->toIso8601String());
        $this->kirim([$istirahat], $hpSekarang->toIso8601String())->assertOk()->assertJsonPath('results.0.status', 'saved');

        $log = AttendanceLog::where('client_uuid', $istirahat['client_uuid'])->first();
        $this->assertSame('2026-12-08 12:05:00', $log->at->format('Y-m-d H:i:s'));
        $this->assertTrue($log->offline);
        $this->assertSame(1500, $log->delay_seconds);

        // Jam HP salah tapi langsung terkirim: tetap jam server, tidak ditandai offline.
        $kembali = $this->log('kembali', $hpSekarang->toIso8601String());
        $this->kirim([$kembali], $hpSekarang->toIso8601String())->assertOk();
        $log = AttendanceLog::where('client_uuid', $kembali['client_uuid'])->first();
        $this->assertSame('2026-12-08 12:30:00', $log->at->format('Y-m-d H:i:s'));
        $this->assertFalse($log->offline);

        // Tertahan lebih dari 7 hari: ditolak.
        $basi = $this->log('masuk', now()->subDays(8)->toIso8601String());
        $this->kirim([$basi])->assertOk()->assertJsonPath('results.0.status', 'rejected');
    }

    public function test_hp_tanpa_pemilik_atau_tanpa_menu_absen_ditolak(): void
    {
        DB::table('pos_devices')->where('id', $this->device->id)->update(['cashier_id' => null]);
        $this->kirim([$this->log('masuk')])->assertStatus(422)->assertJsonPath('code', 'no_owner');

        DB::table('pos_devices')->where('id', $this->device->id)->update(['cashier_id' => $this->budi, 'menus' => 'kasir']);
        $this->kirim([$this->log('masuk')])->assertStatus(403)->assertJsonPath('code', 'menu_off');
        $this->api()->getJson('/api/pos/v1/attendance/today')->assertStatus(403);

        DB::table('pos_devices')->where('id', $this->device->id)->update(['menus' => 'kasir,absen']);
        DB::table('cashiers')->where('id', $this->budi)->update(['is_active' => 0]);
        $this->kirim([$this->log('masuk')])->assertStatus(403)->assertJsonPath('code', 'owner_inactive');

        DB::table('cashiers')->where('id', $this->budi)->update(['is_active' => 1]);
        $this->kirim([['client_uuid' => 'bukan-uuid', 'type' => 'tidur', 'tapped_at' => 'x']])->assertStatus(422);
        $this->assertSame(0, AttendanceLog::count());
    }

    public function test_rekap_hari_lengkap(): void
    {
        $r = (new RekapAbsen(null, Carbon::parse('2026-12-08 20:00')))->hari(collect([
            $this->c('masuk', '2026-12-07 08:00'),
            $this->c('istirahat', '2026-12-07 12:00'),
            $this->c('kembali', '2026-12-07 12:45'),
            $this->c('istirahat', '2026-12-07 15:00'),
            $this->c('istirahat', '2026-12-07 15:01'), // tekan dua kali
            $this->c('kembali', '2026-12-07 15:15'),
            $this->c('pulang', '2026-12-07 17:00'),
        ]), Carbon::parse('2026-12-07'));

        $this->assertSame('08:00', $r['masuk']->format('H:i'));
        $this->assertSame('17:00', $r['pulang']->format('H:i'));
        $this->assertSame(60 * 60, $r['istirahat']);
        $this->assertSame(2, $r['jumlah_istirahat']);
        $this->assertSame(8 * 3600, $r['kerja']); // 9 jam di toko - 1 jam istirahat
        $this->assertSame('pulang', $r['status']);
        $this->assertSame(['7 catatan tanpa lokasi.'], $r['catatan']); // catatan uji tanpa GPS
        $this->assertSame('8 j 0 m', RekapAbsen::durasi($r['kerja']));
    }

    public function test_rekap_hari_ini_sedang_istirahat_dan_yang_tidak_jelas_tidak_ditebak(): void
    {
        $now = Carbon::parse('2026-12-08 12:20');
        $r = (new RekapAbsen(null, $now))->hari(collect([
            $this->c('masuk', '2026-12-08 08:00'),
            $this->c('istirahat', '2026-12-08 12:00'),
        ]), Carbon::parse('2026-12-08'));
        $this->assertSame('istirahat', $r['status']);
        $this->assertSame(20 * 60, $r['istirahat']);
        $this->assertSame('12:00', $r['istirahat_sejak']->format('H:i'));
        $this->assertSame(4 * 3600, $r['kerja']);

        // Pulang tanpa "Kembali kerja": lama kerja dikosongkan dan diberi catatan.
        $r = (new RekapAbsen(null, $now))->hari(collect([
            $this->c('masuk', '2026-12-07 08:00'),
            $this->c('istirahat', '2026-12-07 12:00'),
            $this->c('pulang', '2026-12-07 17:00'),
        ]), Carbon::parse('2026-12-07'));
        $this->assertNull($r['kerja']);
        $this->assertStringContainsString('tanpa tekan "Kembali kerja"', implode(' ', $r['catatan']));

        // Hari lalu tanpa "Pulang".
        $r = (new RekapAbsen(null, $now))->hari(collect([$this->c('masuk', '2026-12-07 08:00')]), Carbon::parse('2026-12-07'));
        $this->assertNull($r['kerja']);
        $this->assertContains('Tidak tekan "Pulang".', $r['catatan']);

        // Belum absen.
        $r = (new RekapAbsen(null, $now))->hari(collect(), Carbon::parse('2026-12-08'));
        $this->assertSame('belum', $r['status']);
        $this->assertNull($r['kerja']);
    }

    public function test_tanda_di_toko_atau_di_luar_toko(): void
    {
        $toko  = new AttendancePlace(['name' => 'Toko Kuncen', 'lat' => -7.7956, 'lng' => 110.3695, 'radius' => 150]);
        $rekap = new RekapAbsen(collect([$toko]), Carbon::parse('2026-12-08 20:00'));

        $dekat = $this->c('masuk', '2026-12-08 08:00', ['lat' => -7.7960, 'lng' => 110.3697, 'accuracy' => 20]); // ±50 m
        $jauh  = $this->c('kembali', '2026-12-08 13:00', ['lat' => -7.8050, 'lng' => 110.3695, 'accuracy' => 20]); // ±1 km
        $tanpa = $this->c('pulang', '2026-12-08 17:00');

        $this->assertSame('di Toko Kuncen', $rekap->tempat($dekat)['label']);
        $this->assertTrue($rekap->tempat($jauh)['luar']);
        $this->assertStringStartsWith('di luar toko (±1', $rekap->tempat($jauh)['label']);
        $this->assertSame('tanpa lokasi', $rekap->tempat($tanpa)['label']);

        $r = $rekap->hari(collect([$dekat, $this->c('istirahat', '2026-12-08 12:00', ['lat' => -7.7956, 'lng' => 110.3695]), $jauh, $tanpa]), Carbon::parse('2026-12-08'));
        $this->assertContains('1 kali absen di luar toko.', $r['catatan']);
        $this->assertContains('1 catatan tanpa lokasi.', $r['catatan']);
    }

    public function test_halaman_absensi_owner(): void
    {
        $this->actingAs($this->admin('admin'), 'admin')->get('/admin/absensi')->assertForbidden();

        $super = $this->admin('superadmin');
        // Hari ini: pemilik HP absen tampil walau belum absen.
        $this->actingAs($super, 'admin')->get('/admin/absensi')->assertOk()->assertSee('Budi')->assertSee('Belum absen');

        Carbon::setTestNow('2026-12-08 13:00:00');
        AttendanceLog::create(['cashier_id' => $this->budi, 'type' => 'masuk', 'at' => '2026-12-08 08:00:00', 'source' => 'hp']);
        AttendanceLog::create(['cashier_id' => $this->budi, 'type' => 'istirahat', 'at' => '2026-12-08 12:30:00', 'source' => 'hp']);
        $this->actingAs($super, 'admin')->get('/admin/absensi?dari=2026-12-08')->assertOk()
             ->assertSee('Istirahat sejak 12:30')->assertSee('30 m');

        // Koreksi: lupa tekan "Kembali kerja".
        $this->actingAs($super, 'admin')->post('/admin/absensi/catatan', [
            'cashier_id' => $this->budi, 'type' => 'kembali', 'tanggal' => '2026-12-08', 'jam' => '12:50', 'note' => 'lupa tekan',
        ])->assertRedirect();
        $koreksi = AttendanceLog::where('source', 'admin')->first();
        $this->assertSame('2026-12-08 12:50:00', $koreksi->at->format('Y-m-d H:i:s'));
        $this->assertSame($super->id, (int) $koreksi->created_by);
        $this->actingAs($super, 'admin')->get('/admin/absensi?dari=2026-12-08')->assertOk()->assertSee('Sedang kerja')->assertSee('koreksi admin');

        // Koreksi tidak boleh di masa depan.
        $this->actingAs($super, 'admin')->post('/admin/absensi/catatan', [
            'cashier_id' => $this->budi, 'type' => 'pulang', 'tanggal' => '2026-12-08', 'jam' => '23:00',
        ])->assertStatus(422);

        // Hapus catatan: tidak ikut dihitung, tetap tersimpan.
        $this->actingAs($super, 'admin')->post('/admin/absensi/catatan/' . $koreksi->id . '/hapus')->assertRedirect();
        $this->assertSoftDeleted('attendance_logs', ['id' => $koreksi->id]);

        // Rentang beberapa hari: ringkasan per pegawai.
        $this->actingAs($super, 'admin')->get('/admin/absensi?dari=2026-12-01&sampai=2026-12-08')->assertOk()->assertSee('Ringkasan');

        // Lokasi toko dari koordinat Google Maps.
        $this->actingAs($super, 'admin')->post('/admin/absensi/lokasi', ['name' => 'Toko', 'koordinat' => '-7.7956, 110.3695', 'radius' => 150])->assertRedirect();
        $this->assertEqualsWithDelta(110.3695, AttendancePlace::where('name', 'Toko')->value('lng'), 0.00001);
        $this->actingAs($super, 'admin')->post('/admin/absensi/lokasi', ['name' => 'Salah', 'koordinat' => 'jalan kuncen', 'radius' => 150])->assertSessionHasErrors('koordinat');
    }

    /** Kumpul di toko utama, berangkat ke toko lain, kembali ke toko utama, pulang. */
    public function test_rekap_perjalanan_terpisah_dari_lama_kerja(): void
    {
        $now  = Carbon::parse('2026-12-08 08:20');
        $hari = Carbon::parse('2026-12-07');
        $r = (new RekapAbsen(null, $now))->hari(collect([
            $this->c('masuk', '2026-12-07 08:00'),
            $this->c('perjalanan', '2026-12-07 08:10'),
            $this->c('perjalanan', '2026-12-07 08:11'), // tekan dua kali
            $this->c('sampai', '2026-12-07 08:40'),
            $this->c('istirahat', '2026-12-07 12:00'),
            $this->c('kembali', '2026-12-07 13:00'),
            $this->c('perjalanan', '2026-12-07 16:20'),
            $this->c('sampai', '2026-12-07 17:00'),
            $this->c('pulang', '2026-12-07 17:10'),
        ]), $hari);
        $this->assertSame(70 * 60, $r['perjalanan']);
        $this->assertSame(2, $r['jumlah_perjalanan']);
        $this->assertSame(3600, $r['istirahat']);
        $this->assertSame(7 * 3600, $r['kerja']); // 9 j 10 m - 1 j istirahat - 1 j 10 m perjalanan
        $this->assertSame('pulang', $r['status']);
        $this->assertSame(['9 catatan tanpa lokasi.'], $r['catatan']);

        // Hari ini, masih di jalan.
        $r = (new RekapAbsen(null, $now))->hari(collect([
            $this->c('masuk', '2026-12-08 08:00'),
            $this->c('perjalanan', '2026-12-08 08:05'),
        ]), Carbon::parse('2026-12-08'));
        $this->assertSame('perjalanan', $r['status']);
        $this->assertSame('08:05', $r['perjalanan_sejak']->format('H:i'));
        $this->assertSame(15 * 60, $r['perjalanan']);
        $this->assertSame(5 * 60, $r['kerja']);

        // Lupa tekan "Sampai": tidak ditebak.
        $lupa = [$this->c('masuk', '2026-12-07 08:00'), $this->c('perjalanan', '2026-12-07 08:10')];
        $r = (new RekapAbsen(null, $now))->hari(collect([...$lupa, $this->c('pulang', '2026-12-07 17:00')]), $hari);
        $this->assertNull($r['kerja']);
        $this->assertStringContainsString('Pulang 17:00 tanpa tekan "Sampai"', implode(' ', $r['catatan']));
        $r = (new RekapAbsen(null, $now))->hari(collect([...$lupa, $this->c('istirahat', '2026-12-07 12:00'), $this->c('kembali', '2026-12-07 12:30'), $this->c('pulang', '2026-12-07 17:00')]), $hari);
        $this->assertNull($r['kerja']);
        $this->assertSame(1800, $r['istirahat']);
        $r = (new RekapAbsen(null, $now))->hari(collect($lupa), $hari);
        $this->assertNull($r['kerja']);
        $this->assertContains('Perjalanan 08:10 tidak ditutup "Sampai".', $r['catatan']);
    }

    public function test_perjalanan_hanya_untuk_pegawai_toko_yang_dicentang_owner(): void
    {
        $lain  = DB::table('stores')->where('id', '!=', 1)->where('is_active', 1)->value('id')
            ?? DB::table('stores')->insertGetId(['code' => 'UJI', 'name' => 'Toko Uji', 'is_active' => 1]);
        $super = $this->admin('superadmin');
        $ping  = fn () => $this->api()->getJson('/api/pos/v1/ping')->assertOk();
        $atur  = fn (array $toko) => $this->actingAs($super, 'admin')->post('/admin/absensi/perjalanan', ['toko' => $toko]);

        $ping()->assertJsonPath('device.absen.perjalanan', false);
        $this->actingAs($this->admin('admin'), 'admin')->post('/admin/absensi/perjalanan', ['toko' => [1]])->assertForbidden();

        // Toko lain dicentang: Budi (toko 1) belum memakainya sampai toko itu juga menjadi tokonya.
        $atur([$lain])->assertRedirect()->assertSessionHasNoErrors();
        $ping()->assertJsonPath('device.absen.perjalanan', false);
        DB::table('cashier_stores')->insert(['cashier_id' => $this->budi, 'store_id' => $lain]);
        $ping()->assertJsonPath('device.absen.perjalanan', true);

        Carbon::setTestNow('2026-12-08 08:10:00');
        $this->kirim([$this->log('masuk', '2026-12-08T08:00:00+07:00'), $this->log('perjalanan')])->assertOk()
             ->assertJsonPath('results.1.status', 'saved')->assertJsonPath('today.1.type', 'perjalanan');
        Carbon::setTestNow('2026-12-08 08:30:00');
        $this->actingAs($super, 'admin')->get('/admin/absensi')->assertOk()->assertSee('Perjalanan sejak 08:10');
        $this->kirim([$this->log('sampai')])->assertOk()->assertJsonPath('results.0.status', 'saved');
        $this->actingAs($super, 'admin')->get('/admin/absensi')->assertOk()->assertSee('Sedang kerja')->assertSee('20 m');

        $atur([])->assertRedirect();
        $ping()->assertJsonPath('device.absen.perjalanan', false);
    }
}
