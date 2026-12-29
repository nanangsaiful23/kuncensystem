<?php

namespace App\Http\Controllers\Admin;

use Auth;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\ZeroStockExport;

use App\Http\Controllers\Base\GoodControllerBase;

use App\Models\Good;
use App\Services\SemuaToko;
use App\Services\TokoAktif;
use Illuminate\Support\Facades\DB;

class GoodController extends Controller
{
    use GoodControllerBase;

    public function __construct()
    {
        $this->middleware('admin');
        // $this->middleware('api.guard')->only(['getTransfer']);
        // $this->middleware('jwt.auth')->except(['getTransfer']);
    }

    public function index($category_id, $type_id, $distributor_id, $sort, $order, $pagination)
    {
        [$default['type'], $default['color'], $default['data']] = alert();

        $default['page_name'] = 'Daftar Barang';
        $default['page']      = 'good';
        $default['section']   = 'all-gpt';

        $goods = $this->indexGoodBase($category_id, $type_id, $distributor_id, $sort, $order, $pagination);

        // Admin semua toko: stok & harga semua toko tampil berdampingan.
        $semua = null;
        if (SemuaToko::tampil()) {
            $ids   = $goods->pluck('id'); // paginator meneruskan pluck ke koleksinya
            $semua = ['stok' => SemuaToko::stok($ids), 'harga' => SemuaToko::harga($ids)];
        }

        return view('admin.layout.page', compact('default', 'goods', 'category_id', 'type_id', 'distributor_id', 'sort', 'order', 'pagination', 'semua'));
    }

    public function searchByBarcode($barcode)
    {
        $good = $this->searchByBarcodeGoodBase($barcode);

        return response()->json([
            "good"  => $good
        ], 200);
    }

    public function searchById($good_id)
    {
        $units = $this->searchByIdGoodBase($good_id);

        return response()->json([
            "units"  => $units
        ], 200);
    }

    public function searchBygoodUnit($good_id)
    {
        $good = $this->searchBygoodUnitGoodBase($good_id);

        return response()->json([
            "good"  => $good
        ], 200);
    }

    public function searchByKeyword($query)
    {
        $goods = $this->searchByKeywordGoodBase($query);

        return response()->json([
            "goods"  => $goods
        ], 200);
    }

    public function searchForLoading($query)
    {
        return response()->json([
            "goods" => $this->searchForLoadingGoodBase($query)
        ], 200);
    }

    public function searchByKeywordgoodUnit($query)
    {
        $good_units = $this->searchByKeywordgoodUnitGoodBase($query);

        return response()->json([
            "good_units"  => $good_units
        ], 200);
    }

    public function checkDiscount($good_id, $quantity, $price)
    {
        $discount = $this->checkDiscountGoodBase($good_id, $quantity, $price);
        $stock = Good::find($good_id)->getStock();

        return response()->json([
            "discount"  => $discount,
            "stock"     => $stock
        ], 200);
    }

    public function getPriceUnit($good_id, $unit_id)
    {
        $good_unit = $this->getPriceUnitGoodBase($good_id, $unit_id);

        return response()->json([
            "good_unit"  => $good_unit
        ], 200);
    }

    public function store(Request $request)
    {
        $good = $this->storeGoodBase($request);

        return response()->json([
            "good"  => $good
        ], 200);
    }

    public function detail($good_id)
    {
        [$default['type'], $default['color'], $default['data']] = alert();

        $default['page_name'] = 'Detail Barang';
        $default['page'] = 'good';
        $default['section'] = 'detail';

        $good = Good::find($good_id);

        // Admin semua toko: tabel stok & harga di tiap toko.
        $semua = null;
        if ($good && SemuaToko::tampil()) {
            $semua = ['stok' => SemuaToko::stok([$good->id])[$good->id] ?? [], 'harga' => SemuaToko::harga([$good->id])];
        }

        return view('admin.layout.page', compact('default', 'good', 'semua'));
    }

