<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Potongan nota loading: potongan di bawah total nota distributor, bukan per barang.
 *
 * good_loadings.discount : rupiah. Harga beli tiap barang tetap seperti di nota;
 *   total_item_price = jumlah barang - potongan (lalu dibulatkan kalau tunai).
 *   Selisihnya dengan nilai barang masuk jurnal good_loading_rounding
 *   (6101 Pendapatan Lain-lain), bersama selisih pembulatan.
 *
 * Aman dijalankan ulang.
 *
 * Jalankan:
 *   php artisan migrate --path=database/migrations/2026_12_03_000004_add_discount_to_good_loadings.php
 * (pengganti tanpa artisan: docs/sql/2026-12-03-potongan-nota-loading.sql, atau cukup
 *  buka halaman Tambah Loading / Ubah Loading: kolom dibuat otomatis)
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('good_loadings', 'discount')) {
            Schema::table('good_loadings', function (Blueprint $table) {
                $table->decimal('discount', 15, 2)->default(0)->after('total_item_price');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('good_loadings', 'discount')) {
            Schema::table('good_loadings', fn (Blueprint $table) => $table->dropColumn('discount'));
        }
    }
};
