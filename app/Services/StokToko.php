<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Isi dan periksa good_stocks per toko (multi-toko tahap 3b).
 *
 * Baris good_stocks sebuah toko biasanya baru dibuat saat barang pertama kali
 * bergerak di toko itu (StockService::sync()). Toko baru (Jadigrosir) perlu
 * semua barangnya punya baris, supaya daftar barang, kasir, dan laporan yang
 * membaca good_stocks melihat setiap barang (stok 0 sampai ada loading/stok
 * opname). Dipakai halaman Pengaturan > Stok Toko dan `php artisan stock:isi-toko`.
 */
class StokToko
{
    private const CHUNK = 500;

    /**
     * Ringkasan per toko aktif.
     *
     * @return list<array{id:int, nama:string, barang:int, baris:int, kurang:int, berstok:int}>
     */
    public static function ringkasan(): array
    {
        $barang = DB::table('goods')->whereNull('deleted_at')->count();
        $hasil = [];
        foreach (DB::table('stores')->where('is_active', 1)->orderBy('id')->get() as $toko) {
            $baris = DB::table('good_stocks')->join('goods', 'goods.id', '=', 'good_stocks.good_id')
                ->whereNull('goods.deleted_at')->where('good_stocks.store_id', $toko->id);
            $hasil[] = [
                'id'      => (int) $toko->id,
                'nama'    => $toko->name,
                'barang'  => $barang,
                'baris'   => $jumlah = (clone $baris)->count(),
                'kurang'  => max($barang - $jumlah, 0),
                'berstok' => (clone $baris)->where('good_stocks.last_stock', '<>', 0)->count(),
            ];
        }

        return $hasil;
    }

    /**
     * Buat baris good_stocks (stok 0) untuk setiap barang aktif yang belum
     * punya baris di toko ini, lalu samakan baris yang punya riwayat di toko
     * itu dengan hitungan dari riwayat. Aman dijalankan berulang.
     *
     * @return array{dibuat:int, disamakan:int}
     */
    public static function isiAwal(int $storeId): array
    {
        abort_unless(DB::table('stores')->where('id', $storeId)->exists(), 404, 'Toko tidak ditemukan.');

        $dibuat = DB::affectingStatement('INSERT INTO good_stocks (store_id, good_id, total_loading, total_transaction, last_stock, created_at, updated_at)
            SELECT ?, goods.id, 0, 0, 0, NOW(), NOW() FROM goods
            WHERE goods.deleted_at IS NULL
              AND NOT EXISTS (SELECT 1 FROM good_stocks gs WHERE gs.store_id = ? AND gs.good_id = goods.id)', [$storeId, $storeId]);

        return ['dibuat' => $dibuat, 'disamakan' => self::samakan($storeId, self::barangBerriwayat($storeId))];
    }

    /**
     * Samakan good_stocks toko ini dengan riwayat loading/transaksi untuk
     * barang $goodIds: hanya barang yang angkanya beda yang ditulis ulang
     * (StockService::sync()). Mengembalikan jumlah barang yang disamakan.
     *
     * @param  int[]  $goodIds
     */
    public static function samakan(int $storeId, array $goodIds): int
    {
        $jumlah = 0;
        foreach (array_chunk(array_values(array_unique($goodIds)), self::CHUNK) as $ids) {
            $hitung = StockService::countersMany($ids, $storeId);
            $cache = DB::table('good_stocks')->where('store_id', $storeId)->whereIn('good_id', $ids)->get()->keyBy('good_id');
            foreach ($ids as $id) {
                $row = $cache[$id] ?? null;
                $lama = $row ? ['total_loading' => round((float) $row->total_loading, 2), 'total_transaction' => round((float) $row->total_transaction, 2),
                    'last_stock' => round((float) $row->last_stock, 2)] : null;
                if ($lama != $hitung[$id] || $row?->last_loading === null && $row?->last_transaction === null) {
                    StockService::sync((int) $id, null, $storeId);
                    $jumlah++;
                }
            }
        }

        return $jumlah;
    }

    /** @return int[] barang yang punya detail loading/transaksi di toko ini */
    public static function barangBerriwayat(int $storeId): array
    {
        $ids = [];
        foreach (['good_loading_details', 'transaction_details'] as $tabel) {
            $ids = array_merge($ids, DB::table($tabel)->join('good_units', 'good_units.id', '=', $tabel . '.good_unit_id')
                ->where($tabel . '.store_id', $storeId)->distinct()->pluck('good_units.good_id')->all());
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }
}
