<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ScaleLedger extends Model
{    
    use \App\Models\Concerns\SerializesDatesLegacy;

    use SoftDeletes;

    // Multi-toko 3e: lewat model hanya terlihat data toko aktif; baris baru milik toko aktif.
    use \App\Models\Concerns\MilikToko;
    
    protected $fillable = [
        'start_date', 'end_date', 'account_id', 'initial', 'ongoing', 'current'
    ];

    protected $hidden = [
        'created_at', 'updated_at', 'deleted_at',
    ];


    public function account()
    {
        return $this->belongsTo('App\Models\Account');
    }
}
