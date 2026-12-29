<?php

namespace App\Services;

use App\Models\StockCheckSchedule;
use App\Models\StockInspection;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Hasil tugas Cek Stok Rutin untuk owner: tab Hasil di halamannya dan kotak di Beranda. */
class HasilCekStok
{
    public const LABEL = [
        'selesai'  => 'Selesai',
        'berjalan' => 'Sedang dikerjakan',
        'terlewat' => 'Tidak selesai',
        'tidak'    => 'Tidak dikerjakan',
        'siap'     => 'Belum dikerjakan',
        'belum'    => 'Belum waktunya',
    ];

    /**
     * Semua tugas toko per tanggal selama $hari hari terakhir (terbaru dulu), termasuk
     * hari jadwal yang tidak dikerjakan. @param Collection<int, StockCheckSchedule> $semua
     */
    public static function riwayat(int $storeId, Collection $semua, int $hari): array
    {
        if ($semua->isEmpty()) {
            return [];
        }
        $now   = now();
        $mulai = $now->copy()->subDays($hari - 1)->startOfDay();

        $tugas = TokoAktif::pakai($storeId, fn () => StockInspection::with('details')->withCount('targets')
            ->whereIn('stock_check_schedule_id', $semua->pluck('id'))
            ->where('task_date', '>=', $mulai->toDateString())
            ->get())->keyBy(fn ($t) => $t->stock_check_schedule_id . '|' . substr((string) $t->task_date, 0, 10));

        $baris = [];
        for ($d = $now->copy()->startOfDay(); $d->gte($mulai); $d->subDay()) {
            foreach ($semua as $jadwal) {
                $tgl   = $d->toDateString();
                $t     = $tugas->get($jadwal->id . '|' . $tgl);
                $dasar = ['tanggal' => $d->copy(), 'nama' => $jadwal->namaTugas(), 'jadwal' => $jadwal, 'tugas' => $t];
                if ($t === null) {
                    $lewat = $tgl < $now->toDateString() || $jadwal->sudahJam($now);
                    if ($jadwal->hariJadwal($d) && $lewat && $d->gte(Carbon::parse($jadwal->created_at)->startOfDay())) {
                        $baris[] = $dasar + ['status' => 'tidak'];
                    }
                    continue;
                }
                $baris[] = $dasar + [
                    'status'  => $t->isFinished() ? 'selesai' : ($tgl === $now->toDateString() ? 'berjalan' : 'terlewat'),
                    'jumlah'  => $t->targets_count,
                    'ringkas' => $t->summary(),
                ];
            }
        }

        return $baris;
    }

    /**
     * Hari ini dan kemarin untuk kotak di Beranda. Null = toko belum punya tugas (atau
     * tabelnya belum dibuat), jadi kotaknya tidak perlu tampil.
     *
     * @return array<string, array{baris: array, selesai: int, minus: int, minus_value: float}>|null
     */
    public static function beranda(int $storeId): ?array
    {
        $semua = SkemaCekStokRutin::ada() ? StockCheckSchedule::semuaToko($storeId) : collect();
        if ($semua->isEmpty()) {
            return null;
        }
        $now   = now();
        $baris = collect(self::riwayat($storeId, $semua, 2))
            // Tugas yang dimatikan bukan kelalaian pegawai.
            ->reject(fn ($b) => $b['status'] === 'tidak' && ! $b['jadwal']->is_active);

        [$hariIni, $kemarin] = $baris->partition(fn ($b) => $b['tanggal']->isSameDay($now));
        $hariIni = $hariIni->map(fn ($b) => $b['status'] === 'tidak' ? ['status' => 'siap'] + $b : $b);
        foreach ($semua as $jadwal) {
            if ($jadwal->statusPada($now, null) === 'belum' && ! $hariIni->contains(fn ($b) => $b['jadwal']->id === $jadwal->id)) {
                $hariIni->push(['tanggal' => $now->copy(), 'nama' => $jadwal->namaTugas(), 'jadwal' => $jadwal, 'tugas' => null, 'status' => 'belum']);
            }
        }

        return array_map(fn ($b) => [
            'baris'       => $b->values()->all(),
            'selesai'     => $b->where('status', 'selesai')->count(),
            'minus'       => (int) $b->sum(fn ($x) => $x['ringkas']['minus'] ?? 0),
            'minus_value' => abs((float) $b->sum(fn ($x) => $x['ringkas']['minus_value'] ?? 0)),
        ], ['Hari ini' => $hariIni, 'Kemarin' => $kemarin]);
    }
}
