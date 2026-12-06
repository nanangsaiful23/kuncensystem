<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pegawai & menu per perangkat (persiapan absensi pegawai).
 *
 * - cashiers    : + jenis ('kasir' / 'non_kasir'). Akun lama otomatis 'kasir'.
 *                 email & password boleh kosong: pegawai non-kasir tidak login.
 * - pos_devices : + menus (daftar menu yang tampil di HP, dipisah koma; perangkat lama
 *                 otomatis 'kasir'), + cashier_id (pegawai pemilik HP pribadi).
 *
 * Jalankan:
 *   php artisan migrate --path=database/migrations/2026_12_06_000003_add_pegawai_and_device_menus.php
 * (pengganti tanpa artisan: docs/sql/2026-12-06-pegawai-dan-menu-perangkat.sql, atau cukup
 *  buka halaman Pengaturan > Pegawai / Kasir HP sebagai superadmin: kolom dibuat otomatis)
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('cashiers', 'jenis')) {
            Schema::table('cashiers', function (Blueprint $table) {
                $table->string('jenis', 20)->default('kasir')->after('name');
                $table->string('email')->nullable()->change();
                $table->string('password')->nullable()->change();
            });
        }

        if (Schema::hasTable('pos_devices') && ! Schema::hasColumn('pos_devices', 'menus')) {
            Schema::table('pos_devices', function (Blueprint $table) {
                $table->string('menus', 100)->default('kasir')->after('is_active');
                $table->unsignedBigInteger('cashier_id')->nullable()->after('menus');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('pos_devices', 'menus')) {
            Schema::table('pos_devices', function (Blueprint $table) {
                $table->dropColumn(['menus', 'cashier_id']);
            });
        }
        if (Schema::hasColumn('cashiers', 'jenis')) {
            Schema::table('cashiers', function (Blueprint $table) {
                $table->dropColumn('jenis');
            });
        }
    }
};
