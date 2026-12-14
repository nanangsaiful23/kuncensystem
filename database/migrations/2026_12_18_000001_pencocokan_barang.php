<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-toko tahap 5: hasil pencocokan barang toko lama (Jadigrosir) ke daftar
 * barang NTN. Satu baris per barang toko lama yang berstok. Diisi oleh
 * App\Services\PencocokanBarang (halaman Pengaturan > Pencocokan Barang dan
 * `php artisan pencocokan:barang 2`), dibaca alat pemindahan (tahap 6).
 *
 * Kolom sumber_* = salinan data barang di database lama (koneksi `jadigrosir`),
 * supaya hasil tetap terbaca walau database lama sudah tidak ada.
 *
 * Aman dijalankan ulang.
 *
 * Jalankan: php artisan migrate --path=database/migrations/2026_12_18_000001_pencocokan_barang.php
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('pencocokan_barang')) {
            return;
        }

        Schema::create('pencocokan_barang', function (Blueprint $table) {
            $table->bigIncrements('id');
            // Toko tujuan stok (Jadigrosir = 2).
            $table->unsignedInteger('store_id');

            // Barang di database lama.
            $table->unsignedBigInteger('sumber_good_id');
            $table->string('sumber_code', 255)->nullable();
            $table->string('sumber_name', 255)->nullable();
            $table->string('sumber_unit', 50)->nullable();
            $table->decimal('sumber_unit_qty', 16, 6)->nullable();
            $table->string('sumber_unit_base', 20)->nullable();
            $table->decimal('sumber_stock', 14, 2)->default(0);
            $table->decimal('sumber_buy_price', 14, 2)->default(0);
            $table->decimal('sumber_selling_price', 14, 2)->default(0);

            // Barang NTN tujuan (kosong = tidak cocok) dan satuan dasarnya.
            $table->unsignedBigInteger('good_id')->nullable();
            $table->unsignedBigInteger('good_unit_id')->nullable();
            // Stok tujuan = sumber_stock x konversi (isi satuan lama / isi satuan NTN).
            $table->decimal('konversi', 20, 8)->nullable();
            $table->decimal('stok', 14, 2)->nullable();
            // Stok yang diisi admin saat menyetujui (mengganti hasil konversi).
            $table->decimal('stok_manual', 14, 2)->nullable();

            // barcode | nama | mirip | manual | tidak
            $table->string('cara', 10);
            // otomatis | usulan | setuju | tolak | tidak
            $table->string('status', 10);
            $table->decimal('skor', 5, 3)->nullable();
            // Calon barang NTN untuk usulan: [{good_id, code, name, unit, skor}]
            $table->json('kandidat')->nullable();
            // Hasil hitungan sebelum diputuskan admin (untuk "batalkan keputusan").
            $table->json('hasil_awal')->nullable();
            // Penanda untuk dilihat manusia, dipisah koma: satuan,dobel,stok,nilai,nama,berhenti
            $table->string('penanda', 100)->nullable();
            $table->string('catatan', 255)->nullable();

            $table->unsignedBigInteger('diputuskan_oleh')->nullable();
            $table->timestamp('diputuskan_at')->nullable();
            $table->timestamps();

            $table->unique(['store_id', 'sumber_good_id']);
            $table->index(['store_id', 'status']);
            $table->index(['store_id', 'good_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('pencocokan_barang');
    }
};
