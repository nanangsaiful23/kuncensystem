<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Absensi pegawai dari HP pribadi (menu Absen di aplikasi Kasir HP).
 *
 * - attendance_logs   : setiap tekan tombol (masuk / istirahat / kembali / pulang).
 *                       `at` = waktu menurut jam SERVER (jam HP hanya dipakai untuk menghitung
 *                       berapa lama catatan tertahan di HP sebelum terkirim).
 * - attendance_places : lokasi toko, untuk menandai absen "di toko" / "di luar toko".
 *
 * Jalankan:
 *   php artisan migrate --path=database/migrations/2026_12_08_000001_create_attendance_tables.php
 * (pengganti tanpa artisan: docs/sql/2026-12-08-absensi-pegawai.sql, atau cukup buka
 *  halaman Absensi Pegawai sebagai superadmin: tabel dibuat otomatis)
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('attendance_logs')) {
            Schema::create('attendance_logs', function (Blueprint $table) {
                $table->increments('id');
                $table->char('client_uuid', 36)->nullable()->unique();
                $table->unsignedBigInteger('cashier_id');
                $table->unsignedInteger('pos_device_id')->nullable();
                $table->string('type', 10);
                $table->dateTime('at');
                $table->dateTime('tapped_at')->nullable();
                $table->dateTime('received_at')->nullable();
                $table->unsignedInteger('delay_seconds')->nullable();
                $table->boolean('offline')->default(false);
                $table->decimal('lat', 10, 7)->nullable();
                $table->decimal('lng', 10, 7)->nullable();
                $table->unsignedInteger('accuracy')->nullable();
                $table->string('source', 10)->default('hp');
                $table->unsignedInteger('created_by')->nullable();
                $table->string('note', 255)->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['cashier_id', 'at']);
                $table->index('at');
            });
        }

        if (! Schema::hasTable('attendance_places')) {
            Schema::create('attendance_places', function (Blueprint $table) {
                $table->increments('id');
                $table->string('name', 100);
                $table->decimal('lat', 10, 7);
                $table->decimal('lng', 10, 7);
                $table->unsignedSmallInteger('radius')->default(150);
                $table->timestamps();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('attendance_places');
        Schema::dropIfExists('attendance_logs');
    }
};
