<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Toko tambahan pegawai (Pengaturan > Pegawai). cashiers.store_id tetap toko
 * utama; baris di cashier_stores = toko lain tempat pegawai itu juga bekerja,
 * supaya pegawai yang bergantian di dua toko cukup punya satu akun.
 * Kasir HP/PC menerima akun bila toko perangkat = toko utama atau toko tambahan;
 * kasir web masuk ke toko utama dan bisa berpindah toko di header.
 *
 * Aman dijalankan ulang.
 *
 * Jalankan: php artisan migrate --path=database/migrations/2026_12_21_000001_add_cashier_stores.php
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('cashier_stores')) {
            Schema::create('cashier_stores', function (Blueprint $table) {
                $table->unsignedBigInteger('cashier_id');
                $table->unsignedInteger('store_id');
                $table->primary(['cashier_id', 'store_id']);
                $table->foreign('cashier_id')->references('id')->on('cashiers')->cascadeOnDelete();
                $table->foreign('store_id')->references('id')->on('stores')->cascadeOnDelete();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('cashier_stores');
    }
};
