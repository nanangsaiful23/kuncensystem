<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-toko tahap 6: log pemindahan stok toko lama (Jadigrosir) ke toko tujuan.
 * Diisi oleh App\Services\PemindahanBarang (Pengaturan > Pemindahan Toko dan
 * `php artisan pemindahan:barang 2`).
 *
 * pemindahan_toko   = satu baris per pemindahan yang berlaku (loading "Stok awal
 *                     dari Jadigrosir", ringkasan saat dijalankan, cek NTN).
 * pemindahan_barang = satu baris per barang lama yang terbawa (otomatis/setuju),
 *                     termasuk yang dilewati (ditulis = 0) beserta alasannya.
 * Menghapus pemindahan menghapus loading-nya sekaligus kedua baris log ini.
 *
 * Aman dijalankan ulang.
 *
 * Jalankan: php artisan migrate --path=database/migrations/2026_12_19_000002_pemindahan_barang.php
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('pemindahan_toko')) {
            Schema::create('pemindahan_toko', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('store_id');
                $table->unsignedBigInteger('good_loading_id')->nullable();
                $table->unsignedInteger('jumlah_ditulis')->default(0);
                $table->unsignedInteger('jumlah_dilewati')->default(0);
                // Nilai stok yang ditulis (harga beli toko tujuan) dan nilai lama (harga beli Jadigrosir).
                $table->decimal('nilai', 16, 2)->default(0);
                $table->decimal('nilai_lama', 16, 2)->default(0);
                // Ringkasan pencocokan, info database lama, dan cek NTN sebelum/sesudah saat dijalankan.
                $table->json('ringkasan')->nullable();
                $table->json('sumber')->nullable();
                $table->json('cek_ntn')->nullable();
                $table->string('role', 20)->nullable();
                $table->unsignedBigInteger('role_id')->nullable();
                $table->decimal('detik', 8, 1)->nullable();
                $table->timestamps();

                $table->index('store_id');
            });
        }

        if (! Schema::hasTable('pemindahan_barang')) {
            Schema::create('pemindahan_barang', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('pemindahan_id');
                $table->unsignedInteger('store_id');
                $table->unsignedBigInteger('pencocokan_id')->nullable();

                // Barang lama (salinan pencocokan_barang.sumber_*).
                $table->unsignedBigInteger('sumber_good_id');
                $table->string('sumber_code', 255)->nullable();
                $table->string('sumber_name', 255)->nullable();
                $table->string('sumber_unit', 50)->nullable();
                $table->decimal('sumber_stock', 14, 2)->default(0);
                $table->decimal('sumber_buy_price', 14, 2)->default(0);

                // Barang NTN tujuan dan yang ditulis (stok dalam satuan good_unit_id).
                $table->unsignedBigInteger('good_id')->nullable();
                $table->unsignedBigInteger('good_unit_id')->nullable();
                $table->decimal('konversi', 20, 8)->nullable();
                $table->decimal('stok', 14, 2)->default(0);
                $table->decimal('harga_beli', 14, 2)->default(0);
                $table->decimal('nilai', 16, 2)->default(0);
                $table->decimal('nilai_lama', 16, 2)->default(0);
                $table->boolean('ditulis')->default(true);
                $table->string('catatan', 255)->nullable();
                $table->unsignedBigInteger('good_loading_detail_id')->nullable();

                $table->string('cara', 10)->nullable();
                $table->string('status', 10)->nullable();
                $table->unsignedBigInteger('diputuskan_oleh')->nullable();
                $table->timestamp('diputuskan_at')->nullable();
                $table->timestamps();

                $table->index('pemindahan_id');
                $table->index(['store_id', 'good_id']);
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('pemindahan_barang');
        Schema::dropIfExists('pemindahan_toko');
    }
};
