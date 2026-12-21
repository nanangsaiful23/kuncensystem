<?php

namespace App\Services;

use Illuminate\Support\Facades\Schema;

/**
 * Tabel & kolom tugas cek stok rutin (migrasi 2026_12_23_000002). Server produksi
 * tanpa terminal, jadi dibuat otomatis saat halaman Cek Stok Rutin atau menu
 * Cek Stok di Kasir HP dibuka (request GET).
 */
class SkemaCekStokRutin
{
    private static ?bool $ada = null;

    public static function ada(): bool
    {
        return self::$ada ??= Schema::hasTable('stock_check_schedules')
            && Schema::hasColumn('stock_inspections', 'stock_check_schedule_id')
            && Schema::hasColumn('stock_inspection_details', 'cashier_id')
            && SkemaCekObral::sidakAda();
    }

    public static function lupakan(): void
    {
        self::$ada = null;
    }

    /** Hanya dari request GET: CREATE/ALTER TABLE di MySQL menutup transaksi AtomicRequest. */
    public static function pastikan(): bool
    {
        if (self::ada()) {
            return true;
        }
        SkemaCekObral::pastikan();
        try {
            (require database_path('migrations/2026_12_23_000002_cek_stok_rutin.php'))->up();
        } catch (\Throwable $e) {
            report($e);
        }
        self::lupakan();
        \App\Models\StockInspection::lupakanKolomToko();

        return self::ada();
    }
}
