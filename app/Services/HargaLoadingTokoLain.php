<?php

namespace App\Services;

use App\Models\Account;
use App\Models\GoodLoading;
use App\Models\GoodPrice;
use App\Models\GoodUnit;
use App\Models\Journal;
use Illuminate\Support\Facades\DB;

/**
 * Loading di satu toko, harga barunya diterapkan juga ke toko lain yang
 * dicentang (admin semua toko). Sama seperti Ubah Harga untuk beberapa toko:
 * tiap toko dijalankan sebagai toko aktif (TokoAktif::pakai), jadi riwayat
 * harga, jurnal laba/penyusutan harga beli (dari stok toko itu), dan
 * harganya milik toko itu. Stok toko lain tidak berubah.
 *
 * Satuan yang harganya di toko itu sudah sama dilewati (tanpa riwayat).
 */
class HargaLoadingTokoLain
{
    /**
     * @param  list<int>  $tokoIds  toko tujuan; toko loading sendiri dilewati
     * @return list<string> nama toko yang harganya ikut diubah
     */
    public static function terapkan(GoodLoading $loading, array $tokoIds, string $role, int $roleId): array
    {
        $asal = (int) $loading->store_id;

        // Harga per satuan dari baris loading (baris terakhir menang). Dibaca
        // sebelum pindah toko: detail loading tersaring per toko aktif.
        $harga = [];
        foreach (DB::table('good_loading_details')->where('good_loading_id', $loading->id)
                     ->whereNull('deleted_at')->orderBy('id')->get(['good_unit_id', 'price', 'selling_price']) as $d) {
            $harga[(int) $d->good_unit_id] = [(float) $d->price, (float) $d->selling_price];
        }
        if (! $harga) {
            return [];
        }

        $namaAsal = optional(SemuaToko::toko()->firstWhere('id', $asal))->name ?? ('toko ' . $asal);
        $sumber   = 'loading barang ' . optional($loading->distributor)->name . ' tanggal ' . displayDate($loading->loading_date) . ' di ' . $namaAsal;
        $diubah   = [];

        foreach (array_unique(array_map('intval', $tokoIds)) as $toko) {
            if ($toko === $asal) {
                continue;
            }
            $ada = TokoAktif::pakai($toko, fn () => self::satuToko($harga, $role, $roleId, $sumber));
            if ($ada) {
                $diubah[] = optional(SemuaToko::toko()->firstWhere('id', $toko))->name ?? ('toko ' . $toko);
            }
        }

        return $diubah;
    }

    /** @param array<int, array{0: float, 1: float}> $harga good_unit_id => [beli, jual] */
    private static function satuToko(array $harga, string $role, int $roleId, string $sumber): bool
    {
        $ada  = false;
        $laba = []; // satu jurnal per barang, seperti Ubah Harga

        foreach ($harga as $goodUnitId => [$beli, $jual]) {
            $unit = GoodUnit::find($goodUnitId);
            if (! $unit || ! $unit->good) {
                continue;
            }
            $beliLama = (float) $unit->buy_price;
            $jualLama = (float) $unit->selling_price;
            if (abs($beliLama - $beli) < 0.005 && abs($jualLama - $jual) < 0.005) {
                continue;
            }

            GoodPrice::create([
                'role' => $role, 'role_id' => $roleId, 'good_unit_id' => $unit->id,
                'old_buy_price' => $beliLama, 'recent_buy_price' => $beli,
                'old_price' => $jualLama, 'recent_price' => $jual,
                'reason' => 'Diubah dari ' . $sumber,
            ]);

            $good = $unit->good;
            if (abs($beliLama - $beli) >= 0.005 && ! in_array($good->id, $laba) && ($stok = $good->getStock()) > 0) {
                $amount = $stok * (abs($beli - $beliLama) / $unit->unit->quantity);
                $persediaan = Account::where('code', '1141')->first();
                $selisih    = Account::where('code', '5215')->first();
                $naik       = $beli > $beliLama;

                Journal::create([
                    'type'              => 'other_payment',
                    'journal_date'      => date('Y-m-d'),
                    'name'              => $naik
                        ? 'Laba kenaikan harga barang ' . $good->getFullName() . ' id good unit ' . $unit->id . ' (' . $sumber . ')'
                        : $selisih->name . ' (penyusutan harga barang ' . $good->getFullName() . ' id good unit ' . $unit->id . ' dari ' . $sumber . ')',
                    'debit_account_id'  => $naik ? $persediaan->id : $selisih->id,
                    'debit'             => $amount,
                    'credit_account_id' => $naik ? $selisih->id : $persediaan->id,
                    'credit'            => $amount,
                ]);
                $laba[] = $good->id;
            }

            $unit->update(['buy_price' => $beli, 'selling_price' => $jual]);
            $ada = true;
        }

        return $ada;
    }
}
