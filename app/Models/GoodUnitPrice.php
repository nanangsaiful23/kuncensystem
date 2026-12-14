<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Harga satu satuan barang di satu toko (multi-toko tahap 3c).
 *
 * Toko 1 (NTN): barisnya salinan kolom good_units (cache, ditulis bersama).
 * Toko lain: harga toko itu. Kolom yang kosong (atau barisnya belum ada)
 * berarti mengikuti harga toko 1, kecuali clearance_normal_price (obral
 * selalu milik satu toko). Lihat GoodUnit dan App\Services\HargaToko.
 */
class GoodUnitPrice extends Model
{
    protected $guarded = [];

    protected $casts = [
        'store_id'     => 'integer',
        'good_unit_id' => 'integer',
    ];
}
