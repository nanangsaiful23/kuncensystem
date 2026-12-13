<?php

namespace App\Services;

use App\Models\Good;
use App\Models\GoodUnit;
use App\Models\StockMinusLog;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for stock.
 *
 * Stock is always derived from history:
 *   loadings     = good_loading_details of loadings that are not deleted
 *   transactions = transaction_details (except type 'retur') of transactions
 *                  that are not deleted
 *
 * goods.total_loading / total_transaction / last_stock are only a cache of
 * that history, expressed in the good's BASE unit (the unit the rest of the
 * app already uses for last_stock). They are recalculated from history after
 * every change instead of being incremented by hand, so they can no longer
 * drift away from getStock().
 *
 * Multi-toko (tahap 3b): stok dihitung per toko. Detail loading/transaksi
 * menyimpan store_id (disalin dari induknya), jadi history() cukup menyaring
 * store_id di tabel detail. Hasil hitungan disimpan di good_stocks per toko.
 * goods.total_loading / total_transaction / last_stock tetap diisi untuk
 * toko 1 (NTN) selama kode lama masih membacanya (dihapus di tahap 3f).
 * Tanpa $storeId dipakai toko aktif (App\Services\TokoAktif).
 *
 * Every recalculation also keeps App\Models\StockMinusLog up to date: when a
 * good goes below zero, the action and account that caused it are stored.
 * The cause is taken when the good is queued (the model events pass a hint
 * such as the transaction id; denganSebab() names the action for a whole
 * block), because the recalculation itself only runs after the commit.
 */
class StockService
{
    /** @var array<string, array{int, int}> goods waiting to be recalculated, key "store:good" => [store, good] */
    private static array $queue = [];

    /** @var array<string, array> cause of the change, per queued "store:good" */
    private static array $sebab = [];

    /** Cause of the action that is running now (see denganSebab()). */
    private static array $konteks = [];

    /**
     * Run $fn with a known cause for stock changes, e.g.
     * ['aksi' => 'batal_transaksi', 'transaction_id' => 5, 'role' => 'admin', 'role_id' => 1].
     * A good that goes below zero during $fn is logged with this action and
     * account. Nested calls: the outermost one wins.
     */
    public static function denganSebab(array $sebab, callable $fn)
    {
        $lama = self::$konteks;
        self::$konteks = $lama + array_filter($sebab, fn ($v) => $v !== null && $v !== '');

        try {
            return $fn();
        } finally {
            self::$konteks = $lama;
        }
    }

    /**
     * Raw history in the smallest unit (real_quantity) of one store: [loaded, sold].
     */
    public static function history(int $goodId, ?int $storeId = null): array
    {
        $storeId ??= TokoAktif::id();

        // Deleted loadings/transactions are few. Excluding them with a literal id
        // list lets MySQL read only the covering index of the detail table
        // (idx_td_stock_toko / idx_gld_stock_toko) instead of joining the parent
        // table once per detail row, which took seconds per good on a big history.
        [$deletedLoadings, $deletedTransactions] = self::terhapus($storeId);

        $loaded = DB::table('good_loading_details')
            ->join('good_units', 'good_units.id', '=', 'good_loading_details.good_unit_id')
            ->where('good_loading_details.store_id', $storeId)
            ->where('good_units.good_id', $goodId)
            ->whereNull('good_loading_details.deleted_at')
            ->tap(fn ($q) => self::kecuali($q, 'good_loading_details.good_loading_id', $deletedLoadings))
            ->sum('good_loading_details.real_quantity');

        $sold = DB::table('transaction_details')
            ->join('good_units', 'good_units.id', '=', 'transaction_details.good_unit_id')
            ->where('transaction_details.store_id', $storeId)
            ->where('good_units.good_id', $goodId)
            ->whereRaw("coalesce(transaction_details.type, '') <> 'retur'")
            ->whereNull('transaction_details.deleted_at')
            ->tap(fn ($q) => self::kecuali($q, 'transaction_details.transaction_id', $deletedTransactions))
            ->sum('transaction_details.real_quantity');

        return [(float) $loaded, (float) $sold];
    }

    /** Id loading dan transaksi yang dihapus di toko ini: [loadings, transactions]. */
    private static function terhapus(int $storeId): array
    {
        return [
            DB::table('good_loadings')->where('store_id', $storeId)->whereNotNull('deleted_at')->pluck('id')->all(),
            DB::table('transactions')->where('store_id', $storeId)->whereNotNull('deleted_at')->pluck('id')->all(),
        ];
    }

