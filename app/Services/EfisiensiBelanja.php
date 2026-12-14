<?php

namespace App\Services;

use App\Models\Good;
use App\Models\GoodMovementRepository;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Laporan Efisiensi Belanja: apakah uang belanja (loading) masuk ke barang
 * yang laku, dan bagaimana nilai Fast / Slow / Dead bergerak tiap bulan.
 *
 * Belanja bulan M dinilai dari status barangnya di catatan akhir bulan M-1
 * (CatatanStokBulanan), yaitu kondisi barang saat owner memutuskan membeli:
 *   Tepat          : Fast Moving yang stoknya tipis, barang riwayat bagus
 *                    yang stoknya kosong, persiapan musim.
 *   Perlu Dipantau : Slow Moving, barang baru / baru masuk, barang tidak aktif
 *                    yang dibeli lagi, Fast Moving yang stoknya masih cukup
 *                    STOK_CUKUP_HARI hari atau lebih.
 *   Boros          : Dead Stock, sedang obral, musiman di luar musim, Slow
 *                    Moving yang stoknya masih cukup STOK_CUKUP_HARI hari
 *                    (dan lebih dari 1 unit).
 *
 * "Sudah laku" memakai cara FIFO: stok awal bulan dianggap terjual lebih
 * dulu, sisa penjualan sejak awal bulan sampai hari ini menghabiskan belanja
 * bulan itu. Hanya penjualan yang dihitung (bukan barang hilang/rusak).
 */
class EfisiensiBelanja
{
    /** Stok awal bulan yang sudah cukup sekian hari ke depan = belanja lagi menumpuk stok. */
    const STOK_CUKUP_HARI = 60;

    /** Dead stock baru ditandai "dibeli baru-baru ini" kalau dibeli dalam sekian bulan terakhir (termasuk bulan itu). */
    const BULAN_DEAD_BARU = 3;

    /** Loading yang bukan belanja: stock opname, batal transaksi/retur, sistem error, upload modal awal. */
    const BAYAR_BUKAN_BELANJA = ['by system', 'cash', '0000', '3001'];
    const CHECKER_SISTEM      = ['Created by system', 'Load by sistem', 'Upload by sistem'];

    const STATUS = [
        'fast'       => 'Fast Moving',
        'slow'       => 'Slow Moving',
        'dead'       => 'Dead Stock',
        'at_risk'    => 'Perlu Dicek',
        'kosong'     => 'Kosong / Tidak Aktif',
        'baru'       => 'Baru Masuk',
        'musim_siap' => 'Musim Segera Tiba',
        'musiman'    => 'Musiman (di luar musim)',
        'obral'      => 'Sedang Obral',
        'belum_ada'  => 'Barang Baru',
        'nonaktif'   => 'Discontinued / Dihapus',
    ];

    /** Urutan & status yang tampil di grafik persediaan. */
    const STATUS_GRAFIK = ['fast', 'at_risk', 'baru', 'musim_siap', 'musiman', 'obral', 'slow', 'dead'];

    /** Modal tertahan = nilai stok Slow + Dead (sama dengan Perputaran Barang). */
    const TERTAHAN = ['slow', 'dead'];

    /** Sisa belanja yang belum laku dan barangnya sekarang berstatus ini = uang macet. */
    const MACET = ['slow', 'dead', 'at_risk', 'obral'];

    const KELOMPOK = ['tepat' => 'Tepat', 'pantau' => 'Perlu Dipantau', 'boros' => 'Boros'];

    const NAMA_BULAN = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli',
                        'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    // =========================================================================
    // PENILAIAN SATU BELANJA
    // =========================================================================

