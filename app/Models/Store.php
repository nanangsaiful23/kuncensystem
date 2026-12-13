<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Toko. Toko 1 = NTN (toko besar, sumber master barang), toko 2 = Jadigrosir.
 * Desain: docs/desain-tabel-multi-toko.md
 */
class Store extends Model
{
    protected $fillable = ['code', 'name', 'address', 'phone', 'receipt_footer', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    /** Toko yang masih dipakai, urut id (NTN dulu). */
    public static function aktif()
    {
        return static::where('is_active', true)->orderBy('id')->get();
    }
}
