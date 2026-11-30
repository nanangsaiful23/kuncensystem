<?php

namespace App\Services;

use App\Models\PiutangPayment;
use App\Models\Transaction;
use Carbon\Carbon;

/**
 * Piutang member: kartu piutang dan umur piutang.
 *
 * Aturan (sama dengan halaman Riwayat Transaksi Member):
 * - Nota hutang  = transaksi normal/retur, bayar tunai, uang dibayar < total.
 *   Nilai hutangnya = total nota. Uang yang dibayar saat transaksi tercatat
 *   sebagai Pembayaran Piutang tersendiri (lihat storeTransactionBase), jadi
 *   ikut dihitung sebagai pembayaran, tidak dikurangkan dua kali.
 * - Transaksi lunas dan transfer bukan hutang.
 * - Sisa piutang = total nota hutang − total pembayaran piutang.
 *
 * Pembayaran tidak menyimpan nomor nota, jadi pembagiannya:
 * 1. Uang muka (pembayaran yang dibuat bersamaan dengan notanya) dipakai
 *    untuk nota itu sendiri.
 * 2. Pembayaran lain melunasi nota tertua lebih dulu (FIFO).
 * 3. Kelebihan bayar disimpan sebagai saldo lebih bayar dan otomatis dipakai
 *    untuk nota hutang berikutnya.
 * Dari situ tiap nota punya tanggal mulai berhutang, tanggal lunas, dan umur.
 */
class PiutangMember
{
    /** Kelompok umur piutang dalam hari: [kunci, label, dari, sampai] */
    public const KELOMPOK = [
        ['0_30', '0–30 hari', 0, 30],
        ['31_60', '31–60 hari', 31, 60],
        ['61_90', '61–90 hari', 61, 90],
        ['90_plus', '> 90 hari', 91, null],
    ];

    /** Batas selisih waktu (detik) uang muka dengan notanya. */
    private const JEDA_UANG_MUKA = 300;

    private const SEN = 0.005;

    /**
     * Hitung piutang untuk satu member.
     */
    public static function member(int $memberId, $per = null): array
    {
        return self::banyak([$memberId], $per)[$memberId] ?? self::kosong($memberId, self::tanggal($per));
    }

    /**
     * Hitung piutang beberapa member (null = semua member yang punya nota
     * hutang atau pembayaran piutang). Hasil: [member_id => hasil].
     */
    public static function banyak(?array $memberIds = null, $per = null): array
    {
        $per = self::tanggal($per);

        $notas = collect();
        $bayars = collect();

        $ambil = function ($ids) use (&$notas, &$bayars) {
            $q = Transaction::whereIn('type', ['normal', 'retur'])
                ->where('payment', 'cash')
                ->whereColumn('money_paid', '<', 'total_sum_price')
                ->where('member_id', '!=', 1)
                ->whereNotNull('member_id');
            $p = PiutangPayment::where('member_id', '!=', 1)->whereNotNull('member_id');

            if ($ids !== null) {
                $q->whereIn('member_id', $ids);
                $p->whereIn('member_id', $ids);
            }

            $notas = $notas->concat($q->get(['id', 'member_id', 'created_at', 'total_sum_price', 'money_paid']));
            $bayars = $bayars->concat($p->get(['id', 'member_id', 'payment_date', 'money', 'created_at']));
        };

        if ($memberIds === null) {
            $ambil(null);
        } else {
            // MariaDB: daftar IN yang panjang dipecah per 500.
            foreach (array_chunk(array_values(array_unique($memberIds)), 500) as $chunk) {
                $ambil($chunk);
            }
        }

        $notas = $notas->groupBy('member_id');
        $bayars = $bayars->groupBy('member_id');

        $ids = $memberIds ?? $notas->keys()->merge($bayars->keys())->unique()->all();

        $hasil = [];
        foreach ($ids as $id) {
            $hasil[$id] = self::hitung((int) $id, $notas->get($id, collect()), $bayars->get($id, collect()), $per);
        }

        return $hasil;
    }

