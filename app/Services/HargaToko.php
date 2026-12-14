<?php

namespace App\Services;

use App\Models\GoodUnit;
use App\Models\GoodUnitPrice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Harga per toko (multi-toko tahap 3c): tabel good_unit_prices.
 *
 * Aturan baca (lihat juga GoodUnit):
 *   - Toko 1 (NTN) memakai kolom good_units seperti sebelumnya; baris
 *     good_unit_prices toko 1 hanya salinannya (cache, ikut ditulis).
 *   - Toko lain memakai baris good_unit_prices toko itu. Barang yang belum
 *     punya baris (mis. barang baru dari NTN) mengikuti harga NTN, termasuk
 *     perubahan harganya, sampai harganya diubah di toko itu atau disalin.
 *     Kalau NTN sedang obral, yang diikuti harga normal NTN, bukan harga obralnya.
 *   - clearance_normal_price (harga normal selama obral) selalu milik satu toko.
 *
 * Salin harga NTN (halaman Pengaturan > Harga Toko dan `php artisan
 * harga:salin-toko 2`) membuat baris untuk satuan yang belum punya, jadi harga
 * toko itu tidak lagi ikut berubah saat harga NTN diubah. Baris yang sudah ada
 * tidak disentuh, jadi aman diulang.
 */
class HargaToko
{
    private static ?bool $tabel = null;

    public static function tabelAda(): bool
    {
        return self::$tabel ??= Schema::hasTable('good_unit_prices');
    }

    public static function lupakan(): void
    {
        self::$tabel = null;
    }

    /** Baris toko 1 = kolom good_units satuan ini. */
    public static function cerminToko1(GoodUnit $unit): void
    {
        DB::table('good_unit_prices')->upsert([[
            'store_id'               => TokoAktif::BAWAAN,
            'good_unit_id'           => $unit->getKey(),
            'buy_price'              => $unit->hargaToko1('buy_price'),
            'selling_price'          => $unit->hargaToko1('selling_price'),
            'clearance_normal_price' => $unit->hargaToko1('clearance_normal_price'),
            'created_at'             => now(),
            'updated_at'             => now(),
        ]], ['store_id', 'good_unit_id'], ['buy_price', 'selling_price', 'clearance_normal_price', 'updated_at']);
    }

    /**
     * Simpan harga satuan ini untuk toko $storeId (bukan toko 1). Baris baru
     * dilengkapi harga yang berlaku sekarang (harga normal NTN), supaya
     * sesudah diubah harganya tidak lagi mengikuti NTN.
     *
     * @param  array<string, mixed>  $harga  kolom => nilai
     */
    public static function simpan(GoodUnit $unit, int $storeId, array $harga): void
    {
        if ($storeId === TokoAktif::BAWAAN) {
            return;
        }

        $baris = GoodUnitPrice::where('good_unit_id', $unit->getKey())->where('store_id', $storeId)->first();
        if ($baris) {
            $baris->fill($harga)->save();

            return;
        }

        GoodUnitPrice::create([
            'store_id'               => $storeId,
            'good_unit_id'           => $unit->getKey(),
            'buy_price'              => array_key_exists('buy_price', $harga) ? $harga['buy_price'] : $unit->hargaToko1('buy_price'),
            'selling_price'          => array_key_exists('selling_price', $harga) ? $harga['selling_price']
                : ($unit->hargaToko1('clearance_normal_price') ?? $unit->hargaToko1('selling_price')),
            'clearance_normal_price' => $harga['clearance_normal_price'] ?? null,
        ]);
    }

