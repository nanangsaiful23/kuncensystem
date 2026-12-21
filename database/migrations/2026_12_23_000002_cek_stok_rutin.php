<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tugas cek stok rutin (menu Cek Stok di Kasir HP): satu jadwal per toko.
 * Setiap hari jadwal, saat pegawai membuka menu sesudah jamnya, dibuat satu
 * sesi Sidak berisi barang tetap + barang acak (App\Models\StockCheckSchedule).
 *
 * Server produksi tanpa terminal: dibuat otomatis lewat App\Services\SkemaCekStokRutin.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('stock_check_schedules')) {
            Schema::create('stock_check_schedules', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('store_id');
                $table->boolean('is_active')->default(true);
                $table->string('check_time', 5)->default('20:30');   // jam tugas muncul, HH:MM
                $table->string('days', 20)->default('1,2,3,4,5,6,7'); // hari ISO (1 = Senin)
                $table->text('fixed_good_ids')->nullable();          // JSON: barang tetap, urut
                $table->unsignedTinyInteger('random_count')->default(5);
                $table->text('cashier_ids')->nullable();             // JSON: pegawai yang boleh membuka menu
                $table->timestamps();

                $table->unique('store_id', 'uq_scs_store');
            });
        }

        if (! Schema::hasColumn('stock_inspections', 'stock_check_schedule_id')) {
            Schema::table('stock_inspections', function (Blueprint $table) {
                $table->unsignedBigInteger('stock_check_schedule_id')->nullable();
                $table->date('task_date')->nullable();
                $table->unique(['stock_check_schedule_id', 'task_date'], 'uq_si_schedule_date');
            });
        }

        if (! Schema::hasColumn('stock_inspection_details', 'cashier_id')) {
            Schema::table('stock_inspection_details', function (Blueprint $table) {
                $table->unsignedBigInteger('cashier_id')->nullable(); // pegawai yang menghitung (Kasir HP)
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('stock_inspection_details', 'cashier_id')) {
            Schema::table('stock_inspection_details', fn (Blueprint $t) => $t->dropColumn('cashier_id'));
        }
        if (Schema::hasColumn('stock_inspections', 'stock_check_schedule_id')) {
            Schema::table('stock_inspections', function (Blueprint $table) {
                $table->dropUnique('uq_si_schedule_date');
                $table->dropColumn(['stock_check_schedule_id', 'task_date']);
            });
        }
        Schema::dropIfExists('stock_check_schedules');
    }
};