    /**
     * Penilaian belanja barang dengan kondisi awal bulan $awal (baris catatan;
     * null = barang belum ada di catatan, mis. barang baru).
     *
     * @return array{0: string, 1: string} [kelompok, alasan]
     */
    public static function nilai(?array $awal): array
    {
        if ($awal === null) {
            return ['pantau', 'Barang baru (belum ada di catatan awal bulan)'];
        }

        $hari  = self::hariStok($awal);
        $cukup = $hari === null || $hari >= self::STOK_CUKUP_HARI;
        $teks  = $hari === null ? 'stok awal bulan tidak laku sama sekali' : 'stok awal bulan masih cukup ±' . (int) round($hari) . ' hari';

        switch ($awal['status']) {
            case 'fast':
                return $cukup ? ['pantau', 'Fast Moving, tapi ' . $teks] : ['tepat', 'Fast Moving'];
            case 'at_risk':
                return $awal['stock'] > 0
                    ? ['pantau', 'Riwayat bagus, tapi stok ada dan 90 hari tidak laku']
                    : ['tepat', 'Riwayat bagus, stok sedang kosong'];
            case 'musim_siap':
                return ['tepat', 'Persiapan musim'];
            case 'baru':
                return ['pantau', 'Baru masuk, belum bisa dinilai'];
            case 'kosong':
                return ['pantau', 'Tidak laku 90 hari, lalu dibeli lagi'];
            case 'slow':
                // Satu unit (mis. 1 lemari pajangan) selalu "cukup lama" untuk barang yang jarang laku: bukan boros.
                return $cukup && $awal['stock'] > 1 ? ['boros', 'Slow Moving dan ' . $teks] : ['pantau', 'Slow Moving'];
            case 'dead':
                return ['boros', 'Dead Stock saat dibeli'];
            case 'obral':
                return ['boros', 'Sedang diobral saat dibeli'];
            case 'musiman':
                return ['boros', 'Musiman, dibeli di luar musim'];
        }

        return ['pantau', self::STATUS[$awal['status']] ?? $awal['status']];
    }

    /** Stok cukup untuk berapa hari dengan rata-rata jual 90 hari; null = ada stok tapi tidak laku. */
    public static function hariStok(array $baris): ?float
    {
        if ($baris['stock'] <= 0) {
            return 0.0;
        }

        return $baris['avg_daily'] > 0 ? $baris['stock'] / $baris['avg_daily'] : null;
    }

    // =========================================================================
    // DATA LAPORAN
    // =========================================================================

