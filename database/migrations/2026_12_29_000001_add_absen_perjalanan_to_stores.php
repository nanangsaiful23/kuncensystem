<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Absensi: toko yang pegawainya perlu perjalanan (mis. berkumpul di toko utama dulu, lalu
 * berangkat ke toko ini). Dicentang owner di halaman Absensi Pegawai; tombol "Perjalanan" dan
 * "Sampai" hanya muncul di HP pegawai toko yang dicentang.
 *
 * Aman dijalankan ulang; dijalankan otomatis saat halaman Absensi Pegawai dibuka.
 *
 * Jalankan: php artisan migrate --path=database/migrations/2026_12_29_000001_add_absen_perjalanan_to_stores.php
 * (pengganti tanpa artisan: docs/sql/2026-12-29-absen-perjalanan.sql)
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('stores') && ! Schema::hasColumn('stores', 'absen_perjalanan')) {
            Schema::table('stores', function (Blueprint $table) {
                $table->boolean('absen_perjalanan')->default(false);
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('stores', 'absen_perjalanan')) {
            Schema::table('stores', function (Blueprint $table) {
                $table->dropColumn('absen_perjalanan');
            });
        }
    }
};
