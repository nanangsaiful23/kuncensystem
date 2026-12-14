<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Transfer stok antar toko (multi-toko tahap 4). Lihat App\Services\TransferStok.
 *
 * Tidak memakai MilikToko: satu transfer milik dua toko (asal dan tujuan).
 * Pakai scope untukToko() untuk daftar milik toko aktif.
 */
class StockTransfer extends Model
{
    use \App\Models\Concerns\SerializesDatesLegacy;

    public const DIKIRIM  = 'dikirim';
    public const DITERIMA = 'diterima';
    public const BATAL    = 'batal';

    protected $fillable = [
        'from_store_id', 'to_store_id', 'status', 'sent_date', 'received_at', 'transaction_id', 'good_loading_id',
        'total_sent', 'total_received', 'note', 'received_note', 'sent_role', 'sent_role_id', 'received_role', 'received_role_id',
    ];

    protected $casts = ['received_at' => 'datetime'];

    public function details()
    {
        return $this->hasMany(StockTransferDetail::class);
    }

    public function dari()
    {
        return $this->belongsTo(Store::class, 'from_store_id');
    }

    public function ke()
    {
        return $this->belongsTo(Store::class, 'to_store_id');
    }

    /** Transfer yang keluar dari atau masuk ke toko $storeId (bawaan toko aktif). */
    public function scopeUntukToko(Builder $q, ?int $storeId = null): Builder
    {
        $storeId ??= tokoAktif();

        return $q->where(fn ($w) => $w->where('from_store_id', $storeId)->orWhere('to_store_id', $storeId));
    }

    /** Kiriman yang menunggu diterima toko $storeId (bawaan toko aktif). */
    public static function menungguDiterima(?int $storeId = null): int
    {
        if (! \App\Services\TransferStok::tabelAda()) {
            return 0;
        }

        return static::where('to_store_id', $storeId ?? tokoAktif())->where('status', self::DIKIRIM)->count();
    }
}
