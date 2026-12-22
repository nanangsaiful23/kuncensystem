<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

use App\Admin;
use App\Cashier;
use App\Models\Account;

class Transaction extends Model
{    
    use \App\Models\Concerns\SerializesDatesLegacy;

    use SoftDeletes;

    // Multi-toko 3e: lewat model hanya terlihat dokumen toko aktif; dokumen baru milik toko aktif.
    use \App\Models\Concerns\MilikToko;
    
    protected $fillable = [
        'type', 'role', 'role_id', 'member_id', 'total_item_price', 'total_discount_price', 'total_sum_price', 'voucher', 'voucher_nominal', 'money_paid', 'money_returned', 'payment', 'note', 'is_promo', 'loss_reason', 'extra_charge', 'extra_charges'
    ];

    // Rincian biaya tambahan [{name, nominal}] (App\Services\BiayaTambahan).
    protected $casts = [
        'extra_charges' => 'array',
    ];

    protected $hidden = [
        'created_at', 'updated_at', 'deleted_at',
    ];


    public function actor()
    {
        if($this->role == 'admin')
            return Admin::find($this->role_id);
        else
            return Cashier::find($this->role_id);
    }
    
    protected static function booted(): void
    {
        // Deleting or restoring the whole document changes the stock of
        // every good in it (see StockService).
        $sync = function (self $model, string $aksi) {
            foreach ($model->details()->withTrashed()->pluck('good_unit_id')->unique() as $goodUnitId) {
                \App\Services\StockService::queueGoodUnit($goodUnitId, ['aksi' => $aksi, 'transaction_id' => (int) $model->id], (int) $model->store_id);
            }
        };

        static::deleted(fn (self $model) => $sync($model, 'hapus_transaksi'));
        static::restored(fn (self $model) => $sync($model, 'transaksi'));
    }

    public function details()
    {
        // Detail selalu milik toko yang sama dengan induknya: tidak disaring toko aktif.
        return $this->hasMany('App\Models\TransactionDetail')->withoutGlobalScope('toko');
    }

    public function detailsWithDeleted()
    {
        $details = $this->details;

        foreach($details as $detail)
        {
            $detail->good_unit = GoodUnit::withTrashed()->where('id', $detail->good_unit_id)->first();
            $detail->good = Good::withTrashed()->where('id', $detail->good_unit->good_id)->first();
            // $detail->good_unit = $detail->good_unit[0];
            // $detail->good = $detail->good[0];
        }

        return $details;
    }
    
    public function member()
    {
        return $this->belongsTo('App\Models\Member');
    }

    public function type_name()
    {
        return Account::where('code', $this->type)->first();
    }

    public function getProfit()
    {
        $sum = 0;

        $details = $this->details;

        foreach($details as $detail)
        {
            $sum += ($detail->selling_price - $detail->buy_price) * $detail->quantity;
        }

        return $sum - checkNull($this->total_discount_price) - checkNull($this->voucher_nominal);
    }

    public function getHpp()
    {
        $sum = 0;

        $details = $this->details;

        foreach($details as $detail)
        {
            $sum += ($detail->buy_price) * $detail->quantity;
        }

        return $sum;
    }
}