    /**
     * @param  string|null  $bulan     bulan yang dibuka ('2026-10'); null = bulan lalu
     * @param  array        $sekarang  CatatanStokBulanan::kondisiPada() hari ini
     */
    public static function data(?string $bulan, array $sekarang, ?Carbon $now = null): array
    {
        $now      = $now ?? Carbon::now();
        $bulanIni = $now->format('Y-m');
        $periode  = CatatanStokBulanan::periodeDibutuhkan($now);        // akhir bulan yang dicatat
        $daftar   = array_merge(array_slice($periode, 1), [$bulanIni]); // bulan belanja yang dinilai
        if (! in_array($bulan, $daftar, true)) {
            $bulan = $daftar[count($daftar) - 2];
        }

        $snap = DB::table('stock_snapshots')
            ->where('store_id', tokoAktif()) // catatan toko aktif
            ->where('rules', CatatanStokBulanan::ATURAN)
            ->whereIn('period', $periode)
            ->get()->keyBy('period');
        $agregat = self::agregatCatatan($snap->pluck('id')->all());

        // Belanja sejak BULAN_DEAD_BARU - 1 bulan sebelum bulan pertama (untuk "dead stock baru").
        $mulai   = self::awalBulan($daftar[0]);
        $belanja = self::belanja($mulai->copy()->subMonthsNoOverflow(self::BULAN_DEAD_BARU - 1), $now);
        $terjual = self::terjualPerBulan($mulai, $now);

        $tren = [];
        $detail = null;
        foreach ($daftar as $m) {
            $sebelum  = self::geser($m, -1);
            $awalSnap = $snap->get($sebelum);
            $berjalan = $m === $bulanIni;

            $persediaan = $berjalan ? self::agregatBaris($sekarang) : ($agregat[$snap->get($m)->id ?? 0] ?? self::agregatKosong());

            $rows = $belanja->get($m, collect());
            $awal = $awalSnap ? self::barisCatatan($awalSnap->id, $rows->pluck('good_id')->unique()->all()) : [];
            $nilaiBulan = self::nilaiBelanjaBulan($m, $rows, $awal, $terjual, $sekarang);

            $tren[$m] = [
                'bulan'      => $m,
                'label'      => self::labelBulan($m, true),
                'berjalan'   => $berjalan,
                'perkiraan'  => ! $berjalan && (bool) ($snap->get($m)->is_estimate ?? false),
                'persediaan' => $persediaan,
                'belanja'    => $nilaiBulan['total'],
            ];

            if ($m === $bulan) {
                $detail = $nilaiBulan + [
                    'awalPersediaan' => $awalSnap ? ($agregat[$awalSnap->id] ?? self::agregatKosong()) : self::agregatKosong(),
                    'pindah'         => self::perpindahan(
                        $awalSnap ? self::barisCatatan($awalSnap->id) : [],
                        $berjalan ? $sekarang : self::barisCatatan($snap->get($m)->id ?? 0),
                        $belanja, $m
                    ),
                ];
            }
        }

        $hasil = [
            'bulan'     => $bulan,
            'label'     => self::labelBulan($bulan),
            'berjalan'  => $bulan === $bulanIni,
            'perkiraan' => $tren[$bulan]['perkiraan'] || (bool) ($snap->get(self::geser($bulan, -1))->is_estimate ?? false),
            'daftar'    => array_reverse($daftar),
            'tren'      => array_values($tren),
            'ringkas'   => $tren[$bulan],
            'detail'    => $detail,
        ];
        $hasil['teksWa'] = self::teksWa($hasil);

        return $hasil;
    }

