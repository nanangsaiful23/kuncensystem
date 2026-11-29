<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan stok bulanan untuk laporan Efisiensi Belanja.
 *
 * stock_snapshots : satu baris per bulan, kondisi stok pada AKHIR bulan itu
 *   (period '2026-10' = 31 Okt 2026 23:59:59). is_estimate = 1 kalau dihitung
 *   ulang dari riwayat lebih dari seminggu sesudah akhir bulan (harga beli
 *   dari riwayat harga, status obral/musim dari data sekarang). rules = versi
 *   aturan Fast/Slow/Dead yang dipakai, supaya tren tidak tercampur kalau
 *   aturannya diubah.
 * stock_snapshot_goods : status (fast/slow/dead/...) dan nilai stok tiap
 *   barang aktif pada akhir bulan itu. Dipakai untuk "status barang saat
 *   dibeli" (catatan akhir bulan sebelumnya) dan perpindahan status.
 *
 * Aman dijalankan ulang.
 *
 * Jalankan:
 *   php artisan migrate --path=database/migrations/2026_11_29_000001_create_stock_snapshots.php
 * (pengganti tanpa artisan: docs/sql/2026-11-29-catatan-stok-bulanan.sql, atau cukup
 *  buka menu Laporan > Efisiensi Belanja: tabelnya dibuat otomatis)
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('stock_snapshots')) {
            Schema::create('stock_snapshots', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->char('period', 7);
                $table->dateTime('as_of');
                $table->boolean('is_estimate')->default(false);
                $table->string('rules', 20)->default('v1');
                $table->unsignedInteger('goods_count')->default(0);
                $table->decimal('total_value', 18, 2)->default(0);
                $table->timestamps();

                $table->unique('period', 'uq_stock_snapshots_period');
            });
        }

        if (! Schema::hasTable('stock_snapshot_goods')) {
            Schema::create('stock_snapshot_goods', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('stock_snapshot_id');
                $table->unsignedBigInteger('good_id');
                $table->unsignedBigInteger('category_id')->nullable();
                $table->string('status', 12);
                $table->decimal('stock', 14, 2)->default(0);
                $table->decimal('buy_price', 14, 2)->default(0);
                $table->decimal('value', 16, 2)->default(0);
                $table->decimal('avg_daily', 12, 3)->default(0);
                $table->unsignedInteger('trx_90')->default(0);

                $table->unique(['stock_snapshot_id', 'good_id'], 'uq_ssg_snapshot_good');
                $table->index('good_id', 'idx_ssg_good');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('stock_snapshot_goods');
        Schema::dropIfExists('stock_snapshots');
    }
};
