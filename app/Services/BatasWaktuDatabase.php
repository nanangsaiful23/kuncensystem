<?php

namespace App\Services;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;

/**
 * Batas waktu query dan tunggu kunci tabel untuk setiap request web.
 *
 * Kenapa perlu: di Linux, max_execution_time PHP (30 detik) TIDAK menghitung
 * waktu menunggu database. Request yang menunggu query lambat atau menunggu
 * baris yang dikunci (lockForUpdate di kasir/jurnal) bisa menggantung jauh
 * lebih lama dari 30 detik. Proses-proses itu menumpuk sampai batas hosting
 * (40 proses) dan semua situs di akun jadi 503 (kejadian 7 Des 2026).
 *
 * Dengan batas ini database sendiri yang membatalkan query kelamaan, request
 * berakhir dengan error biasa (AtomicRequest me-rollback), prosesnya selesai.
 *
 * Tidak dipakai untuk perintah artisan (migrasi, import, dsb).
 */
class BatasWaktuDatabase
{
    /** Dipanggil sekali saat koneksi database dibuka. */
    public static function pasang(Connection $connection): void
    {
        if (app()->runningInConsole() || $connection->getDriverName() !== 'mysql') {
            return;
        }

        $query = (int) config('database.batas_waktu.query_detik', 20);
        $kunci = (int) config('database.batas_waktu.kunci_detik', 10);

        self::atur($connection, $query, $kunci);
    }

    /**
     * Untuk halaman laporan berat yang memang butuh lebih lama (sudah memakai
     * set_time_limit sendiri). 0 = tanpa batas query.
     */
    public static function longgarkan(int $query_detik): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() === 'mysql') {
            self::atur($connection, $query_detik, null);
        }
    }

    private static function atur(Connection $connection, ?int $query_detik, ?int $kunci_detik): void
    {
        try {
            $pdo   = $connection->getPdo();
            $versi = (string) $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
            $set   = [];

            if ($kunci_detik !== null && $kunci_detik > 0) {
                $set[] = 'innodb_lock_wait_timeout = ' . $kunci_detik;
            }

            if ($query_detik !== null && $query_detik >= 0) {
                $set[] = stripos($versi, 'mariadb') !== false
                    ? 'max_statement_time = ' . $query_detik             // MariaDB: detik, semua query
                    : 'max_execution_time = ' . ($query_detik * 1000);  // MySQL: milidetik, SELECT saja
            }

            if ($set) {
                $pdo->exec('SET SESSION ' . implode(', ', $set));
            }
        } catch (\Throwable $e) {
            // Pengaman tidak boleh membuat aplikasi gagal.
            report($e);
        }
    }
}