    /**
     * Penilaian semua belanja satu bulan.
     *
     * @return array{total: array, item: array, distributor: array, kategori: array}
     */
    private static function nilaiBelanjaBulan(string $m, $rows, array $awal, array $terjual, array $sekarang): array
    {
        $total = ['nilai' => 0.0, 'tepat' => 0.0, 'pantau' => 0.0, 'boros' => 0.0, 'laku' => 0.0, 'sisa' => 0.0, 'macet' => 0.0, 'barang' => 0];
        $item = [];
        $dist = [];
        $kat  = [];

        foreach ($rows->groupBy('good_id') as $goodId => $perDist) {
            $a     = $awal[$goodId] ?? null;
            [$kelompok, $alasan] = self::nilai($a);
            $beli  = (float) $perDist->sum('qty');
            $nilai = (float) $perDist->sum('nilai');

            // FIFO: stok awal bulan terjual lebih dulu.
            $stokAwal = max(0.0, (float) ($a['stock'] ?? 0));
            $jual     = self::jumlahSejak($terjual[$goodId] ?? [], $m) / max((float) $perDist->first()->base_qty, 0.000001);
            $laku     = $beli > 0 ? min($beli, max(0.0, $jual - $stokAwal)) : 0.0;
            $porsi    = $beli > 0 ? $laku / $beli : 1.0;
            $lakuRp   = $nilai * $porsi;
            $kini     = $sekarang[$goodId]['status'] ?? 'nonaktif';
            $macetRp  = in_array($kini, self::MACET, true) ? $nilai - $lakuRp : 0.0;

            $total['nilai']    += $nilai;
            $total[$kelompok]  += $nilai;
            $total['laku']     += $lakuRp;
            $total['sisa']     += $nilai - $lakuRp;
            $total['macet']    += $macetRp;
            $total['barang']++;

            $item[] = [
                'good_id'     => (int) $goodId,
                'category_id' => $perDist->first()->category_id,
                'kelompok'    => $kelompok,
                'alasan'      => $alasan,
                'status_awal' => $a['status'] ?? 'belum_ada',
                'hari_awal'   => $a ? self::hariStok($a) : null,
                'stok_awal'   => $a['stock'] ?? 0,
                'qty'         => round($beli, 2),
                'nilai'       => round($nilai, 2),
                'laku_pct'    => (int) floor($porsi * 100),
                'status_kini' => $kini,
                'distributor' => $perDist->pluck('distributor_id')->filter()->unique()->values()->all(),
            ];

            foreach ($perDist as $r) {
                $d = (int) $r->distributor_id;
                $dist[$d] ??= ['id' => $d, 'nilai' => 0.0, 'tepat' => 0.0, 'pantau' => 0.0, 'boros' => 0.0, 'barang_boros' => 0];
                $dist[$d]['nilai']    += (float) $r->nilai;
                $dist[$d][$kelompok]  += (float) $r->nilai;
                $dist[$d]['barang_boros'] += $kelompok === 'boros' ? 1 : 0;
            }

            $k = (int) $perDist->first()->category_id;
            $kat[$k] ??= ['id' => $k, 'nilai' => 0.0, 'tepat' => 0.0, 'pantau' => 0.0, 'boros' => 0.0, 'barang_boros' => 0];
            $kat[$k]['nilai']   += $nilai;
            $kat[$k][$kelompok] += $nilai;
            $kat[$k]['barang_boros'] += $kelompok === 'boros' ? 1 : 0;
        }

        $urutKelompok = ['boros' => 0, 'pantau' => 1, 'tepat' => 2];
        usort($item, fn ($a, $b) => [$urutKelompok[$a['kelompok']], -$a['nilai']] <=> [$urutKelompok[$b['kelompok']], -$b['nilai']]);
        $urutNilai = fn ($a, $b) => $b['nilai'] <=> $a['nilai'];
        usort($dist, $urutNilai);
        usort($kat, $urutNilai);

        foreach (['nilai', 'tepat', 'pantau', 'boros', 'laku', 'sisa', 'macet'] as $f) {
            $total[$f] = round($total[$f], 2);
        }

        return ['total' => $total, 'item' => $item, 'distributor' => $dist, 'kategori' => $kat];
    }

    /**
     * Perpindahan status dari awal ke akhir bulan, dan daftar dead stock baru.
     * $belanja dipakai untuk menandai dead stock baru yang dibeli dalam
     * BULAN_DEAD_BARU bulan terakhir.
     */
    private static function perpindahan(array $awal, array $akhir, $belanja, string $m): array
    {
        $hasil = [
            'turun'  => ['n' => 0, 'nilai' => 0.0], // Fast → Slow / Dead / Perlu Dicek
            'mati'   => ['n' => 0, 'nilai' => 0.0], // jadi Dead Stock
            'pulih'  => ['n' => 0, 'nilai' => 0.0], // Slow / Dead / Perlu Dicek / Kosong → Fast
            'keluar' => ['n' => 0, 'nilai' => 0.0], // Dead → bukan Dead lagi (nilai = nilai Dead awal bulan)
            'deadBaruDibeli' => ['n' => 0, 'nilai' => 0.0],
            'deadBaru' => [],
        ];

        $dibeli = [];
        for ($i = self::BULAN_DEAD_BARU - 1; $i >= 0; $i--) {
            foreach ($belanja->get(self::geser($m, -$i), collect()) as $r) {
                $dibeli[(int) $r->good_id] = ($dibeli[(int) $r->good_id] ?? 0) + (float) $r->nilai;
            }
        }

        foreach ($akhir as $g => $z) {
            $dari = $awal[$g]['status'] ?? null;
            $ke   = $z['status'];
            if ($dari === $ke) {
                continue;
            }
            if ($dari === 'fast' && in_array($ke, ['slow', 'dead', 'at_risk'], true)) {
                $hasil['turun']['n']++;
                $hasil['turun']['nilai'] += $z['value'];
            }
            if ($ke === 'dead') {
                $hasil['mati']['n']++;
                $hasil['mati']['nilai'] += $z['value'];
                $hasil['deadBaru'][] = ['good_id' => (int) $g, 'dari' => $dari ?? 'belum_ada', 'nilai' => $z['value'], 'dibeli' => $dibeli[$g] ?? 0];
                if (isset($dibeli[$g])) {
                    $hasil['deadBaruDibeli']['n']++;
                    $hasil['deadBaruDibeli']['nilai'] += $z['value'];
                }
            }
            if ($ke === 'fast' && in_array($dari, ['slow', 'dead', 'at_risk', 'kosong'], true)) {
                $hasil['pulih']['n']++;
                $hasil['pulih']['nilai'] += $z['value'];
            }
        }
        foreach ($awal as $g => $a) {
            if ($a['status'] === 'dead' && ($akhir[$g]['status'] ?? null) !== 'dead') {
                $hasil['keluar']['n']++;
                $hasil['keluar']['nilai'] += $a['value'];
            }
        }

        usort($hasil['deadBaru'], fn ($a, $b) => [$b['dibeli'] > 0, $b['nilai']] <=> [$a['dibeli'] > 0, $a['nilai']]);
        $hasil['deadBaru'] = array_slice($hasil['deadBaru'], 0, 30);

        return $hasil;
    }

