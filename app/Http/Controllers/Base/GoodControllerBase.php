<?php

namespace App\Http\Controllers\Base;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Imports\ChangeNameImport;
use Maatwebsite\Excel\Facades\Excel;

use App\Models\Account;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Distributor;
use App\Models\Good;
use App\Models\GoodLoading;
use App\Models\GoodLoadingDetail;
use App\Models\GoodPrice;
use App\Models\GoodUnit;
use App\Models\Journal;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\StockOpname;
use App\Models\StockOpnameDetail;
use App\Models\Unit;

trait GoodControllerBase 
{
    public function indexGoodBase($category_id, $type_id, $distributor_id, $sort, $order, $pagination)
    {
        if($category_id == 'all')
            $whereCategory = '%%';
        else
            $whereCategory = $category_id;

        if($type_id == 'all')
            $whereType = '%%';
        else
            $whereType = $type_id;

        if($distributor_id == 'all')
            $whereDistributor = '%%';
        else
            $whereDistributor = $distributor_id;

        if($pagination == 'all')
        {
            if($category_id == 'all' && $distributor_id == 'all' && $type_id == 'all')
            {
                $goods = Good::urutkan(Good::denganStokToko(), $sort, $order)->get();
            }
            else
            {
                $goods = Good::leftjoin('good_units', 'good_units.good_id', 'goods.id')
                             ->leftjoin('good_loading_details', 'good_loading_details.good_unit_id', 'good_units.id')
                             ->leftjoin('good_loadings', 'good_loadings.id', 'good_loading_details.good_loading_id')
                             ->leftjoin('types', 'types.id', 'goods.type_id')
                             ->tap(fn ($q) => Good::joinStokToko($q))
                             ->select('goods.id', 'goods.name', 'goods.code', 'goods.category_id', 'goods.last_distributor_id', 'goods.is_discontinued', 'types.id as type_id')
                             ->addSelect(Good::kolomStokToko())
                             ->whereRaw("coalesce(goods.category_id, '') like ? AND coalesce(goods.type_id, '') like ? AND coalesce(goods.last_distributor_id, '') like ? ", array($whereCategory, $whereType, $whereDistributor))
                             ->tap(fn ($q) => Good::urutkan($q, $sort, $order))
                             ->groupBy('goods.id', 'goods.name', 'goods.code', 'goods.category_id', 'goods.last_distributor_id', 'goods.is_discontinued', 'gs.total_loading', 'gs.total_transaction', 'gs.last_stock', 'gs.last_loading', 'gs.last_transaction', 'types.id')
                             ->get();
            }
        }
        else
        {
            if($category_id == 'all' && $distributor_id == 'all' && $type_id == 'all')
            {
                $goods = Good::urutkan(Good::denganStokToko(), $sort, $order)->paginate($pagination);
            }
            else
            {
                $goods = Good::leftjoin('good_units', 'good_units.good_id', 'goods.id')
                             ->leftjoin('good_loading_details', 'good_loading_details.good_unit_id', 'good_units.id')
                             ->leftjoin('good_loadings', 'good_loadings.id', 'good_loading_details.good_loading_id')
                             ->leftjoin('types', 'types.id', 'goods.type_id')
                             ->tap(fn ($q) => Good::joinStokToko($q))
                             ->select('goods.id', 'goods.name', 'goods.code', 'goods.category_id', 'goods.last_distributor_id', 'goods.is_discontinued', 'types.id as type_id')
                             ->addSelect(Good::kolomStokToko())
                             ->whereRaw("coalesce(goods.category_id, '') like ? AND coalesce(goods.type_id, '') like ? AND coalesce(goods.last_distributor_id, '') like ? ", array($whereCategory, $whereType, $whereDistributor))
                             ->tap(fn ($q) => Good::urutkan($q, $sort, $order))
                             ->groupBy('goods.id', 'goods.name', 'goods.code', 'goods.category_id', 'goods.last_distributor_id', 'goods.is_discontinued', 'gs.total_loading', 'gs.total_transaction', 'gs.last_stock', 'gs.last_loading', 'gs.last_transaction', 'types.id')
                             ->paginate($pagination);
            }
        }

        return $goods;
    }

    public function searchByBarcodeGoodBase($barcode)
    {
        $good = Good::where('code', $barcode)->first();
        if($good != null)
        {
            $good_unit = $good->base_unit();
            $good_unit->name = $good_unit->unit->name;
            $good->getPcsSellingPrice = $good_unit;
            $good->stock = $good->last_stock;
            $good->sale_units = $this->saleUnitsGoodBase($good->id);

            return $good;
        }
        else
            return null;
    }

    /**
     * Semua satuan jual satu barang beserta isinya (units.quantity).
     * Halaman kasir memakainya untuk otomatis memakai harga satuan besar:
     * 6 PCS (3.500) dengan PAK5 (15.000) dihitung 1 PAK5 + 1 PCS.
     */
    private function saleUnitsGoodBase($good_id)
    {
        return GoodUnit::with(['unit', 'hargaPerToko'])
                       ->where('good_id', $good_id)
                       ->get()
                       ->filter(fn ($good_unit) => $good_unit->unit != null)
                       ->map(fn ($good_unit) => [
                           'good_unit_id'  => $good_unit->id,
                           'unit'          => $good_unit->unit->name,
                           'unit_qty'      => $good_unit->unit->quantity,
                           'selling_price' => $good_unit->selling_price,
                           'buy_price'     => $good_unit->buy_price,
                       ])
                       ->values();
    }

