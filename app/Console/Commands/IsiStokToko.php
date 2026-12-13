<?php

namespace App\Console\Commands;

use App\Services\StokToko;
use Illuminate\Console\Command;

/**
 * Isi awal good_stocks satu toko (sama dengan tombol di Pengaturan > Stok Toko):
 *
 *   php artisan stock:isi-toko 2
 */
class IsiStokToko extends Command
{
    protected $signature = 'stock:isi-toko {toko : id toko}';

    protected $description = 'Buat baris stok (good_stocks) untuk semua barang di satu toko dan samakan dengan riwayatnya';

    public function handle(): int
    {
        $hasil = StokToko::isiAwal((int) $this->argument('toko'));
        $this->info("{$hasil['dibuat']} baris stok dibuat, {$hasil['disamakan']} barang disamakan dengan riwayat.");

        return self::SUCCESS;
    }
}