    // =========================================================================
    // QUERY
    // =========================================================================

    /**
     * Belanja per bulan, barang, dan distributor: loading yang tidak dihapus
     * dan bukan buatan sistem. Qty dalam satuan dasar barang, nilai = qty x
     * harga beli di loading.
     *
     * @return \Illuminate\Support\Collection<string, \Illuminate\Support\Collection>  key = 'Y-m'
     */
    public static function belanja(Carbon $dari, Carbon $sampai)
    {
        return DB::table('good_loading_details AS d')
            ->join('good_loadings AS l', 'l.id', '=', 'd.good_loading_id')
            ->join('good_units AS gu', 'gu.id', '=', 'd.good_unit_id')
            ->join('goods AS g', 'g.id', '=', 'gu.good_id')
            ->leftJoin('good_units AS bgu', 'bgu.id', '=', 'g.base_unit_id')
            ->leftJoin('units AS bu', 'bu.id', '=', 'bgu.unit_id')
            ->where('d.store_id', tokoAktif()) // belanja toko aktif
            ->whereNull('d.deleted_at')
            ->whereNull('l.deleted_at')
            ->whereBetween('l.loading_date', [$dari->toDateString(), $sampai->toDateString()])
            ->where(fn ($q) => $q->whereNull('l.payment')->orWhereNotIn('l.payment', self::BAYAR_BUKAN_BELANJA))
            ->where(fn ($q) => $q->whereNull('l.checker')->orWhereNotIn('l.checker', self::CHECKER_SISTEM))
            ->groupByRaw("DATE_FORMAT(l.loading_date, '%Y-%m'), gu.good_id, l.distributor_id")
            ->selectRaw("DATE_FORMAT(l.loading_date, '%Y-%m') AS bulan, gu.good_id, l.distributor_id")
            ->selectRaw('MAX(g.category_id) AS category_id')
            ->selectRaw('COALESCE(NULLIF(MAX(CAST(bu.quantity AS DECIMAL(16,4))), 0), 1) AS base_qty')
            ->selectRaw('SUM(d.real_quantity) / COALESCE(NULLIF(MAX(CAST(bu.quantity AS DECIMAL(16,4))), 0), 1) AS qty')
            ->selectRaw('SUM(d.quantity * CAST(d.price AS DECIMAL(16,2))) AS nilai')
            ->get()
            ->groupBy('bulan');
    }

