<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

use App\Admin;
use App\Cashier;

class GoodPrice extends Model
{    
    use \App\Models\Concerns\SerializesDatesLegacy;

    use SoftDeletes;

    // Riwayat harga per toko (multi-toko 3c): dicatat dan dilihat di toko aktif.
    use \App\Models\Concerns\MilikToko;

    protected $fillable = [
        'role', 'role_id', 'good_unit_id', 'old_buy_price', 'recent_buy_price', 'old_price', 'recent_price', 'reason', 'is_checked'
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
    
    public function good_unit()
    {
        return $this->belongsTo('App\Models\GoodUnit');
    }
}
