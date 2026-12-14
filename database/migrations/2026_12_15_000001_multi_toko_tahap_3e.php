<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-toko tahap 3e: laporan dan data pendukung per toko.
 *
 * 1. distributor_totals: aset / untung / rugi per distributor per toko.
 *    Sebelumnya distributors.total_aset / total_profit / total_rugi (satu angka
 *    untuk semua toko), dihitung ulang saat neraca disimpan
 *    (Distributor::hitungTotalToko()). Kolom lama tetap diisi untuk toko 1
 *    sampai tahap 3f. Baris toko 1 diisi dari kolom lama.
 * 2. stock_snapshots (Catatan Stok Bulanan): satu catatan per toko per bulan.
 *    Unik period diganti unik (store_id, period). Kalau tabelnya dibuat sesudah
 *    migrasi 2026_12_07 (lewat menu Efisiensi Belanja), store_id ditambahkan
 *    di sini (data lama = toko 1).
 *
 * Aman dijalankan ulang. Sesudah 2026_12_07_000001 dan 2026_12_14_000001.
 *
 * Jalankan (DB uji): php artisan migrate --path=database/migrations/2026_12_15_000001_multi_toko_tahap_3e.php
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('distributor_totals')) {
            Schema::create('distributor_totals', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('store_id');
                $table->unsignedBigInteger('distributor_id');
                $table->decimal('total_aset', 15, 2)->default(0);
                $table->decimal('total_profit', 15, 2)->default(0);
                $table->decimal('total_rugi', 15, 2)->default(0);
                $table->timestamps();
                $table->unique(['store_id', 'distributor_id']);
            });

            DB::statement('INSERT INTO distributor_totals (store_id, distributor_id, total_aset, total_profit, total_rugi, created_at, updated_at)
                SELECT 1, id, COALESCE(total_aset, 0), COALESCE(total_profit, 0), COALESCE(total_rugi, 0), NOW(), NOW() FROM distributors');
        }

        if (Schema::hasTable('stock_snapshots')) {
            if (! Schema::hasColumn('stock_snapshots', 'store_id')) {
                DB::statement('ALTER TABLE `stock_snapshots` ADD COLUMN `store_id` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `id`, ADD INDEX `stock_snapshots_store_id_index` (`store_id`)');
            }
            if ($this->adaIndeks('stock_snapshots', 'uq_stock_snapshots_period')) {
                DB::statement('ALTER TABLE `stock_snapshots` DROP INDEX `uq_stock_snapshots_period`');
            }
            if (! $this->adaIndeks('stock_snapshots', 'uq_stock_snapshots_store_period')) {
                DB::statement('ALTER TABLE `stock_snapshots` ADD UNIQUE INDEX `uq_stock_snapshots_store_period` (`store_id`, `period`)');
            }
        }
    }

    private function adaIndeks(string $tabel, string $nama): bool
    {
        return (bool) DB::select("SHOW INDEX FROM `$tabel` WHERE Key_name = ?", [$nama]);
    }

    public function down()
    {
        // Kolom lama di distributors tetap berisi angka toko 1, jadi cukup dihapus.
        Schema::dropIfExists('distributor_totals');

        if (Schema::hasTable('stock_snapshots') && $this->adaIndeks('stock_snapshots', 'uq_stock_snapshots_store_period')) {
            // Unik period lagi: catatan toko lain dibuang (dibuat ulang dari riwayat saat menunya dibuka).
            $lain = DB::table('stock_snapshots')->where('store_id', '<>', 1)->pluck('id')->all();
            foreach (array_chunk($lain, 500) as $ids) {
                DB::table('stock_snapshot_goods')->whereIn('stock_snapshot_id', $ids)->delete();
                DB::table('stock_snapshots')->whereIn('id', $ids)->delete();
            }
            DB::statement('ALTER TABLE `stock_snapshots` DROP INDEX `uq_stock_snapshots_store_period`, ADD UNIQUE INDEX `uq_stock_snapshots_period` (`period`)');
        }
    }
};