    public function searchByIdGoodBase($good_id)
    {
        $good = Good::find($good_id);
        // $good->getPcsSellingPrice = $good->getPcsSellingPrice();
        // $good->stock = $good->getStock();

        $units = [];
        foreach($good->good_units as $unit)
        {
            $temp = [];
            $temp['good_id'] = $good->id;
            $temp['good_unit_id'] = $unit->id;
            $temp['unit_id'] = $unit->unit_id;
            $temp['unit_qty'] = $unit->unit->quantity;
            $temp['good_base_qty'] = $good->base_unit()->unit->quantity;
            $temp['good_base_buy_price'] = $good->base_unit()->buy_price;
            $temp['stock'] = $good->last_stock;
            $temp['code'] = $good->code;
            $temp['name'] = $good->getFullName();
            $temp['good_type'] = $good->getType();
            $temp['unit'] = $unit->unit->name;
            $temp['buy_price'] = $unit->buy_price;
            $temp['selling_price'] = $unit->selling_price;
            array_push($units, $temp);
        }

        return $units;
    }

    public function searchByGoodUnitGoodBase($good_unit_id)
    {
        $good_unit = GoodUnit::find($good_unit_id);
        $good_unit->name = $good_unit->unit->name;

        $good = Good::find($good_unit->good_id);
        $good->getPcsSellingPrice = $good_unit;
        $good->stock = $good->last_stock;

        if($good->stock == 0)
            $good->status = '[KOSONG]';
        elseif($good->stock < 0)
            $good->status = ' [MINUS]';
        $good->name = $good->getFullName();

        return $good;
    }

    /**
     * Pencarian halaman Daftar Barang, form Transfer dan form Stock Opname.
     *
     * Dulu tanpa batas dan ±13 query per barang (getLastBuy dipanggil sampai
     * 3x, base_unit 2x, distributor, merek, jenis...): kata pendek = ribuan
     * barang = puluhan ribu query, request melewati 30 detik, proses PHP
     * menumpuk dan server hosting 503. Sekarang maksimal 100 barang,
     * relasi dimuat sekaligus, dan tiap data per barang diambil sekali.
     */
    public function searchByKeywordGoodBase($query)
    {
        $goods = $this->goodsByPencarian($query, ['category', 'brand', 'type', 'good_units.unit']);

        // Satuan dasar diambil dari good_units yang sudah dimuat (tanpa query lagi).
        foreach ($goods as $good) {
            $base = $good->base_unit_id ? $good->good_units->firstWhere('id', $good->base_unit_id) : null;
            $good->prefetchedBaseUnit = $base ?: $good->base_unit();
        }

        $distributors = Distributor::whereIntegerInRaw('id', $goods->pluck('last_distributor_id')->filter()->unique()->values()->all())
                                   ->get()->keyBy('id');
        $lainnya = null;

        $outflows = \App\Services\StockOutflow::forDisplay($goods);

        // Pembelian terakhir: 1 query per barang, nota & distributornya dimuat sekaligus.
        $last_buys = [];
        foreach ($goods as $good)
            $last_buys[$good->id] = $good->getLastBuy();
        (new \Illuminate\Database\Eloquent\Collection(array_values(array_filter($last_buys))))
            ->load('good_loading.distributor');

        foreach($goods as $good)
        {
            $base_unit = $good->prefetchedBaseUnit;
            $last_buy  = $last_buys[$good->id];

            if ($good->last_distributor_id != null)
                $distributor = $distributors[$good->last_distributor_id] ?? null;
            elseif ($last_buy != null)
                $distributor = $last_buy->good_loading->distributor ?? null;
            else
                $distributor = $lainnya ??= Distributor::where('name', 'Lainnya')->first();
            $distributor_name = $distributor->name ?? '-';

            $good->outflow_text = \App\Services\StockOutflow::summary($outflows[$good->id] ?? [], $base_unit->unit->code);
            $good->last_loading_date = displayDate($good->last_loading);
            $good->last_transaction_date = displayDate($good->last_transaction);
            $good->brand_name = $good->brand == null ? "" : $good->brand->name;
            $good->last_loading = $last_buy == null ? $distributor_name : $distributor_name . ' (' . optional($last_buy->good_loading)->note . ')';
            $good->stock = $good->last_stock;
            $good->transaction = $good->total_transaction;
            $good->loading = $good->total_loading;
            $good->unit = $base_unit->unit->code;
            $good->good_type = $good->getType();
            $good->short_name = $good->name;
            $good->name = $good->getFullName();

            foreach($good->good_units as $unit)
            {
                $unit->price = showRupiah(roundMoney($unit->selling_price));
                $unit->profit = showRupiah(roundMoney($unit->selling_price) - checkNull($unit->buy_price));
                $unit->percentage = calculateProfit(checkNull($unit->buy_price), roundMoney($unit->selling_price));
                $unit->unit_name = $unit->unit->name;
                $unit->unit_id = $unit->unit->id;
                $unit->buy_price = showRupiah(roundMoney(checkNull($unit->buy_price)));
            }
        }

        $this->tambahDataSemuaToko($goods);

        return $goods;
    }

    /**
     * Admin semua toko: tambahkan stok tiap toko (stok_semua_toko) dan harga toko
     * lain yang beda (good_units[].harga_toko) ke hasil pencarian JSON.
     */
    private function tambahDataSemuaToko($goods): void
    {
        if (! \App\Services\SemuaToko::tampil() || count($goods) === 0) {
            return;
        }

        $ids   = collect($goods)->pluck('id');
        $stok  = \App\Services\SemuaToko::stok($ids);
        $harga = \App\Services\SemuaToko::harga($ids);
        $beli  = canMenu('info.laba');
        $aktif = tokoAktif();
        $toko  = fn ($t) => ['kode' => $t->code ?: $t->name, 'nama' => $t->name, 'warna' => $t->warna()];

        foreach ($goods as $good) {
            $good->stok_semua_toko = \App\Services\SemuaToko::toko()->map(fn ($t) => $toko($t) + [
                'stok'  => (float) ($stok[$good->id][$t->id]->last_stock ?? 0),
                'aktif' => (int) $t->id === $aktif,
            ])->values()->all();

            foreach ($good->good_units as $unit) {
                $unit->harga_toko = collect(\App\Services\SemuaToko::bedaDari($harga[$unit->id] ?? [], $aktif))
                    ->filter(fn ($b) => $beli || $b['beda_jual'])
                    ->map(fn ($b) => $toko($b['toko']) + ['jual' => showRupiah($b['jual']), 'beli' => $beli ? showRupiah($b['beli']) : null])
                    ->values()->all();
            }
        }
    }

