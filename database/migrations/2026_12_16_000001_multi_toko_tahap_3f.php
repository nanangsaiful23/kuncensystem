<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-toko tahap 3f: hapus kolom lama yang dulu dipertahankan sebagai salinan
 * toko 1, dan nilai bawaan store_id = 1.
 *
 * 1. goods: kolom stok (total_loading, total_transaction, last_stock,
 *    last_loading, last_transaction) dan kolom obral (is_clearance,
 *    clearance_at, clearance_reason, clearance_by, clearance_stock, indeks
 *    idx_goods_clearance). Penggantinya good_stocks per toko.
 *    Barang yang belum punya baris good_stocks toko 1 disalin dulu dari kolom
 *    lama (baris yang sudah ada tidak diubah).
 * 2. transactions.store: teks lama ('ntn getasan', ...), tidak dibaca kode
 *    mana pun. Toko transaksi = store_id.
 * 3. distributors.total_aset / total_profit / total_rugi. Penggantinya
 *    distributor_totals per toko (tahap 3e); distributor yang belum punya baris
 *    toko 1 disalin dulu.
 * 4. DEFAULT 1 pada store_id di tabel dokumen (daftar WAJIB di migrasi
 *    2026_12_07_000001): baris tanpa toko sekarang gagal disimpan, bukan diam-diam
 *    masuk toko 1. Kode mengisi store_id sendiri (MilikToko, event detail,
 *    ActionLog, CatatanStokBulanan, form Pegawai/Kasir HP).
 * 5. Indeks idx_td_stock / idx_gld_stock: hitungan stok dan laporan sudah
 *    menyaring store_id dan memakai idx_td_stock_toko / idx_gld_stock_toko.
 *    Kolom good_unit_id tetap punya indeks FK sendiri.
 *
 * Aman dijalankan ulang. Sesudah 2026_12_07_000001, 2026_12_14_000001 dan
 * 2026_12_15_000001.
 *
 * down(): kolom dikembalikan dan diisi dari good_stocks / distributor_totals
 * toko 1, DEFAULT 1 dan indeks lama dipasang lagi. transactions.store diisi nama
 * toko (teks lama tidak bisa kembali).
 *
 * Jalankan (DB uji): php artisan migrate --path=database/migrations/2026_12_16_000001_multi_toko_tahap_3f.php
 */
