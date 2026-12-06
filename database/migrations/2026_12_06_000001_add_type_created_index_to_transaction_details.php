<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Laporan per tanggal (Resume transaksi per barang, dll.) memfilter
 * transaction_details per rentang created_at. Tanpa index ini MySQL memindai
 * seluruh tabel.
 *
 * Produksi (tanpa terminal), jalankan di phpMyAdmin:
 *   ALTER TABLE transaction_details ADD INDEX idx_td_type_created (type, created_at);
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transaction_details', function (Blueprint $table) {
            $table->index(['type', 'created_at'], 'idx_td_type_created');
        });
    }

    public function down(): void
    {
        Schema::table('transaction_details', function (Blueprint $table) {
            $table->dropIndex('idx_td_type_created');
        });
    }
};
