<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class TransactionDetail extends Model
{    
    use \App\Models\Concerns\SerializesDatesLegacy;

    use SoftDeletes;

    // Multi-toko 3e: lewat model hanya terlihat detail toko aktif (lihat tokoBaru()).
    use \App\Models\Concerns\MilikToko;
    
    protected $fillable = [
        'transaction_id', 'good_unit_id', 'type', 'quantity', 'real_quantity', 'last_stock', 'buy_price', 'selling_price', 'discount_price', 'sum_price'
    ];

    protected $hidden = [
        'created_at', 'updated_at', 'deleted_at',
    ];

    
    /** @var array<int, int> toko per id induk (toko dokumen tidak pernah berubah) */
    private static array $tokoInduk = [];

    /**
     * Multi-toko: toko detail = toko induknya (bukan toko aktif), supaya hitung
     * stok per toko cukup membaca tabel detail (StockService::history()).
     */
    public function tokoBaru(): int
    {
        $id = (int) $this->transaction_id;
        if (count(self::$tokoInduk) > 1000) {
            self::$tokoInduk = [];
        }

        return self::$tokoInduk[$id] ??= (int) (\Illuminate\Support\Facades\DB::table('transactions')->where('id', $id)->value('store_id') ?: tokoAktif());
    }

    protected static function booted(): void
    {
        // Keep goods.last_stock in step with the history (see StockService).
        // The hint says which action to blame when the stock goes minus.
        $sync = function (self $detail) {
            $petunjuk = [
                'aksi' => match ($detail->type) {
                    'stock_opname' => 'stock_opname',
                    'retur_item'   => 'retur',
                    default        => $detail->wasRecentlyCreated ? 'transaksi' : 'edit_transaksi',
                },
                'transaction_id' => (int) $detail->transaction_id,
            ];

            \App\Services\StockService::queueGoodUnit($detail->good_unit_id, $petunjuk, (int) $detail->store_id);

            if ($detail->wasChanged('good_unit_id')) {
                \App\Services\StockService::queueGoodUnit($detail->getOriginal('good_unit_id'), $petunjuk, (int) $detail->store_id);
            }
        };

        static::saved($sync);
        static::deleted($sync);
        static::restored($sync);
    }

    public function good_unit()
    {
        return $this->belongsTo('App\Models\GoodUnit');
    }

    public function transaction()
    {
        // Induk selalu milik toko yang sama: tidak disaring toko aktif.
        return $this->belongsTo('App\Models\Transaction')->withoutGlobalScope('toko');
    }
}
