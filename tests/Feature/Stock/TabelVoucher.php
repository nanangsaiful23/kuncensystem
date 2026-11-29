<?php

namespace Tests\Feature\Stock;

/**
 * Kolom aturan voucher (min_purchase, max_discount, max_per_member) dibuat
 * sekali dari docs/sql/2026-11-29-voucher-tahap1.sql lewat koneksi PDO
 * terpisah, sebelum transaksi tes dimulai (DDL di koneksi tes akan
 * meng-commit transaksi tes).
 */
trait TabelVoucher
{
    private static bool $tabelVoucherSiap = false;

    protected function siapkanTabelVoucher(): void
    {
        if (self::$tabelVoucherSiap) {
            return;
        }
        self::$tabelVoucherSiap = true;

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

        $punyaKolom = $pdo->query("show columns from `vouchers` like 'min_purchase'")->fetch() !== false;
        $punyaIndex = $pdo->query("show index from `transactions` where Key_name = 'idx_trx_voucher'")->fetch() !== false;

        $sql = preg_replace('/^--.*$/m', '', file_get_contents(dirname(__DIR__, 3) . '/docs/sql/2026-11-29-voucher-tahap1.sql'));
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            if (str_contains($statement, '`migrations`')
                || ($punyaKolom && str_contains($statement, 'ADD COLUMN'))
                || ($punyaIndex && str_contains($statement, 'idx_trx_voucher'))) {
                continue;
            }
            $pdo->exec($statement);
        }
    }
}
