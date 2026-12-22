<?php

namespace App\Services;

use App\Models\GoodUnit;
use App\Models\Store;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Data barang di semua toko sekaligus, untuk admin semua toko (owner, admin
 * barang): stok dan harga tiap toko tampil berdampingan di Daftar Barang,
 * CARI BARANG, Detail Barang, dan Ubah Harga, tanpa berpindah toko di header.
 *
 * Hanya membaca. Menulis tetap lewat toko aktif (atau TokoAktif::pakai).
 */
class SemuaToko
{
    private static ?Collection $toko = null;

    /** Toko aktif, urut id (NTN dulu). */
    public static function toko(): Collection
    {
        return self::$toko ??= Store::aktif();
    }

    /** Tampilkan data semua toko: akun admin semua toko dan toko aktif lebih dari satu. */
    public static function tampil(): bool
    {
        return TokoAktif::bisaPilih() && self::toko()->count() > 1;
    }

    /**
     * Laporan diminta untuk semua toko (?toko=semua)? Hanya untuk admin semua
     * toko dengan lebih dari satu toko aktif; selain itu tetap toko aktif.
     * Jalankan hitungannya lewat TokoAktif::laporan($semua, fn () => ...).
     */
    public static function laporan(\Illuminate\Http\Request $request): bool
    {
        return $request->get('toko') === 'semua' && self::tampil();
    }

    /**
     * Stok tiap barang di tiap toko aktif (baris good_stocks). Barang yang
     * belum punya baris di suatu toko tidak ada di hasilnya (= stok 0).
     *
     * @param  iterable<int>  $goodIds
     * @return array<int, array<int, object>> good_id => store_id => {last_stock, total_loading, total_transaction, last_loading, last_transaction}
     */
    public static function stok(iterable $goodIds): array
    {
        $hasil = [];
        foreach (self::potong($goodIds) as $ids) {
            $baris = DB::table('good_stocks')
                ->whereIn('good_id', $ids)
                ->whereIn('store_id', self::toko()->pluck('id')->all())
                ->get(['good_id', 'store_id', 'last_stock', 'total_loading', 'total_transaction', 'last_loading', 'last_transaction']);
            foreach ($baris as $b) {
                $hasil[(int) $b->good_id][(int) $b->store_id] = $b;
            }
        }

        return $hasil;
    }

    /**
     * Harga tiap satuan (yang belum dihapus) dari barang-barang ini di tiap
     * toko aktif, dengan aturan yang sama dengan GoodUnit::sqlHarga: toko
     * tanpa baris good_unit_prices mengikuti harga NTN (ikut = true).
     *
     * @param  iterable<int>  $goodIds
     * @return array<int, array<int, array{beli: float, jual: float, ikut: bool}>> good_unit_id => store_id => harga
     */
    public static function harga(iterable $goodIds): array
    {
        $hasil = [];
        foreach (self::potong($goodIds) as $ids) {
            foreach (self::toko() as $toko) {
                $id = (int) $toko->id;
                $ikut = $id === TokoAktif::BAWAAN || ! HargaToko::tabelAda()
                    ? '0'
                    : "NOT EXISTS (SELECT 1 FROM good_unit_prices p WHERE p.good_unit_id = gu.id AND p.store_id = $id)";
                $baris = DB::table('good_units as gu')
                    ->whereIn('gu.good_id', $ids)
                    ->whereNull('gu.deleted_at')
                    ->selectRaw('gu.id, ' . GoodUnit::sqlHarga('buy_price', 'gu', $id) . ' AS beli, '
                        . GoodUnit::sqlHarga('selling_price', 'gu', $id) . " AS jual, $ikut AS ikut")
                    ->get();
                foreach ($baris as $b) {
                    $hasil[(int) $b->id][$id] = ['beli' => (float) $b->beli, 'jual' => (float) $b->jual, 'ikut' => (bool) $b->ikut];
                }
            }
        }

        return $hasil;
    }

    /**
     * Toko lain yang harganya beda dengan toko $acuan untuk satu satuan.
     *
     * @param  array<int, array{beli: float, jual: float, ikut: bool}>  $hargaSatuan  store_id => harga (satu baris dari harga())
     * @return list<array{toko: Store, beli: float, jual: float, beda_beli: bool, beda_jual: bool}>
     */
    public static function bedaDari(array $hargaSatuan, int $acuan): array
    {
        $dasar = $hargaSatuan[$acuan] ?? null;
        if ($dasar === null) {
            return [];
        }

        $beda = [];
        foreach (self::toko() as $toko) {
            $h = $hargaSatuan[(int) $toko->id] ?? null;
            if ($h === null || (int) $toko->id === $acuan) {
                continue;
            }
            $bedaBeli = abs($h['beli'] - $dasar['beli']) >= 0.5;
            $bedaJual = abs($h['jual'] - $dasar['jual']) >= 0.5;
            if ($bedaBeli || $bedaJual) {
                $beda[] = ['toko' => $toko, 'beli' => $h['beli'], 'jual' => $h['jual'], 'beda_beli' => $bedaBeli, 'beda_jual' => $bedaJual];
            }
        }

        return $beda;
    }

    /** Untuk tes / sesudah toko diubah. */
    public static function lupakan(): void
    {
        self::$toko = null;
    }

    /**
     * Id dipecah per 500: MariaDB lambat/aneh untuk IN (...) dengan 1000+ nilai
     * pada tabel kosong (lihat catatan di PemindahanBarang).
     *
     * @return list<list<int>>
     */
    private static function potong(iterable $ids): array
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();

        return array_chunk($ids, 500);
    }
}