    /**
     * Pencarian ringan untuk form loading: hanya id, nama lengkap, barcode.
     * searchByKeyword (halaman Daftar Barang) mengambil SEMUA barang yang cocok
     * dan ±15 query per barang (stok keluar, distributor, beli terakhir, satuan):
     * kata pendek seperti "a" = ribuan barang = ratusan ribu query, dan tiap jeda
     * mengetik memicu satu pencarian lagi -> proses server penuh.
     * Di sini: tiap kata harus cocok (nama / barcode / jenis), maksimal 50 hasil,
     * 1 query + 1 query jenis.
     */
    public function searchForLoadingGoodBase($query)
    {
        $words = array_values(array_filter(preg_split('/\s+/', trim((string) $query))));
        if (!count($words))
            return [];

        $q = Good::leftjoin('types', 'goods.type_id', 'types.id')
                 ->select('goods.id', 'goods.name', 'goods.code', 'goods.type_id');
        foreach ($words as $word)
        {
            $like = '%' . addcslashes($word, '%_\\') . '%';
            $q->where(function ($w) use ($like) {
                $w->where('goods.code', 'like', $like)
                  ->orWhere('goods.name', 'like', $like)
                  ->orWhere('types.name', 'like', $like);
            });
        }

        return $q->with('type')
                 ->orderByRaw('goods.code = ? desc', [trim((string) $query)])   // barcode persis di atas
                 ->orderBy('goods.name')
                 ->limit(50)
                 ->get()
                 ->map(fn ($good) => [
                     'id'   => $good->id,
                     'name' => $good->getFullName(),
                     'code' => $good->code,
                 ])
                 ->values();
    }

    /**
     * Barang hasil PencarianBarang (sama dengan halaman Cari Barang): tiap kata
     * dicari di jenis/nama/merek dengan urutan bebas ("wajan sp" menemukan jenis
     * Wajan bernama "SP 14"), barcode persis di atas, lalu urut nama alami
     * (SP 14, 16, 26). Barang discontinue tetap ikut seperti pencarian lama, di
     * bawah semua barang aktif; di Daftar Barang diberi label "Discontinue".
     */
    private function goodsByPencarian($query, array $with)
    {
        $ids = array_column(
            app(\App\Services\PencarianBarang::class)->cari((string) $query, 100, true, true)['barang'],
            'id'
        );
        if (!$ids)
            return new \Illuminate\Database\Eloquent\Collection();

        $urutan = array_flip($ids);

        // Stok (last_stock, last_loading, ...) dan harga satuan mengikuti toko aktif.
        return Good::denganStokToko()
                   ->whereIntegerInRaw('goods.id', $ids)
                   ->with(array_merge($with, ['good_units.hargaPerToko']))
                   ->get()
                   ->sortBy(fn ($good) => $urutan[$good->id])
                   ->values();
    }

    public function searchByKeywordGoodUnitGoodBase($query)
    {
        // Dibatasi dan relasinya dimuat sekaligus: sebelumnya kata umum (mis. "air")
        // mengambil semua barang yang cocok lalu menjalankan query tambahan per
        // barang dan per satuan (ratusan-ribuan query) dan mengirim JSON besar
        // lewat internet toko yang lambat.
        $goods = $this->goodsByPencarian($query, ['type', 'good_units.unit']);

        $units = [];
        foreach($goods as $good)
        {
            foreach($good->good_units as $unit)
            {
                $temp = [];
                $temp['good_id'] = $good->id;
                $temp['good_unit_id'] = $unit->id;
                $temp['unit_id'] = $unit->unit_id;
                $temp['code'] = $good->code;
                $temp['unit'] = $unit->unit->name;
                $temp['unit_qty'] = $unit->unit->quantity;   // isi satuan: untuk harga satuan besar otomatis di kasir
                $temp['buy_price'] = $unit->buy_price;
                $temp['selling_price'] = $unit->selling_price;
                $temp['stock'] = $good->last_stock;
                if($temp['stock'] == 0)
                    $temp['status'] = '[KOSONG]';
                elseif($temp['stock'] < 0)
                    $temp['status'] = '[MINUS]';
                $temp['name'] = $good->getFullName();
                $temp['good_type'] = $good->getType();
                array_push($units, $temp);
            }
        }

        return $units;
    }

    public function checkDiscountGoodBase($good_id, $quantity, $pcsPrice)
    {
        // $good_unit = GoodUnit::join('units', 'good_units.unit_id', 'units.id')
        //                      ->where('units.quantity', '<=', $quantity)
        //                      ->where('good_units.good_id', $good_id)
        //                      ->orderBy('units.quantity', 'desc')
        //                      ->first();

        // if($good_unit == null)
        // {
        //     return 0;
        // }
        // else
        // {
        //     if($good_unit->quantity != 1)
        //     {
        //         if($quantity < 1) $disc_quantity = 0;
        //         else $disc_quantity = intdiv($quantity, $good_unit->quantity);

        //         $real_quantity = fmod($quantity, $good_unit->quantity);
        //         // dd($disc_quantity . ' ' . $real_quantity);die;

        //         // return ($disc_quantity * (($pcsPrice * $good_unit->quantity) - $good_unit->selling_price)) + ($real_quantity * $pcsPrice);
        //         return $disc_quantity * (($pcsPrice * $good_unit->quantity) - $good_unit->selling_price);
        //     }
        //     else
        //     {
        //         return '0';
        //     }
        // }
        return '0';
    }

