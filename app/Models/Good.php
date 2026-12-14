<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

use App\Models\GoodLoadingDetail;
use App\Models\GoodUnit;

class Good extends Model
{    
    use \App\Models\Concerns\SerializesDatesLegacy;

    use SoftDeletes;

    /**
     * Satuan dasar yang sudah diambil lebih dulu (mis. oleh pencarian barang
     * yang memuat banyak barang sekaligus), supaya base_unit() tidak query
     * ulang. Properti PHP biasa: tidak disimpan ke tabel dan tidak ikut JSON.
     */
    public $prefetchedBaseUnit = null;

    protected $fillable = [
        'category_id', 'type_id', 'brand_id', 'code', 'name', 'last_distributor_id', 'base_unit_id', 'is_discontinued', 'discontinued_at', 'discontinued_reason', 'discontinued_by',
    ];

    protected $hidden = [
        'created_at', 'updated_at', 'deleted_at', 'stok_toko', 'stok_toko_id',
    ];


    /**
     * Kolom stok per toko, hanya di good_stocks (kolom lama di goods dihapus
     * di tahap 3f). Di model Good nama ini tetap bisa dibaca lewat accessor
     * (stok toko aktif), tetapi tidak disimpan ke goods.
     */
    public const KOLOM_STOK = ['total_loading', 'total_transaction', 'last_stock', 'last_loading', 'last_transaction'];

    /** Kolom obral per toko, hanya di good_stocks (kolom lama di goods dihapus di tahap 3f). */
    public const KOLOM_OBRAL = ['is_clearance', 'clearance_at', 'clearance_reason', 'clearance_by', 'clearance_stock'];

    /** Baris good_stocks barang ini di toko aktif. */
    public function stokToko()
    {
        return $this->hasOne(GoodStock::class, 'good_id')->where('store_id', tokoAktif());
    }

    /**
     * leftJoin good_stocks toko aktif (atau $storeId) sebagai $alias. Pakai
     * "$alias.last_stock" (COALESCE ke 0) untuk filter/urut stok per toko, dan
     * kolomStokToko() untuk mengambil kolomnya.
     */
    public static function joinStokToko($query, ?int $storeId = null, string $alias = 'gs', string $goods = 'goods')
    {
        $storeId ??= tokoAktif();

        return $query->leftJoin("good_stocks as $alias", function ($j) use ($alias, $storeId, $goods) {
            $j->on("$alias.good_id", '=', "$goods.id")->where("$alias.store_id", '=', $storeId);
        });
    }

    /**
     * Kolom stok dari join joinStokToko(), dengan nama kolom lama (last_stock,
     * total_loading, ...) supaya tampilan lama tetap jalan. Ditambah penanda
     * stok_toko_id: accessor tahu nilainya sudah milik toko itu.
     *
     * @return list<\Illuminate\Contracts\Database\Query\Expression>
     */
    public static function kolomStokToko(?int $storeId = null, string $alias = 'gs'): array
    {
        $storeId = (int) ($storeId ?? tokoAktif());

        return [
            \Illuminate\Support\Facades\DB::raw("COALESCE($alias.total_loading, 0) AS total_loading"),
            \Illuminate\Support\Facades\DB::raw("COALESCE($alias.total_transaction, 0) AS total_transaction"),
            \Illuminate\Support\Facades\DB::raw("COALESCE($alias.last_stock, 0) AS last_stock"),
            \Illuminate\Support\Facades\DB::raw("$alias.last_loading AS last_loading"),
            \Illuminate\Support\Facades\DB::raw("$alias.last_transaction AS last_transaction"),
            \Illuminate\Support\Facades\DB::raw("$storeId AS stok_toko_id"),
        ];
    }

    /**
     * Good::denganStokToko(): goods.* dengan kolom stok (last_stock, ...)
     * milik toko aktif dari good_stocks (alias gs). Kolom yang dipilih
     * sesudahnya (addSelect) tetap bisa ditambah.
     */
    public function scopeDenganStokToko($query, ?int $storeId = null)
    {
        self::joinStokToko($query, $storeId);

        return $query->select('goods.*')->addSelect(self::kolomStokToko($storeId));
    }

