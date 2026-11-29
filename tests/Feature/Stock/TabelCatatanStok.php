<?php

namespace Tests\Feature\Stock;

/**
 * Tabel catatan stok bulanan (docs/sql/2026-11-29-catatan-stok-bulanan.sql)
 * dibuat sekali lewat koneksi PDO terpisah, sebelum transaksi tes dimulai
 * (DDL di koneksi tes akan meng-commit transaksi tes). Menu Efisiensi
 * Belanja membuat tabel ini otomatis kalau belum ada.
 */
trait TabelCatatanStok
{
    private static bool $tabelCatatanStokSiap = false;

    protected function siapkanTabelCatatanStok(): void
    {
        if (! self::$tabelCatatanStokSiap) {
            self::$tabelCatatanStokSiap = true;

            try {
                $pdo = new \PDO(
                    'mysql:host=' . (getenv('TEST_DB_HOST') ?: '127.0.0.1') . ';port=' . (getenv('TEST_DB_PORT') ?: '3306') . ';dbname=' . (getenv('TEST_DB_DATABASE') ?: 'kuncen_test'),
                    getenv('TEST_DB_USERNAME') ?: 'root', getenv('TEST_DB_PASSWORD') ?: ''
                );
            } catch (\PDOException $e) {
                return; // Database tes tidak ada: StockTestCase::setUp() akan melewati tes.
            }
            $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
            if (! in_array('goods', $pdo->query('show tables')->fetchAll(\PDO::FETCH_COLUMN))) {
                $pdo->exec(file_get_contents(dirname(__DIR__, 3) . '/database/schema/kuncen-schema.sql'));
            }

            $sql = preg_replace('/^--.*$/m', '', file_get_contents(dirname(__DIR__, 3) . '/docs/sql/2026-11-29-catatan-stok-bulanan.sql'));
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
                if (! str_contains($statement, '`migrations`')) {
                    $pdo->exec($statement);
                }
            }
        }

        \App\Services\CatatanStokBulanan::lupakanTabel(); // tes sebelumnya mungkin sudah mengingat "tabel tidak ada"
    }
}