    public function getPriceUnitGoodBase($good_id, $unit_id)
    {
        $good_unit = GoodUnit::where('good_id', $good_id)->where('unit_id', $unit_id)->first();

        return $good_unit;
    }

    /**
     * Barang baru dengan satu atau beberapa satuan sekaligus. Satuan dan harganya
     * berlaku untuk semua toko (toko tanpa harga sendiri mengikuti harga ini).
     *
     * Kiriman: units[i][unit_id|price|selling_price], atau bentuk lama satu satuan
     * (unit_id, price, selling_price; dipakai form foto nota). Harga beli semua
     * satuan berasal dari satu harga beli dasar (lihat HargaBeliDasar).
     */
    public function storeGoodBase(Request $request)
    {
        $units = $this->satuanBarangBaru($request);

        $data = $request->except('units');
        if(($data['category_id'] ?? null) == null)
            $data['category_id'] = 1;

        $good = Good::where('name', $data['name'])->first();
        if($good != null)
            return $good;

        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $data, $units) {
            // Stok barang baru = 0: belum ada baris good_stocks (lihat StockService).
            $good = Good::create($data);

            $data_good = [];
            if($request->code == null)
                $data_good['code'] = $good->id;

            foreach($units as $unit)
            {
                $good_unit = GoodUnit::create([
                    'good_id'       => $good->id,
                    'unit_id'       => $unit['unit']->id,
                    'buy_price'     => $unit['price'],
                    'selling_price' => $unit['selling_price'],
                ]);

                GoodPrice::create([
                    'role'         => $data['role'],
                    'role_id'      => \Auth::user()->id,
                    'good_unit_id' => $good_unit->id,
                    'old_price'    => $unit['selling_price'],
                    'recent_price' => $unit['selling_price'],
                    'reason'       => 'Harga pertama',
                ]);
            }

            $data_good['base_unit_id'] = $good->base_unit()->id;
            $good->update($data_good);

            // satuan pertama, seperti jawaban satu satuan dulu
            $good->unit_id       = $units[0]['unit']->id;
            $good->unit          = $units[0]['unit']->name . '(' . $units[0]['unit']->code . ')';
            $good->price         = $units[0]['price'];
            $good->selling_price = $units[0]['selling_price'];

            return $good;
        });
    }

    /**
     * Satuan-satuan barang baru dari form, sudah diperiksa: tidak kembar, dasarnya
     * sama (tidak mencampur kg dan pcs), harga jual tidak di bawah harga beli, dan
     * harga beli tiap satuan = harga dasar x isi (acuan: satuan dengan isi terbesar,
     * paling kecil salah pembulatannya).
     *
     * @return list<array{unit: Unit, price: float, selling_price: float}>
     */
    private function satuanBarangBaru(Request $request): array
    {
        $kiriman = $request->has('units') ? $request->input('units') : [$request->only(['unit_id', 'price', 'selling_price'])];

        // "12.500", "12,500" and "12500" all mean the same price (parseNumber)
        $request->merge(['units' => array_map(fn ($u) => [
            'unit_id'       => is_array($u) ? ($u['unit_id'] ?? null) : null,
            'price'         => parseNumber(is_array($u) ? ($u['price'] ?? null) : null),
            'selling_price' => parseNumber(is_array($u) ? ($u['selling_price'] ?? null) : null),
        ], array_values((array) $kiriman))]);
        $this->validate($request, [
            'name'                  => ['required'],
            'units'                 => ['required', 'array', 'min:1', 'max:30'],
            'units.*.unit_id'       => ['required', 'integer', 'distinct', \Illuminate\Validation\Rule::exists('units', 'id')->whereNull('deleted_at')],
            'units.*.price'         => ['required', 'numeric', 'min:0'],
            'units.*.selling_price' => ['required', 'numeric', 'min:0'],
        ], [
            'units.*.unit_id.required'       => 'Pilih satuan di setiap baris.',
            'units.*.unit_id.distinct'       => 'Ada satuan yang dipilih dua kali.',
            'units.*.price.required'         => 'Isi harga beli tiap satuan.',
            'units.*.selling_price.required' => 'Isi harga jual tiap satuan.',
        ]);

        $master = Unit::whereIn('id', array_column($request->input('units'), 'unit_id'))->get()->keyBy('id');
        $units  = array_map(fn ($u) => [
            'unit' => $master[$u['unit_id']], 'price' => (float) $u['price'], 'selling_price' => (float) $u['selling_price'],
        ], $request->input('units'));

        $nama = trim((string) $request->input('name'));
        abortOnBadPrices(array_map(fn ($u) => [
            'label' => $nama . ' (' . $u['unit']->name . ')', 'buy' => $u['price'], 'sell' => $u['selling_price'],
        ], $units));

        if (count($units) > 1) {
            if (collect($units)->contains(fn ($u) => (float) $u['unit']->quantity <= 0)
                || collect($units)->map(fn ($u) => strtolower(trim((string) $u['unit']->base)))->unique()->count() > 1) {
                throw \Illuminate\Validation\ValidationException::withMessages(['units' =>
                    'Satuan satu barang harus sejenis (semua kg, semua pcs, atau semua meter).']);
            }

            $acuan = collect($units)->sortByDesc(fn ($u) => (float) $u['unit']->quantity)->first();
            $dasar = $acuan['price'] / (float) $acuan['unit']->quantity;
            $salah = [];
            foreach ($units as $i => $u) {
                $isi      = (float) $u['unit']->quantity;
                $harusnya = \App\Services\HargaBeliDasar::hargaSatuan($dasar, $isi);
                if (! \App\Services\HargaBeliDasar::cocok($u['price'], $dasar, $isi)) {
                    $salah[] = 'Satuan ' . $u['unit']->name . ': harga beli ' . showRupiah($u['price']) . ', seharusnya ' . showRupiah($harusnya)
                        . ' (' . showRupiah($dasar) . ' per ' . $u['unit']->base . ')';
                }
                $units[$i]['price'] = $harusnya;
            }
            if ($salah) {
                throw \Illuminate\Validation\ValidationException::withMessages(['units' => array_merge(
                    ['Harga beli antarsatuan tidak cocok. Harga beli tiap satuan harus = harga dasar x isi satuannya:'], $salah)]);
            }
        }

        return $units;
    }

    public function transactionGoodBase($good_id, $start_date, $end_date, $pagination)
    {
        if($pagination == 'all')
        {
            $transactions = TransactionDetail::join('good_units', 'good_units.id', 'transaction_details.good_unit_id')
                                             ->join('goods', 'goods.id', 'good_units.good_id')
                                             ->join('transactions', 'transactions.id', 'transaction_details.transaction_id')
                                             ->select('transaction_details.*')
                                             ->where('goods.id', $good_id)
                                             ->whereDate('transaction_details.created_at', '>=', $start_date)
                                             ->whereDate('transaction_details.created_at', '<=', $end_date)
                                            ->where('good_units.deleted_at', null)
                                            ->where('transactions.deleted_at', null)
                                             ->orderBy('transaction_details.created_at', 'desc')
                                             ->get();
        }
        else
        {
            $transactions = TransactionDetail::join('good_units', 'good_units.id', 'transaction_details.good_unit_id')
                                             ->join('goods', 'goods.id', 'good_units.good_id')
                                             ->join('transactions', 'transactions.id', 'transaction_details.transaction_id')
                                             ->select('transaction_details.*')
                                             ->where('goods.id', $good_id)
                                             ->whereDate('transaction_details.created_at', '>=', $start_date)
                                             ->whereDate('transaction_details.created_at', '<=', $end_date)
                                            ->where('good_units.deleted_at', null)
                                            ->where('transactions.deleted_at', null)
                                             ->orderBy('transaction_details.created_at', 'desc')
                                             ->paginate($pagination);
        }

        return $transactions;
    }

    public function priceGoodBase($good_id, $start_date, $end_date, $pagination)
    {
        if($pagination == 'all')
        {
            $prices = GoodPrice::join('good_units', 'good_units.id', 'good_prices.good_unit_id')
                               ->select('good_prices.created_at', 'good_prices.*')
                               ->where('good_units.good_id', $good_id)
                               ->whereDate('good_prices.created_at', '>=', $start_date)
                               ->whereDate('good_prices.created_at', '<=', $end_date)
                               ->where('good_units.deleted_at', null)
                               ->orderBy('good_prices.created_at', 'desc')
                               ->get();
        }
        else
        {
            $prices = GoodPrice::join('good_units', 'good_units.id', 'good_prices.good_unit_id')
                               ->select('good_prices.created_at', 'good_prices.*')
                               ->where('good_units.good_id', $good_id)
                               ->whereDate('good_prices.created_at', '>=', $start_date)
                               ->whereDate('good_prices.created_at', '<=', $end_date)
                               ->where('good_units.deleted_at', null)
                               ->orderBy('good_prices.created_at', 'desc')
                               ->paginate($pagination);
        }

        return $prices;
    }

    public function updateGoodBase($good_id, Request $request)
    {
        $data = $request->input();
        $data['code'] = null;
        // Stock only changes through loadings / transactions, never by editing the good
        // (stok ada di good_stocks; Good tidak menyimpan kolom stok).

        $good = Good::find($good_id);
        $good->update($data);

        $code_temp['code'] = $request->code;
        $good->update($code_temp);

        return $good;
    }

    public function deleteGoodBase($good_id)
    {
        $good = Good::find($good_id);
        $data_good['code'] = $good->id;
        $good->update($data_good);
        $good->delete();

        return true;
    }

    public function zeroStockGoodBase($main_category_id, $category_id, $location, $distributor_id, $stock, $pagination)
    {
        if($main_category_id == 'all')
            $whereMainCategory = '%%';
        else
            $whereMainCategory = $main_category_id;

        if($category_id == 'all')
            $whereCategory = '%%';
        else
            $whereCategory = $category_id;

        if($location == 'all')
            $whereLocation = '%%';
        else
            $whereLocation = $location;

        if($distributor_id == 'all')
            $whereDistributor = '%%';
        else
            $whereDistributor = $distributor_id;

        if($main_category_id == 'all' && $category_id == 'all' && $location == 'all' && $distributor_id == 'all')
        {
            if($pagination == 'all')
            {
                $goods = Good::denganStokToko()
                             ->whereRaw(Good::sqlStok() . ' <= ?', [$stock])
                             ->orderByRaw(Good::sqlStok('gs', 'last_loading') . ' desc')
                             ->get();
            }
            else
            {
                $goods = Good::denganStokToko()
                             ->whereRaw(Good::sqlStok() . ' <= ?', [$stock])
                             ->orderByRaw(Good::sqlStok('gs', 'last_loading') . ' desc')
                             ->paginate($pagination);
            }
        }
        else
        {
            if($pagination == 'all')
            {
                $goods = Good::join('categories', 'categories.id', 'goods.category_id')
                             ->leftjoin('distributors', 'distributors.id', 'goods.last_distributor_id')
                             ->denganStokToko()
                             ->whereRaw(Good::sqlStok() . ' <= ?', [$stock])
                             ->whereRaw('coalesce(categories.main_category_id, "") like ? AND goods.category_id like ? AND coalesce(distributors.location, "") like ? AND coalesce(goods.last_distributor_id, "") like ?', array($whereMainCategory, $whereCategory, $whereLocation, $whereDistributor))
                             ->orderByRaw(Good::sqlStok('gs', 'last_loading') . ' desc')
                             ->get();
            }
            else
            {
                $goods = Good::join('categories', 'categories.id', 'goods.category_id')
                             ->leftjoin('distributors', 'distributors.id', 'goods.last_distributor_id')
                             ->denganStokToko()
                             ->whereRaw(Good::sqlStok() . ' <= ?', [$stock])
                             ->whereRaw('coalesce(categories.main_category_id, "") like ? AND goods.category_id like ? AND coalesce(distributors.location, "") like ? AND coalesce(goods.last_distributor_id, "") like ?', array($whereMainCategory, $whereCategory, $whereLocation, $whereDistributor))
                             ->orderByRaw(Good::sqlStok('gs', 'last_loading') . ' desc')
                             ->paginate($pagination);
            }
        }
        
        return $goods;
    }

    public function storePriceGoodBase($role, $role_id, $good_id, Request $request)
    {
        $this->validate($request, [
            'unit_id' => array('required'),
            'buy_price' => array('required', 'regex:/^-?(?:\d+|\d{1,3}(?:,\d{3})+)(?:(\.|,)\d+)?$/'),
            'selling_price' => array('required', 'regex:/^-?(?:\d+|\d{1,3}(?:,\d{3})+)(?:(\.|,)\d+)?$/'),
        ]);
        abortOnBadPrices([[
            'label' => 'Satuan ' . (optional(Unit::find($request->unit_id))->name ?? '?'),
            'buy'   => $request->buy_price,
            'sell'  => $request->selling_price,
        ]]);

        $data = $request->input();
        $data['buy_price'] = unformatNumber($request->buy_price);
        $data['selling_price'] = unformatNumber($request->selling_price);
        $data['good_id'] = $good_id;

        $good_unit = GoodUnit::where('good_id', $good_id)
                             ->where('unit_id', $request->unit_id)
                             ->first();

        if($good_unit)
        {
            $good_unit->update($data);
        }
        else
        {
            $good_unit = GoodUnit::create($data);
        }

        $data_price['role'] = $role;
        $data_price['role_id'] = $role_id;
        $data_price['good_unit_id'] = $good_unit->id;
        $data_price['old_buy_price'] = 0;
        $data_price['recent_buy_price'] = $good_unit->buy_price;
        $data_price['old_price'] = 0;
        $data_price['recent_price'] = $good_unit->selling_price;
        $data_price['reason'] = $request->reason;

        GoodPrice::create($data_price);

        $good = $good_unit->good;
        $data_good['base_unit_id'] = $good->getPcsSellingPrice()->id;
        $good->update($data_good);

        return $good;
    }

    public function updatePriceGoodBase($role, $role_id, $good_id, Request $request)
    {
        // $request->buy_prices = unformatNumber($request->buy_prices);
        // $request->selling_prices = unformatNumber($request->selling_prices);
        $this->validate($request, [
            'buy_prices.*' => array('required', 'regex:/^-?(?:\d+|\d{1,3}(?:,\d{3})+)(?:(\.|,)\d+)?$/'),
            'selling_prices.*' => array('required', 'regex:/^-?(?:\d+|\d{1,3}(?:,\d{3})+)(?:(\.|,)\d+)?$/'),
        ]);

        $good = Good::find($good_id);
        $laba_goods = [];

        $checks = [];
        foreach ((array) $request->good_unit_ids as $i => $good_unit_id) {
            $checks[] = [
                'label' => 'Satuan ' . (optional(optional(GoodUnit::find($good_unit_id))->unit)->name ?? '?'),
                'buy'   => $request->buy_prices[$i] ?? null,
                'sell'  => $request->selling_prices[$i] ?? null,
            ];
        }
        abortOnBadPrices($checks);

        // Satu harga beli dasar (per kg/pcs) untuk semua satuan: dari satuan dasar
        // barang kalau ikut dikirim, kalau tidak dari satuan terbesar.
        $ids  = array_values((array) $request->good_unit_ids);
        $isi  = [];
        $beli = [];
        foreach ($ids as $i => $good_unit_id) {
            $isi[$i]  = (float) optional(optional(GoodUnit::find($good_unit_id))->unit)->quantity;
            $beli[$i] = (float) unformatNumber($request->buy_prices[$i]);
        }
        $acuan = array_search((int) optional($good->base_unit())->id, array_map('intval', $ids), true);
        if ($acuan === false || $isi[$acuan] <= 0) {
            arsort($isi);
            $acuan = array_key_first($isi);
            ksort($isi);
        }
        $dasar_baru = $isi[$acuan] > 0 ? $beli[$acuan] / $isi[$acuan] : 0.0;
        $per        = \App\Services\HargaBeliDasar::namaDasar($good);
        $salah      = [];
        foreach ($ids as $i => $good_unit_id) {
            if ($isi[$i] > 0 && ! \App\Services\HargaBeliDasar::cocok($beli[$i], $dasar_baru, $isi[$i])) {
                $salah[] = 'Satuan ' . optional(optional(GoodUnit::find($good_unit_id))->unit)->name . ': harga beli ' . showRupiah($beli[$i])
                    . ', seharusnya ' . showRupiah(\App\Services\HargaBeliDasar::hargaSatuan($dasar_baru, $isi[$i])) . ' (' . showRupiah($dasar_baru) . ' per ' . $per . ')';
            }
        }
        if ($salah) {
            throw \Illuminate\Validation\ValidationException::withMessages(['buy_prices' => array_merge(
                ['Harga beli antarsatuan tidak cocok. Harga beli tiap satuan harus = harga per ' . $per . ' x isi satuannya:'], $salah)]);
        }
        $dasar_lama = \App\Services\HargaBeliDasar::dariBarang($good);

        for($i = 0; $i < sizeof($request->good_unit_ids); $i++)
        {
            $good_unit = GoodUnit::find($request->good_unit_ids[$i]);
            $buy_price = $isi[$i] > 0 ? \App\Services\HargaBeliDasar::hargaSatuan($dasar_baru, $isi[$i]) : $beli[$i];

            $data_price['role'] = $role;
            $data_price['role_id'] = $role_id;
            $data_price['good_unit_id'] = $good_unit->id;
            $data_price['old_buy_price'] = $good_unit->buy_price;
            $data_price['recent_buy_price'] = $buy_price;
            $data_price['old_price'] = $good_unit->selling_price;
            $data_price['recent_price'] = unformatNumber($request->selling_prices[$i]);
            $data_price['reason'] = $request->reason;

            GoodPrice::create($data_price);

            $data_good_unit['buy_price'] = $buy_price;
            $data_good_unit['selling_price'] = unformatNumber($request->selling_prices[$i]);

            $good_unit->update($data_good_unit);
        }

        // Selisih nilai persediaan dari harga dasar lama ke baru (satu jurnal per barang).
        \App\Services\HargaBeliDasar::jurnalSelisih($good, $dasar_lama, $dasar_baru, (float) $good->getStock(), 'menu ubah harga barang');

        return $good;
    }

    public function deletePriceGoodBase($good_unit_id)
    {
        $good_unit = GoodUnit::find($good_unit_id);

        $good = $good_unit->good;
        $data_good['base_unit_id'] = $good->getPcsSellingPrice()->id;
        $good->update($data_good);
        
        $good_unit->delete();

        return true;
    }

    public function printDisplayGoodBase(Request $request)
    {
        // dd($request);die;
        $goods = [];
        for($i = 0; $i < sizeof($request->ids); $i++)
        {
            if($request->ids[$i] != null)
            {
                $good_unit = GoodUnit::find($request->ids[$i]);
                $good = $good_unit->good;

                for($j = 0; $j < $request->quantities[$i]; $j++)
                {
                    $data['name'] = $good->getFullName();
                    $data['price'] = [];
                    foreach($good->good_units as $unit)
                    {
                        $price['unit'] = $unit->unit->name;
                        $price['price'] = $unit->selling_price;

                        array_push($data['price'], $price);
                    } 
                    array_push($goods, $data);
                }
            }
        }
        
        return $goods;
    }

    public function expGoodBase()
    {
        $today = Carbon::now();
        $later = $today->addDays(15);

        $loadings = GoodLoadingDetail::whereDate('good_loading_details.expiry_date', '>=', date('Y-m-d'))
                                  ->whereDate('good_loading_details.expiry_date', '<=', $later)
                                  ->orderBy('good_loading_details.expiry_date', 'asc')
                                  ->get();

        return $loadings;
    }

    /** Sama dengan menu Stock Opname: jurnalnya satu per stock opname (App\Services\StockOpnameService). */
    public function storeStockOpnameGoodBase($role, $role_id, Request $request)
    {
        \App\Services\StockOpnameService::simpan($role, $role_id, $request->note, $request->checker,
                                                 \App\Services\StockOpnameService::barisDariRequest($request));

        return true;
    }

    public function storeTransferGoodBase(Request $request)
    {
        for($i = 0; $i < sizeof($request->names); $i++)
        {
            if($request->names[$i] != null)
            {
                $good = Good::find($request->names[$i]);
                $data[$i]['good_name'] = $good->name;
                $data[$i]['good_last_distributor_id'] = $good->last_distributor_id;

                $data[$i]['category_code'] = $good->category->code;
                $data[$i]['category_name'] = $good->category->name;
                $data[$i]['category_eng_name'] = $good->category->eng_name;
                $data[$i]['category_unit_id'] = $good->category->unit_id;

                $data[$i]['brand_name'] = $good->brand == null ? null : $good->brand->name;

                if($good->last_distributor_id != null)
                {
                    $distributor = Distributor::find($good->last_distributor_id);
                    $data[$i]['distributor_name'] = $distributor->name;
                    $data[$i]['distributor_location'] = $distributor->location; 
                }

                $unit = Unit::find($request->units[$i]);
                $data[$i]['unit_code'] = $unit->code;
                $data[$i]['unit_name'] = $unit->name;
                $data[$i]['unit_eng_name'] = $unit->eng_name;
                $data[$i]['unit_quantity'] = $unit->quantity;
                $data[$i]['unit_base'] = $unit->base;

                $good_unit = GoodUnit::where('good_id', $good->id)
                                     ->where('unit_id', $unit->id)
                                     ->first();

                $data[$i]['good_unit_buy_price'] = $good_unit->buy_price;
                $data[$i]['good_unit_selling_price'] = $good_unit->selling_price;
            }
        }
        dd($data);die;

        $result = callPostGuzzle($request->address . '/good/getTransfer', Cookie::get('token'), $data);

        if($result["status"] == "ok")
        {
            $photo = $result['data']->photo;
            $languages = $result2['data']->languages;

            return redirect('/uphoto/' . Crypt::encrypt($photo->id));
        }
        elseif($result["code"] == 422)
        {
            session(['alert' => 'error', 'data' => 'Photo']);

            return redirect('/uphoto/create');
        }
        elseif($result["code"] == 500)
        {
            return redirect('/login');
        }
        elseif($result["code"] == 401)
        {
            return redirect('/login')->withCookie(Cookie::forget('token'));
        }
    }

    public function getTransferGoodBase($data)
    {
        for($i = 0; $i < sizeof($data); $i++)
        {
            $category = Category::where('code', $data[$i]['category_code'])->first();

            if($category == null)
            {
                $data_category['code'] = $data[$i]['category_code'];
                $data_category['name'] = $data[$i]['category_name'];
                $data_category['eng_name'] = $data[$i]['category_eng_name'];
                $data_category['unit_id'] = $data[$i]['category_unit_id'];

                $category = Category::create($data_category);
            }

            if($data[$i]['brand_name'] != null)
            {
                $brand = Brand::where('name', $data[$i]['brand_name'])->first();

                if($brand == null)
                {
                    $data_brand['name'] = $data[$i]['brand_name'];

                    $brand = Brand::create($data_brand);
                }
                $data_good['brand_id'] = $brand->id;
            }
            else
            {
                $data_good['brand_id'] = null;
            }

            if($data[$i]['good_last_distributor_id'] != null)
            {
                $distributor = Distributor::where('name', $data[$i]['distributor_name'])->first();

                if($distributor == null)
                {
                    $data_distributor['name'] = $data[$i]['distributor_name'];
                    $data_distributor['location'] = $data[$i]['distributor_location'];

                    $distributor = Distributor::create($data_distributor);
                }
                $data_good['last_distributor_id'] = $distributor->id;
            }
            else
            {
                $data_good['last_distributor_id'] = null;
            }

            $unit = Unit::where('code', $data[$i]['unit_code'])->first();

            if($unit == null)
            { 
                $data_unit['code'] = $data[$i]['unit_code'];
                $data_unit['name'] = $data[$i]['unit_name'];
                $data_unit['eng_name'] = $data[$i]['unit_eng_name'];
                $data_unit['quantity'] = $data[$i]['unit_quantity'];
                $data_unit['base'] = $data[$i]['unit_base'];

                $unit = Unit::create($data_unit);
            }

            $data_good['category_id'] = $category->id;
            $data_good['name'] = $data[$i]['good_name'];

            $good = Good::create($data_good);
            $data_good['code'] = $good->id;
            $good->update($data_good);

            $data_good_unit['good_id'] = $good->id;
            $data_good_unit['unit_id'] = $unit->id;
            $data_good_unit['buy_price'] = $data[$i]['good_unit_buy_price'];
            $data_good_unit['selling_price'] = $data[$i]['good_unit_selling_price'];

            GoodUnit::create($data_good_unit);
        }

        return true;
    }

    public function getPopularGoodsGoodBase($time_limit, $limit)
    {
        $today = Carbon::now();
        $old_days = $today->subDays($time_limit);

        $goods = TransactionDetail::select(DB::raw('SUM(transaction_details.quantity) AS total, goods.name as good_name, types.name as type_name, units.name as unit_name, good_photos.location, good_units.id as guid'))
                                  ->join('good_units', 'good_units.id', 'transaction_details.good_unit_id')
                                  ->join('goods', 'goods.id', 'good_units.good_id')
                                  ->leftJoin('types', 'types.id', 'goods.type_id')
                                  ->join('units', 'units.id', 'good_units.unit_id')
                                  ->join('good_photos', 'goods.id', 'good_photos.good_id')
                                  ->whereDate('transaction_details.created_at', '>=', $old_days)
                                  ->whereDate('transaction_details.created_at', '<=', date('Y-m-d'))
                                  ->where('good_photos.is_profile_picture', 1)
                                  ->where('transaction_details.type', 'normal')
                                  ->orderBy('total', 'desc')
                                  ->groupBy('goods.name')
                                  ->groupBy('types.name')
                                  ->groupBy('units.name')
                                  ->groupBy('good_photos.location')
                                  ->groupBy('good_units.id')
                                  ->take($limit)
                                  ->get();

        return $goods;
    }

    public function wholesalePriceGoodBase()
    {
          $perPage = 20;
          $currentPage = request('page', 1);


          // Harga jual toko aktif (multi-toko 3c).
          $jual = GoodUnit::sqlHarga('selling_price', 'good_units');

          $query = "FROM goods 
                     LEFT JOIN good_units ON good_units.good_id = goods.id
                     LEFT JOIN units ON units.id = good_units.unit_id
                     LEFT JOIN good_stocks gs ON gs.good_id = goods.id AND gs.store_id = " . (int) tokoAktif() . "
                     LEFT JOIN (SELECT goods.id, goods.name, $jual AS base_price, units.quantity
                        FROM goods 
                        JOIN good_units ON good_units.id = goods.base_unit_id
                        JOIN units ON units.id = good_units.unit_id
                        WHERE good_units.deleted_at IS NULL AND goods.deleted_at IS NULL AND units.deleted_at IS NULL) AS base_price ON base_price.id = goods.id
                     WHERE good_units.id != goods.base_unit_id AND (base_price * units.quantity) < $jual AND base_price.quantity < units.quantity AND good_units.deleted_at IS NULL AND goods.deleted_at IS NULL AND units.deleted_at IS NULL
                     GROUP BY goods.id, goods.code, goods.name, good_units.id, good_units.selling_price" . (\App\Services\SkemaCekObral::hargaObralAda() ? ', good_units.clearance_normal_price' : '') . ", units.quantity, gs.last_stock";

          $totalCount = DB::select("SELECT COUNT(*) as total " . $query);

          $result = DB::select("SELECT goods.id, goods.code, goods.name, base_price.base_price, base_price.quantity as base_qty, $jual AS selling_price, units.quantity, COALESCE(gs.last_stock, 0) AS last_stock " . $query . " LIMIT " . $perPage . " OFFSET " . ($currentPage - 1) * $perPage);

          Good::applyFullNames($result);

          $paginator = new \Illuminate\Pagination\LengthAwarePaginator($result, sizeof($totalCount), $perPage, $currentPage, ['path' => url('/admin/good/wholesalePrice')]);
          
          return $paginator;
        
    }

    public function changeNameImportGoodBase(Request $request)
    {
        if($request->hasFile('file')) 
        {
            Excel::import(new ChangeNameImport(), $request->file('file'));
        }

        return true;
    }

    public function changeDistGoodBase($good_id, Request $request)
    {
        $good = Good::find($good_id);

        if($good != null)
        {
            $data['last_distributor_id'] = $request->last_distributor_id;
            $good->update($data);

            return true;
        }

        return false;
    }
}
