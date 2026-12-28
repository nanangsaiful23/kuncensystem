<?php

namespace App\Services;

use App\Models\AttendanceLog;
use App\Models\AttendancePlace;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Rekap absen pegawai per hari dari urutan tekan tombol:
 * masuk -> istirahat -> kembali -> ... -> pulang (boleh lebih dari satu kali masuk/pulang).
 * Toko yang memakai perjalanan: perjalanan -> sampai di antara masuk dan pulang (mis. toko utama ->
 * toko lain, lalu kembali lagi). Lama perjalanan dicatat terpisah, tidak ikut lama kerja.
 *
 * Yang tidak jelas TIDAK ditebak: lama kerja dikosongkan (null) dan diberi catatan, supaya
 * owner menambah koreksi (mis. lupa tekan "Kembali kerja" atau "Pulang").
 */
class RekapAbsen
{
    /** @var Collection<int, AttendancePlace> */
    private Collection $places;

    private Carbon $now;

    public function __construct(?Collection $places = null, ?Carbon $now = null)
    {
        $this->places = $places ?? collect();
        $this->now    = $now ?? now();
    }

    /**
     * Rekap satu pegawai satu hari. $logs: catatan hari itu (urutan bebas).
     *
     * @return array{masuk: ?Carbon, pulang: ?Carbon, kerja: ?int, istirahat: int, jumlah_istirahat: int,
     *               perjalanan: int, jumlah_perjalanan: int, perjalanan_sejak: ?Carbon,
     *               status: string, istirahat_sejak: ?Carbon, catatan: string[], logs: Collection}
     */
    public function hari(Collection $logs, Carbon $tanggal): array
    {
        $logs    = $logs->sortBy(fn ($l) => [$l->at->getTimestamp(), $l->id])->values();
        $isToday = $tanggal->isSameDay($this->now);

        $working = false;
        $onBreak = false;
        $onTrip  = false;
        $sessionStart = null;
        $breakStart   = null;
        $tripStart    = null;
        $kotor     = 0; // detik dari mulai kerja sampai pulang (termasuk istirahat & perjalanan)
        $istirahat = 0;
        $jumlah    = 0;
        $perjalanan       = 0;
        $jumlahPerjalanan = 0;
        $kerjaJelas = true;
        $masuk  = null;
        $pulang = null;
        $catatan = [];

        foreach ($logs as $log) {
            $at = $log->at;
            switch ($log->type) {
                case 'masuk':
                    if ($working) {
                        $catatan[] = 'Tekan "Mulai kerja" dua kali (' . $at->format('H:i') . ').';
                        break;
                    }
                    $working      = true;
                    $sessionStart = $at;
                    $masuk ??= $at;
                    break;

                case 'istirahat':
                    if ($onBreak) {
                        break; // tekan dua kali: abaikan
                    }
                    if ($onTrip) {
                        $catatan[] = 'Istirahat ' . $at->format('H:i') . ' tanpa tekan "Sampai": lama perjalanan terakhir tidak diketahui.';
                        $kerjaJelas = false;
                        $onTrip = false;
                    }
                    if (! $working) {
                        $catatan[] = 'Istirahat ' . $at->format('H:i') . ' tanpa "Mulai kerja" sebelumnya.';
                        $kerjaJelas = false;
                    }
                    $onBreak    = true;
                    $breakStart = $at;
                    $jumlah++;
                    break;

                case 'kembali':
                    if (! $onBreak) {
                        $catatan[] = '"Kembali kerja" ' . $at->format('H:i') . ' tanpa istirahat sebelumnya.';
                        break;
                    }
                    $istirahat += $breakStart->diffInSeconds($at);
                    $onBreak = false;
                    break;

                case 'perjalanan':
                    if ($onTrip) {
                        break; // tekan dua kali: abaikan
                    }
                    if ($onBreak) {
                        $catatan[] = 'Perjalanan ' . $at->format('H:i') . ' tanpa tekan "Kembali kerja": lama istirahat terakhir tidak diketahui.';
                        $kerjaJelas = false;
                        $onBreak = false;
                    }
                    if (! $working) {
                        $catatan[] = 'Perjalanan ' . $at->format('H:i') . ' tanpa "Mulai kerja" sebelumnya.';
                        $kerjaJelas = false;
                    }
                    $onTrip    = true;
                    $tripStart = $at;
                    $jumlahPerjalanan++;
                    break;

                case 'sampai':
                    if (! $onTrip) {
                        $catatan[] = '"Sampai" ' . $at->format('H:i') . ' tanpa "Perjalanan" sebelumnya.';
                        break;
                    }
                    $perjalanan += $tripStart->diffInSeconds($at);
                    $onTrip = false;
                    break;

                case 'pulang':
                    if ($onTrip) {
                        $catatan[] = 'Pulang ' . $at->format('H:i') . ' tanpa tekan "Sampai": lama perjalanan terakhir tidak diketahui.';
                        $kerjaJelas = false;
                        $onTrip = false;
                    }
                    if ($onBreak) {
                        $catatan[] = 'Pulang ' . $at->format('H:i') . ' tanpa tekan "Kembali kerja": lama istirahat terakhir tidak diketahui.';
                        $kerjaJelas = false;
                        $onBreak = false;
                    }
                    if ($working) {
                        $kotor += $sessionStart->diffInSeconds($at);
                    } else {
                        $catatan[] = 'Pulang ' . $at->format('H:i') . ' tanpa "Mulai kerja" sebelumnya.';
                        $kerjaJelas = false;
                    }
                    $working = false;
                    $pulang  = $at;
                    break;
            }
        }

        $status = $logs->isEmpty() ? 'belum' : 'pulang';
        $istirahatSejak = null;
        if ($onBreak) {
            if ($isToday) {
                $istirahat += $breakStart->diffInSeconds($this->now);
                $status = 'istirahat';
                $istirahatSejak = $breakStart;
            } else {
                $catatan[] = 'Istirahat ' . $breakStart->format('H:i') . ' tidak ditutup "Kembali kerja".';
                $kerjaJelas = false;
            }
        }
        $perjalananSejak = null;
        if ($onTrip) {
            if ($isToday) {
                $perjalanan += $tripStart->diffInSeconds($this->now);
                $status = 'perjalanan';
                $perjalananSejak = $tripStart;
            } else {
                $catatan[] = 'Perjalanan ' . $tripStart->format('H:i') . ' tidak ditutup "Sampai".';
                $kerjaJelas = false;
            }
        }
        if ($working) {
            if ($isToday) {
                $kotor += $sessionStart->diffInSeconds($this->now);
                if (! in_array($status, ['istirahat', 'perjalanan'], true)) {
                    $status = 'kerja';
                }
            } else {
                $catatan[] = 'Tidak tekan "Pulang".';
                $kerjaJelas = false;
            }
        }

        $luar = 0;
        $tanpaLokasi = 0;
        $offline = 0;
        foreach ($logs as $log) {
            $log->tempat = $this->tempat($log);
            if ($log->tempat['luar'] ?? false) {
                $luar++;
            }
            if ($log->source === 'hp' && $log->lat === null) {
                $tanpaLokasi++;
            }
            if ($log->offline) {
                $offline++;
            }
        }
        if ($luar) {
            $catatan[] = $luar . ' kali absen di luar toko.';
        }
        if ($offline) {
            $catatan[] = $offline . ' catatan terkirim terlambat (HP offline).';
        }
        if ($tanpaLokasi) {
            $catatan[] = $tanpaLokasi . ' catatan tanpa lokasi.';
        }

        return [
            'masuk'            => $masuk,
            'pulang'           => $working ? null : $pulang,
            'kerja'            => $kerjaJelas && $masuk ? max(0, (int) round($kotor - $istirahat - $perjalanan)) : null,
            'istirahat'        => (int) round($istirahat),
            'jumlah_istirahat' => $jumlah,
            'perjalanan'        => (int) round($perjalanan),
            'jumlah_perjalanan' => $jumlahPerjalanan,
            'perjalanan_sejak'  => $perjalananSejak,
            'status'           => $status,
            'istirahat_sejak'  => $istirahatSejak,
            'catatan'          => $catatan,
            'logs'             => $logs,
        ];
    }

