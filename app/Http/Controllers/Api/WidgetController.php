<?php

namespace App\Http\Controllers\Api;

use App\Cashier;
use App\Http\Controllers\Controller;
use App\Models\AttendanceLog;
use App\Models\ReorderRepository;
use App\Models\SalesReportRepository;
use App\Models\Transaction;
use App\Services\PiutangMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Ringkasan hari ini untuk widget Android: GET /api/widget/hari-ini.
 *
 * Tanpa login (widget tidak bisa menyimpan kredensial), jadi siapa pun yang tahu
 * alamatnya bisa membukanya. Isinya hanya angka ringkas: tanpa data pelanggan,
 * nomor HP, harga beli, atau rincian transaksi. Hanya membaca (tidak membuat tabel
 * yang belum ada). Toko dipilih seperti chatbot (?toko=<id/kode>, bawaan toko 1).
 *
 * Selalu HTTP 200: bagian yang gagal dihitung diisi nol / kosong.
 */
class WidgetController extends Controller
{
    /** Hasil disimpan sebentar supaya alamat publik ini tidak membebani server. */
    private const SIMPAN_DETIK = 60;

    /** Rekomendasi order & umur piutang berat dihitung: disimpan lebih lama. */
    private const SIMPAN_CEK_DETIK = 900;

    /** perJam: jam 07 sampai 17 (11 angka). */
    private const JAM_AWAL = 7;
    private const JAM_AKHIR = 17;

    public function hariIni(): JsonResponse
    {
        $toko = tokoAktif();
        $hari = Carbon::now('Asia/Jakarta')->startOfDay();

        $data = Cache::remember("widget-hari-ini:$toko:" . $hari->toDateString(), self::SIMPAN_DETIK,
            fn () => $this->hitung($toko, $hari));

        return response()->json($data, 200, ['Cache-Control' => 'no-store']);
    }

    private function hitung(int $toko, Carbon $hari): array
    {
        $penjualan = $this->aman(fn () => $this->penjualan($hari), ['transaksi' => 0, 'omzet' => 0, 'perJam' => array_fill(0, 11, 0)]);
        $pegawai   = $this->aman(fn () => $this->pegawai($toko, $hari), ['pegawai' => [], 'totalPegawai' => 0]);
        $perluCek  = $this->aman(fn () => Cache::remember("widget-perlu-cek:$toko:" . $hari->toDateString(),
            self::SIMPAN_CEK_DETIK, fn () => $this->perluCek($hari)), []);

        return [
            'tanggal'      => $hari->toDateString(),
            'transaksi'    => $penjualan['transaksi'],
            'omzet'        => $penjualan['omzet'],
            'perJam'       => $penjualan['perJam'],
            'pegawai'      => $pegawai['pegawai'],
            'totalPegawai' => $pegawai['totalPegawai'],
            'perluCek'     => $perluCek,
        ];
    }

    /** Angka sama dengan laporan penjualan: transaksi normal + retur, omzet bersih (sesudah diskon & retur). */
    private function penjualan(Carbon $hari): array
    {
        $tgl = $hari->toDateString();
        $ringkas = app(SalesReportRepository::class)->getSalesSummary($tgl, $tgl);

        $perJam = array_fill(0, self::JAM_AKHIR - self::JAM_AWAL + 1, 0);
        Transaction::query()
            ->whereIn('transactions.type', ['normal', 'retur'])
            ->whereBetween('transactions.created_at', [$hari->copy(), $hari->copy()->endOfDay()])
            ->selectRaw('HOUR(transactions.created_at) jam, COUNT(*) n')
            ->groupByRaw('HOUR(transactions.created_at)')
            ->pluck('n', 'jam')
            ->each(function ($n, $jam) use (&$perJam) {
                $i = (int) $jam - self::JAM_AWAL;
                if (isset($perJam[$i])) {
                    $perJam[$i] = (int) $n;
                }
            });

        return [
            'transaksi' => (int) $ringkas['totalTransaksi'],
            'omzet'     => (int) round($ringkas['omzetBersih']),
            'perJam'    => $perJam,
        ];
    }

    /** Pegawai aktif toko ini; yang sedang bekerja = sudah absen masuk hari ini dan belum pulang. */
    private function pegawai(int $toko, Carbon $hari): array
    {
        $q = DB::table('cashiers')->whereNull('deleted_at')->where('is_active', 1)
            ->where(function ($w) use ($toko) {
                $w->where('store_id', $toko);
                if ($toko === \App\Services\TokoAktif::BAWAAN) {
                    $w->orWhereNull('store_id');
                }
                if (Cashier::tabelTokoAda()) {
                    $w->orWhereIn('id', DB::table('cashier_stores')->where('store_id', $toko)->select('cashier_id'));
                }
            });
        $nama = $q->pluck('name', 'id');

        $bekerja = [];
        if ($nama->isNotEmpty() && AttendanceLog::tabelAda()) {
            $log = AttendanceLog::query()
                ->whereIn('cashier_id', $nama->keys()->all())
                ->whereBetween('at', [$hari->copy(), $hari->copy()->endOfDay()])
                ->orderBy('at')->orderBy('id')
                ->get(['cashier_id', 'type', 'at'])
                ->groupBy('cashier_id');

            foreach ($log as $id => $baris) {
                if ($baris->last()->type === 'pulang') {
                    continue;
                }
                $masuk = $baris->where('type', 'masuk')->last();
                if (! $masuk) {
                    continue;
                }
                $bekerja[] = [
                    'nama'  => $this->panggilan((string) $nama[$id]),
                    'masuk' => $masuk->at->copy()->setTimezone('Asia/Jakarta')->format('H:i'),
                ];
            }
            usort($bekerja, fn ($a, $b) => strcmp($a['masuk'], $b['masuk']));
        }

        return ['pegawai' => $bekerja, 'totalPegawai' => $nama->count()];
    }

    /** Nama panggilan: kata pertama nama pegawai. */
    private function panggilan(string $nama): string
    {
        return strtok(trim($nama), ' ') ?: '';
    }

    /** Hal yang perlu dipantau; hanya yang jumlahnya > 0. */
    private function perluCek(Carbon $hari): array
    {
        $cek = [];

        $this->aman(function () use (&$cek, $hari) {
            $s = app(ReorderRepository::class)->getReorderRecommendations(
                $hari->copy()->subDays(90)->toDateString(), $hari->toDateString())['summary'];
            $cek[] = ['judul' => 'Perlu order segera', 'jumlah' => (int) $s['urgent_count'], 'url' => url('admin/reports/reorder')];
            $cek[] = ['judul' => 'Stok menipis', 'jumlah' => (int) $s['soon_count'], 'url' => url('admin/reports/reorder')];
        });

        $this->aman(function () use (&$cek, $hari) {
            $lama = collect(PiutangMember::banyak(null, $hari->toDateString()))
                ->filter(fn ($p) => $p['sisa'] > 0 && ($p['umur'] ?? 0) > 30)->count();
            $cek[] = ['judul' => 'Piutang lewat 30 hari', 'jumlah' => $lama, 'url' => url('admin/member/umur-piutang')];
        });

        return array_values(array_filter($cek, fn ($c) => $c['jumlah'] > 0));
    }

    private function aman(callable $fn, $cadangan = null)
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            report($e);

            return $cadangan;
        }
    }
}
