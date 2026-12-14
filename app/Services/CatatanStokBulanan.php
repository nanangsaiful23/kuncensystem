<?php

namespace App\Services;

use App\Models\GoodMovementRepository;
use App\Models\Season;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan stok bulanan: status (Fast / Slow / Dead / ...) dan nilai stok tiap
 * barang pada AKHIR setiap bulan, untuk laporan Efisiensi Belanja.
 *
 * Menu Perputaran Barang hanya menghitung kondisi hari ini. Kondisi akhir
 * bulan lampau dihitung ulang dari riwayat:
 * - stok    = stok toko aktif (good_stocks) dikurangi loading & penjualan sesudah akhir
 *             bulan (rumus stok sama dengan StockService: loading - semua
 *             transaksi kecuali baris retur);
 * - status  = aturan Perputaran Barang (GoodMovementRepository::classify)
 *             dengan periode 90 hari yang berakhir di akhir bulan itu, sama
 *             dengan tampilan bawaan menu Perputaran Barang;
 * - harga   = harga beli satuan dasar pada akhir bulan, dihitung mundur dari
 *             harga sekarang lewat riwayat harga (good_prices);
 * - obral   = mulai obral sebelum akhir bulan (masih obral, atau sudah
 *             di-discontinue sesudahnya);
 * - musim   = musim barang sekarang, statusnya pada tanggal itu.
 *
 * Catatan dibuat otomatis saat menu Efisiensi Belanja dibuka (produksi tidak
 * punya cron/terminal): BULAN_KE_BELAKANG + 1 akhir bulan terakhir, satu per
 * permintaan supaya tidak kena batas waktu server.
 */
class CatatanStokBulanan
{
    /** Versi aturan status. Naikkan kalau aturan Fast/Slow/Dead diubah: catatan lama dihitung ulang. */
    const ATURAN = 'v1';

    /** Berapa bulan belanja yang dinilai ke belakang (butuh catatan akhir bulan sebelumnya juga). */
    const BULAN_KE_BELAKANG = 6;

    /** Catatan yang dibuat lebih dari sekian hari sesudah akhir bulan ditandai "perkiraan". */
    const PERKIRAAN_SESUDAH_HARI = 7;

    /** Status yang disimpan. 'musim_siap' = musim segera tiba, 'musiman' = di luar musim. */
    const STATUS = ['fast', 'slow', 'dead', 'at_risk', 'kosong', 'baru', 'musim_siap', 'musiman', 'obral'];

    private static ?bool $tabelAda = null;

    // =========================================================================
    // TABEL
    // =========================================================================

    public static function tabelAda(): bool
    {
        // Multi-toko 3e: catatan per toko (store_id, unik per toko + bulan).
        return self::$tabelAda ??= Schema::hasTable('stock_snapshots') && Schema::hasTable('stock_snapshot_goods')
            && Schema::hasColumn('stock_snapshots', 'store_id');
    }

    public static function lupakanTabel(): void
    {
        self::$tabelAda = null;
    }

    /**
     * Buat tabel kalau belum ada. Hanya dari request GET: CREATE TABLE di
     * MySQL menutup transaksi yang dibuka AtomicRequest untuk POST.
     */
    public static function pastikanTabel(): bool
    {
        if (self::tabelAda()) {
            return true;
        }
        try {
            (require database_path('migrations/2026_11_29_000001_create_stock_snapshots.php'))->up();
            // Kolom toko & unik per toko (tabel yang dibuat sesudah migrasi multi-toko).
            (require database_path('migrations/2026_12_15_000001_multi_toko_tahap_3e.php'))->up();
        } catch (\Throwable $e) {
            report($e);
        }
        self::lupakanTabel();

        return self::tabelAda();
    }

    // =========================================================================
    // PERIODE
    // =========================================================================