    /**
     * Penjualan per barang per bulan sejak $dari (satuan terkecil), aturan
     * penjualan sama dengan Perputaran Barang.
     *
     * @return array<int, array<string, float>>  good_id => ['2026-10' => qty]
     */
    private static function terjualPerBulan(Carbon $dari, Carbon $sampai): array
    {
        $bulan = "DATE_FORMAT(transactions.created_at, '%Y-%m')";
        $rows = (new GoodMovementRepository())->salesPerGood($dari, $sampai)
            ->groupByRaw($bulan)
            ->selectRaw("$bulan AS bulan")
            ->toBase()->get();

        $hasil = [];
        foreach ($rows as $r) {
            $hasil[(int) $r->good_id][$r->bulan] = (float) $r->total_qty_terjual;
        }

        return $hasil;
    }

    private static function jumlahSejak(array $perBulan, string $m): float
    {
        $jumlah = 0.0;
        foreach ($perBulan as $b => $q) {
            if ($b >= $m) {
                $jumlah += $q;
            }
        }

        return $jumlah;
    }

    /**
     * Baris catatan satu akhir bulan.
     *
     * @return array<int, array{status: string, stock: float, value: float, avg_daily: float, category_id: ?int}>
     */
    private static function barisCatatan(int $snapshotId, ?array $goodIds = null): array
    {
        $ambil = fn ($ids) => DB::table('stock_snapshot_goods')
            ->where('stock_snapshot_id', $snapshotId)
            ->when($ids !== null, fn ($q) => $q->whereIn('good_id', $ids))
            ->get(['good_id', 'category_id', 'status', 'stock', 'value', 'avg_daily']);

        $rows = $goodIds === null ? $ambil(null) : collect(array_chunk(array_values($goodIds), 500))->flatMap(fn ($c) => $ambil($c));

        $hasil = [];
        foreach ($rows as $r) {
            $hasil[(int) $r->good_id] = [
                'status'      => $r->status,
                'stock'       => (float) $r->stock,
                'value'       => (float) $r->value,
                'avg_daily'   => (float) $r->avg_daily,
                'category_id' => $r->category_id !== null ? (int) $r->category_id : null,
            ];
        }

        return $hasil;
    }

    /** Jumlah barang & nilai per status tiap catatan. @return array<int, array> snapshot_id => agregat */
    private static function agregatCatatan(array $snapshotIds): array
    {
        $hasil = [];
        if (! $snapshotIds) {
            return $hasil;
        }
        $rows = DB::table('stock_snapshot_goods')
            ->whereIn('stock_snapshot_id', $snapshotIds)
            ->groupBy('stock_snapshot_id', 'status')
            ->selectRaw('stock_snapshot_id AS id, status, COUNT(*) AS n, SUM(value) AS nilai')
            ->get();
        foreach ($rows->groupBy('id') as $id => $perStatus) {
            $hasil[(int) $id] = self::agregatDari($perStatus->map(fn ($r) => ['status' => $r->status, 'n' => (int) $r->n, 'nilai' => (float) $r->nilai]));
        }

        return $hasil;
    }

    private static function agregatBaris(array $baris): array
    {
        $per = [];
        foreach ($baris as $r) {
            $per[$r['status']] ??= ['status' => $r['status'], 'n' => 0, 'nilai' => 0.0];
            $per[$r['status']]['n']++;
            $per[$r['status']]['nilai'] += $r['value'];
        }

        return self::agregatDari(collect($per));
    }

    private static function agregatDari($perStatus): array
    {
        $a = self::agregatKosong();
        foreach ($perStatus as $r) {
            $a['nilai'][$r['status']] = round($r['nilai'], 2);
            $a['jumlah'][$r['status']] = $r['n'];
            $a['total'] += $r['nilai'];
        }
        $a['total']    = round($a['total'], 2);
        $a['tertahan'] = round(array_sum(array_intersect_key($a['nilai'], array_flip(self::TERTAHAN))), 2);
        $a['pct']      = $a['total'] > 0 ? round($a['tertahan'] / $a['total'] * 100, 1) : 0;

        return $a;
    }

