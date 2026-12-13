<?php

namespace App\Console\Commands;

use App\Models\FinancialReportRepository;
use App\Models\Good;
use App\Services\CekKecocokan;
use App\Services\StockService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Read-only check of sales, HPP and stock, day by day. It replaces comparing
 * the day's sales journal with the transactions by hand. Nothing is changed.
 *
 *   php artisan kuncen:audit                       last 30 days
 *   php artisan kuncen:audit --from=2026-11-01 --to=2026-11-09
 *   php artisan kuncen:audit --toko=2              hanya toko 2
 *
 * Multi-toko: tanpa --toko semua toko aktif dicek satu per satu (jurnal,
 * transaksi, dan stok good_stocks milik toko itu).
 */
class AuditJournals extends Command
{
    protected $signature = 'kuncen:audit {--from= : Tanggal awal (Y-m-d)} {--to= : Tanggal akhir (Y-m-d)} {--toko= : Hanya toko ini (id)}';

    protected $description = 'Cek jurnal penjualan, HPP, retur dan stok terhadap data transaksi (hanya membaca)';

    private array $problems = [];

    public function handle(): int
    {
        $to   = $this->option('to') ?: date('Y-m-d');
        $from = $this->option('from') ?: date('Y-m-d', strtotime($to . ' -29 days'));

        $toko = $this->option('toko')
            ? [(int) $this->option('toko')]
            : array_map('intval', DB::table('stores')->where('is_active', 1)->orderBy('id')->pluck('id')->all());

        foreach ($toko as $storeId) {
            $this->line('');
            $this->info('== Toko ' . (\App\Services\TokoAktif::toko($storeId)?->name ?? $storeId) . " (id $storeId)");
            $this->problems = [];
            \App\Services\TokoAktif::pakai($storeId, fn () => $this->auditToko($from, $to));
        }

        return self::SUCCESS;
    }

    private function auditToko(string $from, string $to): void
    {
        // Same rules as the daily check after Tutup Kasir (App\Services\CekKecocokan).
        foreach (CekKecocokan::selisihJurnal($from, $to) as $r) {
            $this->add($r['tanggal'], $r['cek'], $r['seharusnya'] ?? '-', $r['aktual'], $r['keterangan']);
        }

        if ($this->problems) {
            $this->table(['Tanggal', 'Cek', 'Seharusnya', 'Di jurnal / data', 'Keterangan'], $this->problems);
        } else {
            $this->info("Tidak ada selisih penjualan/HPP/retur antara $from dan $to.");
        }

        $this->checkClosedYears();
        $this->checkStock();
        $this->checkInventory();
    }

    private function add($date, $check, $expected, $actual, $note = ''): void
    {
        $fmt = fn ($v) => is_numeric($v) ? number_format((float) $v, 0, ',', '.') : $v;
        $this->problems[] = [$date, $check, $fmt($expected), $fmt($actual), $note];
    }

    /** A closed year changed afterwards (super admin): its closing must be done again. */
    private function checkClosedYears(): void
    {
        foreach (DB::table('journals')->whereNull('deleted_at')->where('store_id', tokoAktif())->where('type', 'closing')->distinct()->pluck('type_id') as $year) {
            $left = array_sum(array_map(fn ($a) => -$a->debit_minus_credit, \App\Services\YearClosing::profitLossBalances("$year-12-31")));
            if (abs($left) >= 1) {
                $this->warn("Tahun $year berubah setelah tutup buku (laba rugi tersisa " . number_format($left, 0, ',', '.')
                    . "). Jalankan: php artisan kuncen:close-year $year --toko=" . tokoAktif());
            }
        }
    }

    private function checkStock(): void
    {
        $bad = 0;
        $toko = tokoAktif();
        Good::query()->chunkById(500, function ($goods) use (&$bad, $toko) {
            // Stok tercatat = good_stocks toko ini (belum ada baris = 0).
            $ids = $goods->pluck('id')->all();
            $counters = StockService::countersMany($ids, $toko);
            $tercatat = DB::table('good_stocks')->where('store_id', $toko)->whereIn('good_id', $ids)->pluck('last_stock', 'good_id');
            foreach ($goods as $good) {
                if (round((float) ($tercatat[$good->id] ?? 0), 2) != $counters[$good->id]['last_stock']) {
                    $bad++;
                }
            }
        });

        $bad
            ? $this->warn("$bad barang: stok tercatat berbeda dengan riwayat. Jalankan: php artisan stock:sync --toko=$toko --dry-run")
            : $this->info('Stok semua barang sama dengan riwayat loading/transaksi.');
    }

    private function checkInventory(): void
    {
        $repo   = new FinancialReportRepository();
        $total  = $repo->getInventoryAssetTotal();
        $fisik  = $total['total_nilai_persediaan'];
        $jurnal = $repo->getAccountBalanceByCode('1141');

        $this->line(sprintf('Nilai persediaan fisik: %s (rak %s + kotak retur %s) | jurnal 1141: %s | selisih: %s',
            number_format($fisik, 0, ',', '.'), number_format($total['nilai_rak'], 0, ',', '.'),
            number_format($total['nilai_kotak_retur'], 0, ',', '.'), number_format($jurnal, 0, ',', '.'),
            number_format($fisik - $jurnal, 0, ',', '.')));
    }
}