    /** Akhir bulan $period ('2026-10' → 2026-10-31 23:59:59). */
    public static function akhirBulan(string $period): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $period . '-01')->endOfMonth();
    }

    public static function periodeValid(?string $period): bool
    {
        return is_string($period) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) === 1;
    }

    /**
     * Akhir bulan yang perlu dicatat, lama ke baru: BULAN_KE_BELAKANG + 1
     * bulan terakhir yang sudah selesai (November → April s/d Oktober).
     *
     * @return string[]
     */
    public static function periodeDibutuhkan(?Carbon $now = null): array
    {
        $awal = ($now ?? Carbon::now())->copy()->startOfMonth();
        $hasil = [];
        for ($i = self::BULAN_KE_BELAKANG + 1; $i >= 1; $i--) {
            $hasil[] = $awal->copy()->subMonthsNoOverflow($i)->format('Y-m');
        }

        return $hasil;
    }

    /** Periode yang dibutuhkan tapi belum dicatat (atau dicatat dengan aturan lama). */
    public static function periodeBelumAda(?Carbon $now = null): array
    {
        $ada = DB::table('stock_snapshots')->where('store_id', tokoAktif())->where('rules', self::ATURAN)->pluck('period')->all();

        return array_values(array_diff(self::periodeDibutuhkan($now), $ada));
    }

    // =========================================================================
    // MENCATAT
    // =========================================================================

    /**
     * Hitung kondisi akhir bulan $period dan simpan (catatan lama bulan itu
     * diganti).
     *
     * @return array{period: string, goods_count: int, total_value: float, is_estimate: bool}
     */
    public static function catat(string $period, ?Carbon $now = null): array
    {
        $now  = $now ?? Carbon::now();
        $asOf = self::akhirBulan($period);
        if ($asOf->gte($now)) {
            throw new \InvalidArgumentException('Bulan ' . $period . ' belum selesai.');
        }

        $rows     = self::kondisiPada($asOf, $now);
        $estimate = $now->gt($asOf->copy()->addDays(self::PERKIRAAN_SESUDAH_HARI));
        $total    = round(array_sum(array_column($rows, 'value')), 2);

        DB::transaction(function () use ($period, $asOf, $rows, $estimate, $total, $now) {
            $lama = DB::table('stock_snapshots')->where('store_id', tokoAktif())->where('period', $period)->pluck('id')->all();
            if ($lama) {
                DB::table('stock_snapshot_goods')->whereIn('stock_snapshot_id', $lama)->delete();
                DB::table('stock_snapshots')->whereIn('id', $lama)->delete();
            }

            $id = DB::table('stock_snapshots')->insertGetId([
                'store_id'    => tokoAktif(),
                'period'      => $period,
                'as_of'       => $asOf->format('Y-m-d H:i:s'),
                'is_estimate' => $estimate ? 1 : 0,
                'rules'       => self::ATURAN,
                'goods_count' => count($rows),
                'total_value' => $total,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);

            $baris = [];
            foreach ($rows as $goodId => $r) {
                $baris[] = ['stock_snapshot_id' => $id, 'good_id' => $goodId] + $r;
            }
            foreach (array_chunk($baris, 500) as $chunk) {
                DB::table('stock_snapshot_goods')->insert($chunk);
            }
        });

        return ['period' => $period, 'goods_count' => count($rows), 'total_value' => $total, 'is_estimate' => $estimate];
    }

    /** Hapus catatan yang berstatus perkiraan (dibuat ulang saat menu dibuka). */
    public static function hapusPerkiraan(): int
    {
        $ids = DB::table('stock_snapshots')->where('store_id', tokoAktif())->where('is_estimate', 1)->pluck('id')->all();
        foreach (array_chunk($ids, 500) as $chunk) {
            DB::table('stock_snapshot_goods')->whereIn('stock_snapshot_id', $chunk)->delete();
            DB::table('stock_snapshots')->whereIn('id', $chunk)->delete();
        }

        return count($ids);
    }

    // =========================================================================
    // KONDISI PADA SATU TANGGAL
    // =========================================================================

    /**
     * Status & nilai stok semua barang aktif pada $asOf (null = sekarang,
     * hasilnya sama dengan tampilan bawaan Perputaran Barang).
     *
     * @return array<int, array{category_id: ?int, status: string, stock: float, buy_price: float,
     *                          value: float, avg_daily: float, trx_90: int}>
     */
    public static function kondisiPada(?Carbon $asOf = null, ?Carbon $now = null): array
    {
        $now  = $now ?? Carbon::now();
        $live = $asOf === null || $asOf->gte($now);
        $t    = $live ? $now->copy() : $asOf->copy();
        $repo = new GoodMovementRepository();

        // Periode 90 hari yang berakhir di $t, sama dengan bawaan Perputaran Barang.
        $start   = $t->copy()->subDays(GoodMovementRepository::FAST_BASE_DAYS)->startOfDay();
        $end     = $t->copy()->endOfDay();
        $days    = max(1, (int) round($start->diffInDays($end)));
        $minFast = $repo->minFastTrx($days);
        $adaKolom = Season::tabelAda();

        $sales    = $repo->salesPerGood($start, $end)
            ->selectRaw('MAX(transactions.created_at) AS last_transaction_at')
            ->toBase()->get()->keyBy('good_id');
        $longTerm = $repo->longTermPerGood($t->copy());
        $musim    = $adaKolom ? Season::statusSemua($t->copy()) : collect();
        $goods    = self::barangAktif($t, $live, $adaKolom);

        $sesudah  = $live ? [] : self::perubahanStokSesudah($t);
        $harga    = $live ? [] : self::hargaBeliPada($t);
        $loading  = $live ? [] : self::loadingTerakhir($t);

        $hasil = [];
        foreach ($goods as $g) {
            $id      = (int) $g->id;
            $agg     = $sales->get($id);
            $lt      = $longTerm[$id] ?? null;
            $baseQty = (float) $g->base_qty > 0 ? (float) $g->base_qty : 1;

            $stok = $live
                ? (float) $g->last_stock
                : round((float) $g->last_stock - ($sesudah[$id] ?? 0) / $baseQty, 2);

            $hargaBeli = $live
                ? (float) ($g->buy_price ?? 0)
                : (float) ($harga[(int) $g->base_unit_id] ?? $g->buy_price ?? 0);

            $cadangan = $g->last_transaction && ($live || Carbon::parse($g->last_transaction)->lte($t))
                ? $g->last_transaction : null;
            $lastTrx  = $repo->latest($agg->last_transaction_at ?? null, $lt['last'] ?? null) ?? $cadangan;
            $daysSinceTrx = $lastTrx ? (int) Carbon::parse($lastTrx)->diffInDays($t) : 999;

            $lastLoading = $live ? $g->last_loading : ($loading[$id] ?? null);
            $daysSinceLoading = $lastLoading
                ? (int) Carbon::parse($lastLoading)->startOfDay()->diffInDays($t->copy()->startOfDay())
                : null;

            $totalTrx = $agg ? (int) $agg->total_transaksi : 0;
            $totalQty = $agg ? (float) $agg->total_qty_terjual / $baseQty : 0;

            $status = $repo->classify($totalTrx, $daysSinceTrx, $stok, $lt ? $lt['trx'] : 0, $minFast, $daysSinceLoading)['status'];

            // Obral & musim menimpa status, sama seperti Perputaran Barang.
            if ($adaKolom && self::obralPada($g, $t, $live)) {
                $status = 'obral';
            } elseif ($adaKolom && $status !== 'fast') {
                $ms = ($sid = Season::efektif($g->season_good, $g->season_type)) ? $musim->get($sid) : null;
                if ($ms && $ms['status'] === Season::PERSIAPAN) {
                    $status = 'musim_siap';
                } elseif ($ms && $ms['status'] === Season::LUAR) {
                    $status = 'musiman';
                }
            }

            $hasil[$id] = [
                'category_id' => $g->category_id !== null ? (int) $g->category_id : null,
                'status'      => $status,
                'stock'       => round($stok, 2),
                'buy_price'   => round($hargaBeli, 2),
                // Stok minus tidak menahan modal (sama dengan Perputaran Barang).
                'value'       => round(max(0, $stok) * $hargaBeli, 2),
                'avg_daily'   => round($totalQty / $days, 3),
                'trx_90'      => $totalTrx,
            ];
        }

        return $hasil;
    }

    /** Barang yang aktif pada $t: belum dihapus, sudah dibuat, dan belum di-discontinue saat itu. */
    private static function barangAktif(Carbon $t, bool $live, bool $adaKolom)
    {
        $q = DB::table('goods')
            ->leftJoin('good_units AS gu', 'gu.id', '=', 'goods.base_unit_id')
            ->leftJoin('units AS u', 'u.id', '=', 'gu.unit_id')
            ->leftJoin('types', 'types.id', '=', 'goods.type_id')
            ->tap(fn ($q) => \App\Models\Good::joinStokToko($q)) // stok toko aktif
            ->whereNull('goods.deleted_at')
            ->select('goods.id', 'goods.category_id', DB::raw('COALESCE(gs.last_stock, 0) AS last_stock'), 'gs.last_transaction', 'gs.last_loading',
                     'goods.is_discontinued', 'gu.id AS base_unit_id', DB::raw(\App\Models\GoodUnit::sqlHarga('buy_price', 'gu') . ' AS buy_price'), 'u.quantity AS base_qty');

        if ($adaKolom) {
            // Obral per toko (good_stocks toko aktif).
            $q->addSelect(DB::raw('COALESCE(gs.is_clearance, 0) AS is_clearance'), 'gs.clearance_at', 'goods.season_id AS season_good', 'types.season_id AS season_type');
        }

        if ($live) {
            $q->where('goods.is_discontinued', 0);
        } else {
            $q->where(fn ($w) => $w->where('goods.is_discontinued', 0)->orWhere('goods.discontinued_at', '>', $t))
              ->where(fn ($w) => $w->whereNull('goods.created_at')->orWhere('goods.created_at', '<=', $t));
        }

        return $q->orderBy('goods.id')->get();
    }

    /**
     * Barang sedang obral pada $t. Obral yang dibatalkan menghapus
     * clearance_at; obral yang selesai (habis / di-discontinue) tetap
     * menyimpannya, jadi barang discontinued dengan clearance_at sebelum $t
     * sedang obral saat itu.
     */
    private static function obralPada(object $g, Carbon $t, bool $live): bool
    {
        if ($live) {
            return (int) $g->is_clearance === 1;
        }

        return $g->clearance_at !== null && Carbon::parse($g->clearance_at)->lte($t)
            && ((int) $g->is_clearance === 1 || (int) $g->is_discontinued === 1);
    }

    /**
     * Perubahan stok sesudah $t per barang, satuan terkecil: loading dengan
     * tanggal loading sesudah $t dikurangi transaksi sesudah $t (aturan sama
     * dengan StockService::history()).
     *
     * @return array<int, float>
     */
    private static function perubahanStokSesudah(Carbon $t): array
    {
        $masuk = DB::table('good_loading_details AS d')
            ->join('good_loadings AS l', 'l.id', '=', 'd.good_loading_id')
            ->join('good_units AS gu', 'gu.id', '=', 'd.good_unit_id')
            ->where('d.store_id', tokoAktif())
            ->whereNull('d.deleted_at')
            ->whereNull('l.deleted_at')
            ->where('l.loading_date', '>', $t->toDateString())
            ->groupBy('gu.good_id')
            ->selectRaw('gu.good_id AS g, SUM(d.real_quantity) AS q')
            ->pluck('q', 'g')->all();

        $keluar = [];
        // transactions.created_at tidak punya index: batasi dengan id supaya pakai index transaction_id.
        $dariId = DB::table('transactions')->where('created_at', '>', $t)->min('id');
        if ($dariId) {
            $keluar = DB::table('transaction_details AS d')
                ->join('transactions AS tr', 'tr.id', '=', 'd.transaction_id')
                ->join('good_units AS gu', 'gu.id', '=', 'd.good_unit_id')
                ->where('d.transaction_id', '>=', $dariId)
                ->where('d.store_id', tokoAktif())
                ->where('tr.created_at', '>', $t)
                ->whereNull('d.deleted_at')
                ->whereNull('tr.deleted_at')
                ->whereRaw("COALESCE(d.type, '') <> 'retur'")
                ->groupBy('gu.good_id')
                ->selectRaw('gu.good_id AS g, SUM(d.real_quantity) AS q')
                ->pluck('q', 'g')->all();
        }

        $hasil = [];
        foreach ($masuk + $keluar as $g => $_) {
            $hasil[(int) $g] = (float) ($masuk[$g] ?? 0) - (float) ($keluar[$g] ?? 0);
        }

        return $hasil;
    }

    /**
     * Harga beli tiap satuan pada $t, dihitung mundur dari harga sekarang:
     * harga lama (old_buy_price) dari perubahan harga pertama sesudah $t.
     * Satuan yang harganya tidak berubah sesudah $t tidak ada di hasil (pakai
     * harga sekarang).
     *
     * Bukan "harga baru dari perubahan terakhir sebelum $t": harga beli bisa
     * berubah tanpa tercatat di good_prices (mis. jadi harga rata-rata
     * sesudah loading), jadi recent_buy_price tidak selalu sama dengan harga
     * yang berlaku sesudahnya. old_buy_price dibaca dari satuannya saat harga
     * diubah, jadi selalu harga yang benar-benar berlaku saat itu.
     *
     * @return array<int, float> good_unit_id => harga
     */
    private static function hargaBeliPada(Carbon $t): array
    {
        $pertama = DB::table('good_prices')
            ->where('store_id', tokoAktif()) // riwayat harga toko aktif
            ->whereNull('deleted_at')
            ->whereNotNull('good_unit_id')
            ->where('created_at', '>', $t)
            ->groupBy('good_unit_id')
            ->selectRaw('MIN(id) AS id');

        $hasil = [];
        $rows = DB::table('good_prices')
            ->joinSub($pertama, 'x', 'x.id', '=', 'good_prices.id')
            ->pluck('good_prices.old_buy_price', 'good_prices.good_unit_id');
        foreach ($rows as $gu => $harga) {
            if (is_numeric($harga) && (float) $harga > 0) {
                $hasil[(int) $gu] = (float) $harga;
            }
        }

        return $hasil;
    }

    /**
     * Tanggal loading terakhir sampai $t (hanya NEW_GOOD_DAYS hari terakhir
     * yang menentukan status "Baru Masuk"), pengganti goods.last_loading.
     *
     * @return array<int, string>
     */
    private static function loadingTerakhir(Carbon $t): array
    {
        return DB::table('good_loading_details AS d')
            ->join('good_loadings AS l', 'l.id', '=', 'd.good_loading_id')
            ->join('good_units AS gu', 'gu.id', '=', 'd.good_unit_id')
            ->where('d.store_id', tokoAktif())
            ->whereNull('d.deleted_at')
            ->whereNull('l.deleted_at')
            ->whereBetween('l.loading_date', [
                $t->copy()->subDays(GoodMovementRepository::NEW_GOOD_DAYS + 1)->toDateString(),
                $t->toDateString(),
            ])
            ->groupBy('gu.good_id')
            ->selectRaw('gu.good_id AS g, MAX(l.loading_date) AS d')
            ->pluck('d', 'g')->all();
    }
}
