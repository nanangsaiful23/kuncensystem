<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockTransferDetail extends Model
{
    use \App\Models\Concerns\SerializesDatesLegacy;

    protected $fillable = [
        'stock_transfer_id', 'good_unit_id', 'quantity_sent', 'quantity_received', 'buy_price',
        'transaction_detail_id', 'good_loading_detail_id',
    ];

    public function transfer()
    {
        return $this->belongsTo(StockTransfer::class, 'stock_transfer_id');
    }

    public function good_unit()
    {
        return $this->belongsTo(GoodUnit::class)->withTrashed();
    }
}