    /** orderBy yang memahami kolom stok (urut stok/tanggal per toko lewat join gs). */
    public static function urutkan($query, string $kolom, string $arah = 'asc', string $alias = 'gs')
    {
        $polos = str_starts_with($kolom, 'goods.') ? substr($kolom, 6) : $kolom;
        if (in_array($polos, self::KOLOM_STOK, true)) {
            return $query->orderByRaw(self::sqlStok($alias, $polos) . ' ' . (strtolower($arah) === 'desc' ? 'desc' : 'asc'));
        }

        return $query->orderBy($kolom, $arah);
    }

    /** Ekspresi SQL stok toko dari join joinStokToko(), mis. untuk where/orderBy/SUM. */
    public static function sqlStok(string $alias = 'gs', string $kolom = 'last_stock'): string
    {
        return in_array($kolom, ['last_loading', 'last_transaction'], true) ? "$alias.$kolom" : "COALESCE($alias.$kolom, 0)";
    }

    /**
     * Nilai kolom stok untuk toko aktif, dari good_stocks (semua toko,
     * termasuk toko 1 sejak tahap 3f). Nilai dari join untuk toko itu
     * (kolomStokToko(), penanda stok_toko_id) dipakai langsung; nilai yang
     * baru diisi kode (kode lama memakai kolom ini untuk teks tampilan) juga.
     * Selain itu baris good_stocks dibaca lewat relasi stokToko (1 query per
     * barang): untuk daftar pakai denganStokToko() / kolomStokToko().
     */
    private function nilaiStokToko(string $kolom, $value)
    {
        $toko = tokoAktif();
        if ($this->isDirty($kolom)) {
            return $value;
        }
        if (array_key_exists('stok_toko_id', $this->attributes) && (int) $this->attributes['stok_toko_id'] === $toko) {
            return $value;
        }

        $row = $this->relationLoaded('stokToko') && $this->getRelation('stokToko')?->store_id !== $toko
            ? $this->stokToko()->first()
            : $this->stokToko;

        if ($row === null) {
            return in_array($kolom, ['last_loading', 'last_transaction'], true) ? null : 0;
        }

        return $row->getAttribute($kolom);
    }

    public function getLastStockAttribute($value)
    {
        return $this->nilaiStokToko('last_stock', $value);
    }

    public function getTotalLoadingAttribute($value)
    {
        return $this->nilaiStokToko('total_loading', $value);
    }

    public function getTotalTransactionAttribute($value)
    {
        return $this->nilaiStokToko('total_transaction', $value);
    }

    public function getLastLoadingAttribute($value)
    {
        return $this->nilaiStokToko('last_loading', $value);
    }

    public function getLastTransactionAttribute($value)
    {
        return $this->nilaiStokToko('last_transaction', $value);
    }

    protected static function booted(): void
    {
        // Stok & obral hanya di good_stocks (tahap 3f): nilai yang diisi kode
        // ke nama kolom lama (mis. teks tampilan) tidak ikut disimpan, supaya
        // save() tidak gagal karena kolomnya sudah tidak ada di goods.
        static::saving(function (self $good) {
            foreach ([...self::KOLOM_STOK, ...self::KOLOM_OBRAL] as $kolom) {
                if (array_key_exists($kolom, $good->attributes) && $good->isDirty($kolom)) {
                    unset($good->attributes[$kolom]);
                }
            }
        });

        // Stok dihitung dalam satuan dasar: kalau satuan dasar berubah, hitung
        // ulang good_stocks semua toko sesudah commit (lihat StockService).
        static::saved(function (self $good) {
            if ($good->wasChanged('base_unit_id')) {
                \App\Services\StockService::queueSemuaToko($good->id);
            }
        });
    }