    private static function hitung(int $memberId, $notaRows, $bayarRows, Carbon $per): array
    {
        $notas = [];
        foreach ($notaRows->sortBy(fn ($t) => $t->created_at->format('Y-m-d H:i:s') . sprintf('%012d', $t->id)) as $t) {
            $notas[$t->id] = [
                'id'          => $t->id,
                'waktu'       => $t->created_at->copy(),
                'tanggal'     => $t->created_at->toDateString(),
                'nominal'     => (float) $t->total_sum_price,
                'uang_muka'   => (float) $t->money_paid,
                'dibayar'     => 0.0,
                'sisa'        => (float) $t->total_sum_price,
                'lunas_pada'  => null,
                'pembayaran'  => [],
            ];
        }

        $bayars = [];
        foreach ($bayarRows as $p) {
            if ((float) $p->money == 0.0) {
                continue; // pembayaran Rp0 tidak berarti apa-apa
            }
            $bayars[$p->id] = [
                'id'        => $p->id,
                'tanggal'   => Carbon::parse($p->payment_date)->toDateString(),
                'dibuat'    => $p->created_at ? $p->created_at->copy() : Carbon::parse($p->payment_date),
                'jumlah'    => (float) $p->money,
                'nota_dp'   => null,
            ];
        }

        // 1. Cocokkan uang muka dengan notanya.
        foreach ($notas as $nid => $n) {
            if ($n['uang_muka'] <= 0) {
                continue;
            }
            $cocok = null;
            foreach ($bayars as $bid => $b) {
                if ($b['nota_dp'] !== null) {
                    continue;
                }
                $dekat = abs($b['dibuat']->diffInSeconds($n['waktu'], false)) <= self::JEDA_UANG_MUKA;
                $sama = $b['tanggal'] === $n['tanggal'] && abs($b['jumlah'] - $n['uang_muka']) < self::SEN;
                if ($dekat || $sama) {
                    $cocok = $bid;
                    if ($dekat) {
                        break;
                    }
                }
            }
            if ($cocok !== null) {
                $bayars[$cocok]['nota_dp'] = $nid;
            }
        }

        // 2. Susun kejadian berurutan waktu: nota dan pembayaran.
        $kejadian = [];
        foreach ($notas as $n) {
            $kejadian[] = ['kunci' => $n['waktu']->format('Y-m-d H:i:s') . '0' . sprintf('%012d', $n['id']), 'jenis' => 'nota', 'id' => $n['id']];
        }
        foreach ($bayars as $b) {
            if ($b['nota_dp'] !== null) {
                // Tepat sesudah notanya.
                $kunci = $notas[$b['nota_dp']]['waktu']->format('Y-m-d H:i:s') . '1' . sprintf('%012d', $b['nota_dp']);
            } elseif ($b['dibuat']->toDateString() === $b['tanggal']) {
                $kunci = $b['dibuat']->format('Y-m-d H:i:s') . '2' . sprintf('%012d', $b['id']);
            } else {
                // Tanggal bayar berbeda dengan waktu input: anggap akhir hari itu.
                $kunci = $b['tanggal'] . ' 23:59:59' . '2' . sprintf('%012d', $b['id']);
            }
            $kejadian[] = ['kunci' => $kunci, 'jenis' => 'bayar', 'id' => $b['id']];
        }
        usort($kejadian, fn ($a, $b) => strcmp($a['kunci'], $b['kunci']));

        // 3. Jalankan: alokasikan pembayaran ke nota.
        $lebih = 0.0;      // saldo lebih bayar
        $saldo = 0.0;      // sisa piutang berjalan (negatif = lebih bayar)
        $riwayat = [];

        $pakai = function (int $nid, float $uang, string $tanggal, ?int $bayarId, string $sumber) use (&$notas): float {
            $n = &$notas[$nid];
            $ambil = min($uang, $n['sisa']);
            if ($ambil < self::SEN) {
                return 0.0;
            }
            $n['sisa'] = round($n['sisa'] - $ambil, 2);
            $n['dibayar'] = round($n['dibayar'] + $ambil, 2);
            $n['pembayaran'][] = ['tanggal' => $tanggal, 'jumlah' => $ambil, 'bayar_id' => $bayarId, 'sumber' => $sumber];
            if ($n['sisa'] < self::SEN) {
                $n['sisa'] = 0.0;
                $n['lunas_pada'] = $tanggal;
            }

            return $ambil;
        };

        foreach ($kejadian as $k) {
            if ($k['jenis'] === 'nota') {
                $n = $notas[$k['id']];
                $saldo = round($saldo + $n['nominal'], 2);
                $riwayat[] = [
                    'tanggal' => $n['tanggal'], 'jenis' => 'hutang', 'nota_id' => $n['id'], 'bayar_id' => null,
                    'keterangan' => 'Nota hutang #' . $n['id'], 'hutang' => $n['nominal'], 'bayar' => 0.0, 'saldo' => $saldo,
                    'catatan' => null,
                ];
                if ($lebih >= self::SEN) {
                    $lebih = round($lebih - $pakai($n['id'], $lebih, $n['tanggal'], null, 'lebih_bayar'), 2);
                }
                continue;
            }

            $b = $bayars[$k['id']];
            $uang = $b['jumlah'];
            $saldo = round($saldo - $uang, 2);
            $dipakai = [];

            if ($b['nota_dp'] !== null) {
                $x = $pakai($b['nota_dp'], $uang, $b['tanggal'], $b['id'], 'uang_muka');
                if ($x > 0) {
                    $dipakai[] = '#' . $b['nota_dp'];
                }
                $uang = round($uang - $x, 2);
            }
            foreach ($notas as $nid => $n) {
                if ($uang < self::SEN) {
                    break;
                }
                if ($n['sisa'] < self::SEN || $n['waktu']->format('Y-m-d H:i:s') > substr($k['kunci'], 0, 19)) {
                    continue; // sudah lunas, atau nota belum ada saat pembayaran ini
                }
                $x = $pakai($nid, $uang, $b['tanggal'], $b['id'], 'bayar');
                if ($x > 0) {
                    $dipakai[] = '#' . $nid;
                }
                $uang = round($uang - $x, 2);
            }
            if ($uang >= self::SEN) {
                $lebih = round($lebih + $uang, 2);
            }

            $catatan = [];
            if ($dipakai) {
                $catatan[] = 'untuk nota ' . implode(', ', array_unique($dipakai));
            }
            if ($uang >= self::SEN) {
                $catatan[] = 'lebih bayar ' . rupiahShort($uang);
            }

            $riwayat[] = [
                'tanggal' => $b['tanggal'], 'jenis' => $b['nota_dp'] !== null ? 'uang_muka' : 'bayar',
                'nota_id' => $b['nota_dp'], 'bayar_id' => $b['id'],
                'keterangan' => $b['nota_dp'] !== null ? 'Uang muka nota #' . $b['nota_dp'] : 'Pembayaran piutang',
                'hutang' => 0.0, 'bayar' => $b['jumlah'], 'saldo' => $saldo,
                'catatan' => $catatan ? implode('; ', $catatan) : null,
            ];
        }

        // 4. Umur per nota dan ringkasan.
        $kelompok = array_fill_keys(array_column(self::KELOMPOK, 0), 0.0);
        $mulai = null;
        foreach ($notas as $nid => $n) {
            $tglNota = Carbon::parse($n['tanggal']);
            if ($n['sisa'] >= self::SEN) {
                $umur = (int) $tglNota->diffInDays($per, false);
                $notas[$nid]['umur'] = max($umur, 0);
                $notas[$nid]['kelompok'] = self::kelompokUmur($notas[$nid]['umur']);
                $kelompok[$notas[$nid]['kelompok']] += $n['sisa'];
                $mulai = $mulai ?? $n['tanggal'];
            } else {
                $notas[$nid]['umur'] = null;
                $notas[$nid]['kelompok'] = null;
                $notas[$nid]['lama_lunas'] = (int) $tglNota->diffInDays(Carbon::parse($n['lunas_pada']), false);
            }
            unset($notas[$nid]['waktu']);
        }

        $totalHutang = round(array_sum(array_column($notas, 'nominal')), 2);
        $totalBayar = round(array_sum(array_column($bayars, 'jumlah')), 2);
        $terakhirBayar = $bayars ? max(array_column($bayars, 'tanggal')) : null;

        return [
            'member_id'       => $memberId,
            'per'             => $per->toDateString(),
            'total_hutang'    => $totalHutang,
            'total_bayar'     => $totalBayar,
            'sisa'            => max(round($totalHutang - $totalBayar, 2), 0.0),
            'lebih_bayar'     => max(round($totalBayar - $totalHutang, 2), 0.0),
            'mulai_berhutang' => $mulai,
            'umur'            => $mulai ? max((int) Carbon::parse($mulai)->diffInDays($per, false), 0) : null,
            'terakhir_bayar'  => $terakhirBayar,
            'hari_sejak_bayar'=> $terakhirBayar ? max((int) Carbon::parse($terakhirBayar)->diffInDays($per, false), 0) : null,
            'kelompok'        => $kelompok,
            'nota'            => array_values($notas),
            'riwayat'         => $riwayat,
        ];
    }

    public static function kelompokUmur(int $hari): string
    {
        foreach (self::KELOMPOK as [$kunci, , $dari, $sampai]) {
            if ($hari >= $dari && ($sampai === null || $hari <= $sampai)) {
                return $kunci;
            }
        }

        return '90_plus';
    }

    private static function kosong(int $memberId, Carbon $per): array
    {
        return self::hitung($memberId, collect(), collect(), $per);
    }

    private static function tanggal($per): Carbon
    {
        return ($per ? Carbon::parse($per) : Carbon::today())->startOfDay();
    }
}