    public function loading($good_id, $start_date, $end_date, $pagination)
    {
        [$default['type'], $default['color'], $default['data']] = alert();

        $default['page_name'] = 'Riwayat Loading Barang';
        $default['page'] = 'good';
        $default['section'] = 'loading';

        $good = Good::find($good_id);
        $loadings = $good->goodLoadingWithTrashed($pagination);

        return view('admin.layout.page', compact('default', 'loadings', 'good', 'start_date', 'end_date', 'pagination'));
    }

    public function transaction($good_id, $start_date, $end_date, $pagination)
    {
        [$default['type'], $default['color'], $default['data']] = alert();

        $default['page_name'] = 'Riwayat Transaksi Barang';
        $default['page'] = 'good';
        $default['section'] = 'transaction';

        $good = Good::find($good_id);
        $transactions = $this->transactionGoodBase($good_id, $start_date, $end_date, $pagination);

        return view('admin.layout.page', compact('default', 'transactions', 'good', 'start_date', 'end_date', 'pagination'));
    }

    public function price($good_id, $start_date, $end_date, $pagination)
    {
        [$default['type'], $default['color'], $default['data']] = alert();

        $default['page_name'] = 'Riwayat Harga Jual Barang';
        $default['page'] = 'good';
        $default['section'] = 'price';

        $good = Good::find($good_id);
        $prices = $this->priceGoodBase($good_id, $start_date, $end_date, $pagination);

        return view('admin.layout.page', compact('default', 'prices', 'good', 'start_date', 'end_date', 'pagination'));
    }

    public function edit($good_id)
    {
        [$default['type'], $default['color'], $default['data']] = alert();

        $default['page_name'] = 'Ubah Barang';
        $default['page'] = 'good';
        $default['section'] = 'edit';

        $good = Good::find($good_id);

        return view('admin.layout.page', compact('default', 'good'));
    }

    public function update($good_id, Request $request)
    {
        $good = $this->updateGoodBase($good_id, $request);

        session(['alert' => 'edit', 'data' => 'Data barang']);

        return redirect('/admin/good/' . $good->id . '/detail');
    }

    /**
     * Barang (dan satuannya) satu untuk semua toko, jadi menghapus barang
     * berlaku di semua toko sekaligus. Ditolak kalau masih ada stok di salah
     * satu toko, supaya stok toko lain tidak ikut hilang dari daftar.
     *
     * @return list<string> "Nama toko (stok)" yang stoknya belum 0
     */
    private function tokoMasihBerstok(int $goodId): array
    {
        $nama = \App\Models\Store::aktif()->pluck('name', 'id');

        return DB::table('good_stocks')->where('good_id', $goodId)->where('last_stock', '!=', 0)
            ->get(['store_id', 'last_stock'])
            ->map(fn ($r) => ($nama[$r->store_id] ?? 'Toko ' . $r->store_id) . ' (' . (float) $r->last_stock . ')')
            ->all();
    }

    public function delete($good_id)
    {
        if ($toko = $this->tokoMasihBerstok((int) $good_id)) {
            session(['alert' => 'error', 'data' => 'Barang tidak dihapus: masih ada stok di ' . implode(', ', $toko) . '. Barang dihapus untuk semua toko, jadi stok semua toko harus 0 dulu.']);

            return redirect()->back();
        }

        $this->deleteGoodBase($good_id);

        session(['alert' => 'delete', 'data' => 'Barang']);

        return redirect('/admin/good/all/all/all/id/desc/20');
    }

    public function exp()
    {
        [$default['type'], $default['color'], $default['data']] = alert();

        $default['page_name'] = 'Barang expired';
        $default['page'] = 'good';
        $default['section'] = 'exp';

        $loadings = $this->expGoodBase();

        return view('admin.layout.page', compact('default', 'loadings'));
    }