    /**
     * Nama barang untuk ditampilkan: "Jenis nama", mis. jenis "Buku" + nama
     * "tulis sidu 58" → "Buku tulis sidu 58". Jenis tidak diulang kalau nama
     * sudah diawali jenisnya ("Pasta gigi Ciptadent"). Pakai ini (atau
     * getFullName / helper formatGoodName) di semua tampilan supaya seragam.
     */
    public static function formatName($type, $name): string
    {
        $name = trim((string) $name);
        $type = trim((string) $type);

        if ($type === '' || $type === '-' || self::startsWithType($name, $type))
            return ucfirst($name);

        return ucfirst(trim(strtolower($type) . ' ' . $name));
    }

    /**
     * Kebalikan formatName: buang jenis di AWAL nama lengkap yang diketik di
     * form (mis. nama di tabel loading) sebelum disimpan ke goods.name.
     * Hanya awalan yang dibuang; kata jenis di tengah nama tetap utuh.
     */
    public static function nameWithoutType($type, $fullName): string
    {
        $fullName = (string) $fullName;
        $type     = trim((string) $type);

        if ($type === '' || $type === '-')
            return $fullName;

        $name = ltrim(lcfirst($fullName));
        // Hanya "Jenis<spasi>sisa": "Kemoceng/norgren" tetap utuh, dan nama
        // yang isinya cuma jenisnya (mis. "Ember") jangan sampai jadi kosong.
        if (self::startsWithType($name, $type) && ctype_space(substr($name, strlen($type), 1))) {
            $rest = ltrim(substr($name, strlen($type)));
            if ($rest !== '')
                $name = $rest;
        }

        return $name;
    }

    /** true bila $name diawali kata $type (tidak peka huruf besar/kecil, harus utuh satu kata). */
    private static function startsWithType(string $name, string $type): bool
    {
        if ($type === '' || strncasecmp($name, $type, strlen($type)) !== 0)
            return false;

        $next = substr($name, strlen($type), 1);

        return $next === '' || ! ctype_alnum($next);
    }

    public function getFullName()
    {
        return self::formatName($this->type_id ? optional($this->type)->name : null, $this->name);
    }

    /**
     * Untuk hasil query mentah (DB::select / join / paginator) yang hanya
     * membawa goods.id + goods.name: ganti kolom nama tiap baris dengan nama
     * lengkap. Jenisnya diambil sekali untuk semua baris, bukan per baris.
     */
    public static function applyFullNames($rows, string $idKey = 'id', string $nameKey = 'name')
    {
        $list = $rows instanceof \Illuminate\Pagination\AbstractPaginator ? $rows->getCollection() : collect($rows);

        $ids = $list->pluck($idKey)->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)->unique()->values()->all();
        if (empty($ids))
            return $rows;

        $types = \Illuminate\Support\Facades\DB::table('goods')
            ->join('types', 'types.id', 'goods.type_id')
            ->whereIntegerInRaw('goods.id', $ids)
            ->pluck('types.name', 'goods.id');

        foreach ($list as $row) {
            if (! is_object($row))
                continue;
            $id = $row->{$idKey} ?? null;
            $row->{$nameKey} = self::formatName($types[(int) $id] ?? null, $row->{$nameKey} ?? '');
        }