    /**
     * Posisi catatan dibanding lokasi toko terdekat.
     * null = lokasi toko belum diatur / catatan dari admin; ['label' => ..., 'luar' => bool, 'jarak' => meter].
     */
    public function tempat(AttendanceLog $log): ?array
    {
        if ($log->source !== 'hp') {
            return null;
        }
        if ($log->lat === null || $log->lng === null) {
            return ['label' => 'tanpa lokasi', 'luar' => false, 'jarak' => null];
        }
        if ($this->places->isEmpty()) {
            return null;
        }

        $terdekat = null;
        $jarak    = INF;
        foreach ($this->places as $p) {
            $d = AttendancePlace::jarak($log->lat, $log->lng, $p->lat, $p->lng);
            if ($d < $jarak) {
                $jarak    = $d;
                $terdekat = $p;
            }
        }
        // Akurasi GPS di dalam gedung sering meleset puluhan meter: beri kelonggaran (maks. 100 m).
        $longgar = min(100, (int) ($log->accuracy ?? 0));
        if ($jarak <= $terdekat->radius + $longgar) {
            return ['label' => 'di ' . $terdekat->name, 'luar' => false, 'jarak' => (int) round($jarak)];
        }

        return ['label' => 'di luar toko (±' . self::meter($jarak) . ')', 'luar' => true, 'jarak' => (int) round($jarak)];
    }

    public static function meter(float $m): string
    {
        return $m >= 1000 ? number_format($m / 1000, 1, ',', '.') . ' km' : (int) round($m) . ' m';
    }

    /** "Selasa, 08-12-2026" (pendek: "Sel, 08-12"). */
    public static function tanggal(Carbon $d, bool $pendek = false): string
    {
        $hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'][$d->dayOfWeek];

        return $pendek ? substr($hari, 0, 3) . ', ' . $d->format('d-m') : $hari . ', ' . $d->format('d-m-Y');
    }

    /** 8100 -> "2 j 15 m"; null -> "-". */
    public static function durasi(?int $detik): string
    {
        if ($detik === null) {
            return '-';
        }
        $menit = intdiv($detik + 30, 60);
        $jam   = intdiv($menit, 60);
        $sisa  = $menit % 60;

        return $jam ? $jam . ' j ' . $sisa . ' m' : $sisa . ' m';
    }
}
