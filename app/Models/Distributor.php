<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class Distributor extends Model
{    
    use \App\Models\Concerns\SerializesDatesLegacy;

    use SoftDeletes;
    
    protected $fillable = [
        'name', 'location', 'total_aset', 'total_profit', 'total_rugi'
    ];

    protected $hidden = [
        'created_at', 'updated_at', 'deleted_at',
    ];

    /** Kolom ringkasan yang per toko (tabel distributor_totals, tahap 3e). */
    public const KOLOM_TOTAL = ['total_aset', 'total_profit', 'total_rugi'];

    private static ?bool $tabelTotal = null;

    public static function tabelTotalAda(): bool
    {
        return self::$tabelTotal ??= \Illuminate\Support\Facades\Schema::hasTable('distributor_totals');
    }

    /**
     * Distributor dengan total_aset / total_profit / total_rugi toko aktif (atau
     * $storeId) dari distributor_totals, dengan nama kolom lama supaya daftar dan
     * urutan (orderBy('total_aset')) tetap jalan. Belum dihitung = 0.
     */
    public function scopeDenganTotalToko($query, ?int $storeId = null)
    {
        if (! self::tabelTotalAda()) {
            return $query;
        }
        $storeId = (int) ($storeId ?? tokoAktif());

        return $query->leftJoin('distributor_totals as dt', function ($j) use ($storeId) {
            $j->on('dt.distributor_id', '=', 'distributors.id')->where('dt.store_id', '=', $storeId);
        })->select('distributors.id', 'distributors.name', 'distributors.location', 'distributors.created_at',
            'distributors.updated_at', 'distributors.deleted_at')
          ->addSelect(array_map(fn ($k) => DB::raw("COALESCE(dt.$k, 0) AS $k"), self::KOLOM_TOTAL));
    }

    /**
     * Hitung ulang aset (stok x harga beli), untung, dan rugi (penyusutan/stok
     * opname) semua distributor di toko aktif (atau $storeId) dan simpan ke
     * distributor_totals. Dulu langsung di kolom distributors; kolom itu tetap
     * diisi untuk toko 1 sampai tahap 3f. Dipanggil saat neraca disimpan.
     */
    public static function hitungTotalToko(?int $storeId = null): void
    {
        $storeId = (int) ($storeId ?? tokoAktif());
        $beli = GoodUnit::sqlHarga('buy_price', 'good_units', $storeId);

        $aset = "SELECT goods.last_distributor_id AS dist_id, SUM(COALESCE(gs.last_stock, 0) * $beli) AS total
            FROM goods
            LEFT JOIN good_units ON good_units.id = goods.base_unit_id
            LEFT JOIN good_stocks gs ON gs.good_id = goods.id AND gs.store_id = $storeId
            WHERE good_units.deleted_at IS NULL AND goods.deleted_at IS NULL
            GROUP BY goods.last_distributor_id";
        $penjualan = fn (string $nilai, string $jenis) => "SELECT goods.last_distributor_id AS dist_id, SUM($nilai) AS total
            FROM transaction_details
            JOIN transactions ON transactions.id = transaction_details.transaction_id
            JOIN good_units ON transaction_details.good_unit_id = good_units.id
            JOIN goods ON goods.id = good_units.good_id
            WHERE transaction_details.store_id = $storeId AND $jenis AND transactions.deleted_at IS NULL AND goods.deleted_at IS NULL
            GROUP BY goods.last_distributor_id";
        $untung = $penjualan('(transaction_details.selling_price - transaction_details.buy_price) * transaction_details.quantity', "transaction_details.type = 'normal'");
        $rugi = $penjualan('transaction_details.buy_price * transaction_details.quantity', "transaction_details.type IN ('5215', 'stock_opname')");

        if (self::tabelTotalAda()) {
            DB::statement("INSERT INTO distributor_totals (store_id, distributor_id, total_aset, total_profit, total_rugi, created_at, updated_at)
                SELECT $storeId, d.id, COALESCE(a.total, 0), COALESCE(u.total, 0), COALESCE(r.total, 0), NOW(), NOW()
                FROM distributors d
                LEFT JOIN ($aset) a ON a.dist_id = d.id
                LEFT JOIN ($untung) u ON u.dist_id = d.id
                LEFT JOIN ($rugi) r ON r.dist_id = d.id
                ON DUPLICATE KEY UPDATE total_aset = VALUES(total_aset), total_profit = VALUES(total_profit),
                    total_rugi = VALUES(total_rugi), updated_at = VALUES(updated_at)");
        }

        // Kolom lama di distributors = toko 1, selama belum dihapus (tahap 3f).
        if ($storeId === \App\Services\TokoAktif::BAWAAN && self::tabelTotalAda()) {
            DB::statement("UPDATE distributors d
                JOIN distributor_totals t ON t.distributor_id = d.id AND t.store_id = $storeId
                SET d.total_aset = t.total_aset, d.total_profit = t.total_profit, d.total_rugi = t.total_rugi");
        } elseif ($storeId === \App\Services\TokoAktif::BAWAAN) {
            DB::statement("UPDATE distributors d
                LEFT JOIN ($aset) a ON a.dist_id = d.id
                LEFT JOIN ($untung) u ON u.dist_id = d.id
                LEFT JOIN ($rugi) r ON r.dist_id = d.id
                SET d.total_aset = COALESCE(a.total, 0), d.total_profit = COALESCE(u.total, 0), d.total_rugi = COALESCE(r.total, 0)");
        }
    }


    public function totalHutangDagangInternal($pagination)
    {
        if($pagination == 'all')
            $journals = Journal::where('type', 'hutang dagang ' . $this->id)
                               ->orderBy('id', 'desc')
                               ->get();
        else
            $journals = Journal::where('type', 'hutang dagang ' . $this->id)
                               ->orderBy('id', 'desc')
                               ->paginate($pagination);

        return $journals;
    }

    public function totalHutangDagangLoading($pagination)
    {
        if($pagination == 'all')
            $good_loadings = GoodLoading::where('payment', '2101')
                                        ->where('distributor_id', $this->id)
                                        ->orderBy('id', 'desc')
                                        ->get();
        else
            $good_loadings = GoodLoading::where('payment', '2101')
                                        ->where('distributor_id', $this->id)
                                        ->orderBy('id', 'desc')
                                        ->paginate($pagination);

        return $good_loadings;
    }

    public function totalPiutangDagangInternal($pagination)
    {
        if($pagination == 'all')
            $journals = Journal::where('type', 'piutang dagang ' . $this->id)
                               ->get();
        else
            $journals = Journal::where('type', 'piutang dagang ' . $this->id)
                               ->paginate($pagination);

        return $journals;
    }

    public function totalPiutangDagangLoading($pagination)
    {
        if($pagination == 'all')
            $good_loadings = GoodLoading::where('payment', '1131')
                                        ->where('distributor_id', $this->id)
                                        ->orderBy('id', 'desc')
                                        ->get();
        else
            $good_loadings = GoodLoading::where('payment', '1131')
                                        ->where('distributor_id', $this->id)
                                        ->orderBy('id', 'desc')
                                        ->paginate($pagination);

        return $good_loadings;
    }

    public function loadings()
    {
        return GoodLoadingDetail::join('good_units', 'good_units.id', 'good_loading_details.good_unit_id')
                                ->join('good_loadings', 'good_loadings.id', 'good_loading_details.good_loading_id')
                                ->join('goods', 'goods.id', 'good_units.good_id')
                                ->select(DB::raw('SUM(good_loading_details.quantity) AS total'))
                                ->where('goods.last_distributor_id', $this->id)
                                ->where('good_loadings.deleted_at', null)
                                // ->where('good_units.deleted_at', null)
                                ->where('goods.deleted_at', null)
                                ->get();
    }
    
    public function transactions()
    {
        return TransactionDetail::join('good_units', 'good_units.id', 'transaction_details.good_unit_id')
                                ->join('transactions', 'transactions.id', 'transaction_details.transaction_id')
                                ->join('goods', 'goods.id', 'good_units.good_id')
                                ->select(DB::raw('SUM(transaction_details.quantity) AS total'))
                                ->where('goods.last_distributor_id', $this->id)
                                ->where('transaction_details.type', '!=', 'retur')
                                ->where('transactions.deleted_at', null)
                                // ->where('good_units.deleted_at', null)
                                ->where('goods.deleted_at', null)
                                ->get();
    }

    public function getAsset()
    {
          $goods = Good::join('good_units', 'good_units.id', 'goods.base_unit_id')
                       ->tap(fn ($q) => Good::joinStokToko($q))
                       ->selectRaw('SUM(' . Good::sqlStok() . ' * ' . \App\Models\GoodUnit::sqlHarga('buy_price') . ') as total')
                       ->where('last_distributor_id', $this->id)
                       ->get();

          return $goods[0]->total;
    }

    public function detailAssetFromGood($pagination)
    {
        $goods = Good::join('good_units', 'good_units.id', 'goods.base_unit_id')
                     ->tap(fn ($q) => Good::joinStokToko($q))
                     ->selectRaw('SUM(' . Good::sqlStok() . ' * ' . \App\Models\GoodUnit::sqlHarga('buy_price') . ') as total, goods.id, goods.name')
                     ->addSelect(Good::kolomStokToko())
                     ->where('last_distributor_id', $this->id)
                     ->groupBy('goods.id', 'goods.name', 'gs.last_loading', 'gs.last_transaction', 'gs.total_loading', 'gs.total_transaction', 'gs.last_stock')
                     ->orderBy('total', 'desc')
                     ->orderByRaw('gs.last_transaction desc')
                     ->orderByRaw('gs.last_loading desc')
                     ->paginate($pagination);

        return $goods;
    }

    public function detailAsset($pagination)
    {
          $perPage = 20;
          $currentPage = request('page', 1);

          $totalCount = Good::where('last_distributor_id', $this->id)->count();
          $beli = \App\Models\GoodUnit::sqlHarga('buy_price'); // harga beli toko aktif

          $basicQuery = DB::select("SELECT goods.id, goods.name, recap.total_loading, recap.total_transaction, SUM(recap.total_loading - recap.total_transaction) as total_real, recap.real_price, SUM((recap.total_loading - recap.total_transaction) * recap.real_price) as money_stock, last_loading.loading_date as loading_date, last_transaction.transaction_date as transaction_date
                                 FROM goods 
                                 LEFT JOIN (SELECT goods.id, good_loadings.loading_date as loading_date
                                      FROM good_loading_details
                                      JOIN good_loadings ON good_loadings.id = good_loading_details.good_loading_id
                                      JOIN good_units ON good_units.id = good_loading_details.good_unit_id
                                      JOIN goods ON goods.id = good_units.good_id
                                      WHERE good_loading_details.store_id = " . (int) tokoAktif() . " AND good_loading_details.deleted_at IS NULL AND good_loadings.deleted_at IS NULL AND goods.deleted_at IS NULL AND good_loadings.loading_date IS NOT NULL
                                      GROUP BY goods.id, good_loadings.loading_date
                                      ORDER BY good_loadings.id DESC
                                      LIMIT 1) as last_loading ON last_loading.id = goods.id
                                 LEFT JOIN (SELECT goods.id, transaction_details.created_at as transaction_date
                                      FROM transaction_details
                                      JOIN transactions ON transactions.id = transaction_details.transaction_id
                                      JOIN good_units ON good_units.id = transaction_details.good_unit_id
                                      RIGHT JOIN goods ON goods.id = good_units.good_id
                                      WHERE transaction_details.store_id = " . (int) tokoAktif() . " AND transaction_details.deleted_at IS NULL AND transactions.deleted_at IS NULL AND goods.deleted_at IS NULL AND transaction_details.type != 'retur'
                                      GROUP BY goods.id, transaction_details.created_at
                                      ORDER BY transaction_details.created_at DESC
                                      LIMIT 1) as last_transaction ON last_transaction.id = goods.id
                                 LEFT JOIN(SELECT goods.id, COALESCE(loading.total_loading, 0) as total_loading, COALESCE(transaction.total_transaction, 0) as total_transaction, price.real_price
                                     FROM goods
                                     LEFT JOIN (SELECT goods.id, coalesce(SUM(good_loading_details.real_quantity), 0) AS total_loading
                                      FROM good_loading_details
                                      JOIN good_loadings ON good_loadings.id = good_loading_details.good_loading_id
                                      JOIN good_units ON good_units.id = good_loading_details.good_unit_id
                                      JOIN goods ON goods.id = good_units.good_id
                                      WHERE good_loading_details.store_id = " . (int) tokoAktif() . " AND good_loading_details.deleted_at IS NULL AND good_loadings.deleted_at IS NULL AND goods.deleted_at IS NULL 
                                      GROUP BY goods.id) as loading ON loading.id = goods.id
                                     LEFT JOIN (SELECT goods.id, coalesce(SUM(transaction_details.real_quantity), 0) AS total_transaction
                                      FROM transaction_details
                                      JOIN transactions ON transactions.id = transaction_details.transaction_id
                                      JOIN good_units ON good_units.id = transaction_details.good_unit_id
                                      RIGHT JOIN goods ON goods.id = good_units.good_id
                                      WHERE transaction_details.store_id = " . (int) tokoAktif() . " AND transaction_details.deleted_at IS NULL AND transactions.deleted_at IS NULL AND goods.deleted_at IS NULL AND transaction_details.type != 'retur'
                                      GROUP BY goods.id) as transaction ON transaction.id = goods.id
                                     LEFT JOIN (SELECT goods.id, {$beli} AS buy_price, units.quantity, {$beli}/units.quantity as real_price
                                      FROM good_units
                                      RIGHT JOIN goods ON goods.id = good_units.good_id
                                      JOIN units ON units.id = good_units.unit_id
                                      WHERE good_units.deleted_at IS NULL
                                      GROUP BY goods.id, {$beli}, units.quantity) as price ON price.id = goods.id
                                     WHERE goods.last_distributor_id = " . $this->id . "
                                     GROUP BY goods.id, goods.name, total_loading, total_transaction, real_price) as recap ON recap.id = goods.id
                                 WHERE goods.last_distributor_id = " . $this->id . "
                                 GROUP BY goods.id, goods.name, recap.total_loading, recap.total_transaction, recap.real_price, last_loading.loading_date, last_transaction.transaction_date
                                 ORDER BY money_stock DESC
                                 LIMIT " . $perPage . " OFFSET " . $pagination);

          $results = $basicQuery;

          $paginator = new \Illuminate\Pagination\LengthAwarePaginator($results, $totalCount, $perPage, $currentPage, ['path' => url('/admin/distributor/' . $this->id . '/detail/aset')]);

          return $paginator;
    }

    public function detailAsset2()
    {
        $goods = Good::where('last_distributor_id', $this->id)->orderBy('');paginate(20);

        return $goods;
    }

    public function totalOutcome($pagination)
    {
        if($pagination == 'all')
            $journals = Journal::where('type', 'credit_payment')
                               ->where('name', 'like', 'Pembayaran hutang ' . $this->name . ' (ID ' . $this->id . ')%')
                               ->get();
        else
            $journals = Journal::where('type', 'credit_payment')
                               ->where('name', 'like', 'Pembayaran hutang ' . $this->name . ' (ID ' . $this->id . ')%')
                               ->paginate($pagination);

        return $journals;
    }

    public function titipUang($pagination)
    {
        if($pagination == 'all')
            $journals = Journal::where('type', 'cash_transaction')
                               ->where('name', 'like', 'Titipan Uang Pembayaran ' . $this->name . '%')
                               ->get();
        else
            $journals = Journal::where('type', 'cash_transaction')
                               ->where('name', 'like', 'Titipan Uang Pembayaran ' . $this->name . '%')
                               ->paginate($pagination);

        return $journals;
    }

    public function totalUntung($pagination)
    {
          $perPage = 20;
          $currentPage = request('page', 1);

        if($pagination == 'all')
            $paginator = TransactionDetail::join('good_units', 'good_units.id', 'transaction_details.good_unit_id')
                                    ->join('transactions', 'transactions.id', 'transaction_details.transaction_id')
                                    ->join('goods', 'goods.id', 'good_units.good_id')
                                    ->join('units', 'units.id', 'good_units.unit_id')
                                    ->select(DB::raw('SUM((transaction_details.selling_price - transaction_details.buy_price) * transaction_details.quantity) AS total'))
                                    ->where('goods.last_distributor_id', $this->id)
                                    ->where('transaction_details.type', 'normal')
                                    ->where('transactions.deleted_at', null)
                                    // ->where('good_units.deleted_at', null)
                                    ->where('goods.deleted_at', null)
                                    ->get();
        else
        {
            $results = DB::select("SELECT goods.id, goods.name, SUM(total_transaction.total) as total, SUM(total_transaction.qty) as quantity
                                 FROM goods 
                                 LEFT JOIN (SELECT goods.id, SUM((transaction_details.selling_price - transaction_details.buy_price) * transaction_details.quantity) AS total, transaction_details.quantity as qty
                                      FROM transaction_details
                                      JOIN transactions ON transactions.id = transaction_details.transaction_id
                                      JOIN good_units ON good_units.id = transaction_details.good_unit_id
                                      JOIN goods ON goods.id = good_units.good_id
                                      WHERE transaction_details.store_id = " . (int) tokoAktif() . " AND transactions.deleted_at IS NULL AND goods.last_distributor_id = " . $this->id . " AND transaction_details.type = 'normal' AND goods.deleted_at IS NULL
                                      GROUP BY goods.id, transaction_details.quantity, transaction_details.buy_price, transaction_details.selling_price) as total_transaction ON total_transaction.id = goods.id
                                 WHERE goods.id = total_transaction.id
                                 GROUP BY goods.id, goods.name
                                 ORDER BY total DESC
                                 LIMIT " . $perPage . " OFFSET " . (($currentPage - 1) * $perPage));

            $data = DB::select("SELECT goods.id, goods.name, SUM(total_transaction.total) as total, SUM(total_transaction.qty) as quantity
                                 FROM goods 
                                 LEFT JOIN (SELECT goods.id, SUM((transaction_details.selling_price - transaction_details.buy_price) * transaction_details.quantity) AS total, transaction_details.quantity as qty
                                      FROM transaction_details
                                      JOIN transactions ON transactions.id = transaction_details.transaction_id
                                      JOIN good_units ON good_units.id = transaction_details.good_unit_id
                                      JOIN goods ON goods.id = good_units.good_id
                                      WHERE transaction_details.store_id = " . (int) tokoAktif() . " AND transactions.deleted_at IS NULL AND goods.last_distributor_id = " . $this->id . " AND transaction_details.type = 'normal' AND goods.deleted_at IS NULL
                                      GROUP BY goods.id, transaction_details.quantity, transaction_details.buy_price, transaction_details.selling_price) as total_transaction ON total_transaction.id = goods.id
                                 WHERE goods.id = total_transaction.id
                                 GROUP BY goods.id, goods.name
                                 ORDER BY total DESC");

          $totalCount = sizeof($data);

          $paginator = new \Illuminate\Pagination\LengthAwarePaginator($results, $totalCount, $perPage, $currentPage, ['path' => url('/admin/distributor/' . $this->id . '/detail/untung')]);
      }

        return $paginator;
    }

    public function totalRugi($pagination)
    {
      $perPage = 20;
      $currentPage = request('page', 1);

      $data = TransactionDetail::join('good_units', 'good_units.id', 'transaction_details.good_unit_id')
                                    ->join('transactions', 'transactions.id', 'transaction_details.transaction_id')
                                    ->join('goods', 'goods.id', 'good_units.good_id')
                                    ->join('units', 'units.id', 'good_units.unit_id')
                                    ->select(DB::raw('SUM(transaction_details.buy_price * transaction_details.quantity) AS total'))
                                    ->whereRaw('goods.last_distributor_id = ' . $this->id . ' AND (transaction_details.type = "5215" OR transaction_details.type = "stock_opname") AND transactions.deleted_at is NULL AND goods.deleted_at is NULL')
                                    ->where('transactions.deleted_at', null)
                                    ->get();

        if($pagination == 'all')
            $paginator = $data;
        else
        {

            $results = DB::select("SELECT goods.id, goods.name, SUM(total_transaction.total) as total, SUM(total_transaction.qty) as quantity
                                 FROM goods 
                                 LEFT JOIN (SELECT goods.id, SUM(transaction_details.buy_price * transaction_details.quantity) AS total, transaction_details.quantity as qty
                                      FROM transaction_details
                                      JOIN transactions ON transactions.id = transaction_details.transaction_id
                                      JOIN good_units ON good_units.id = transaction_details.good_unit_id
                                      JOIN goods ON goods.id = good_units.good_id
                                      WHERE transaction_details.store_id = " . (int) tokoAktif() . " AND goods.last_distributor_id = " . $this->id . " AND (transaction_details.type = '5215' OR transaction_details.type = 'stock_opname') AND transactions.deleted_at is NULL AND goods.deleted_at is NULL
                                      GROUP BY goods.id, transaction_details.quantity, transaction_details.buy_price) as total_transaction ON total_transaction.id = goods.id
                                 WHERE goods.id = total_transaction.id
                                 GROUP BY goods.id, goods.name
                                 ORDER BY total DESC
                                 LIMIT " . $perPage . " OFFSET " . (($currentPage - 1) * $perPage));

            $data = DB::select("SELECT goods.id, goods.name, SUM(total_transaction.total) as total, SUM(total_transaction.qty) as quantity
                                 FROM goods 
                                 LEFT JOIN (SELECT goods.id, SUM(transaction_details.buy_price * transaction_details.quantity) AS total, transaction_details.quantity as qty
                                      FROM transaction_details
                                      JOIN transactions ON transactions.id = transaction_details.transaction_id
                                      JOIN good_units ON good_units.id = transaction_details.good_unit_id
                                      JOIN goods ON goods.id = good_units.good_id
                                      WHERE transaction_details.store_id = " . (int) tokoAktif() . " AND goods.last_distributor_id = " . $this->id . " AND (transaction_details.type = '5215' OR transaction_details.type = 'stock_opname') AND transactions.deleted_at is NULL AND goods.deleted_at is NULL
                                      GROUP BY goods.id, transaction_details.quantity, transaction_details.buy_price) as total_transaction ON total_transaction.id = goods.id
                                 WHERE goods.id = total_transaction.id
                                 GROUP BY goods.id, goods.name");

            $totalCount = sizeof($data);


          $paginator = new \Illuminate\Pagination\LengthAwarePaginator($results, $totalCount, $perPage, $currentPage, ['path' => url('/admin/distributor/' . $this->id . '/detail/untung')]);
            // $transaction = TransactionDetail::join('good_units', 'good_units.id', 'transaction_details.good_unit_id')
            //                         ->join('transactions', 'transactions.id', 'transaction_details.transaction_id')
            //                         ->join('goods', 'goods.id', 'good_units.good_id')
            //                         ->join('units', 'units.id', 'good_units.unit_id')
            //                         ->select(DB::raw('SUM(transaction_details.buy_price * transaction_details.quantity) AS total, transactions.id, transaction_details.type, transaction_details.created_at, goods.name, transaction_details.quantity, transaction_details.buy_price, transaction_details.selling_price, units.code'))
            //                         ->whereRaw('goods.last_distributor_id = ' . $this->id . ' AND (transaction_details.type = "5215" OR transaction_details.type = "stock_opname") AND transactions.deleted_at is NULL AND goods.deleted_at is NULL')
            //                         ->groupBy('transactions.id')
            //                         ->groupBy('transaction_details.type')
            //                         ->groupBy('transaction_details.created_at')
            //                         ->groupBy('goods.name')
            //                         ->groupBy('transaction_details.quantity')
            //                         ->groupBy('transaction_details.buy_price')
            //                         ->groupBy('transaction_details.selling_price')
            //                         ->groupBy('units.code')
            //                         ->orderBy('total', 'desc')
            //                         ->paginate($pagination);
        }

        return $paginator;
    }

    public function getLedgers($pagination)
    {
        $ledgers = DistributorLedger::where('distributor_id', $this->id)
                                    ->orderBy('created_at', 'DESC')->paginate($pagination);

        return $ledgers;
    }
}
