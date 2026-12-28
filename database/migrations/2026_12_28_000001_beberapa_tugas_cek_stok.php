<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cek stok rutin: satu toko boleh punya beberapa tugas (mis. Rokok, Sembako),
 * masing-masing satu baris stock_check_schedules dengan nama sendiri.
 * Dijalankan otomatis oleh App\Services\SkemaCekStokRutin.
 *
 * Kolom name dibuat paling akhir: keberadaannya = migrasi ini sudah lengkap.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('stock_check_schedules')) {
            return;
        }
        if ($this->punyaIndeks('uq_scs_store')) {
            Schema::table('stock_check_schedules', fn (Blueprint $t) => $t->dropUnique('uq_scs_store'));
        }
        if (! $this->punyaIndeks('idx_scs_store')) {
            Schema::table('stock_check_schedules', fn (Blueprint $t) => $t->index('store_id', 'idx_scs_store'));
        }
        if (! Schema::hasColumn('stock_check_schedules', 'name')) {
            Schema::table('stock_check_schedules', fn (Blueprint $t) => $t->string('name', 50)->nullable());
        }
    }

    public function down()
    {
        // Indeks unik per toko tidak dikembalikan: toko mungkin sudah punya beberapa tugas.
        if (Schema::hasColumn('stock_check_schedules', 'name')) {
            Schema::table('stock_check_schedules', fn (Blueprint $t) => $t->dropColumn('name'));
        }
    }

    private function punyaIndeks(string $nama): bool
    {
        return DB::select('SHOW INDEX FROM `stock_check_schedules` WHERE Key_name = ?', [$nama]) !== [];
    }
};
