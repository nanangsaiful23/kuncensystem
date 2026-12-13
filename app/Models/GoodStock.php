<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Stok satu barang di satu toko (multi-toko). Ditulis hanya oleh
 * App\Services\StockService::sync() (dan StokToko::isiAwal()), dihitung dari
 * riwayat loading/transaksi toko itu, dalam satuan dasar barang.
 */
class GoodStock extends Model
{
    protected $guarded = [];

    protected $casts = [
        'store_id'          => 'integer',
        'good_id'           => 'integer',
        'total_loading'     => 'float',
        'total_transaction' => 'float',
        'last_stock'        => 'float',
        'is_clearance'      => 'boolean',
    ];
}