    /**
     * Ringkasan harga per toko aktif selain toko 1.
     *
     * @return list<array{id:int, nama:string, satuan:int, punya:int, ikut:int, beda:int}>
     */
    public static function ringkasan(): array
    {
        $satuan = DB::table('good_units')->join('goods', 'goods.id', '=', 'good_units.good_id')
            ->whereNull('good_units.deleted_at')->whereNull('goods.deleted_at');
        $jumlah = (clone $satuan)->count();
        $jual = self::sqlJualToko1('good_units');

        $hasil = [];
        foreach (DB::table('stores')->where('is_active', 1)->where('id', '<>', TokoAktif::BAWAAN)->orderBy('id')->get() as $toko) {
            $punya = (clone $satuan)->join('good_unit_prices as p', function ($j) use ($toko) {
                $j->on('p.good_unit_id', '=', 'good_units.id')->where('p.store_id', '=', $toko->id);
            });
            $hasil[] = [
                'id'     => (int) $toko->id,
                'nama'   => $toko->name,
                'satuan' => $jumlah,
                'punya'  => $n = (clone $punya)->count(),
                'ikut'   => max($jumlah - $n, 0),
                'beda'   => (clone $punya)->whereRaw("(NOT (COALESCE(p.buy_price, good_units.buy_price) <=> good_units.buy_price)
                    OR NOT (COALESCE(p.selling_price, $jual) <=> $jual))")->count(),
            ];
        }

        return $hasil;
    }

    /**
     * Salin harga NTN (toko 1) ke toko $storeId untuk satuan yang belum punya
     * harga di toko itu. Harga yang sudah ada (sudah disalin atau diubah)
     * tidak ditimpa. Barang yang sedang obral di NTN disalin harga normalnya.
     * Sekalian menyamakan baris toko 1 dengan kolom good_units.
     *
     * @return array{disalin:int, toko1:int}
     */
    public static function salinDariToko1(int $storeId): array
    {
        abort_if($storeId === TokoAktif::BAWAAN, 422, 'Toko 1 adalah sumber harga.');
        abort_unless(DB::table('stores')->where('id', $storeId)->exists(), 404, 'Toko tidak ditemukan.');

        $toko1 = self::samakanToko1();
        $jual = self::sqlJualToko1('gu');

        $disalin = DB::affectingStatement("INSERT INTO good_unit_prices (store_id, good_unit_id, buy_price, selling_price, clearance_normal_price, created_at, updated_at)
            SELECT ?, gu.id, gu.buy_price, $jual, NULL, NOW(), NOW()
            FROM good_units gu JOIN goods g ON g.id = gu.good_id
            WHERE gu.deleted_at IS NULL AND g.deleted_at IS NULL
              AND NOT EXISTS (SELECT 1 FROM good_unit_prices p WHERE p.store_id = ? AND p.good_unit_id = gu.id)", [$storeId, $storeId]);

        return ['disalin' => $disalin, 'toko1' => $toko1];
    }

    /**
     * Samakan baris good_unit_prices toko 1 dengan kolom good_units (cache
     * toko 1). Hanya baris yang beda/belum ada yang berubah.
     */
    public static function samakanToko1(): int
    {
        $normal = SkemaCekObral::hargaObralAda() ? 'clearance_normal_price' : 'NULL';

        // updated_at dihitung dulu (urutan SET di MySQL dari kiri), sebelum harganya ditimpa.
        return DB::affectingStatement("INSERT INTO good_unit_prices (store_id, good_unit_id, buy_price, selling_price, clearance_normal_price, created_at, updated_at)
            SELECT 1, id, buy_price, selling_price, $normal, NOW(), NOW() FROM good_units
            ON DUPLICATE KEY UPDATE
              updated_at = IF(good_unit_prices.buy_price <=> VALUES(buy_price) AND good_unit_prices.selling_price <=> VALUES(selling_price)
                  AND good_unit_prices.clearance_normal_price <=> VALUES(clearance_normal_price), good_unit_prices.updated_at, NOW()),
              buy_price = VALUES(buy_price), selling_price = VALUES(selling_price), clearance_normal_price = VALUES(clearance_normal_price)");
    }

    /** Harga jual normal toko 1 (bukan harga obral) satuan beralias $gu. */
    public static function sqlJualToko1(string $gu = 'good_units'): string
    {
        return SkemaCekObral::hargaObralAda() ? "COALESCE($gu.clearance_normal_price, $gu.selling_price)" : "$gu.selling_price";
    }
}