    private static function agregatKosong(): array
    {
        return ['nilai' => [], 'jumlah' => [], 'total' => 0.0, 'tertahan' => 0.0, 'pct' => 0];
    }

    // =========================================================================
    // NAMA & TEKS
    // =========================================================================

    /** Nama barang, kategori, satuan, dan distributor untuk daftar di halaman. */
    public static function nama(array $goodIds, array $distributorIds = []): array
    {
        $barang = [];
        foreach (array_chunk(array_values(array_unique($goodIds)), 500) as $chunk) {
            $rows = DB::table('goods')
                ->leftJoin('types', 'types.id', '=', 'goods.type_id')
                ->leftJoin('categories', 'categories.id', '=', 'goods.category_id')
                ->leftJoin('good_units AS gu', 'gu.id', '=', 'goods.base_unit_id')
                ->leftJoin('units AS u', 'u.id', '=', 'gu.unit_id')
                ->whereIn('goods.id', $chunk)
                ->get(['goods.id', 'goods.code', 'goods.name', 'types.name AS tipe', 'categories.name AS kategori', 'u.name AS satuan']);
            foreach ($rows as $r) {
                $barang[(int) $r->id] = [
                    'nama'     => Good::formatName($r->tipe, trim((string) $r->name) === '' ? '(tanpa nama)' : $r->name),
                    'kode'     => $r->code,
                    'kategori' => $r->kategori ?? '-',
                    'satuan'   => $r->satuan ?? '',
                ];
            }
        }

        $distributor = [];
        foreach (array_chunk(array_values(array_unique(array_filter($distributorIds))), 500) as $chunk) {
            $distributor += DB::table('distributors')->whereIn('id', $chunk)->pluck('name', 'id')->all();
        }

        return [$barang, $distributor];
    }

    public static function kategori(): array
    {
        return DB::table('categories')->pluck('name', 'id')->all();
    }

    public static function labelBulan(string $m, bool $singkat = false): string
    {
        $c = self::awalBulan($m);
        $nama = self::NAMA_BULAN[(int) $c->format('n')];

        return ($singkat ? mb_substr($nama, 0, 3) : $nama) . ' ' . $c->format('Y');
    }

    public static function rupiah(float $v): string
    {
        return 'Rp' . number_format(round($v), 0, ',', '.');
    }

    /** Rp1,2 jt / Rp350 rb */
    public static function rupiahSingkat(float $v): string
    {
        $abs = abs($v);
        $tanda = $v < 0 ? '-' : '';
        if ($abs >= 1e9) {
            return $tanda . 'Rp' . number_format($abs / 1e9, 1, ',', '.') . ' M';
        }
        if ($abs >= 1e6) {
            return $tanda . 'Rp' . number_format($abs / 1e6, 1, ',', '.') . ' jt';
        }
        if ($abs >= 1e3) {
            return $tanda . 'Rp' . number_format($abs / 1e3, 0, ',', '.') . ' rb';
        }

        return $tanda . 'Rp' . number_format($abs, 0, ',', '.');
    }

    /** 59.7 → "59,7" */
    public static function desimal(float $v): string
    {
        return number_format($v, 1, ',', '.');
    }

    public static function persen(float $bagian, float $total): int
    {
        return $total > 0 ? (int) round($bagian / $total * 100) : 0;
    }

