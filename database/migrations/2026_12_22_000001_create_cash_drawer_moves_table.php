<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pindah laci (Tutup Kasir di Resume Transaksi Total, khusus superadmin).
 * Laci = akun kasir, jadi kalau kasir berganti, sisa uang laci kemarin masih
 * tercatat di kasir sebelumnya. Satu baris = pada tanggal move_date, laci
 * from_key (mis. "cashier:3") dihitung bersama laci to_key (mis. "cashier:7"):
 * sisa kemarin dan uang masuk/keluar hari itu digabung ke laci tujuan.
 *
 * Aman dijalankan ulang. Dibuat otomatis saat halaman Resume Transaksi Total dibuka.
 *
 * Jalankan: php artisan migrate --path=database/migrations/2026_12_22_000001_create_cash_drawer_moves_table.php
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('cash_drawer_moves')) {
            Schema::create('cash_drawer_moves', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('store_id')->default(1);
                $table->date('move_date');
                $table->string('from_key', 100);
                $table->string('to_key', 100);
                $table->unsignedBigInteger('created_by_id')->nullable();
                $table->timestamps();
                $table->unique(['store_id', 'move_date', 'from_key'], 'cash_drawer_moves_unik');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('cash_drawer_moves');
    }
};
