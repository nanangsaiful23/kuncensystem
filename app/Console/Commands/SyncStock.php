<?php

namespace App\Console\Commands;

use App\Models\Good;
use App\Services\StockService;
use App\Services\TokoAktif;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Recalculate the stock cache (good_stocks per toko; for toko 1 also
 * goods.total_loading / total_transaction / last_stock) from the loading and
 * transaction history (the same numbers getStock() shows).
 *
 *   php artisan stock:sync --dry-run   show what would change
 *   php artisan stock:sync             write it (semua toko aktif)
 *   php artisan stock:sync --toko=2    hanya toko 2
 *
 * Barang yang belum punya baris good_stocks di toko itu dianggap stok 0;
 * kalau riwayatnya juga 0, barisnya tidak dibuat (lihat stock:isi-toko).
 */
class SyncStock extends Command
{
    protected $signature = 'stock:sync {--dry-run : Only list the differences} {--good=* : Only these good IDs} {--toko= : Hanya toko ini (id)}';

    protected $description = 'Samakan stok tercatat (good_stocks, goods untuk toko 1) dengan riwayat loading/transaksi';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $toko = $this->option('toko')
            ? [(int) $this->option('toko')]
            : array_map('intval', DB::table('stores')->where('is_active', 1)->orderBy('id')->pluck('id')->all());

        foreach ($toko as $storeId) {
            $this->syncToko($storeId, $dry);
        }

        return self::SUCCESS;
    }

    private function syncToko(int $storeId, bool $dry): void
    {
        $query = Good::query()->orderBy('id');
        if ($ids = $this->option('good')) {
            $query->whereIn('id', $ids);
        }

        $rows = [];
        $checked = 0;

        $query->chunkById(500, function ($goods) use ($dry, $storeId, &$rows, &$checked) {
            $ids = $goods->pluck('id')->all();
            $hitung = StockService::countersMany($ids, $storeId);
            $cache = DB::table('good_stocks')->where('store_id', $storeId)->whereIn('good_id', $ids)->get()->keyBy('good_id');

            foreach ($goods as $good) {
                $checked++;
                $new = $hitung[$good->id];
                $row = $cache[$good->id] ?? null;
                $lama = fn (string $k) => $row ? round((float) $row->$k, 2) : 0.0;

                $sama = $lama('last_stock') == $new['last_stock']
                    && $lama('total_loading') == $new['total_loading']
                    && $lama('total_transaction') == $new['total_transaction'];
                // Toko 1: kolom lama di goods juga harus sama.
                if ($sama && $storeId === TokoAktif::BAWAAN) {
                    $sama = round((float) $good->getAttributes()['last_stock'], 2) == $new['last_stock']
                        && round((float) $good->getAttributes()['total_loading'], 2) == $new['total_loading']
                        && round((float) $good->getAttributes()['total_transaction'], 2) == $new['total_transaction'];
                }
                if ($sama) {
                    continue;
                }

                $rows[] = [$good->id, mb_strimwidth($good->name, 0, 40, '…'), $lama('last_stock'), $new['last_stock'], round($new['last_stock'] - $lama('last_stock'), 2)];

                if (! $dry) {
                    StockService::sync($good->id, null, $storeId);
                }
            }
        });

        $this->line('');
        $this->info('== Toko ' . (TokoAktif::toko($storeId)?->name ?? $storeId) . " (id $storeId)");
        if ($rows) {
            $this->table(['ID', 'Barang', 'stok tercatat', 'dari riwayat', 'selisih'], $rows);
        }

        $this->info(sprintf('%d barang dicek, %d berbeda%s.', $checked, count($rows), $dry ? ' (dry-run, belum diubah)' : ', sudah disamakan'));
    }
}
