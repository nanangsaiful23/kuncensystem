<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Account extends Model
{    
    use \App\Models\Concerns\SerializesDatesLegacy;

    use SoftDeletes;
    
    protected $fillable = [
        'code', 'name', 'type', 'group', 'activa', 'balance', 'color'
    ];

    protected $hidden = [
        'created_at', 'updated_at', 'deleted_at',
    ];

    /** @var array<int, array<int, float>> saldo awal per toko: [store_id => [account_id => saldo]] */
    private static array $saldoToko = [];

    /**
     * Saldo awal akun di toko aktif (atau $storeId), sebagai angka.
     * Toko 1 masih memakai accounts.balance (diubah di form Akun). Toko lain
     * memakai account_balances; belum diisi = 0. Halaman saldo awal per toko
     * menyusul (tahap 5), sesudah itu toko 1 juga pindah ke account_balances.
     */
    public static function saldoAwal(object $account, ?int $storeId = null): float
    {
        if ($storeId === null && \App\Services\TokoAktif::modeSemua()) {
            // laporan semua toko: jumlah saldo awal tiap toko
            return array_sum(array_map(fn ($id) => self::saldoAwal($account, $id), \App\Services\TokoAktif::ids()));
        }
        $storeId ??= tokoAktif();
        if ($storeId === \App\Services\TokoAktif::BAWAAN) {
            return (float) preg_replace('/[^0-9.\-]/', '', (string) $account->balance);
        }

        if (! isset(self::$saldoToko[$storeId])) {
            self::$saldoToko[$storeId] = \Illuminate\Support\Facades\Schema::hasTable('account_balances')
                ? \Illuminate\Support\Facades\DB::table('account_balances')->where('store_id', $storeId)->pluck('balance', 'account_id')->map(fn ($v) => (float) $v)->all()
                : [];
        }

        return self::$saldoToko[$storeId][(int) $account->id] ?? 0.0;
    }

    /** Untuk tes / sesudah saldo awal diubah. */
    public static function lupakanSaldoAwal(): void
    {
        self::$saldoToko = [];
    }

}
