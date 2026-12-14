<?php

namespace App\Console\Commands;

use App\Services\PencocokanBarang;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Cocokkan barang berstok di database toko lama (koneksi `jadigrosir`) dengan
 * daftar barang NTN, untuk toko tujuan {toko}. Sama dengan tombol di
 * Pengaturan > Pencocokan Barang. Tidak mengubah barang, stok, atau harga.
 *
 *   php artisan pencocokan:barang 2
 *   php artisan pencocokan:barang 2 --ulang   (buang keputusan setuju/tolak sebelumnya)
 */
class CocokkanBarang extends Command
{
    protected $signature = 'pencocokan:barang {toko : id toko tujuan (Jadigrosir = 2)} {--ulang : buang keputusan admin sebelumnya}';

    protected $description = 'Cocokkan barang toko lama (Jadigrosir) dengan barang NTN; hasilnya di Pengaturan > Pencocokan Barang';

    public function handle(): int
    {
        if (! PencocokanBarang::tabelAda()) {
            $this->error('Tabel pencocokan_barang belum ada. Jalankan migrasi 2026_12_18_000001_pencocokan_barang.php.');

            return self::FAILURE;
        }

        $mulai = microtime(true);
        try {
            $hasil = PencocokanBarang::jalankan((int) $this->argument('toko'), (bool) $this->option('ulang'));
        } catch (ValidationException $e) {
            $this->error(collect($e->errors())->flatten()->first());

            return self::FAILURE;
        }

        $r = PencocokanBarang::ringkasan((int) $this->argument('toko'));
        $this->info(sprintf('%d barang berstok dicocokkan dalam %.1f detik. Keputusan admin dipertahankan: %d, tidak berlaku lagi: %d.',
            $hasil['jumlah'], microtime(true) - $mulai, $hasil['dipertahankan'], $hasil['dibuang']));
        $this->table(['Status', 'Barang', 'Nilai stok lama'], collect($r['status'])->map(fn ($v, $k) => [
            $k, $v['jumlah'], number_format($v['nilai'], 0, ',', '.'),
        ])->values()->all());
        $this->line(sprintf('Otomatis lewat barcode: %d, lewat nama: %d.', $r['otomatis_cara']['barcode'] ?? 0, $r['otomatis_cara']['nama'] ?? 0));
        $this->line(sprintf('Terbawa: %d barang (Rp %s). Tidak terbawa: %d barang (Rp %s).',
            $r['terbawa']['jumlah'], number_format($r['terbawa']['nilai'], 0, ',', '.'),
            $r['tidak_terbawa']['jumlah'], number_format($r['tidak_terbawa']['nilai'], 0, ',', '.')));

        return self::SUCCESS;
    }
}
