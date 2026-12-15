<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Logo tiap toko (Pengaturan > Warna & Logo Toko). Isinya alamat berkas di
 * public/, mis. assets/toko/logo-2-1734250000.png. Kosong = logo bawaan.
 *
 * Aman dijalankan ulang.
 *
 * Jalankan: php artisan migrate --path=database/migrations/2026_12_20_000001_add_logo_to_stores.php
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('stores', 'logo')) {
            Schema::table('stores', function (Blueprint $table) {
                $table->string('logo')->nullable()->after('color');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('stores', 'logo')) {
            Schema::table('stores', function (Blueprint $table) {
                $table->dropColumn('logo');
            });
        }
    }
};
