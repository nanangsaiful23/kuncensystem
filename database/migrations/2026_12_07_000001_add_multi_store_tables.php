<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-toko tahap 2: tabel toko, harga & stok per toko, kolom store_id.
 * Desain: docs/desain-tabel-multi-toko.md
 *
 * Hanya MENAMBAH. Semua data lama menjadi milik toko 1 (toko besar).
 * Kolom lama (good_units.buy_price/selling_price, goods.last_stock dll.,
 * accounts.balance, transactions.store) belum dihapus: kode masih memakainya
 * sampai tahap 3 selesai.
 *
 * store_id sementara DEFAULT 1 supaya kode lama tetap bisa menyimpan data.
 * Default itu dihapus di migrasi akhir tahap 3, agar kode yang lupa mengisi
 * toko langsung gagal, tidak diam-diam masuk ke toko 1.
 *
 * Jalankan (hanya di DB uji kuncen_multitoko):
 *   php artisan migrate --path=database/migrations/2026_12_07_000001_add_multi_store_tables.php
 */
return new class extends Migration
{
    /** Tabel yang wajib punya toko. */
    private const WAJIB = [
        'transactions', 'transaction_details', 'good_loadings', 'good_loading_details',
        'good_prices', 'journals', 'cash_closings', 'reconciliation_checks',
        'stock_opnames', 'stock_inspections', 'retur_items', 'stock_minus_logs',
        'action_logs', 'stock_snapshots', 'piutang_payments', 'distributor_ledgers',
        'scale_ledgers', 'pos_devices', 'cashiers',
    ];

    /** Kosong = semua toko. */
    private const BOLEH_KOSONG = ['admins', 'vouchers'];

    public function up()
    {
        if (! Schema::hasTable('stores')) {
            Schema::create('stores', function (Blueprint $table) {
                $table->increments('id');
                $table->string('code', 10)->unique();
                $table->string('name', 100);
                $table->string('address')->nullable();
                $table->string('phone', 30)->nullable();
                $table->string('receipt_footer')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });

            // Toko 1 = NTN (toko besar, sumber master barang), toko 2 = Jadigrosir.
            DB::table('stores')->insert([
                ['id' => 1, 'code' => 'NTN', 'name' => 'NTN', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()],
                ['id' => 2, 'code' => 'JG', 'name' => 'Jadigrosir', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()],
            ]);
        }

        if (! Schema::hasTable('good_unit_prices')) {
            Schema::create('good_unit_prices', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('store_id');
                $table->unsignedBigInteger('good_unit_id');
                $table->decimal('buy_price', 12, 2)->nullable();
                $table->decimal('selling_price', 12, 2)->nullable();
                $table->decimal('clearance_normal_price', 12, 2)->nullable();
                $table->timestamps();
                $table->unique(['store_id', 'good_unit_id']);
                $table->index('good_unit_id');
            });

            DB::statement('INSERT INTO good_unit_prices (store_id, good_unit_id, buy_price, selling_price, clearance_normal_price, created_at, updated_at)
                SELECT 1, id, buy_price, selling_price, clearance_normal_price, created_at, updated_at FROM good_units');
        }

        if (! Schema::hasTable('good_stocks')) {
            Schema::create('good_stocks', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('store_id');
                $table->unsignedBigInteger('good_id');
                $table->decimal('total_loading', 12, 2)->default(0);
                $table->decimal('total_transaction', 12, 2)->default(0);
                $table->decimal('last_stock', 12, 2)->default(0);
                $table->date('last_loading')->nullable();
                $table->date('last_transaction')->nullable();
                $table->boolean('is_clearance')->default(false);
                $table->timestamp('clearance_at')->nullable();
                $table->text('clearance_reason')->nullable();
                $table->unsignedBigInteger('clearance_by')->nullable();
                $table->decimal('clearance_stock', 12, 2)->nullable();
                $table->timestamps();
                $table->unique(['store_id', 'good_id']);
                $table->index('good_id');
            });

            DB::statement('INSERT INTO good_stocks (store_id, good_id, total_loading, total_transaction, last_stock, last_loading, last_transaction,
                    is_clearance, clearance_at, clearance_reason, clearance_by, clearance_stock, created_at, updated_at)
                SELECT 1, id, COALESCE(total_loading, 0), COALESCE(total_transaction, 0), COALESCE(last_stock, 0), last_loading, last_transaction,
                    COALESCE(is_clearance, 0), clearance_at, clearance_reason, clearance_by, clearance_stock, NOW(), NOW() FROM goods');
        }

        if (! Schema::hasTable('account_balances')) {
            Schema::create('account_balances', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('store_id');
                $table->unsignedBigInteger('account_id');
                $table->decimal('balance', 15, 2)->default(0);
                $table->timestamps();
                $table->unique(['store_id', 'account_id']);
            });

            // accounts.balance berisi teks; yang kosong/bukan angka dianggap 0.
            DB::statement("INSERT INTO account_balances (store_id, account_id, balance, created_at, updated_at)
                SELECT 1, id, CASE WHEN TRIM(balance) REGEXP '^-?[0-9]+(\\\\.[0-9]+)?$' THEN TRIM(balance) ELSE 0 END, NOW(), NOW()
                FROM accounts WHERE deleted_at IS NULL");
        }

        // DEFAULT 1 langsung mengisi semua baris lama tanpa UPDATE terpisah.
        foreach (self::WAJIB as $tabel) {
            if (Schema::hasTable($tabel) && ! Schema::hasColumn($tabel, 'store_id')) {
                DB::statement("ALTER TABLE `$tabel` ADD COLUMN `store_id` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `id`, ADD INDEX `{$tabel}_store_id_index` (`store_id`)");
            }
        }

        foreach (self::BOLEH_KOSONG as $tabel) {
            if (Schema::hasTable($tabel) && ! Schema::hasColumn($tabel, 'store_id')) {
                DB::statement("ALTER TABLE `$tabel` ADD COLUMN `store_id` INT UNSIGNED NULL AFTER `id`, ADD INDEX `{$tabel}_store_id_index` (`store_id`)");
            }
        }

        // Admin lama: semua toko (NULL). Supervisor diatur manual nanti.

        // Indeks hitung stok per toko. Indeks lama (idx_td_stock, idx_gld_stock)
        // tetap ada untuk kode lama, dihapus di akhir tahap 3.
        $this->tambahIndeks('transaction_details', 'idx_td_stock_toko', '(`store_id`, `good_unit_id`, `deleted_at`, `type`, `real_quantity`, `transaction_id`)');
        $this->tambahIndeks('good_loading_details', 'idx_gld_stock_toko', '(`store_id`, `good_unit_id`, `deleted_at`, `real_quantity`, `good_loading_id`)');

        // Laporan per toko per tanggal.
        $this->tambahIndeks('transactions', 'idx_trx_store_created', '(`store_id`, `created_at`)');
        $this->tambahIndeks('good_loadings', 'idx_gl_store_date', '(`store_id`, `loading_date`)');
        $this->tambahIndeks('journals', 'idx_journal_store_date', '(`store_id`, `journal_date`)');
    }

    private function tambahIndeks(string $tabel, string $nama, string $kolom): void
    {
        $ada = DB::select("SHOW INDEX FROM `$tabel` WHERE Key_name = ?", [$nama]);
        if (! $ada) {
            DB::statement("ALTER TABLE `$tabel` ADD INDEX `$nama` $kolom");
        }
    }

    public function down()
    {
        foreach ([
            'transaction_details' => 'idx_td_stock_toko', 'good_loading_details' => 'idx_gld_stock_toko',
            'transactions' => 'idx_trx_store_created', 'good_loadings' => 'idx_gl_store_date', 'journals' => 'idx_journal_store_date',
        ] as $tabel => $nama) {
            if (DB::select("SHOW INDEX FROM `$tabel` WHERE Key_name = ?", [$nama])) {
                DB::statement("ALTER TABLE `$tabel` DROP INDEX `$nama`");
            }
        }

        foreach (array_merge(self::WAJIB, self::BOLEH_KOSONG) as $tabel) {
            if (Schema::hasTable($tabel) && Schema::hasColumn($tabel, 'store_id')) {
                DB::statement("ALTER TABLE `$tabel` DROP INDEX `{$tabel}_store_id_index`, DROP COLUMN `store_id`");
            }
        }

        Schema::dropIfExists('account_balances');
        Schema::dropIfExists('good_stocks');
        Schema::dropIfExists('good_unit_prices');
        Schema::dropIfExists('stores');
    }
};
