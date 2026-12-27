<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Barang > Ubah Harga Massal (App\Services\UbahHargaMassal).
 *
 * - price_changes       : satu baris per simpan (atau per pengembalian):
 *                         alasan / nomor nota, siapa, toko mana. revert_of_id
 *                         diisi kalau baris ini mengembalikan perubahan lain;
 *                         reverted_at diisi pada perubahan yang sudah dikembalikan.
 * - price_change_items  : harga lama & baru tiap satuan per toko, stok saat itu
 *                         (satuan dasar) dan jurnal selisih persediaannya
 *                         (diisi di satu baris per barang per toko).
 * - app_settings        : pengaturan kecil berbentuk kunci => nilai (JSON),
 *                         mis. batas margin usulan harga jual.
 *
 * Aman dijalankan ulang. Tabel juga dibuat otomatis saat halaman dibuka
 * (UbahHargaMassal::siapkan), karena server produksi tidak punya terminal.
 *
 * Jalankan: php artisan migrate --path=database/migrations/2026_12_27_000001_ubah_harga_massal.php
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('price_changes')) {
            Schema::create('price_changes', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('role', 20)->nullable();
                $table->unsignedBigInteger('role_id')->nullable();
                $table->string('reason', 255);
                $table->string('store_ids', 100)->default('');
                $table->unsignedBigInteger('revert_of_id')->nullable()->index();
                $table->timestamp('reverted_at')->nullable();
                $table->unsignedBigInteger('reverted_by_change_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('price_change_items')) {
            Schema::create('price_change_items', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('price_change_id')->index();
                $table->unsignedInteger('store_id');
                $table->unsignedBigInteger('good_id')->index();
                $table->unsignedBigInteger('good_unit_id');
                $table->decimal('old_buy_price', 15, 2)->nullable();
                $table->decimal('new_buy_price', 15, 2)->nullable();
                $table->decimal('old_selling_price', 15, 2)->nullable();
                $table->decimal('new_selling_price', 15, 2)->nullable();
                $table->decimal('stock', 15, 3)->nullable();
                $table->unsignedBigInteger('journal_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('app_settings')) {
            Schema::create('app_settings', function (Blueprint $table) {
                $table->string('key', 100)->primary();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('price_change_items');
        Schema::dropIfExists('price_changes');
        Schema::dropIfExists('app_settings');
    }
};
