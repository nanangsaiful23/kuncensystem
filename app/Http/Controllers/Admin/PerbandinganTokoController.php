<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PerbandinganToko;
use App\Services\SemuaToko;
use App\Services\TokoAktif;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Laporan > Perbandingan Toko: penjualan, laba, posisi kas/piutang/utang,
 * belanja, dan stok semua toko berdampingan. Hanya untuk akun admin semua
 * toko (akun yang terikat satu toko tidak boleh melihat toko lain).
 */
class PerbandinganTokoController extends Controller
{
    public function __construct(private PerbandinganToko $perbandingan)
    {
        $this->middleware('admin');
    }

    public function index(Request $request)
    {
        abort_unless(canMenu('laporan.perbandingan_toko'), 403);
        abort_unless(TokoAktif::bisaPilih(), 403, 'Perbandingan toko hanya untuk akun admin semua toko.');

        [$dari, $sampai] = $this->rentang($request);
        $default = ['page_name' => 'Perbandingan Toko'];

        if (SemuaToko::toko()->count() < 2) {
            return view('admin.perbandingan-toko', ['default' => $default, 'dari' => $dari, 'sampai' => $sampai, 'satuToko' => true]);
        }

        $mulai = microtime(true);
        $data = $this->perbandingan->hitung($dari, $sampai);
        $data['detik'] = round(microtime(true) - $mulai, 1);

        return view('admin.perbandingan-toko', $data + compact('default') + ['satuToko' => false]);
    }

    /** Rentang tanggal dari form atau tombol cepat; bawaan awal bulan ini s/d hari ini. */
    private function rentang(Request $request): array
    {
        $hariIni = Carbon::today();

        [$dari, $sampai] = match ($request->get('cepat')) {
            'hari-ini'   => [$hariIni->copy(), $hariIni->copy()],
            'kemarin'    => [$hariIni->copy()->subDay(), $hariIni->copy()->subDay()],
            '7-hari'     => [$hariIni->copy()->subDays(6), $hariIni->copy()],
            'bulan-lalu' => [$hariIni->copy()->subMonthNoOverflow()->startOfMonth(), $hariIni->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            default      => [
                $this->tanggal($request->get('dari')) ?? $hariIni->copy()->startOfMonth(),
                $this->tanggal($request->get('sampai')) ?? $hariIni->copy(),
            ],
        };

        if ($sampai->gt($hariIni)) {
            $sampai = $hariIni->copy();
        }
        if ($dari->gt($sampai)) {
            [$dari, $sampai] = [$sampai->copy(), $dari->copy()];
        }
        // Batas satu tahun supaya halaman tetap ringan.
        if ($dari->lt($sampai->copy()->subYear())) {
            $dari = $sampai->copy()->subYear()->addDay();
        }

        return [$dari, $sampai];
    }

    private function tanggal($nilai): ?Carbon
    {
        if (! is_string($nilai) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $nilai)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
