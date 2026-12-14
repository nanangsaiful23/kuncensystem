<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-toko tahap 4: transfer stok antar toko di database yang sama
 * (pengganti fitur "Transfer Barang" lama yang tidak pernah jalan).
 *
 * 1. stores.distributor_id: distributor yang mewakili toko ini di pembukuan
 *    toko lain. Transfer dicatat seperti kebiasaan lama (loading kredit dari
 *    distributor "Toko Kuncen"): toko penerima punya Utang Dagang ke
 *    distributor toko pengirim, toko pengirim mencatat transaksi internal
 *    2101 yang mengurangi utangnya ke distributor toko penerima.
 *    Kosong = dibuat otomatis saat transfer pertama ("Toko <nama>").
 *    Jadigrosir (code JG) otomatis memakai distributor "Toko Kuncen" bila ada.
 * 2. stock_transfers: satu baris per kiriman (dikirim -> diterima / batal).
 * 3. stock_transfer_details: barang, jumlah dikirim dan jumlah diterima.
 *
 * Aman dijalankan ulang. Sesudah 2026_12_16_000001.
 *
 * Jalankan: php artisan migrate --path=database/migrations/2026_12_17_000001_transfer_stok_antar_toko.php
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('stores', 'distributor_id')) {
            Schema::table('stores', function (Blueprint $table) {
                $table->unsignedBigInteger('distributor_id')->nullable()->after('receipt_footer');
            });
        }

        // Jadigrosir (code JG) = toko yang di data NTN tercatat sebagai distributor
        // "Toko Kuncen" (info user 15 Des 2026). Sambungkan supaya riwayat utang
        // dagang NTN <-> Toko Kuncen menyambung. Hanya kalau belum diatur.
        $jg = DB::table('stores')->where('code', 'JG')->whereNull('distributor_id')->value('id');
        if ($jg) {
            $kuncen = DB::table('distributors')->where('name', 'Toko Kuncen')
                ->when(Schema::hasColumn('distributors', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
                ->orderBy('id')->value('id');
            if ($kuncen) {
                DB::table('stores')->where('id', $jg)->update(['distributor_id' => $kuncen]);
            }
        }

        if (! Schema::hasTable('stock_transfers')) {
            Schema::create('stock_transfers', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('from_store_id');
                $table->unsignedInteger('to_store_id');
                // dikirim -> diterima, atau dikirim -> batal
                $table->string('status', 10)->default('dikirim');
                $table->date('sent_date');
                $table->dateTime('received_at')->nullable();
                // Transaksi keluar di toko asal (type 2101) dan loading masuk di toko tujuan.
                $table->unsignedBigInteger('transaction_id')->nullable();
                $table->unsignedBigInteger('good_loading_id')->nullable();
                $table->decimal('total_sent', 15, 2)->default(0);
                $table->decimal('total_received', 15, 2)->nullable();
                $table->string('note', 255)->nullable();
                $table->string('received_note', 255)->nullable();
                $table->string('sent_role', 20)->nullable();
                $table->unsignedBigInteger('sent_role_id')->nullable();
                $table->string('received_role', 20)->nullable();
                $table->unsignedBigInteger('received_role_id')->nullable();
                $table->timestamps();

                $table->index(['to_store_id', 'status']);
                $table->index(['from_store_id', 'status']);
                $table->index('transaction_id');
                $table->index('good_loading_id');
            });
        }

        if (! Schema::hasTable('stock_transfer_details')) {
            Schema::create('stock_transfer_details', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('stock_transfer_id');
                $table->unsignedBigInteger('good_unit_id');
                $table->decimal('quantity_sent', 12, 3);
                $table->decimal('quantity_received', 12, 3)->nullable();
                // Harga beli toko asal per satuan saat dikirim (nilai transfer).
                $table->decimal('buy_price', 12, 2)->default(0);
                $table->unsignedBigInteger('transaction_detail_id')->nullable();
                $table->unsignedBigInteger('good_loading_detail_id')->nullable();
                $table->timestamps();

                $table->index('stock_transfer_id');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('stock_transfer_details');
        Schema::dropIfExists('stock_transfers');

        if (Schema::hasColumn('stores', 'distributor_id')) {
            Schema::table('stores', function (Blueprint $table) {
                $table->dropColumn('distributor_id');
            });
        }
    }
};