    /**
     * whereNotIn per 500 id. MariaDB mengubah (NOT) IN (...) berisi 1000 nilai
     * atau lebih menjadi subquery, dan di server lokal (10.4) hasilnya malah
     * kosong: semua loading/penjualan tidak terhitung dan stok jadi salah.
     */
    private static function kecuali($query, string $kolom, array $ids): void
    {
        foreach (array_chunk($ids, 500) as $chunk) {
            $query->whereNotIn($kolom, $chunk);
        }
    }

    /**
     * Tanggal loading dan penjualan terakhir barang ini di satu toko, untuk
     * good_stocks.last_loading / last_transaction: [Y-m-d|null, Y-m-d|null].
     * Loading = tanggal loading (loading_date) terbaru yang belum dihapus;
     * penjualan = tanggal transaksi terbaru yang belum dihapus (tanpa baris retur).
     */
    public static function tanggalTerakhir(int $goodId, ?int $storeId = null): array
    {
        $storeId ??= TokoAktif::id();

        $loading = DB::table('good_loading_details')
            ->join('good_units', 'good_units.id', '=', 'good_loading_details.good_unit_id')
            ->join('good_loadings', 'good_loadings.id', '=', 'good_loading_details.good_loading_id')
            ->where('good_loading_details.store_id', $storeId)
            ->where('good_units.good_id', $goodId)
            ->whereNull('good_loading_details.deleted_at')
            ->whereNull('good_loadings.deleted_at')
            ->max('good_loadings.loading_date');

        $jual = DB::table('transaction_details')
            ->join('good_units', 'good_units.id', '=', 'transaction_details.good_unit_id')
            ->join('transactions', 'transactions.id', '=', 'transaction_details.transaction_id')
            ->where('transaction_details.store_id', $storeId)
            ->where('good_units.good_id', $goodId)
            ->whereRaw("coalesce(transaction_details.type, '') <> 'retur'")
            ->whereNull('transaction_details.deleted_at')
            ->whereNull('transactions.deleted_at')
            ->max('transactions.created_at');

        return [$loading ? substr((string) $loading, 0, 10) : null, $jual ? substr((string) $jual, 0, 10) : null];
    }

    /** Quantity (in pieces) of the unit last_stock is counted in. */
    public static function baseQuantity(Good $good): float
    {
        $unit = $good->base_unit();

        return $unit && $unit->unit ? max((float) $unit->unit->quantity, 0.000001) : 1.0;
    }

    /** Quantity (in pieces) of the smallest unit, used by getStock(). */
    public static function smallestQuantity(Good $good): float
    {
        $unit = $good->getPcsSellingPrice();

        return $unit && $unit->unit ? max((float) $unit->unit->quantity, 0.000001) : 1.0;
    }

    /** Stock in the smallest unit, same meaning as the old getStock(). */
    public static function stock(Good $good, ?int $storeId = null): float
    {
        [$loaded, $sold] = self::history($good->id, $storeId);

        return round(($loaded - $sold) / self::smallestQuantity($good), 3);
    }

    /** Counter values for good_stocks (and the goods table for store 1), in the base unit. */
    public static function counters(Good $good, ?int $storeId = null): array
    {
        [$loaded, $sold] = self::history($good->id, $storeId);
        $base = self::baseQuantity($good);

        $totalLoading     = round($loaded / $base, 2);
        $totalTransaction = round($sold / $base, 2);

        return [
            'total_loading'     => $totalLoading,
            'total_transaction' => $totalTransaction,
            'last_stock'        => round($totalLoading - $totalTransaction, 2),
        ];
    }

