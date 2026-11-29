<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Voucher tahap 1.
 *
 * vouchers.quota          : teks -> INT. NULL = tanpa batas.
 * vouchers.nominal        : teks -> DECIMAL (rupiah, atau persen untuk tipe "discount").
 * vouchers.min_purchase   : minimal belanja (setelah potongan) supaya voucher bisa dipakai.
 * vouchers.max_discount   : batas potongan rupiah untuk voucher persen.
 * vouchers.max_per_member : berapa kali satu member boleh memakai voucher ini.
 *                           Diisi = voucher hanya untuk transaksi ber-member.
 * transactions.voucher    : index, untuk menghitung pemakaian voucher.
 *
 * Aman dijalankan ulang.
 *
 * Jalankan:
 *   php artisan migrate --path=database/migrations/2026_11_29_000002_add_voucher_rules.php
 * (pengganti tanpa artisan: docs/sql/2026-11-29-voucher-tahap1.sql)
 */
return new class extends Migration
{
    public function up()
    {
        DB::statement("UPDATE `vouchers` SET `quota` = NULL WHERE `quota` IS NOT NULL AND TRIM(`quota`) NOT REGEXP '^[0-9]+([.][0-9]+)?$'");
        DB::statement('UPDATE `vouchers` SET `quota` = ROUND(TRIM(`quota`)) WHERE `quota` IS NOT NULL');
        DB::statement("UPDATE `vouchers` SET `nominal` = NULL WHERE `nominal` IS NOT NULL AND TRIM(`nominal`) NOT REGEXP '^[0-9]+([.][0-9]+)?$'");
        DB::statement('UPDATE `vouchers` SET `nominal` = TRIM(`nominal`) WHERE `nominal` IS NOT NULL');
        DB::statement('ALTER TABLE `vouchers` MODIFY `quota` INT UNSIGNED NULL DEFAULT NULL, MODIFY `nominal` DECIMAL(14,2) NULL DEFAULT NULL');

        $add = [];
        if (! Schema::hasColumn('vouchers', 'min_purchase')) {
            $add[] = 'ADD COLUMN `min_purchase` DECIMAL(14,2) NULL DEFAULT NULL AFTER `nominal`';
        }
        if (! Schema::hasColumn('vouchers', 'max_discount')) {
            // min_purchase sudah ada, atau ditambahkan lebih dulu di perintah yang sama
            $add[] = 'ADD COLUMN `max_discount` DECIMAL(14,2) NULL DEFAULT NULL AFTER `min_purchase`';
        }
        if (! Schema::hasColumn('vouchers', 'max_per_member')) {
            $add[] = 'ADD COLUMN `max_per_member` INT UNSIGNED NULL DEFAULT NULL AFTER `quota`';
        }
        if ($add) {
            DB::statement('ALTER TABLE `vouchers` ' . implode(', ', $add));
        }

        if (! DB::select("SHOW INDEX FROM `transactions` WHERE Key_name = 'idx_trx_voucher'")) {
            DB::statement('ALTER TABLE `transactions` ADD INDEX `idx_trx_voucher` (`voucher`(40))');
        }
    }

    public function down()
    {
        if (DB::select("SHOW INDEX FROM `transactions` WHERE Key_name = 'idx_trx_voucher'")) {
            DB::statement('ALTER TABLE `transactions` DROP INDEX `idx_trx_voucher`');
        }

        foreach (['min_purchase', 'max_discount', 'max_per_member'] as $column) {
            if (Schema::hasColumn('vouchers', $column)) {
                DB::statement("ALTER TABLE `vouchers` DROP COLUMN `$column`");
            }
        }
    }
};