        return $rows;
    }
    
    public function category()
    {
        return $this->belongsTo('App\Models\Category');
    }
    
    public function type()
    {
        return $this->belongsTo('App\Models\Type');
    }
    
    public function brand()
    {
        return $this->belongsTo('App\Models\Brand');
    }
    
    public function good_units()
    {
        return $this->hasMany('App\Models\GoodUnit')->orderBy('selling_price', 'asc');
    }
    
    public function good_photos()
    {
        return $this->hasMany('App\Models\GoodPhoto');
    }

    public function base_unit()
    {
        if($this->prefetchedBaseUnit !== null)
            return $this->prefetchedBaseUnit;

        if($this->base_unit_id == null)
            return $this->getPcsSellingPrice();

        $good_unit = GoodUnit::find($this->base_unit_id);

        if($good_unit == null)
            return $this->getPcsSellingPrice();
        
        return $good_unit;
    }

    public function getType()
    {
        if($this->type_id == null)
            return '-';
        else return $this->type->name;
    }

    public function profilePicture()
    {
        return GoodPhoto::where('good_id', $this->id)
                        ->where('is_profile_picture', 1)
                        ->first();
    }

    public function good_loadings()
    {
        return GoodLoadingDetail::join('good_units', 'good_units.id', 'good_loading_details.good_unit_id')
                                ->join('good_loadings', 'good_loadings.id', 'good_loading_details.good_loading_id')
                                ->select('good_loading_details.*')
                                ->where('good_units.good_id', $this->id)
                                ->where('good_loadings.deleted_at', null)
                                // ->where('good_units.deleted_at', null)
                                ->get();
    }

    public function goodLoadingWithTrashed($pagination)
    {
        if($pagination == 'all')
            return GoodLoading::join('good_loading_details', 'good_loadings.id', 'good_loading_details.good_loading_id')
                              ->join('good_units', 'good_units.id', 'good_loading_details.good_unit_id')
                              ->select('good_loadings.*', 'good_loading_details.*', 'good_units.*', 'good_loadings.id as gid', 'good_loadings.created_at as gca', 'good_loadings.deleted_at as gda', 'good_loading_details.selling_price as selling_price')
                              ->where('good_units.good_id', $this->id)
                              // Saring detail juga (sama dengan toko induk): memakai indeks idx_gld_stock_toko.
                              ->where('good_loading_details.store_id', tokoAktif())
                              ->withTrashed()
                              ->orderBy('good_loadings.id', 'desc')
                              ->get();
        else
            return GoodLoading::join('good_loading_details', 'good_loadings.id', 'good_loading_details.good_loading_id')
                              ->join('good_units', 'good_units.id', 'good_loading_details.good_unit_id')
                              ->select('good_loadings.*', 'good_loading_details.*', 'good_units.*', 'good_loadings.id as gid', 'good_loadings.created_at as gca', 'good_loadings.deleted_at as gda', 'good_loadings.role', 'good_loadings.role_id', 'good_loading_details.selling_price as selling_price')
                              ->where('good_units.good_id', $this->id)
                              // Saring detail juga (sama dengan toko induk): memakai indeks idx_gld_stock_toko.
                              ->where('good_loading_details.store_id', tokoAktif())
                              ->withTrashed()
                              ->orderBy('good_loadings.id', 'desc')
                              ->paginate($pagination);

    }
    
    public function good_transactions()
    {
        return TransactionDetail::join('good_units', 'good_units.id', 'transaction_details.good_unit_id')
                                ->join('transactions', 'transactions.id', 'transaction_details.transaction_id')
                                ->where('good_units.good_id', $this->id)
                                ->where('transaction_details.type', '!=', 'retur')
                                ->where('transactions.deleted_at', null)
                                // ->where('good_units.deleted_at', null) ini kalau di uncomment, loadingan yang unitnya kehapus bakal gak kehitung
                                ->get();
    }

    public function goodTransactionWithTrashed($start_date, $end_date, $pagination)
    {
        if($pagination == 'all')
            return Transaction::join('transaction_details', 'transactions.id', 'transaction_details.transaction_id')
                              ->join('good_units', 'good_units.id', 'transaction_details.good_unit_id')
                              ->select('transactions.*', 'transaction_details.*', 'good_units.*', 'transactions.id as gid', 'transactions.created_at as gca', 'transactions.deleted_at as gda')
                              ->where('good_units.good_id', $this->id)
                              ->whereDate('transactions.created_at', '>=', $start_date)
                              ->whereDate('transactions.created_at', '<=', $end_date)
                              // Saring detail juga (sama dengan toko induk): memakai indeks idx_td_stock_toko.
                              ->where('transaction_details.store_id', tokoAktif())
                              ->withTrashed()
                              ->orderBy('transactions.id', 'desc')
                              ->get();
        else
            return Transaction::join('transaction_details', 'transactions.id', 'transaction_details.transaction_id')
                              ->join('good_units', 'good_units.id', 'transaction_details.good_unit_id')
                              ->select('transactions.*', 'transaction_details.*', 'good_units.*', 'transactions.id as gid', 'transactions.created_at as gca', 'transactions.deleted_at as gda')
                              ->where('good_units.good_id', $this->id)
                              ->whereDate('transactions.created_at', '>=', $start_date)
                              ->whereDate('transactions.created_at', '<=', $end_date)
                              // Saring detail juga (sama dengan toko induk): memakai indeks idx_td_stock_toko.
                              ->where('transaction_details.store_id', tokoAktif())
                              ->withTrashed()
                              ->orderBy('transactions.id', 'desc')
                              ->paginate($pagination);

    }

    public function getPcsSellingPrice()
    {
        $good_unit = GoodUnit::join('units', 'good_units.unit_id', 'units.id')
                       ->select('good_units.*', 'units.*', 'good_units.id as id')
                       ->where('units.quantity', '1')
                       ->where('good_units.good_id', $this->id)
                       ->first();

        if($good_unit == null)
        {
            $good_unit = GoodUnit::join('units', 'good_units.unit_id', 'units.id')
                       ->select('good_units.*', 'units.*', 'good_units.id as id')
                       ->where('good_units.good_id', $this->id)
                       ->orderByRaw('CONVERT(units.quantity, INT) asc')
                       ->first();
        }

        if($good_unit == null)
        {
            dd($this->id);die;
        }

        return $good_unit;
    }

    public function getLastBuy()
    {
        return GoodLoadingDetail::join('good_units', 'good_units.id', 'good_loading_details.good_unit_id')
                                ->join('good_loadings', 'good_loadings.id', 'good_loading_details.good_loading_id')
                                ->select('good_loading_details.*', 'good_loadings.loading_date as loading_date')
                                ->where('good_units.good_id', $this->id)
                                ->where('good_loadings.deleted_at', null)
                                ->where('good_units.deleted_at', null)
                                ->where('checker', '!=', 'Created by system')
                                ->where('checker', '!=', 'Load by sistem')
                                ->orderBy('good_loadings.loading_date', 'desc')
                                ->first();
    }

    public function getStock()
    {
        // Same definition as before (loadings - transactions, without retur
        // lines, in the smallest unit), now shared with goods.last_stock.
        return \App\Services\StockService::stock($this);
    }

    public function getStockWoLastLoad($good_loading_id)
    {
        [$loaded, $sold] = \App\Services\StockService::history($this->id);

        $loaded -= GoodLoadingDetail::join('good_loadings', 'good_loadings.id', 'good_loading_details.good_loading_id')
                                    ->join('good_units', 'good_units.id', 'good_loading_details.good_unit_id')
                                    ->where('good_units.good_id', $this->id)
                                    ->where('good_loadings.id', $good_loading_id)
                                    ->where('good_loadings.deleted_at', null)
                                    ->sum('real_quantity');

        return ($loaded - $sold) / \App\Services\StockService::smallestQuantity($this);
    }

    public function getDistributor()
    {
        if($this->last_distributor_id == null)
        {
            if($this->getLastBuy() == null)
                return Distributor::where('name', 'Lainnya')->first();
            else
                return $this->getLastBuy()->good_loading->distributor;
        }
        return Distributor::find($this->last_distributor_id);
    }

    public function getLastTransaction()
    {
        return TransactionDetail::join('good_units', 'good_units.id', 'transaction_details.good_unit_id')
                                ->join('transactions', 'transactions.id', 'transaction_details.transaction_id')
                                ->select('transaction_details.*')
                                ->where('good_units.good_id', $this->id)
                                ->where('transactions.deleted_at', null)
                                ->where('good_units.deleted_at', null)
                                ->where('transaction_details.type', '!=', 'retur')
                                ->orderBy('transaction_details.id', 'desc')
                                ->first();
    }
}