    /** Ringkasan untuk dikirim ke owner lewat WhatsApp. */
    private static function teksWa(array $h): string
    {
        $b = $h['ringkas']['belanja'];
        $d = $h['detail'];
        $p = $h['ringkas']['persediaan'];
        $awal = $d['awalPersediaan'];
        $rp = fn ($v) => self::rupiah($v);

        $baris = [];
        $baris[] = '*Efisiensi Belanja ' . $h['label'] . '*' . ($h['berjalan'] ? ' (sampai hari ini)' : '') . ($h['perkiraan'] ? ' _(perkiraan)_' : '');
        $baris[] = '';
        $baris[] = 'Belanja: ' . $rp($b['nilai']) . ' (' . $b['barang'] . ' barang)';
        $baris[] = '✅ Tepat: ' . $rp($b['tepat']) . ' (' . self::persen($b['tepat'], $b['nilai']) . '%)';
        $baris[] = '⚠️ Perlu dipantau: ' . $rp($b['pantau']) . ' (' . self::persen($b['pantau'], $b['nilai']) . '%)';
        $baris[] = '❌ Boros: ' . $rp($b['boros']) . ' (' . self::persen($b['boros'], $b['nilai']) . '%)';
        $baris[] = 'Sudah laku: ' . self::persen($b['laku'], $b['nilai']) . '% · belum laku ' . $rp($b['sisa'])
                 . ($b['macet'] > 0 ? ' (' . $rp($b['macet']) . ' barangnya sekarang Slow/Dead)' : '');
        $baris[] = '';
        $selisih = $p['tertahan'] - $awal['tertahan'];
        $baris[] = 'Modal tertahan (Slow + Dead) ' . ($h['berjalan'] ? 'hari ini' : 'akhir bulan') . ': ' . $rp($p['tertahan'])
                 . ' (' . self::desimal($p['pct']) . '% dari nilai stok)';
        if ($awal['total'] > 0) {
            $baris[] = ($selisih > 0 ? '⬆️ Naik ' : '⬇️ Turun ') . $rp(abs($selisih)) . ' dibanding awal bulan ('
                     . $rp($awal['tertahan']) . ', ' . self::desimal($awal['pct']) . '%)';
        }
        $baris[] = 'Dead stock baru: ' . $d['pindah']['mati']['n'] . ' barang, ' . $rp($d['pindah']['mati']['nilai'])
                 . ($d['pindah']['deadBaruDibeli']['n'] > 0
                     ? ' — ' . $rp($d['pindah']['deadBaruDibeli']['nilai']) . ' di antaranya barang yang dibeli ' . self::BULAN_DEAD_BARU . ' bulan terakhir'
                     : '');

        $boros = array_values(array_filter($d['item'], fn ($i) => $i['kelompok'] === 'boros'));
        usort($boros, fn ($a, $b) => $b['nilai'] <=> $a['nilai']);
        $boros = array_slice($boros, 0, 5);
        $distBoros = array_values(array_filter($d['distributor'], fn ($x) => $x['boros'] > 0));
        usort($distBoros, fn ($a, $b) => $b['boros'] <=> $a['boros']);
        $distBoros = array_slice($distBoros, 0, 3);

        [$nama, $namaDist] = self::nama(array_column($boros, 'good_id'), array_column($distBoros, 'id'));
        if ($boros) {
            $baris[] = '';
            $baris[] = '*Belanja boros terbesar:*';
            foreach ($boros as $i => $x) {
                $baris[] = ($i + 1) . '. ' . ($nama[$x['good_id']]['nama'] ?? '#' . $x['good_id']) . ' — ' . $rp($x['nilai']) . ' (' . $x['alasan'] . ')';
            }
        }
        if ($distBoros) {
            $baris[] = '';
            $baris[] = '*Distributor dengan belanja boros terbesar:*';
            foreach ($distBoros as $i => $x) {
                $baris[] = ($i + 1) . '. ' . ($namaDist[$x['id']] ?? 'Tanpa distributor') . ' — boros ' . $rp($x['boros'])
                         . ' dari ' . $rp($x['nilai']) . ' (' . self::persen($x['boros'], $x['nilai']) . '%)';
            }
        }

        return implode("\n", $baris);
    }

    // =========================================================================
    // BULAN
    // =========================================================================

    public static function awalBulan(string $m): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $m . '-01')->startOfDay();
    }

    /** '2026-10' digeser $n bulan. */
    public static function geser(string $m, int $n): string
    {
        return self::awalBulan($m)->addMonthsNoOverflow($n)->format('Y-m');
    }
}