    /**
     * counters() for many goods at once: a few grouped queries instead of
     * several per good. Same rules as history() and baseQuantity().
     * Used by the daily check after Tutup Kasir (App\Services\CekKecocokan).
     *
     * @param  int[]  $goodIds
     * @return array<int, array{total_loading: float, total_transaction: float, last_stock: float}>
     */
    public static function countersMany(array $goodIds, ?int $storeId = null): array
    {
        $goodIds = array_values(array_unique(array_map('intval', $goodIds)));
        if (! $goodIds) {
            return [];
        }
        $storeId ??= TokoAktif::id();

        [$deletedLoadings, $deletedTransactions] = self::terhapus($storeId);

        $loaded = $sold = [];
        foreach (array_chunk($goodIds, 500) as $ids) {
            $loaded += DB::table('good_loading_details')
                ->join('good_units', 'good_units.id', '=', 'good_loading_details.good_unit_id')
                ->where('good_loading_details.store_id', $storeId)
                ->whereIn('good_units.good_id', $ids)
                ->whereNull('good_loading_details.deleted_at')
                ->tap(fn ($q) => self::kecuali($q, 'good_loading_details.good_loading_id', $deletedLoadings))
                ->groupBy('good_units.good_id')
                ->selectRaw('good_units.good_id AS g, SUM(good_loading_details.real_quantity) AS q')
                ->pluck('q', 'g')->all();

            $sold += DB::table('transaction_details')
                ->join('good_units', 'good_units.id', '=', 'transaction_details.good_unit_id')
                ->where('transaction_details.store_id', $storeId)
                ->whereIn('good_units.good_id', $ids)
                ->whereRaw("coalesce(transaction_details.type, '') <> 'retur'")
                ->whereNull('transaction_details.deleted_at')
                ->tap(fn ($q) => self::kecuali($q, 'transaction_details.transaction_id', $deletedTransactions))
                ->groupBy('good_units.good_id')
                ->selectRaw('good_units.good_id AS g, SUM(transaction_details.real_quantity) AS q')
                ->pluck('q', 'g')->all();
        }

        $base = self::baseQuantities($goodIds);
        $hasil = [];
        foreach ($goodIds as $id) {
            $totalLoading     = round((float) ($loaded[$id] ?? 0) / $base[$id], 2);
            $totalTransaction = round((float) ($sold[$id] ?? 0) / $base[$id], 2);
            $hasil[$id] = [
                'total_loading'     => $totalLoading,
                'total_transaction' => $totalTransaction,
                'last_stock'        => round($totalLoading - $totalTransaction, 2),
            ];
        }

        return $hasil;
    }

    /**
     * baseQuantity() for many goods: the unit in goods.base_unit_id, else the
     * unit with quantity "1", else the smallest unit (Good::base_unit() and
     * Good::getPcsSellingPrice()). Deleted good units do not count; a deleted
     * unit counts as 1, like a missing relation in baseQuantity().
     *
     * @return array<int, float>
     */
    private static function baseQuantities(array $goodIds): array
    {
        // Per 500 id: MariaDB mengubah IN (...) berisi 1000 nilai atau lebih
        // menjadi subquery, dan di server lokal hasilnya malah kosong.
        $units = collect();
        $baseUnitIds = [];
        foreach (array_chunk($goodIds, 500) as $ids) {
            $units = $units->merge(DB::table('good_units')
                ->leftJoin('units', 'units.id', '=', 'good_units.unit_id')
                ->whereIn('good_units.good_id', $ids)
                ->whereNull('good_units.deleted_at')
                ->orderBy('good_units.id')
                ->get(['good_units.id', 'good_units.good_id', 'units.id AS unit_id', 'units.quantity', 'units.deleted_at AS unit_deleted_at']));
            $baseUnitIds += DB::table('goods')->whereIn('id', $ids)->pluck('base_unit_id', 'id')->all();
        }
        $byId = $units->keyBy('id');
        $perGood = $units->groupBy('good_id');

        $hasil = [];
        foreach ($goodIds as $id) {
            $list = $perGood[$id] ?? collect();
            $unit = ! empty($baseUnitIds[$id]) ? ($byId[$baseUnitIds[$id]] ?? null) : null;
            $unit ??= $list->first(fn ($u) => (string) $u->quantity === '1');
            $unit ??= $list->sortBy(fn ($u) => (int) $u->quantity)->first();

            $hasil[$id] = $unit && $unit->unit_id !== null && $unit->unit_deleted_at === null
                ? max((float) $unit->quantity, 0.000001) : 1.0;
        }

        return $hasil;
    }