    public function stockExport(Request $request)
    {
        // dd($request);die;
        if($request->type == 'delete') return $this->deleteExport($request);
        $goods = [];
        foreach($request->exports as $export)
        {
            $good = Good::find($export);

            array_push($goods, [$good->getDistributor()->name, $good->getFullName(), $good->getPcsSellingPrice()->buy_price, $good->getStock()]);
        }

        return Excel::download(new ZeroStockExport($goods), 'Data Kulak ' . date('Y-m-d') . '.xlsx');
    }

    public function deleteExport(Request $request)
    {
        // dd($request);die;
        $ditolak = [];
        foreach($request->deletes as $delete)
        {
            $good = Good::find($delete);
            if (! $good) continue;
            if ($toko = $this->tokoMasihBerstok((int) $good->id)) {
                $ditolak[] = $good->getFullName() . ': ' . implode(', ', $toko);
                continue;
            }
            $good->delete();
        }

        if ($ditolak) {
            session(['alert' => 'error', 'data' => count($ditolak) . ' barang tidak dihapus karena masih ada stok di toko lain (' . implode('; ', array_slice($ditolak, 0, 5)) . (count($ditolak) > 5 ? '; ...' : '') . ')']);

            return back(302, [], '/admin/good/zeroStock/all/all/all/all/0');
        }

        session(['alert' => 'delete', 'data' => 'Barang']);

        return back(302, [], '/admin/good/zeroStock/all/all/all/all/0');
    }

    public function createPrice($good_id)
    {
        [$default['type'], $default['color'], $default['data']] = alert();

        $default['page_name'] = 'Tambah Harga Barang';
        $default['page'] = 'good';
        $default['section'] = 'create-good-price';

        $good = Good::find($good_id);

        return view('admin.layout.page', compact('default', 'good'));
    }

    public function storePrice($good_id, Request $request)
    {
        $good = $this->storePriceGoodBase('admin', \Auth::user()->id, $good_id, $request);

        session(['alert' => 'add', 'data' => 'Harga barang']);

        return redirect('/admin/good/' . $good->id . '/detail');
    }


    public function editPrice($good_id)
    {
        [$default['type'], $default['color'], $default['data']] = alert();

        $default['page_name'] = 'Ubah Harga Barang';
        $default['page'] = 'good';
        $default['section'] = 'edit-good-price';

        $good = Good::find($good_id);

        // Admin semua toko: harga baru bisa disimpan untuk beberapa toko sekaligus.
        // Toko yang harganya sekarang sama dengan toko aktif dicentang dari awal.
        $semua = null;
        if ($good && SemuaToko::tampil()) {
            $harga = SemuaToko::harga([$good->id]);
            $sama  = [];
            foreach (SemuaToko::toko() as $toko) {
                $sama[(int) $toko->id] = collect($harga)->every(fn ($perToko) => ! collect(SemuaToko::bedaDari($perToko, tokoAktif()))
                    ->contains(fn ($b) => (int) $b['toko']->id === (int) $toko->id));
            }
            $semua = ['harga' => $harga, 'sama' => $sama];
        }

        return view('admin.layout.page', compact('default', 'good', 'semua'));
    }

    public function updatePrice($good_id, Request $request)
    {
        if ($request->boolean('semua_toko') && SemuaToko::tampil()) {
            return $this->updatePriceSemuaToko($good_id, $request);
        }

        $good = $this->updatePriceGoodBase('admin', \Auth::user()->id, $good_id, $request);

        session(['alert' => 'edit', 'data' => 'Harga barang']);

        return redirect('/admin/good/' . $good->id . '/detail');
    }

