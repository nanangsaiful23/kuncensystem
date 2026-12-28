<?php

namespace Tests\Feature\Stock;

use Illuminate\Support\Facades\DB;

/**
 * Skema multi-toko di database tes: tabel Kasir HP, kolom pegawai, lalu migrasi
 * 2026_12_07_000001_add_multi_store_tables (stores, good_unit_prices, good_stocks,
 * account_balances, kolom store_id), 2026_12_14_000001 (pos_devices.store_changed_at)
 * 2026_12_15_000001 (tahap 3e: distributor_totals, stock_snapshots per toko) dan
 * 2026_12_16_000001 (tahap 3f: kolom lama goods/transactions/distributors, DEFAULT 1
 * store_id, dan indeks idx_td_stock/idx_gld_stock dihapus), 2026_12_17_000001 (transfer
 * stok), 2026_12_18_000001 (pencocokan barang), 2026_12_19_000001 (warna toko) dan
 * 2026_12_19_000002 (pemindahan barang), 2026_12_20_000001 (logo toko), 2026_12_21_000001
 * (toko tambahan pegawai), 2026_12_23_000001 (mutasi bank), 2026_12_24_000001
 * (broadcast harga WA), 2026_12_25_000001 (biaya tambahan nota),
 * 2026_12_29_000001 (absen perjalanan per toko).
 * Semua migrasinya aman dijalankan ulang.
 *
 * Dipanggil StockTestCase::setUp() sekali per kelas tes, sesudah kelas itu
 * menyiapkan tabelnya sendiri (beberapa trait membuat ulang tabel dari file SQL
 * lama tanpa store_id) dan sebelum transaksi tes dibuka: DDL di koneksi tes akan
 * meng-commit transaksi tes. Memakai aplikasi Laravel terpisah.
 */
trait TabelMultiToko
{
    /** @var array<class-string, true> */
    private static array $tabelMultiTokoSiap = [];

    protected function siapkanTabelMultiToko(): void
    {
        if (isset(self::$tabelMultiTokoSiap[static::class])) {
            return;
        }
        self::$tabelMultiTokoSiap[static::class] = true;

        $db = [
            'host'     => getenv('TEST_DB_HOST') ?: '127.0.0.1',
            'port'     => getenv('TEST_DB_PORT') ?: '3306',
            'database' => getenv('TEST_DB_DATABASE') ?: 'kuncen_test',
            'username' => getenv('TEST_DB_USERNAME') ?: 'root',
            'password' => getenv('TEST_DB_PASSWORD') ?: '',
        ];

        try {
            $pdo = new \PDO('mysql:host=' . $db['host'] . ';port=' . $db['port'] . ';dbname=' . $db['database'], $db['username'], $db['password']);
        } catch (\PDOException $e) {
            return; // Database tes tidak ada: StockTestCase::setUp() akan melewati tes.
        }
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        if (! in_array('goods', $pdo->query('show tables')->fetchAll(\PDO::FETCH_COLUMN))) {
            $pdo->exec(file_get_contents(dirname(__DIR__, 3) . '/database/schema/kuncen-schema.sql'));
        }

        $app = $this->createApplication();
        $app['config']->set('database.default', 'mysql');
        $app['config']->set('database.connections.mysql', array_merge($app['config']->get('database.connections.mysql'), $db));
        DB::purge('mysql');

        foreach ([
            '2026_11_23_000001_create_kasir_hp_tables.php',
            '2026_12_06_000003_add_pegawai_and_device_menus.php',
            '2026_12_07_000001_add_multi_store_tables.php',
            '2026_12_14_000001_add_store_changed_at_to_pos_devices.php',
            '2026_12_15_000001_multi_toko_tahap_3e.php',
            '2026_12_16_000001_multi_toko_tahap_3f.php',
            '2026_12_17_000001_transfer_stok_antar_toko.php',
            '2026_12_18_000001_pencocokan_barang.php',
            '2026_12_19_000001_add_color_to_stores.php',
            '2026_12_19_000002_pemindahan_barang.php',
            '2026_12_20_000001_add_logo_to_stores.php',
            '2026_12_21_000001_add_cashier_stores.php',
            '2026_12_23_000001_mutasi_bank.php',
            '2026_12_24_000001_broadcast_harga.php',
            '2026_12_25_000001_biaya_tambahan.php',
            '2026_12_29_000001_add_absen_perjalanan_to_stores.php',
        ] as $file) {
            (require database_path('migrations/' . $file))->up();
        }

        DB::disconnect('mysql');
        $app->flush();
    }
}