    /**
     * Recalculate one good of one store right now: good_stocks, and for store 1
     * also the old goods columns. Writes with the query builder so no model
     * events fire. Returns [old counters, new counters] of that store.
     */
    public static function sync(int $goodId, ?array $sebab = null, ?int $storeId = null): ?array
    {
        $good = Good::withTrashed()->find($goodId);

        if ($good === null) {
            return null;
        }
        $storeId ??= TokoAktif::id();

        $angka = fn ($row) => [
            'total_loading'     => round((float) $row->total_loading, 2),
            'total_transaction' => round((float) $row->total_transaction, 2),
            'last_stock'        => round((float) $row->last_stock, 2),
        ];
        $cache = DB::table('good_stocks')->where('store_id', $storeId)->where('good_id', $goodId)->first();
        $old   = $cache ? $angka($cache) : ['total_loading' => 0.0, 'total_transaction' => 0.0, 'last_stock' => 0.0];
        $new   = self::counters($good, $storeId);

        [$lastLoading, $lastTransaction] = self::tanggalTerakhir($goodId, $storeId);
        $tanggal = ['last_loading' => $lastLoading, 'last_transaction' => $lastTransaction];
        $tanggalLama = $cache ? ['last_loading' => $cache->last_loading ? substr((string) $cache->last_loading, 0, 10) : null,
            'last_transaction' => $cache->last_transaction ? substr((string) $cache->last_transaction, 0, 10) : null] : null;

        if (! $cache) {
            DB::table('good_stocks')->insert($new + $tanggal + ['store_id' => $storeId, 'good_id' => $goodId, 'created_at' => now(), 'updated_at' => now()]);
        } elseif ($old != $new || $tanggalLama !== $tanggal) {
            DB::table('good_stocks')->where('id', $cache->id)->update($new + $tanggal + ['updated_at' => now()]);
        }

        // Kolom lama di goods = cache toko 1, selama kode lama masih membacanya.
        if ($storeId === TokoAktif::BAWAAN && $angka($good) != $new) {
            DB::table('goods')->where('id', $goodId)->update($new);
        }

        if ($good->deleted_at === null) {
            // Called directly (sync stock button, artisan): a recalculation.
            self::catatMinus($goodId, $new['last_stock'], $sebab ?? self::$konteks + ['aksi' => 'hitung_ulang'], $storeId);
        }

        return [$old, $new];
    }

    /** sync() untuk semua toko aktif. */
    public static function syncSemuaToko(int $goodId, ?array $sebab = null): void
    {
        foreach (self::semuaToko() as $storeId) {
            self::sync($goodId, $sebab, $storeId);
        }
    }

    /** @return int[] id toko aktif (toko 1 selalu ikut, karena kolom lama di goods milik toko 1) */
    private static function semuaToko(): array
    {
        $ids = array_map('intval', DB::table('stores')->where('is_active', 1)->orderBy('id')->pluck('id')->all());

        return array_values(array_unique(array_merge([TokoAktif::BAWAAN], $ids)));
    }

    /** Logging must never break the stock recalculation itself. */
    private static function catatMinus(int $goodId, float $stok, array $sebab, int $storeId): void
    {
        if (! StockMinusLog::tabelAda()) {
            return;
        }

        try {
            StockMinusLog::perbarui($goodId, $stok, $sebab, $storeId);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Ask for a recalculation once the current database transaction has
     * committed (immediately when there is none). Running after the commit
     * means the sums see every committed row, so two cashiers selling the same
     * good at the same moment still end with the right stock.
     */
    public static function queue(?int $goodId, array $petunjuk = [], ?int $storeId = null): void
    {
        if (! $goodId) {
            return;
        }
        $storeId = (int) ($storeId ?: TokoAktif::id());
        $key     = $storeId . ':' . $goodId;

        self::$queue[$key] = [$storeId, $goodId];

        // Newer values win, older ones fill the gaps (a later queue from the
        // good's own saved event carries no transaction id).
        $baru = array_filter(self::$konteks + $petunjuk, fn ($v) => $v !== null && $v !== '');
        self::$sebab[$key] = $baru + (self::$sebab[$key] ?? []);

        DB::afterCommit(fn () => self::flush());
    }

    /** queue() untuk semua toko aktif, mis. satuan dasar barang berubah. */
    public static function queueSemuaToko(?int $goodId, array $petunjuk = []): void
    {
        foreach ($goodId ? self::semuaToko() : [] as $storeId) {
            self::queue($goodId, $petunjuk, $storeId);
        }
    }

    public static function queueGoodUnit(?int $goodUnitId, array $petunjuk = [], ?int $storeId = null): void
    {
        if (! $goodUnitId) {
            return;
        }

        self::queue(GoodUnit::withTrashed()->whereKey($goodUnitId)->value('good_id'), $petunjuk, $storeId);
    }

    public static function flush(): void
    {
        $antrean = self::$queue;
        $sebab   = self::$sebab;
        self::$queue = [];
        self::$sebab = [];

        foreach ($antrean as $key => [$storeId, $goodId]) {
            self::sync($goodId, ($sebab[$key] ?? []) + ['aksi' => 'lainnya'], $storeId);
        }
    }
}