    /**
     * Simpan harga baru yang sama untuk toko-toko yang dicentang. Tiap toko
     * dijalankan sebagai toko aktif (TokoAktif::pakai), jadi riwayat harga,
     * jurnal laba/penyusutan harga beli (dari stok toko itu), dan harganya
     * milik toko itu, persis seperti mengubah harga dari toko itu sendiri.
     */
    private function updatePriceSemuaToko($good_id, Request $request)
    {
        $valid = SemuaToko::toko()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $request->validate([
            'toko_ids'   => ['required', 'array', 'min:1'],
            'toko_ids.*' => ['integer', \Illuminate\Validation\Rule::in($valid)],
        ], ['toko_ids.required' => 'Pilih minimal satu toko untuk harga baru.']);

        $tokoIds = array_values(array_unique(array_map('intval', $request->input('toko_ids'))));
        $adminId = \Auth::user()->id;

        DB::transaction(function () use ($tokoIds, $good_id, $request, $adminId) {
            foreach ($tokoIds as $id) {
                TokoAktif::pakai($id, fn () => $this->updatePriceGoodBase('admin', $adminId, $good_id, $request));
            }
        });

        $nama = SemuaToko::toko()->whereIn('id', $tokoIds)->pluck('name')->implode(', ');
        session(['alert' => 'edit', 'data' => 'Harga barang di ' . $nama]);

        return redirect('/admin/good/' . $good_id . '/detail');
    }

    public function deletePrice($good_id, $good_unit_id)
    {
        $this->deletePriceGoodBase($good_unit_id);

        session(['alert' => 'delete', 'data' => 'Harga barang']);

        return redirect('/admin/good/' . $good_id . '/detail');
    }

    public function choosePrintDisplay()
    {
        [$default['type'], $default['color'], $default['data']] = alert();

        $default['page_name'] = 'Print Harga Display Barang';
        $default['page'] = 'good';
        $default['section'] = 'choose-print-display';

        return view('admin.layout.page', compact('default'));
    }

    public function printDisplay(Request $request)
    {
        $role = 'admin';

        $goods = $this->printDisplayGoodBase($request);
        
        if($request->type == 'rack')
            return view('layout.good.print-display-rack', compact('role', 'goods'));
        else
            return view('layout.good.print-display-list', compact('role', 'goods'));
    }

    /**
     * Halaman uji cetak label kecil (kertas label No. 112, 8 x 20 mm): beberapa jenis
     * barcode/QR/Data Matrix dicetak berbentuk L (1 baris + 1 kolom) supaya posisi cetak
     * dan ukuran lembar bisa dicek. ?codes=2178,2694 untuk memilih barang sendiri.
     */
    public function labelTest(Request $request)
    {
        $codes = array_values(array_filter(array_map('trim', explode(',', (string) $request->query('codes', '')))));

        if ($codes) {
            $found = Good::whereIn('code', array_slice($codes, 0, 20))->get()->keyBy('code');
            $goods = collect($codes)->map(fn ($c) => $found->get($c))->filter()->values();
        } else {
            // Kode internal pendek (yang tidak punya barcode pabrik) + satu kode 13 digit
            // untuk menguji QR berisi kode panjang.
            $goods = Good::whereRaw("code REGEXP '^[0-9]{3,4}$'")->orderBy('id', 'desc')->limit(6)->get();
            $long  = Good::whereRaw("code REGEXP '^[0-9]{13}$'")->orderBy('id', 'desc')->first();
            if ($long) $goods->push($long);
        }

        $items = $goods->map(fn ($g) => ['code' => (string) $g->code, 'name' => $g->getFullName()])->values();

        return view('layout.good.label-test', ['role' => 'admin', 'items' => $items]);
    }

