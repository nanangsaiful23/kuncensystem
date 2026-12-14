<?php

namespace App\Console\Commands;

use App\Services\HargaToko;
use Illuminate\Console\Command;

/**
 * Salin harga NTN (toko 1) ke satu toko, untuk satuan yang belum punya harga
 * di toko itu (sama dengan tombol di Pengaturan > Harga Toko). Aman diulang:
 * harga yang sudah ada tidak ditimpa.
 *
 *   php artisan harga:salin-toko 2
 */
class SalinHargaToko extends Command
{
    protected $signature = 'harga:salin-toko {toko : id toko tujuan (bukan 1)}';

    protected $description = 'Isi harga per toko (good_unit_prices) dari harga toko 1 untuk satuan yang belum punya harga di toko itu';

    public function handle(): int
    {
        $toko = (int) $this->argument('toko');
        if ($toko === \App\Services\TokoAktif::BAWAAN) {
            $this->error('Toko 1 adalah sumber harga.');

            return self::FAILURE;
        }

        $hasil = HargaToko::salinDariToko1($toko);
        $this->info("Harga {$hasil['disalin']} satuan disalin dari toko 1. Harga yang sudah ada tidak diubah.");

        return self::SUCCESS;
    }
}
