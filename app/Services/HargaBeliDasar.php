<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Good;
use App\Models\GoodUnit;
use App\Models\Journal;
use App\Models\Store;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Harga beli dasar: harga beli per 1 satuan dasar (1 kg, 1 pcs, 1 meter;
 * satuan dengan units.quantity = 1). Satu harga dasar per barang menjadi
 * sumber harga beli semua satuannya: harga beli satuan = harga dasar x isi
 * satuan (100 Gram = 0,1 x harga per kg, bal 3 Kg = 3 x harga per kg).
 *
 * Stok dihitung dalam satuan dasar (real_quantity = jumlah x isi satuan),
 * jadi selisih nilai persediaan saat harga beli berubah =
 * stok x (harga dasar baru - harga dasar lama), satu jurnal per barang.
 */
class HargaBeliDasar
{
    /**
     * Harga beli dasar barang sekarang (toko aktif), dari satuan dasarnya
     * (Good::base_unit(): base_unit_id, atau satuan isi 1, atau satuan terkecil).
     * Kalau harga antarsatuannya tidak cocok, satuan dasar inilah yang dipakai.
     */
    public static function dariBarang(Good $good): float
    {
        $unit = $good->base_unit();
        $isi  = (float) optional(optional($unit)->unit)->quantity;

        return ($unit && $isi > 0) ? (float) $unit->buy_price / $isi : 0.0;
    }

    /**
     * Satuan yang baru dibuat di toko aktif: samakan harga belinya di toko lain
     * dengan harga dasar toko itu x isi satuan (toko yang harganya sama dengan
     * toko asal tetap mengikuti), lalu satuan dasar barang ditentukan ulang.
     *
     * @param  list<int>  $goodUnitIds
     */
    public static function satuanBaruSemuaToko(Good $good, array $goodUnitIds): void
    {
        if (HargaToko::tabelAda()) {
            foreach (Store::aktif() as $toko) {
                if ((int) $toko->id === tokoAktif()) {
                    continue;
                }
                TokoAktif::pakai((int) $toko->id, function () use ($good, $goodUnitIds) {
                    $dasar = self::dariBarang($good); // satuan dasar lama: harga toko ini
                    foreach (GoodUnit::with('unit')->whereIn('id', $goodUnitIds)->get() as $unit) {
                        $harga = self::hargaSatuan($dasar, (float) optional($unit->unit)->quantity);
                        if ($harga > 0 && abs((float) $unit->buy_price - $harga) >= 0.005) {
                            $unit->update(['buy_price' => $harga]);
                        }
                    }
                });
            }
        }

        $good->update(['base_unit_id' => $good->getPcsSellingPrice()->id]);
    }

    /** Batas perubahan harga dasar (persen) sebelum harus dikonfirmasi. 0 = tanpa batas. */
    public static function batasPersen(): float
    {
        return max(0.0, (float) config('harga.batas_perubahan_beli_persen', 50));
    }

    /** Perubahan dalam persen (bertanda), null kalau harga lama 0. */
    public static function persenBerubah(float $lama, float $baru): ?float
    {
        return $lama > 0 ? ($baru - $lama) / $lama * 100 : null;
    }

    /** Perubahan melewati batas? */
    public static function melewatiBatas(float $lama, float $baru): bool
    {
        $batas  = self::batasPersen();
        $persen = self::persenBerubah($lama, $baru);

        return $batas > 0 && $persen !== null && abs($persen) > $batas + 1e-9;
    }

    /** Harga beli satuan dengan isi $isi dari harga dasar. */
    public static function hargaSatuan(float $dasar, float $isi): float
    {
        return round($dasar * $isi, 2);
    }

    /** Harga satuan cukup dekat dengan harga dasar x isi (selisih pembulatan tampilan). */
    public static function cocok(float $harga, float $dasar, float $isi, ?float $toleransiPersen = null): bool
    {
        $harusnya = $dasar * $isi;
        $batas    = max(1.0, abs($harusnya) * ($toleransiPersen ?? 0.5) / 100);

        return abs($harga - $harusnya) <= $batas;
    }

    /** "kg", "pcs", ... untuk teks "per kg" (units.base). */
    public static function namaDasar(Good $good): string
    {
        return (string) (optional(optional($good->base_unit())->unit)->base ?: 'satuan dasar');
    }