    /**
     * Bagian nama yang membedakan tiap barang dari barang lain yang namanya paling mirip, sebagai
     * indeks kata [awal, akhir). Kata-kata awal (biasanya jenis) dan akhir (biasanya satuan) yang sama
     * dengan nama termirip tidak termasuk, jadi label nama panjang tetap menampilkan bagian tengah
     * yang berbeda. Contoh: "Mangkok 7" bunga kupu-kupu hijau lusin" -> kata "hijau".
     */
    private function labelNameKeys(array $names): array
    {
        $split = fn ($s) => preg_split('/\s+/u', trim((string) $s), -1, PREG_SPLIT_NO_EMPTY);
        $lower = fn ($s) => mb_strtolower($s);
        $siblings = []; // kata pertama -> nama-nama barang (array kata, huruf kecil)
        $keys = [];

        foreach ($names as $i => $name) {
            $lw = array_map($lower, $split($name));
            $n = count($lw);
            if ($n < 2) {
                $keys[$i] = [0, $n];
                continue;
            }

            $first = $lw[0];
            if (! isset($siblings[$first])) {
                $like = addcslashes($first, '%_\\') . '%';
                $siblings[$first] = Good::with('type')
                    ->where(function ($q) use ($like) {
                        $q->where('name', 'like', $like)
                          ->orWhereHas('type', fn ($t) => $t->where('name', 'like', $like));
                    })
                    ->limit(3000)
                    ->get()
                    ->map(fn ($g) => array_map($lower, $split($g->getFullName())))
                    ->all();
            }

            // Nama termirip: kata awal sama terbanyak + kata akhir sama terbanyak.
            $best = null;
            foreach ($siblings[$first] as $sw) {
                if ($sw === $lw) continue; // barang itu sendiri (atau nama kembar)
                $m = count($sw);
                $p = 0;
                while ($p < $n && $p < $m && $lw[$p] === $sw[$p]) $p++;
                $s = 0;
                while ($s < $n - $p && $s < $m - $p && $lw[$n - 1 - $s] === $sw[$m - 1 - $s]) $s++;
                if ($best === null || $p + $s > $best[0] + $best[1] || ($p + $s === $best[0] + $best[1] && $p > $best[0])) {
                    $best = [$p, $s];
                }
            }

            if ($best === null) {
                $keys[$i] = [1, $n]; // tidak ada yang mirip: cukup tanpa kata pertama (jenis)
                continue;
            }
            [$p, $s] = $best;
            $a = $p;
            $b = $n - $s;
            if ($a >= $b) { // nama ini sama dengan awal+akhir nama lain: tampilkan kata di sambungannya
                $a = max(0, $p - 1);
                $b = min($n, $p + 1);
            }
            $keys[$i] = [$a, $b];
        }

        return $keys;
    }

    /** Pilih barang yang barcodenya dicetak di kertas label No. 112. */
    public function choosePrintBarcode()
    {
        [$default['type'], $default['color'], $default['data']] = alert();

        $default['page_name'] = 'Cetak Barcode Label';
        $default['page'] = 'good';
        $default['section'] = 'choose-print-barcode';

        return view('admin.layout.page', compact('default'));
    }

