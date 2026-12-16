<?php

namespace Tests\Feature\Stock;

/**
 * Tabel cash_closings (Tutup Kasir), reconciliation_checks (Cek Kecocokan),
 * stock_minus_logs & action_logs (penyebab stok minus, riwayat edit/hapus)
 * dibuat sekali dari file SQL di docs/sql lewat koneksi PDO terpisah, sebelum
 * transaksi tes dimulai. DDL di koneksi tes akan meng-commit transaksi tes,
 * sehingga data tes tertinggal di database.
 */
trait TabelTutupKasir
{
    private static bool $tabelTutupKasirSiap = false;

    protected function siapkanTabelTutupKasir(): void
    {
        if (self::$tabelTutupKasirSiap) {
            return;
        }
        self::$tabelTutupKasirSiap = true;

        try {
            $pdo = new \PDO(
                'mysql:host=' . (getenv('TEST_DB_HOST') ?: '127.0.0.1') . ';port=' . (getenv('TEST_DB_PORT') ?: '3306') . ';dbname=' . (getenv('TEST_DB_DATABASE') ?: 'kuncen_test'),
                getenv('TEST_DB_USERNAME') ?: 'root', getenv('TEST_DB_PASSWORD') ?: ''
            );
        } catch (\PDOException $e) {
            return; // Database tes tidak ada: StockTestCase::setUp() akan melewati tes.
        }
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        if (! in_array('accounts', $pdo->query('show tables')->fetchAll(\PDO::FETCH_COLUMN))) {
            $pdo->exec(file_get_contents(dirname(__DIR__, 3) . '/database/schema/kuncen-schema.sql'));
        }

        // Selalu buat ulang dari file SQL terbaru (database tes saja).
        foreach (['cash_closings', 'reconciliation_checks', 'stock_minus_logs', 'action_logs', 'cash_drawer_moves'] as $tabel) {
            $pdo->exec('DROP TABLE IF EXISTS `' . $tabel . '`');
        }
        $punyaPembuat = $pdo->query("show columns from journals like 'created_by_role'")->fetch() !== false;
        foreach (['2026-11-24-tutup-kasir.sql', '2026-11-26-cek-kecocokan.sql', '2026-11-26-catat-stok-minus.sql', '2026-12-22-pindah-laci.sql'] as $file) {
            $sql = preg_replace('/^--.*$/m', '', file_get_contents(dirname(__DIR__, 3) . '/docs/sql/' . $file));
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
                if (str_contains($statement, '`migrations`') || ($punyaPembuat && str_starts_with($statement, 'ALTER TABLE `journals`'))
                    // Isi awal dari goods.last_stock (kolomnya dihapus di multi-toko 3f; goods di DB tes kosong).
                    || str_starts_with($statement, 'INSERT INTO `stock_minus_logs`')) {
                    continue;
                }
                $pdo->exec($statement);
            }
        }
        // Laci asal uang loading cash (docs/sql/2026-11-28-laci-loading-kas.sql); kolomnya tetap ada di database tes.
        if ($pdo->query("show columns from good_loadings like 'cash_drawer'")->fetch() === false) {
            $pdo->exec('ALTER TABLE `good_loadings` ADD COLUMN `cash_drawer` varchar(40) DEFAULT NULL AFTER `payment`');
        }
        // Potongan nota loading (docs/sql/2026-12-03-potongan-nota-loading.sql).
        if ($pdo->query("show columns from good_loadings like 'discount'")->fetch() === false) {
            $pdo->exec('ALTER TABLE `good_loadings` ADD COLUMN `discount` decimal(15,2) NOT NULL DEFAULT 0 AFTER `total_item_price`');
        }
        // Kas/laci tujuan uang retur ke distributor (docs/sql/2026-12-02-retur-ke-kas.sql).
        if ($pdo->query("show columns from retur_items like 'cash_account'")->fetch() === false) {
            $pdo->exec('ALTER TABLE `retur_items` ADD COLUMN `cash_account` varchar(10) DEFAULT NULL AFTER `returned_type`,'
                . ' ADD COLUMN `cash_drawer` varchar(40) DEFAULT NULL AFTER `cash_account`,'
                . ' ADD COLUMN `journal_id` bigint unsigned DEFAULT NULL AFTER `cash_drawer`,'
                . ' ADD COLUMN `good_loading_id` bigint unsigned DEFAULT NULL AFTER `journal_id`,'
                . ' ADD KEY `retur_items_journal_id_index` (`journal_id`)');
        }
        \App\Models\ReturItem::lupakanKolomKas();
        \App\Models\StockMinusLog::lupakanTabel(); // tes sebelumnya mungkin sudah mengingat "tabel tidak ada"
        \App\Models\GoodLoading::lupakanKolomLaci();
    }
}
