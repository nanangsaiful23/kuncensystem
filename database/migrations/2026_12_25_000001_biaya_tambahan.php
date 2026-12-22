<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Biaya tambahan di transaksi penjualan (kantong plastik, jasa bungkus kado, dll.).
 *
 * - transactions.extra_charge   : jumlah biaya tambahan nota itu (sudah termasuk di
 *                                 total_sum_price, yang dibayar pelanggan).
 * - transactions.extra_charges  : rinciannya, JSON [{"name":"Kantong plastik","nominal":500}],
 *                                 dicetak di nota.
 * - extra_charge_options        : pilihan cepat per toko yang diatur admin
 *                                 (Transaksi > Biaya Tambahan).
 *
 * Jurnalnya Kas/Bank (debit) - 6101 Pendapatan Lain-lain (kredit), type biaya_tambahan,
 * digabung per hari per akun (App\Services\BiayaTambahan).
 *
 * Aman dijalankan ulang. Kolom & tabel juga dibuat otomatis saat halaman
 * transaksi dibuka (App\Services\BiayaTambahan::siapkan).
 *
 * Jalankan: php artisan migrate --path=database/migrations/2026_12_25_000001_biaya_tambahan.php
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('transactions', 'extra_charge')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->decimal('extra_charge', 15, 2)->default(0);
            });
        }

        if (! Schema::hasColumn('transactions', 'extra_charges')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->text('extra_charges')->nullable();
            });
        }

        if (! Schema::hasTable('extra_charge_options')) {
            Schema::create('extra_charge_options', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('store_id')->index();
                $table->string('name', 40);
                $table->decimal('nominal', 15, 2)->default(0);
                $table->unsignedInteger('sort')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('extra_charge_options');

        foreach (['extra_charges', 'extra_charge'] as $kolom) {
            if (Schema::hasColumn('transactions', $kolom)) {
                Schema::table('transactions', fn (Blueprint $table) => $table->dropColumn($kolom));
            }
        }
    }
};