    /**
     * Daftar loading terbaru untuk dipilih di halaman Cetak Barcode Label.
     * Filter: tanggal loading (from/to) dan kata kunci (ID, distributor, catatan).
     */
    public function barcodeLoadings(Request $request)
    {
        $from    = $request->get('from') ?: date('Y-m-d', strtotime('-30 days'));
        $to      = $request->get('to') ?: date('Y-m-d');
        $keyword = trim((string) $request->get('keyword', ''));

        $query = \App\Models\GoodLoading::query()
            ->leftJoin('distributors', 'distributors.id', '=', 'good_loadings.distributor_id')
            ->whereDate('good_loadings.loading_date', '>=', $from)
            ->whereDate('good_loadings.loading_date', '<=', $to)
            ->select('good_loadings.id', 'good_loadings.loading_date', 'good_loadings.note', 'good_loadings.type',
                'good_loadings.created_at', 'distributors.name as distributor_name')
            ->withCount('details')
            // Loading "by system" (stock opname, reverse transaksi) bukan barang datang.
            ->where(function ($q) {
                $q->whereNull('good_loadings.payment')->orWhere('good_loadings.payment', '!=', 'by system');
            })
            ->where(function ($q) {
                $q->whereNull('good_loadings.checker')->orWhere('good_loadings.checker', '!=', 'Created by system');
            });

        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $like = '%' . $keyword . '%';
                $q->where('distributors.name', 'like', $like)->orWhere('good_loadings.note', 'like', $like);
                if (ctype_digit($keyword)) {
                    $q->orWhere('good_loadings.id', (int) $keyword);
                }
            });
        }

        $loadings = $query->orderBy('good_loadings.loading_date', 'desc')->orderBy('good_loadings.id', 'desc')
            ->limit(100)->get()
            ->map(function ($l) {
                return [
                    'id'          => $l->id,
                    'date'        => displayDate($l->loading_date),
                    'distributor' => $l->distributor_name ?: '-',
                    'note'        => (string) $l->note,
                    'type'        => $l->type,
                    'items'       => $l->details_count,
                ];
            });

        return response()->json(['loadings' => $loadings], 200);
    }

    /**
     * Barang dalam satu loading untuk dicetak barcodenya. Barang yang sama (beda satuan)
     * digabung; "pieces" = jumlah masuk dalam satuan dasar.
     */
    public function barcodeLoadingItems($good_loading_id)
    {
        $loading = \App\Models\GoodLoading::with('distributor')->findOrFail($good_loading_id);

        $details = \App\Models\GoodLoadingDetail::where('good_loading_id', $loading->id)->orderBy('id')->get();
        $unitIds = $details->pluck('good_unit_id')->unique()->values()->all();
        $units = collect();
        foreach (array_chunk($unitIds, 500) as $chunk) {
            $units = $units->merge(\App\Models\GoodUnit::withTrashed()->whereIn('id', $chunk)->get(['id', 'good_id']));
        }
        $units = $units->keyBy('id');

        $goodIds = $units->pluck('good_id')->unique()->values()->all();
        $goods = collect();
        foreach (array_chunk($goodIds, 500) as $chunk) {
            $goods = $goods->merge(Good::withTrashed()->with('type')->whereIn('id', $chunk)->get());
        }
        $goods = $goods->keyBy('id');

        $items = [];
        foreach ($details as $detail) {
            $unit = $units->get($detail->good_unit_id);
            $good = $unit ? $goods->get($unit->good_id) : null;
            if (! $good) {
                continue;
            }
            if (! isset($items[$good->id])) {
                $items[$good->id] = [
                    'id'      => (string) $good->id,
                    'name'    => $good->getFullName(),
                    'code'    => trim((string) $good->code),
                    'deleted' => $good->deleted_at !== null,
                    'pieces'  => 0,
                ];
            }
            $items[$good->id]['pieces'] += (float) $detail->real_quantity;
        }

        foreach ($items as &$item) {
            $item['pieces'] = (int) round($item['pieces']);
        }
        unset($item);

        return response()->json([
            'loading' => [
                'id'          => $loading->id,
                'date'        => displayDate($loading->loading_date),
                'distributor' => optional($loading->distributor)->name ?: '-',
                'note'        => (string) $loading->note,
            ],
            'items' => array_values($items),
        ], 200);
    }

    /**
     * Lembar label siap cetak: tiap barang 2 label bersebelahan (barcode garis + QR), sebanyak
     * jumlah pasang yang dipilih. Posisi mulai dan kalibrasi diatur di halaman itu (browser).
     */
    public function printBarcode(Request $request)
    {
        $ids  = array_values((array) $request->input('ids', []));
        $qtys = array_values((array) $request->input('quantities', []));

        $goods = collect();
        foreach (array_chunk(array_unique(array_map('intval', $ids)), 500) as $chunk) {
            $goods = $goods->merge(Good::whereIn('id', $chunk)->get());
        }
        $goods = $goods->keyBy('id');

        $items = [];
        $skipped = [];
        foreach ($ids as $i => $id) {
            $good = $goods->get((int) $id);
            if (! $good) {
                continue;
            }
            $code = trim((string) $good->code);
            if ($code === '') {
                $skipped[] = $good->getFullName();
                continue;
            }
            $items[] = [
                'code' => $code,
                'name' => $good->getFullName(),
                'qty'  => max(1, min(500, (int) ($qtys[$i] ?? 1))),
            ];
        }

        // Bagian nama yang harus tetap tampil di label (pembeda dari barang yang namanya mirip).
        foreach ($this->labelNameKeys(array_column($items, 'name')) as $i => $key) {
            $items[$i]['key'] = $key;
        }

        return view('layout.good.print-barcode', ['role' => 'admin', 'items' => $items, 'skipped' => $skipped]);
    }

    public function zeroStock($main_category_id, $category_id, $location, $distributor_id, $stock)
    {
        [$default['type'], $default['color'], $default['data']] = alert();

        $default['page_name'] = $stock < 0 ? 'Stok Minus' : 'Stok Habis';
        $default['page'] = 'good';
        $default['section'] = 'zero-stock';

        // Tanpa saringan bisa ribuan barang (halaman tidak selesai dimuat), jadi dibagi per halaman.
        $semua = [$main_category_id, $category_id, $location, $distributor_id] === ['all', 'all', 'all', 'all'];
        $goods = $this->zeroStockGoodBase($main_category_id, $category_id, $location, $distributor_id, $stock, $semua ? 100 : 'all');

        return view('admin.layout.page', compact('default', 'goods', 'main_category_id', 'category_id', 'location', 'distributor_id', 'stock'));
    }

    public function stockOpname()
    {
        [$default['type'], $default['color'], $default['data']] = alert();

        $default['page_name'] = 'Stock Opname Barang';
        $default['page'] = 'good';
        $default['section'] = 'stock-opname';

        return view('admin.layout.page', compact('default'));
    }

    public function storeStockOpname(Request $request)
    {
        $this->storeStockOpnameGoodBase('admin', \Auth::user()->id, $request);

        session(['alert' => 'add', 'data' => 'Stock Opname barang']);

        return redirect('/admin/good/stockOpname');
    }

    public function transfer()
    {
        [$default['type'], $default['color'], $default['data']] = alert();

        $default['page_name'] = 'Transfer Barang';
        $default['page'] = 'good';
        $default['section'] = 'transfer';

        return view('admin.layout.page', compact('default'));
    }

    public function storeTransfer(Request $request)
    {
        $this->storeTransferGoodBase($request);

        session(['alert' => 'add', 'data' => 'Transfer barang']);

        return redirect('/admin/good/transfer');
    }

    public function getTransfer($data)
    {
        $this->getTransferGoodBase($request);

        return api_response('success', 'ok', 200);
    }

    public function wholesalePrice()
    {
        [$default['type'], $default['color'], $default['data']] = alert();

        $default['page_name'] = 'Harga Grosir Barang';
        $default['page'] = 'good';
        $default['section'] = 'wholesale';

        $goods = $this->wholesalePriceGoodBase();

        return view('admin.layout.page', compact('default', 'goods'));
    }

    public function changeName()
    {
        [$default['type'], $default['color'], $default['data']] = alert();

        $default['page_name'] = 'Ganti Nama Barang';
        $default['page'] = 'good';
        $default['section'] = 'change-name';

        return view('admin.layout.page', compact('default'));
    }

    public function changeNameImport(Request $request)
    {
        $this->changeNameImportGoodBase($request);

        session(['alert' => 'edit', 'data' => 'Nama Barang']);

        return redirect('/admin/good/all/all/all/id/desc/20');
    }

    public function changeDist($good_id, Request $request)
    {
        $result = $this->changeDistGoodBase($good_id, $request);

        return response()->json([
            "result"  => $result
        ], 200);
    }
}