    /**
     * Jurnal selisih nilai persediaan karena harga beli dasar berubah:
     * naik  = 1141 Persediaan / 5215 (laba kenaikan harga barang),
     * turun = 5215 / 1141 (penyusutan harga barang).
     * $sumber: asal perubahan, mis. "Loading barang X tanggal 01-12-2026".
     */
    public static function jurnalSelisih(Good $good, float $lama, float $baru, float $stok, string $sumber, ?string $tanggal = null): ?Journal
    {
        if ($stok <= 0) {
            return null;
        }
        $amount = round($stok * abs($baru - $lama), 2);
        if ($amount < 0.01) {
            return null;
        }

        $persediaan = Account::where('code', '1141')->first();
        $selisih    = Account::where('code', '5215')->first();
        $naik       = $baru > $lama;
        $unitId     = optional($good->base_unit())->id;
        $per        = self::namaDasar($good);
        $rincian    = 'stok ' . self::angka($stok) . ' ' . $per . ' x ' . self::angka($baru - $lama) . ' per ' . $per;

        return Journal::create([
            'type'              => 'other_payment',
            'journal_date'      => $tanggal ?? date('Y-m-d'),
            'name'              => mb_strimwidth($naik
                ? 'Laba kenaikan harga barang ' . $good->getFullName() . ' id good unit ' . $unitId . ' (' . $sumber . '; ' . $rincian . ')'
                : $selisih->name . ' (penyusutan harga barang ' . $good->getFullName() . ' id good unit ' . $unitId . ' dari ' . $sumber . '; ' . $rincian . ')', 0, 255, '…'),
            'debit_account_id'  => $naik ? $persediaan->id : $selisih->id,
            'debit'             => $amount,
            'credit_account_id' => $naik ? $selisih->id : $persediaan->id,
            'credit'            => $amount,
        ]);
    }

    private static function angka(float $n): string
    {
        $s = number_format($n, 2, ',', '.');

        return rtrim(rtrim($s, '0'), ',');
    }

    /**
     * Laporan barang yang harga beli antarsatuannya tidak cocok (toko aktif):
     * ada satuan yang harga belinya jauh dari harga dasar x isi satuan.
     * Hanya membaca; tidak ada yang diperbaiki.
     *
     * @return Collection<int, array{good_id:int, nama:string, dasar:float, per:string, discontinued:bool,
     *                     satuan: list<array{nama:string, isi:float, harga:float, harusnya:float, per_dasar:float, cocok:bool, dasar:bool}>}>
     */
    public static function laporanTidakCocok(?float $toleransiPersen = null): Collection
    {
        $toleransi = $toleransiPersen ?? (float) config('harga.toleransi_tidak_cocok_persen', 1);

        $rows = DB::table('good_units')
            ->join('goods', 'goods.id', '=', 'good_units.good_id')
            ->join('units', 'units.id', '=', 'good_units.unit_id')
            ->leftJoin('types', 'types.id', '=', 'goods.type_id')
            ->whereNull('good_units.deleted_at')
            ->whereNull('goods.deleted_at')
            ->whereNull('units.deleted_at')
            ->where('units.quantity', '>', 0)
            ->orderBy('goods.name')->orderBy('goods.id')
            ->select([
                'good_units.id', 'good_units.good_id', 'goods.name', 'goods.base_unit_id', 'goods.is_discontinued',
                'types.name as type_name', 'units.name as unit_name', 'units.quantity', 'units.base',
                DB::raw(GoodUnit::sqlHarga('buy_price', 'good_units') . ' AS buy_price'),
            ])
            ->get()
            ->groupBy('good_id');

        $hasil = collect();
        foreach ($rows as $goodId => $units) {
            if ($units->count() < 2) {
                continue;
            }
            // Satuan dasar seperti Good::base_unit(): base_unit_id, lalu isi 1, lalu terkecil.
            $dasar = $units->firstWhere('id', $units->first()->base_unit_id)
                ?? $units->first(fn ($u) => (float) $u->quantity == 1.0)
                ?? $units->sortBy(fn ($u) => (float) $u->quantity)->first();
            $hargaDasar = (float) $dasar->buy_price / (float) $dasar->quantity;

            $satuan = [];
            $ada    = false;
            foreach ($units->sortBy(fn ($u) => (float) $u->quantity) as $u) {
                $isi   = (float) $u->quantity;
                $harga = (float) $u->buy_price;
                $ok    = self::cocok($harga, $hargaDasar, $isi, $toleransi);
                $ada   = $ada || ! $ok;
                $satuan[] = [
                    'nama'      => $u->unit_name,
                    'isi'       => $isi,
                    'harga'     => $harga,
                    'harusnya'  => self::hargaSatuan($hargaDasar, $isi),
                    'per_dasar' => $harga / $isi,
                    'cocok'     => $ok,
                    'dasar'     => (int) $u->id === (int) $dasar->id,
                ];
            }
            if (! $ada) {
                continue;
            }

            $hasil->push([
                'good_id'      => (int) $goodId,
                'nama'         => Good::formatName($units->first()->type_name, $units->first()->name),
                'dasar'        => $hargaDasar,
                'per'          => (string) ($dasar->base ?: 'satuan dasar'),
                'discontinued' => (bool) $units->first()->is_discontinued,
                'satuan'       => $satuan,
            ]);
        }

        return $hasil;
    }
}
