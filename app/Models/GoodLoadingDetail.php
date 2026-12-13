<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class GoodLoadingDetail extends Model
{    
    use \App\Models\Concerns\SerializesDatesLegacy;

    use SoftDeletes;
    
    protected $fillable = [
        'good_loading_id', 'good_unit_id', 'last_stock', 'quantity', 'real_quantity', 'price', 'selling_price', 'expiry_date'
    ];

    protected $hidden = [
        'created_at', 'updated_at', 'deleted_at',
    ];

    
    /** @var array<int, int> toko per id induk (toko dokumen tidak pernah berubah) */
    private static array $tokoInduk = [];

    protected static function booted(): void
    {
        // Multi-toko: toko detail = toko induknya, supaya hitung stok per toko
        // cukup membaca tabel detail (StockService::history()).
        static::creating(function (self $detail) {
            if (! $detail->store_id) {
                $id = (int) $detail->good_loading_id;
                if (count(self::$tokoInduk) > 1000) {
                    self::$tokoInduk = [];
                }
                self::$tokoInduk[$id] ??= (int) (\Illuminate\Support\Facades\DB::table('good_loadings')->where('id', $id)->value('store_id') ?: tokoAktif());
                $detail->store_id = self::$tokoInduk[$id];
            }
        });

        // Keep goods.last_stock in step with the history (see StockService).
        // The hint says which action to blame when the stock goes minus.
        $sync = function (self $detail) {
            $petunjuk = [
                'aksi'            => $detail->wasRecentlyCreated ? 'loading' : 'edit_loading',
                'good_loading_id' => (int) $detail->good_loading_id,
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

    public function good_loading()
    {
        return $this->belongsTo('App\Models\GoodLoading');
    }
    
    public function good_unit()
    {
        return $this->belongsTo('App\Models\GoodUnit');
    }
}
