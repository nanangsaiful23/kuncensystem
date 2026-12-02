<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan pengembalian retur barang ke distributor (menu Barang Retur).
 *
 * retur_items.cash_account    : kode akun tempat uang retur masuk (1111 Kas di
 *   Tangan, 1112 Kas di Bank, 1113 Kas di Nanang). NULL = retur barang, atau
 *   retur uang lama (dulu selalu masuk 1111 tanpa laci).
 * retur_items.cash_drawer     : laci Tutup Kasir tempat uangnya masuk kalau
 *   cash_account = 1111 ("cashier:15", "admin:1", sama dengan kunci di
 *   App\Services\TutupKasir::pilihanLaci()). Perkiraan isi laci itu bertambah.
 * retur_items.journal_id      : jurnal retur uang (type 'retur').
 * retur_items.good_loading_id : loading barang pengganti (retur barang).
 *
 * Aman dijalankan ulang.
 *
 * Jalankan:
 *   php artisan migrate --path=database/migrations/2026_12_02_000001_add_cash_columns_to_retur_items.php
 * (pengganti tanpa artisan: docs/sql/2026-12-02-retur-ke-kas.sql, atau cukup
 *  buka menu Barang Retur sebagai admin: kolom dibuat otomatis)
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('retur_items', 'cash_account')) {
            Schema::table('retur_items', function (Blueprint $table) {
                $table->string('cash_account', 10)->nullable()->after('returned_type');
                $table->string('cash_drawer', 40)->nullable()->after('cash_account');
                $table->unsignedBigInteger('journal_id')->nullable()->after('cash_drawer');
                $table->unsignedBigInteger('good_loading_id')->nullable()->after('journal_id');
                $table->index('journal_id');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('retur_items', 'cash_account')) {
            Schema::table('retur_items', function (Blueprint $table) {
                $table->dropIndex(['journal_id']);
                $table->dropColumn(['cash_account', 'cash_drawer', 'journal_id', 'good_loading_id']);
            });
        }
    }
};
