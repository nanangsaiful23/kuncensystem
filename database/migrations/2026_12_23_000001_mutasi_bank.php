<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Impor mutasi bank (Laporan Keuangan > Mutasi Bank).
 *
 * - bank_mutations       : baris mutasi dari file bank (CSV/Excel/PDF), per toko dan
 *                          per akun kas bank (mis. 1112). status: baru (belum diurus),
 *                          selisih (diusulkan berpasangan dengan jurnal yang nominalnya beda
 *                          tipis, menunggu konfirmasi; journal_id = jurnal itu),
 *                          cocok (sudah ada jurnalnya, journal_id = jurnal itu), jurnal
 *                          (jurnal dibuat dari mutasi ini, type bank_mutation), abaikan.
 *                          hash = sidik baris supaya file yang sama diunggah ulang tidak dobel.
 *                          rejected_journal_ids = jurnal pasangan selisih yang ditolak (tidak
 *                          diusulkan lagi).
 * - bank_mutation_rules  : aturan kata kunci keterangan -> akun lawan, per toko.
 *
 * Aman dijalankan ulang.
 *
 * Jalankan: php artisan migrate --path=database/migrations/2026_12_23_000001_mutasi_bank.php
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('bank_mutations')) {
            Schema::create('bank_mutations', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('store_id');
                $table->unsignedInteger('account_id');
                $table->date('mutation_date');
                $table->string('mutation_time', 8)->nullable();
                $table->string('description', 500);
                $table->string('direction', 6); // masuk | keluar
                $table->decimal('amount', 15, 2);
                $table->decimal('balance', 15, 2)->nullable();
                $table->char('hash', 40);
                $table->string('status', 10)->default('baru');
                $table->unsignedBigInteger('journal_id')->nullable();
                $table->string('source_file', 191)->nullable();
                $table->unsignedInteger('admin_id')->nullable();
                $table->timestamps();

                $table->unique(['store_id', 'account_id', 'hash'], 'uniq_bank_mutation');
                $table->index(['store_id', 'account_id', 'status', 'mutation_date'], 'idx_bank_mutation_status');
                $table->index('journal_id');
            });
        }

        if (! Schema::hasColumn('bank_mutations', 'rejected_journal_ids')) {
            Schema::table('bank_mutations', function (Blueprint $table) {
                $table->string('rejected_journal_ids', 500)->nullable()->after('journal_id');
            });
        }

        if (! Schema::hasTable('bank_mutation_rules')) {
            Schema::create('bank_mutation_rules', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('store_id');
                $table->string('keyword', 100);
                $table->string('direction', 6)->nullable(); // masuk | keluar | null = keduanya
                $table->unsignedInteger('account_id');
                $table->string('name', 191)->nullable();
                $table->timestamps();

                $table->unique(['store_id', 'keyword', 'direction'], 'uniq_bank_mutation_rule');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('bank_mutation_rules');
        Schema::dropIfExists('bank_mutations');
    }
};
