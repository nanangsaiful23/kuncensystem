<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Konversi satuan alias dua arah: "nota_qty satuan nota = unit_qty satuan
 * loading". Dulu hanya unit_qty (1 BOX nota = 10 pcs). Kolom baru ini untuk
 * kebalikannya: distributor menghitung per PCS (sachet) tapi toko menjual
 * per renteng, jadi 12 PCS nota = 1 pcs toko (nota_qty 12, unit_qty 1).
 *
 * Jumlah di form loading = jumlah nota × unit_qty ÷ nota_qty.
 *
 * Aman dijalankan ulang.
 *
 * Jalankan:
 *   php artisan migrate --path=database/migrations/2026_12_03_000003_add_nota_qty_to_distributor_good_aliases.php
 * (pengganti tanpa artisan: docs/sql/2026-12-03-alias-nota-qty.sql, atau cukup
 *  buka Tambah Loading Barang sebagai admin: kolom ditambahkan otomatis)
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('distributor_good_aliases') && ! Schema::hasColumn('distributor_good_aliases', 'nota_qty')) {
            Schema::table('distributor_good_aliases', function (Blueprint $table) {
                $table->decimal('nota_qty', 10, 3)->default(1)->after('unit_qty');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('distributor_good_aliases', 'nota_qty')) {
            Schema::table('distributor_good_aliases', function (Blueprint $table) {
                $table->dropColumn('nota_qty');
            });
        }
    }
};
