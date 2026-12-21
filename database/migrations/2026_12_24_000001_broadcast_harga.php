<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Broadcast Harga WA (Barang > Broadcast Harga WA): daftar barang yang harganya
 * dikirim tiap pagi ke grup WA, per toko.
 *
 * - price_broadcasts       : kalimat pembuka & penutup pesan, satu baris per toko.
 * - price_broadcast_items  : urutan baris pesan. good_unit_id kosong = baris judul
 *                            kelompok (label saja, mis. "BERAS"). label kosong =
 *                            nama barang + satuan.
 *
 * Aman dijalankan ulang. Tabel juga dibuat otomatis saat halamannya dibuka
 * (App\Services\BroadcastHarga::siapkan).
 *
 * Jalankan: php artisan migrate --path=database/migrations/2026_12_24_000001_broadcast_harga.php
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('price_broadcasts')) {
            Schema::create('price_broadcasts', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('store_id')->unique();
                $table->text('header')->nullable();
                $table->text('footer')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('price_broadcast_items')) {
            Schema::create('price_broadcast_items', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('store_id')->index();
                $table->unsignedInteger('good_unit_id')->nullable();
                $table->string('label', 150)->nullable();
                $table->unsignedInteger('sort')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('price_broadcast_items');
        Schema::dropIfExists('price_broadcasts');
    }
};
