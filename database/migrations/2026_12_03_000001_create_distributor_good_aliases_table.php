<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alias barang per distributor: nama barang di nota distributor yang sudah
 * pernah dicocokkan ke barang di sistem, supaya loading dari foto nota
 * berikutnya langsung tahu barangnya (lihat App\Models\DistributorGoodAlias).
 *
 * alias_name     : nama persis di nota, dirapikan (HURUF BESAR, tanpa spasi
 *                  ganda). Satu nama per distributor (UNIQUE).
 * alias_code     : kode barang distributor kalau notanya punya.
 * good_id        : barang di sistem.
 * unit_id        : satuan di baris loading yang dipakai untuk nama ini.
 * unit_qty       : isi per satuan nota dalam satuan unit_id (1 box = 10 pcs).
 * is_active      : 0 = tidak dipakai lagi (barangnya discontinue/terhapus,
 *                  atau dimatikan dari halaman Alias Barang Distributor).
 * inactive_reason: 'discontinue' (otomatis, aktif lagi kalau barangnya aktif
 *                  lagi) atau 'manual'.
 * confirmed_by   : admin yang menyimpan loading yang mengonfirmasi alias ini.
 *
 * Tanpa foreign key, sama seperti tabel lain di sistem ini (barang &
 * distributor dihapus lunak).
 *
 * Aman dijalankan ulang.
 *
 * Jalankan:
 *   php artisan migrate --path=database/migrations/2026_12_03_000001_create_distributor_good_aliases_table.php
 * (pengganti tanpa artisan: docs/sql/2026-12-03-alias-barang-distributor.sql, atau
 *  cukup buka Tambah Loading Barang sebagai admin: tabel dibuat otomatis)
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('distributor_good_aliases')) {
            Schema::create('distributor_good_aliases', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('distributor_id');
                $table->string('alias_name', 191);
                $table->string('alias_code', 64)->nullable();
                $table->unsignedBigInteger('good_id');
                $table->unsignedBigInteger('unit_id')->nullable();
                $table->decimal('unit_qty', 10, 3)->default(1);
                $table->boolean('is_active')->default(true);
                $table->string('inactive_reason', 20)->nullable();
                $table->unsignedInteger('used_count')->default(0);
                $table->unsignedBigInteger('last_good_loading_id')->nullable();
                $table->unsignedBigInteger('confirmed_by')->nullable();
                $table->timestamps();

                $table->unique(['distributor_id', 'alias_name']);
                $table->index(['distributor_id', 'alias_code']);
                $table->index('good_id');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('distributor_good_aliases');
    }
};
