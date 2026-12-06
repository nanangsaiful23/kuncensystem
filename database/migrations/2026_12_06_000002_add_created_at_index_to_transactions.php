<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Resume Transaksi Total & Tutup Kasir memfilter transactions per rentang
 * created_at. Tanpa index ini MySQL memindai seluruh tabel transaksi.
 *
 * Produksi (tanpa terminal), jalankan di phpMyAdmin:
 *   ALTER TABLE transactions ADD INDEX idx_trx_created_at (created_at);
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::select("SHOW INDEX FROM `transactions` WHERE Key_name = 'idx_trx_created_at'")) {
            DB::statement('ALTER TABLE `transactions` ADD INDEX `idx_trx_created_at` (`created_at`)');
        }
    }

    public function down(): void
    {
        if (DB::select("SHOW INDEX FROM `transactions` WHERE Key_name = 'idx_trx_created_at'")) {
            DB::statement('ALTER TABLE `transactions` DROP INDEX `idx_trx_created_at`');
        }
    }
};
