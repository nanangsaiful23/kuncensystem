<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Warna tiap toko (Pengaturan > Warna Toko). Dipakai di header dashboard,
 * supaya admin yang berpindah toko tidak salah input ke toko lain.
 * NTN biru, Jadigrosir hijau; toko yang warnanya kosong memakai warna
 * bawaan per id (App\Models\Store::warna()).
 *
 * Aman dijalankan ulang.
 *
 * Jalankan: php artisan migrate --path=database/migrations/2026_12_19_000001_add_color_to_stores.php
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('stores', 'color')) {
            Schema::table('stores', function (Blueprint $table) {
                $table->string('color', 7)->nullable()->after('name');
            });
        }

        DB::table('stores')->where('id', 1)->whereNull('color')->update(['color' => '#1E6FD9']);
        DB::table('stores')->where('id', 2)->whereNull('color')->update(['color' => '#15803D']);
    }

    public function down()
    {
        if (Schema::hasColumn('stores', 'color')) {
            Schema::table('stores', function (Blueprint $table) {
                $table->dropColumn('color');
            });
        }
    }
};