return new class extends Migration
{
    private const STOK_GOODS = ['total_loading', 'total_transaction', 'last_stock', 'last_loading', 'last_transaction'];

    private const OBRAL_GOODS = ['is_clearance', 'clearance_at', 'clearance_reason', 'clearance_by', 'clearance_stock'];

    private const TOTAL_DISTRIBUTOR = ['total_aset', 'total_profit', 'total_rugi'];

    /** Tabel yang store_id-nya NOT NULL DEFAULT 1 (sama dengan WAJIB di 2026_12_07_000001). */
    private const DOKUMEN = [
        'transactions', 'transaction_details', 'good_loadings', 'good_loading_details',
        'good_prices', 'journals', 'cash_closings', 'reconciliation_checks',
        'stock_opnames', 'stock_inspections', 'retur_items', 'stock_minus_logs',
        'action_logs', 'stock_snapshots', 'piutang_payments', 'distributor_ledgers',
        'scale_ledgers', 'pos_devices', 'cashiers',
    ];

    /** Indeks lama => [tabel, kolom] (dari 2026_11_12_000003_add_stock_history_indexes). */
    private const INDEKS_LAMA = [
        'idx_td_stock'  => ['transaction_details', ['good_unit_id', 'deleted_at', 'type', 'real_quantity', 'transaction_id']],
        'idx_gld_stock' => ['good_loading_details', ['good_unit_id', 'deleted_at', 'real_quantity', 'good_loading_id']],
    ];

    public function up()
    {
        $this->hapusKolomGoods();
        $this->hapusKolom('transactions', ['store']);
        $this->hapusTotalDistributor();

        foreach (self::DOKUMEN as $tabel) {
            if ($this->bawaanStore($tabel) !== null) {
                DB::statement("ALTER TABLE `$tabel` ALTER COLUMN `store_id` DROP DEFAULT");
            }
        }

        foreach (self::INDEKS_LAMA as $nama => [$tabel]) {
            if (Schema::hasTable($tabel) && $this->adaIndeks($tabel, $nama)) {
                DB::statement("ALTER TABLE `$tabel` DROP INDEX `$nama`");
            }
        }
    }

    private function hapusKolomGoods(): void
    {
        $ada = array_values(array_filter([...self::STOK_GOODS, ...self::OBRAL_GOODS], fn ($k) => Schema::hasColumn('goods', $k)));
        if (! $ada || ! Schema::hasTable('good_stocks')) {
            return; // Belum multi-toko (good_stocks belum ada): kolom lama masih satu-satunya tempat stok.
        }

        // Barang tanpa baris good_stocks toko 1: salin dari kolom lama (yang sudah punya baris tidak diubah).
        $salin = array_values(array_intersect([...self::STOK_GOODS, ...self::OBRAL_GOODS], $ada));
        if ($salin) {
            $nilai = array_map(fn ($k) => in_array($k, ['total_loading', 'total_transaction', 'last_stock', 'is_clearance'], true) ? "COALESCE(g.$k, 0)" : "g.$k", $salin);
            DB::statement('INSERT INTO good_stocks (store_id, good_id, ' . implode(', ', $salin) . ', created_at, updated_at)
                SELECT 1, g.id, ' . implode(', ', $nilai) . ', NOW(), NOW() FROM goods g
                WHERE NOT EXISTS (SELECT 1 FROM good_stocks s WHERE s.store_id = 1 AND s.good_id = g.id)');
        }

        $ubah = [];
        if ($this->adaIndeks('goods', 'idx_goods_clearance')) {
            $ubah[] = 'DROP INDEX `idx_goods_clearance`';
        }
        foreach ($ada as $kolom) {
            $ubah[] = "DROP COLUMN `$kolom`";
        }
        DB::statement('ALTER TABLE `goods` ' . implode(', ', $ubah));
    }

    private function hapusTotalDistributor(): void
    {
        $ada = array_values(array_filter(self::TOTAL_DISTRIBUTOR, fn ($k) => Schema::hasColumn('distributors', $k)));
        if (! $ada || ! Schema::hasTable('distributor_totals')) {
            return; // Tahap 3e belum jalan: kolom lama masih dibaca.
        }

        $nilai = array_map(fn ($k) => "COALESCE(d.$k, 0)", $ada);
        DB::statement('INSERT INTO distributor_totals (store_id, distributor_id, ' . implode(', ', $ada) . ', created_at, updated_at)
            SELECT 1, d.id, ' . implode(', ', $nilai) . ', NOW(), NOW() FROM distributors d
            WHERE NOT EXISTS (SELECT 1 FROM distributor_totals t WHERE t.store_id = 1 AND t.distributor_id = d.id)');

        $this->hapusKolom('distributors', $ada);
    }

    private function hapusKolom(string $tabel, array $kolom): void
    {
        $ada = array_values(array_filter($kolom, fn ($k) => Schema::hasColumn($tabel, $k)));
        if ($ada) {
            DB::statement("ALTER TABLE `$tabel` " . implode(', ', array_map(fn ($k) => "DROP COLUMN `$k`", $ada)));
        }
    }

    /** Nilai bawaan store_id ('1'), atau null kalau tidak ada (atau kolom/tabelnya tidak ada). */
    private function bawaanStore(string $tabel): ?string
    {
        $bawaan = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', DB::raw('DATABASE()'))
            ->where('TABLE_NAME', $tabel)
            ->where('COLUMN_NAME', 'store_id')
            ->value('COLUMN_DEFAULT');

        return $bawaan === null || strtoupper((string) $bawaan) === 'NULL' ? null : (string) $bawaan;
    }

    private function adaIndeks(string $tabel, string $nama): bool
    {
        return (bool) DB::select("SHOW INDEX FROM `$tabel` WHERE Key_name = ?", [$nama]);
    }

    public function down()
    {
        foreach (self::INDEKS_LAMA as $nama => [$tabel, $kolom]) {
            if (Schema::hasTable($tabel) && ! $this->adaIndeks($tabel, $nama)) {
                DB::statement("ALTER TABLE `$tabel` ADD INDEX `$nama` (`" . implode('`, `', $kolom) . '`)');
            }
        }

        foreach (self::DOKUMEN as $tabel) {
            if (Schema::hasTable($tabel) && Schema::hasColumn($tabel, 'store_id') && $this->bawaanStore($tabel) === null) {
                DB::statement("ALTER TABLE `$tabel` ALTER COLUMN `store_id` SET DEFAULT 1");
            }
        }

        if (! Schema::hasColumn('distributors', 'total_aset')) {
            DB::statement('ALTER TABLE `distributors`
                ADD COLUMN `total_aset` DECIMAL(12,2) NULL DEFAULT NULL AFTER `location`,
                ADD COLUMN `total_profit` DECIMAL(12,2) NULL DEFAULT NULL AFTER `total_aset`,
                ADD COLUMN `total_rugi` DECIMAL(12,2) NULL DEFAULT NULL AFTER `total_profit`');
            if (Schema::hasTable('distributor_totals')) {
                DB::statement('UPDATE distributors d JOIN distributor_totals t ON t.distributor_id = d.id AND t.store_id = 1
                    SET d.total_aset = t.total_aset, d.total_profit = t.total_profit, d.total_rugi = t.total_rugi');
            }
        }

        if (! Schema::hasColumn('transactions', 'store')) {
            DB::statement("ALTER TABLE `transactions` ADD COLUMN `store` VARCHAR(255) NULL DEFAULT NULL COMMENT 'online/store location' AFTER `money_returned`");
            if (Schema::hasTable('stores')) {
                DB::statement('UPDATE transactions t JOIN stores s ON s.id = t.store_id SET t.store = s.name');
            }
        }

        if (! Schema::hasColumn('goods', 'last_stock')) {
            DB::statement('ALTER TABLE `goods`
                ADD COLUMN `total_loading` DECIMAL(12,2) NULL DEFAULT NULL AFTER `base_unit_id`,
                ADD COLUMN `total_transaction` DECIMAL(12,2) NULL DEFAULT NULL AFTER `total_loading`,
                ADD COLUMN `last_stock` DECIMAL(12,2) NULL DEFAULT NULL AFTER `total_transaction`,
                ADD COLUMN `last_loading` DATE NULL DEFAULT NULL AFTER `last_stock`,
                ADD COLUMN `last_transaction` DATE NULL DEFAULT NULL AFTER `last_loading`');
        }
        if (! Schema::hasColumn('goods', 'is_clearance')) {
            DB::statement('ALTER TABLE `goods`
                ADD COLUMN `is_clearance` TINYINT NOT NULL DEFAULT 0 AFTER `discontinued_by`,
                ADD COLUMN `clearance_at` TIMESTAMP NULL DEFAULT NULL AFTER `is_clearance`,
                ADD COLUMN `clearance_reason` TEXT NULL DEFAULT NULL AFTER `clearance_at`,
                ADD COLUMN `clearance_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `clearance_reason`,
                ADD COLUMN `clearance_stock` DECIMAL(12,2) NULL DEFAULT NULL AFTER `clearance_by`,
                ADD INDEX `idx_goods_clearance` (`is_clearance`)');
        }
        if (Schema::hasTable('good_stocks')) {
            DB::statement('UPDATE goods g JOIN good_stocks s ON s.good_id = g.id AND s.store_id = 1
                SET g.total_loading = s.total_loading, g.total_transaction = s.total_transaction, g.last_stock = s.last_stock,
                    g.last_loading = s.last_loading, g.last_transaction = s.last_transaction,
                    g.is_clearance = s.is_clearance, g.clearance_at = s.clearance_at, g.clearance_reason = s.clearance_reason,
                    g.clearance_by = s.clearance_by, g.clearance_stock = s.clearance_stock');
        }
    }
};
