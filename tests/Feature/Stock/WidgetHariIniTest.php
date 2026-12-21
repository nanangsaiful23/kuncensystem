<?php

namespace Tests\Feature\Stock;

use App\Models\AttendanceLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * GET /api/widget/hari-ini: ringkasan publik untuk widget Android (tanpa login).
 */
class WidgetHariIniTest extends StockTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function jual(int $store, string $jam, float $total, string $type = 'normal'): void
    {
        $id = DB::table('transactions')->insertGetId(['store_id' => $store, 'type' => $type, 'member_id' => 1, 'payment' => 'cash',
            'total_item_price' => $total, 'total_discount_price' => 0, 'total_sum_price' => $total,
            'created_at' => Carbon::today()->setTimeFromTimeString($jam), 'updated_at' => now()]);
        [, $unit] = $this->makeGood('W' . $id, 1000, $total);
        DB::table('transaction_details')->insert(['store_id' => $store, 'transaction_id' => $id, 'good_unit_id' => $unit, 'quantity' => 1,
            'buy_price' => 1000, 'selling_price' => $total, 'sum_price' => $total, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_kosong_tetap_200_dengan_bentuk_lengkap(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00:00', 'Asia/Jakarta'));

        $r = $this->getJson('/api/widget/hari-ini')->assertOk()->json();

        $this->assertSame('2026-12-21', $r['tanggal']);
        $this->assertSame(0, $r['transaksi']);
        $this->assertSame(0, $r['omzet']);
        $this->assertSame(array_fill(0, 11, 0), $r['perJam']);
        $this->assertSame([], $r['pegawai']);
        $this->assertSame([], $r['perluCek']);
        $this->assertArrayHasKey('totalPegawai', $r);
    }

    public function test_angka_penjualan_per_toko_dan_per_jam(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 18:00:00', 'Asia/Jakarta'));

        $this->jual(1, '07:15', 10000);
        $this->jual(1, '07:45', 5000);
        $this->jual(1, '17:59', 2000);
        $this->jual(1, '06:30', 1000);   // sebelum jam 07: ikut total, tidak masuk perJam
        $this->jual(2, '09:00', 99000);  // toko lain
        DB::table('transactions')->insert(['store_id' => 1, 'type' => '5220', 'total_sum_price' => 7000,
            'created_at' => Carbon::today()->setTime(9, 0), 'updated_at' => now()]); // transaksi internal, bukan penjualan
        DB::table('transactions')->insert(['store_id' => 1, 'type' => 'normal', 'total_sum_price' => 3000,
            'created_at' => Carbon::yesterday()->setTime(9, 0), 'updated_at' => now()]); // kemarin

        $r = $this->getJson('/api/widget/hari-ini')->assertOk()->json();

        $this->assertSame(4, $r['transaksi']);
        $this->assertSame(18000, $r['omzet']);
        $this->assertSame([2, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1], $r['perJam']);

        // Toko lain lewat ?toko=
        $r2 = $this->getJson('/api/widget/hari-ini?toko=2')->assertOk()->json();
        $this->assertSame(1, $r2['transaksi']);
        $this->assertSame(99000, $r2['omzet']);

        // Tidak ada rincian transaksi / harga beli di balasan.
        $json = $this->get('/api/widget/hari-ini')->getContent();
        $this->assertStringNotContainsString('buy_price', $json);
        $this->assertLessThan(100 * 1024, strlen($json));
    }

    public function test_pegawai_sedang_bekerja(): void
    {
        if (! AttendanceLog::tabelAda()) {
            $this->markTestSkipped('Tabel absensi belum ada di database tes (jalankan AbsensiTest sekali).');
        }
        Carbon::setTestNow(Carbon::parse('2026-12-21 12:00:00', 'Asia/Jakarta'));

        $rina = DB::table('cashiers')->insertGetId(['store_id' => 1, 'name' => 'Rina Wati', 'is_active' => 1]);
        $budi = DB::table('cashiers')->insertGetId(['store_id' => 1, 'name' => 'Budi', 'is_active' => 1]);
        DB::table('cashiers')->insertGetId(['store_id' => 1, 'name' => 'Belum Datang', 'is_active' => 1]);
        DB::table('cashiers')->insertGetId(['store_id' => 1, 'name' => 'Nonaktif', 'is_active' => 0]);
        $lain = DB::table('cashiers')->insertGetId(['store_id' => 2, 'name' => 'Toko Lain', 'is_active' => 1]);

        $absen = fn (int $id, string $type, string $at) => DB::table('attendance_logs')->insert([
            'cashier_id' => $id, 'type' => $type, 'at' => Carbon::parse($at), 'source' => 'hp', 'created_at' => now(), 'updated_at' => now()]);
        $absen($rina, 'masuk', '2026-12-21 07:02:00');
        $absen($rina, 'istirahat', '2026-12-21 11:30:00');   // istirahat tetap terhitung bekerja
        $absen($budi, 'masuk', '2026-12-21 07:10:00');
        $absen($budi, 'pulang', '2026-12-21 11:00:00');
        $absen($lain, 'masuk', '2026-12-21 08:00:00');
        $absen($budi, 'masuk', '2026-12-20 07:00:00');       // kemarin

        $r = $this->getJson('/api/widget/hari-ini')->assertOk()->json();

        $this->assertSame([['nama' => 'Rina', 'masuk' => '07:02']], $r['pegawai']);
        $this->assertSame(3, $r['totalPegawai']); // Rina, Budi, Belum Datang (bukan nonaktif / toko lain)
    }
}
