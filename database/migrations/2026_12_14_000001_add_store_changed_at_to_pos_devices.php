<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-toko tahap 3d: pos_devices.store_changed_at = kapan toko perangkat terakhir diganti.
 *
 * Tarikan katalog Kasir HP/PC (?since=) yang lebih lama dari waktu ini dijawab dengan
 * katalog penuh (full = true), supaya harga dan stok toko lama di perangkat terganti
 * semua. Aplikasi HP/PC tidak perlu diubah: jawaban full sudah mengganti seluruh data barang.
 *
 * Jalankan sesudah 2026_12_07_000001_add_multi_store_tables.php (butuh pos_devices.store_id):
 *   php artisan migrate --path=database/migrations/2026_12_14_000001_add_store_changed_at_to_pos_devices.php
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('pos_devices') && ! Schema::hasColumn('pos_devices', 'store_changed_at')) {
            $sesudahToko = Schema::hasColumn('pos_devices', 'store_id');
            Schema::table('pos_devices', function (Blueprint $table) use ($sesudahToko) {
                $kolom = $table->timestamp('store_changed_at')->nullable();
                if ($sesudahToko) {
                    $kolom->after('store_id');
                }
            });
        }
    }

    public function down()
    {
        if (Schema::hasTable('pos_devices') && Schema::hasColumn('pos_devices', 'store_changed_at')) {
            Schema::table('pos_devices', function (Blueprint $table) {
                $table->dropColumn('store_changed_at');
            });
        }
    }
};
