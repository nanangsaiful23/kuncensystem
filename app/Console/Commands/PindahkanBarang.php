<?php

namespace App\Console\Commands;

use App\Services\PemindahanBarang;
use App\Services\StockOpnameService;
use Illuminate\Console\Command;

/**
 * Pemindahan stok toko lama ke toko tujuan (sama dengan Pengaturan > Pemindahan Toko):
 *
 *   php artisan pemindahan:barang 2             jalankan, lalu tampilkan laporan pemeriksaan
 *   php artisan pemindahan:barang 2 --periksa   laporan pemeriksaan saja
 *   php artisan pemindahan:barang 2 --hapus     hapus pemindahan (loading, jurnal, log)
 */
class PindahkanBarang extends Command
{
    protected $signature = 'pemindahan:barang {toko : id toko tujuan} {--periksa : hanya laporan pemeriksaan} {--hapus : hapus pemindahan} {--yes : tanpa pertanyaan}';

    protected $description = 'Tulis stok awal toko tujuan dari hasil Pencocokan Barang (satu loading), hapus, atau periksa';

    public function handle(): int
    {
        $toko = (int) $this->argument('toko');

        if ($this->option('hapus')) {
            if (! $this->option('yes') && ! $this->confirm("Hapus pemindahan toko $toko beserta loading, jurnal, dan log-nya?")) {
                return self::FAILURE;
            }
            $h = PemindahanBarang::hapus($toko, 'artisan', null);
            $this->info("Pemindahan #{$h['id']} dihapus: loading ID {$h['loading']} ({$h['detail']} baris), {$h['log']} baris log.");

            return self::SUCCESS;
        }

        if (! $this->option('periksa')) {
            foreach (PemindahanBarang::peringatan($toko) as $w) {
                $this->warn('! ' . $w);
            }
            if (! $this->option('yes') && ! $this->confirm("Jalankan pemindahan stok ke toko $toko?")) {
                return self::FAILURE;
            }
            $p = PemindahanBarang::jalankan($toko, 'artisan', null);
            $this->info("Pemindahan #{$p->id} ({$p->detik} detik): {$p->jumlah_ditulis} barang ditulis ke loading ID {$p->good_loading_id}, "
                . "{$p->jumlah_dilewati} dilewati, nilai " . StockOpnameService::rupiah((float) $p->nilai) . '.');
        }

        $hasil = PemindahanBarang::periksa($toko);
        $merah = 0;
        foreach ($hasil['cek'] as $c) {
            $tanda = $c['ok'] === true ? 'COCOK  ' : ($c['ok'] === false ? 'SELISIH' : 'INFO   ');
            $merah += $c['ok'] === false ? 1 : 0;
            $this->line("[$tanda] {$c['judul']}: {$c['rincian']}");
        }
        foreach (array_slice($hasil['selisih'], 0, 20) as $s) {
            $this->line("  selisih barang #{$s['good_id']} ({$s['jenis']}): seharusnya {$s['log']}, tercatat " . ($s['nyata'] ?? '-'));
        }
        $merah ? $this->error("$merah pemeriksaan SELISIH.") : $this->info('Tidak ada selisih.');

        return $merah ? self::FAILURE : self::SUCCESS;
    }
}
