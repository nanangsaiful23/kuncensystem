<?php

namespace App\Http\Controllers\Base;

use Illuminate\Http\Request;
use App\Imports\LoadingImport;
use Maatwebsite\Excel\Facades\Excel;

use App\Models\Account;
use App\Models\ActionLog;
use App\Models\Distributor;
use App\Models\Good;
use App\Models\GoodLoading;
use App\Models\GoodLoadingDetail;
use App\Models\GoodPrice;
use App\Models\GoodUnit;
use App\Models\Journal;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\Unit;
use App\Services\TutupKasir;
use Illuminate\Validation\ValidationException;

trait GoodLoadingControllerBase
{
    /**
     * Kolom per baris di form Tambah Loading. Form mengirim semuanya sebagai
     * satu field JSON (rows_json) supaya loading besar tidak terpotong batas
     * max_input_vars PHP (bawaan 1000 isian: 17 kolom x 60 baris sudah lewat).
     */
    private static array $kolomBarisLoading = [
        'names', 'name_temps', 'name_changed', 'nota_names', 'nota_codes', 'nota_unit_qtys', 'nota_qtys',
        'barcodes', 'exp_dates', 'quantities', 'units', 'old_stocks', 'new_stocks', 'prices', 'total_prices',
        'sell_prices', 'base_qtys', 'acuan',
    ];

    /** Baris terbanyak dalam satu loading. */
    private static int $maksBarisLoading = 2000;

    /**
     * rows_json (kolom => daftar nilai per baris) dibongkar menjadi array
     * names[], prices[], ... seperti kiriman form biasa. Jumlah baris yang
     * sampai harus sama dengan row_count dari form, dan semua kolom utama
     * harus sama panjang: kalau tidak, data terpotong dan tidak ada yang
     * disimpan (isian form dikembalikan).
     */
    private function bongkarBarisLoading(Request $request): void
    {
        $terpotong = 'Tidak ada yang disimpan; isian form dikembalikan, klik Simpan sekali lagi.';

        if ($request->has('rows_json')) {
            $kolom = json_decode((string) $request->input('rows_json'), true);
            if (! is_array($kolom)) {
                throw ValidationException::withMessages(['rows' => 'Data barang loading tidak terbaca (rusak atau terpotong di jalan). ' . $terpotong]);
            }
            $merge = [];
            foreach (self::$kolomBarisLoading as $k) {
                if (! array_key_exists($k, $kolom)) {
                    continue;
                }
                if (! is_array($kolom[$k]) || ! array_is_list($kolom[$k])) {
                    throw ValidationException::withMessages(['rows' => 'Data barang loading tidak terbaca (kolom ' . $k . '). ' . $terpotong]);
                }
                // seperti middleware TrimStrings + ConvertEmptyStringsToNull pada isian form biasa
                $merge[$k] = array_map(function ($v) {
                    if (is_string($v)) {
                        $v = trim($v);

                        return $v === '' ? null : $v;
                    }

                    return is_scalar($v) ? $v : null;
                }, $kolom[$k]);
            }
            $request->merge($merge);

            $sampai  = count($merge['names'] ?? []);
            $dikirim = (int) $request->input('row_count', -1);
            if ($sampai !== $dikirim) {
                throw ValidationException::withMessages(['rows' =>
                    "Baris barang yang sampai di server ($sampai) tidak sama dengan yang dikirim form ($dikirim). " . $terpotong]);
            }
        }

        $jumlah = count((array) $request->input('names', []));
        if ($jumlah > self::$maksBarisLoading) {
            throw ValidationException::withMessages(['rows' =>
                "Terlalu banyak baris barang ($jumlah); maksimal " . self::$maksBarisLoading . ' baris per loading. Pecah menjadi dua loading.']);
        }
        foreach (['units', 'quantities', 'prices', 'sell_prices'] as $k) {
            $ada = count((array) $request->input($k, []));
            if ($ada !== $jumlah) {
                throw ValidationException::withMessages(['rows' =>
                    "Data barang terpotong: $jumlah baris barang tetapi $ada isian $k (biasanya karena baris terlalu banyak untuk batas server). " . $terpotong]);
            }
        }
    }

    /**
     * Harga beli dasar (per kg/pcs, lihat HargaBeliDasar) tiap barang di form.
     * Sumbernya baris acuan dari form (acuan=1: baris yang harga belinya
     * terakhir diketik), lalu baris satuan dasar barang, lalu baris satuan
     * terbesar: harga dasar = harga baris itu / isi satuannya. Semua baris
     * barang itu harus = harga dasar x isi satuannya. Perubahan lebih dari
     * batas persen harus dikonfirmasi (konfirmasi_harga=1).
     *
     * @return array<int, array{good: Good, lama: float, baru: float, isi: array<int, float>}> good_id => ...
     */
    private function hargaDasarLoading(array $data, array $rows, bool $konfirmasi): array
    {
        $units = Unit::whereIn('id', array_filter(array_column($rows, 1)))->get(['id', 'name', 'quantity', 'base'])->keyBy('id');

        $perBarang = [];
        foreach ($rows as $i => [$name, $unit_id]) {
            $unit = $units[$unit_id] ?? null;
            $isi  = (float) optional($unit)->quantity;
            if ($isi <= 0) {
                throw ValidationException::withMessages(['units' => trim($name) . ': satuan belum dipilih atau isi satuannya 0.']);
            }
            $perBarang[(int) $data['names'][$i]][] = [
                'isi' => $isi, 'harga' => (float) ($data['prices'][$i] ?? 0), 'acuan' => (string) ($data['acuan'][$i] ?? '') === '1',
                'unit_id' => (int) $unit_id,
                'label' => trim($name) . ' (' . $unit->name . ')',
            ];
        }

        $hasil = [];
        $salah = [];
        $besar = [];
        foreach ($perBarang as $gid => $baris) {
            $good  = Good::find($gid);
            $acuan = collect($baris)->first(fn ($b) => $b['acuan'])
                ?? collect($baris)->first(fn ($b) => $b['unit_id'] === (int) optional($good->base_unit())->unit_id)
                ?? collect($baris)->sortByDesc('isi')->first();
            $dasar = $acuan['harga'] / $acuan['isi'];

            $per  = \App\Services\HargaBeliDasar::namaDasar($good);
            foreach ($baris as $b) {
                if (! \App\Services\HargaBeliDasar::cocok($b['harga'], $dasar, $b['isi'])) {
                    $salah[] = $b['label'] . ': harga beli ' . showRupiah($b['harga']) . ', seharusnya '
                        . showRupiah(\App\Services\HargaBeliDasar::hargaSatuan($dasar, $b['isi'])) . ' (' . showRupiah($dasar) . ' per ' . $per . ')';
                }
            }

            // Satuan yang baru ditambahkan di form harus sejenis dengan satuan barang itu (kg, pcs, meter).
            $punya = GoodUnit::with('unit')->where('good_id', $gid)->get()->pluck('unit')->filter();
            $jenis = $punya->map(fn ($u) => strtolower(trim((string) $u->base)))->unique();
            foreach ($baris as $b) {
                if ($punya->isNotEmpty() && ! $punya->contains('id', $b['unit_id'])
                    && ! $jenis->contains(strtolower(trim((string) $units[$b['unit_id']]->base)))) {
                    throw ValidationException::withMessages(['units' =>
                        $b['label'] . ': satuan baru harus sejenis dengan satuan barang ini (' . $jenis->implode(', ') . ').']);
                }
            }

            $lama = \App\Services\HargaBeliDasar::dariBarang($good);
            if (\App\Services\HargaBeliDasar::melewatiBatas($lama, $dasar)) {
                $persen  = \App\Services\HargaBeliDasar::persenBerubah($lama, $dasar);
                $besar[] = trim($baris[0]['label']) . ': per ' . $per . ' ' . showRupiah($lama) . ' → ' . showRupiah($dasar)
                    . ' (' . ($persen > 0 ? 'naik ' : 'turun ') . round(abs($persen)) . '%)';
            }
            $hasil[$gid] = ['good' => $good, 'lama' => $lama, 'baru' => $dasar];
        }

        if ($salah) {
            throw ValidationException::withMessages(['harga' => array_merge(
                ['Harga beli antarsatuan tidak cocok. Harga beli tiap satuan harus = harga per kg/pcs x isi satuannya:'], $salah)]);
        }
        if ($besar && ! $konfirmasi) {
            throw ValidationException::withMessages(['konfirmasi_harga' => array_merge(
                ['Harga beli dasar berubah lebih dari ' . \App\Services\HargaBeliDasar::batasPersen() . '%. Periksa satuan dan harga belinya; kalau sudah benar, simpan lagi lalu setujui peringatannya:'], $besar)]);
        }

        return $hasil;
    }

    /**
     * Isi barang $data sama persis dengan loading $loading (barang, satuan,
     * jumlah, harga beli)? Dipakai untuk menolak simpan ganda (klik Simpan
     * dua kali), bukan dua pembelian berbeda dengan catatan yang sama.
     */
    private function isiLoadingSama(GoodLoading $loading, array $data): bool
    {
        $kunci = fn ($good, $unit, $qty, $price) => (int) $good . '|' . (int) $unit . '|' . round((float) $qty, 2) . '|' . round((float) $price, 2);

        $baru = [];
        foreach ($data['names'] ?? [] as $i => $good_id) {
            if ($good_id != null) {
                $baru[] = $kunci($good_id, $data['units'][$i] ?? 0, $data['quantities'][$i] ?? 0, $data['prices'][$i] ?? 0);
            }
        }
        $lama = \Illuminate\Support\Facades\DB::table('good_loading_details')
            ->join('good_units', 'good_units.id', '=', 'good_loading_details.good_unit_id')
            ->where('good_loading_details.good_loading_id', $loading->id)
            ->whereNull('good_loading_details.deleted_at')
            ->get(['good_units.good_id', 'good_units.unit_id', 'good_loading_details.quantity', 'good_loading_details.price'])
            ->map(fn ($d) => $kunci($d->good_id, $d->unit_id, $d->quantity, $d->price))
            ->all();

        sort($baru);
        sort($lama);

        return $baru === $lama;
    }

    /** Buy value of the goods in a loading: sum of quantity x price of its lines. */
    private function loadingGoodsValue(GoodLoading $good_loading): float
    {
        return (float) GoodLoadingDetail::where('good_loading_id', $good_loading->id)
                                        ->selectRaw('coalesce(sum(quantity * price), 0) as total')
                                        ->value('total');
    }

    /**
     * The total of a loading is rounded up to 500/1000 when paid in cash,
     * but the goods are only worth the sum of their lines. Inventory is
     * journaled at the value of the goods (see the main journal); the
     * rounding goes to Biaya Lain-lain (paid more) or Pendapatan Lain-lain
     * (paid less) in its own journal, kept in step on every save.
     */
    private function syncLoadingRoundingJournal(GoodLoading $good_loading, $credit_account_id, $journal_date): void
    {
        Journal::where('type', 'good_loading_rounding')->where('type_id', $good_loading->id)->get()->each->delete();

        $difference = round((float) unformatNumber($good_loading->total_item_price) - $this->loadingGoodsValue($good_loading), 2);

        if (abs($difference) < 0.01) {
            return;
        }

        // Potongan nota ikut di jurnal ini: totalnya sudah dikurangi potongan, nilai barangnya tidak.
        $discount = $good_loading->potonganNota();
        if ($discount <= 0) {
            $name = 'Selisih pembulatan loading ID ' . $good_loading->id;
        } elseif (abs($difference + $discount) < 0.01) {
            $name = 'Potongan nota loading ID ' . $good_loading->id;
        } else {
            $name = 'Potongan nota & selisih pembulatan loading ID ' . $good_loading->id;
        }

        Journal::create([
            'type'              => 'good_loading_rounding',
            'type_id'           => $good_loading->id,
            'journal_date'      => $journal_date,
            'name'              => $name,
            'debit_account_id'  => $difference > 0 ? Account::where('code', '5223')->first()->id : $credit_account_id,
            'debit'             => abs($difference),
            'credit_account_id' => $difference > 0 ? $credit_account_id : Account::where('code', '6101')->first()->id,
            'credit'            => abs($difference),
        ]);
    }

public function indexGoodLoadingBase($start_date, $end_date, $distributor_id, $pagination)
    {
        if($distributor_id == "all")
        {
            if($pagination == 'all')
            {
                $good_loadings = GoodLoading::whereDate('good_loadings.created_at', '>=', $start_date)
                                            ->whereDate('good_loadings.created_at', '<=', $end_date) 
                                            ->orderBy('good_loadings.loading_date','asc')
                                            ->get();

                $cash          = GoodLoading::whereDate('good_loadings.created_at', '>=', $start_date)
                                            ->whereDate('good_loadings.created_at', '<=', $end_date) 
                                            ->where('payment', '1111')
                                            ->orderBy('good_loadings.loading_date','asc')
                                            ->get();
            }
            else
            {
                $good_loadings = GoodLoading::whereDate('good_loadings.created_at', '>=', $start_date)
                                            ->whereDate('good_loadings.created_at', '<=', $end_date)
                                            ->orderBy('good_loadings.loading_date','asc')
                                            ->paginate($pagination);

                $cash          = GoodLoading::whereDate('good_loadings.created_at', '>=', $start_date)
                                            ->whereDate('good_loadings.created_at', '<=', $end_date)
                                            ->where('payment', '1111')
                                            ->orderBy('good_loadings.loading_date','asc')
                                            ->paginate($pagination);
            }
        }
        else
        {
            if($pagination == 'all')
            {
                $good_loadings = GoodLoading::whereDate('good_loadings.created_at', '>=', $start_date)
                                            ->whereDate('good_loadings.created_at', '<=', $end_date)
                                            ->where('good_loadings.distributor_id', $distributor_id)
                                            ->orderBy('good_loadings.loading_date','asc')
                                            ->get(); 

                $cash          = GoodLoading::whereDate('good_loadings.created_at', '>=', $start_date)
                                            ->whereDate('good_loadings.created_at', '<=', $end_date)
                                            ->where('good_loadings.distributor_id', $distributor_id)
                                            ->where('payment', '1111')
                                            ->orderBy('good_loadings.loading_date','asc')
                                            ->get();
            }
            else
            {
                $good_loadings = GoodLoading::whereDate('good_loadings.created_at', '>=', $start_date)
                                            ->whereDate('good_loadings.created_at', '<=', $end_date)
                                            ->where('good_loadings.distributor_id', $distributor_id)
                                            ->orderBy('good_loadings.loading_date','asc')
                                            ->paginate($pagination);

                $cash          = GoodLoading::whereDate('good_loadings.created_at', '>=', $start_date)
                                            ->whereDate('good_loadings.created_at', '<=', $end_date)
                                            ->where('good_loadings.distributor_id', $distributor_id)
                                            ->where('payment', '1111')
                                            ->orderBy('good_loadings.loading_date','asc')
                                            ->paginate($pagination);
            }
        }

        return [$good_loadings, $cash];
    }

    /**
     * Prices, quantities and totals arrive in whatever style the form shows
     * ("12.500", "12,500", "12500.00"). Turn them into plain numbers once,
     * before anything reads them (see parseNumber()).
     */
    private function normalizeLoadingNumbers(Request $request): void
    {
        $merge = [];
        foreach (['prices', 'sell_prices', 'quantities', 'total_prices'] as $field) {
            $values = $request->input($field);
            if (is_array($values)) {
                $merge[$field] = array_map(fn ($v) => ($v === null || $v === '') ? $v : (parseNumber($v) ?? 0), $values);
            }
        }
        foreach (['total_item_price', 'discount'] as $field) {
            if ($request->has($field)) {
                $merge[$field] = parseNumber($request->input($field)) ?? 0;
            }
        }
        $request->merge($merge);
    }

    /**
     * Harga beli dan harga jual tiap baris loading harus benar sebelum
     * disimpan (lihat buySellPriceProblem()). $rows: indeks baris yang
     * disimpan => [nama barang, id satuan].
     */
    private function checkLoadingPrices(array $data, array $rows): void
    {
        $unit_names = Unit::whereIn('id', array_filter(array_column($rows, 1)))->pluck('name', 'id');

        $checks = [];
        foreach ($rows as $i => [$name, $unit_id]) {
            $checks[] = [
                'label' => trim($name) . ' (' . ($unit_names[$unit_id] ?? 'satuan ?') . ')',
                'buy'   => $data['prices'][$i] ?? null,
                'sell'  => $data['sell_prices'][$i] ?? null,
            ];
        }

        abortOnBadPrices($checks);
    }

    /**
     * Laci Tutup Kasir asal uang loading (good_loadings.cash_drawer), hanya untuk
     * pembayaran 1111 Kas di Tangan: perkiraan isi laci itu ikut berkurang.
     * Wajib saat tambah loading; saat ubah boleh kosong (loading lama).
     * Pilihannya dari TutupKasir::pilihanLaci(). null = tidak dicatat.
     */
    private function laciLoadingDariForm(Request $request, bool $wajib, ?string $tersimpan = null): ?string
    {
        if (! GoodLoading::punyaKolomLaci() || (string) $request->input('payment') !== TutupKasir::KAS_DI_TANGAN) {
            return null;
        }

        $laci = trim((string) $request->input('cash_drawer', ''));
        if ($laci === '') {
            if ($wajib) {
                throw ValidationException::withMessages(['cash_drawer' =>
                    'Pilih "Diambil dari laci/kasir": loading dengan pembayaran 1111 Kas di Tangan mengurangi uang di laci kasir itu.']);
            }

            return null;
        }
        if (! array_key_exists($laci, TutupKasir::pilihanLaci($tersimpan))) {
            throw ValidationException::withMessages(['cash_drawer' => 'Laci/kasir yang dipilih tidak dikenal. Pilih ulang dari daftar.']);
        }

        return $laci;
    }

    /**
     * Potongan nota (good_loadings.discount): potongan di bawah total nota
     * distributor, bukan per barang. Harga beli tiap barang tetap seperti di
     * nota; yang dibayar = jumlah barang - potongan. Selisihnya dengan nilai
     * barang dijurnal ke 6101 Pendapatan Lain-lain (syncLoadingRoundingJournal).
     * $goods_total: jumlah harga semua baris di form.
     */
    private function potonganNotaDariForm(array $data, float $goods_total): float
    {
        if (! GoodLoading::punyaKolomPotongan()) {
            return 0.0;
        }

        $discount = round((float) ($data['discount'] ?? 0), 2);
        if ($discount < 0) {
            throw ValidationException::withMessages(['discount' => 'Potongan nota tidak boleh minus.']);
        }
        if ($discount > 0 && $discount >= $goods_total) {
            throw ValidationException::withMessages(['discount' =>
                'Potongan nota (' . showRupiah($discount) . ') harus lebih kecil dari jumlah harga barang (' . showRupiah($goods_total) . ').']);
        }

        return $discount;
    }

    public function storeGoodLoadingBase($role, $role_id, $type, Request $request)
    {
        $this->bongkarBarisLoading($request);
        $this->normalizeLoadingNumbers($request);
        $data = $request->input();

        $rows = [];
        foreach ($data['names'] ?? [] as $i => $good_id) {
            if ($good_id != null) {
                $rows[$i] = [$data['name_temps'][$i] ?? ('Barang ID ' . $good_id), $data['units'][$i] ?? null];
            }
        }
        $this->checkLoadingPrices($data, $rows);
        $harga_dasar = $this->hargaDasarLoading($data, $rows, $request->boolean('konfirmasi_harga'));
        $cash_drawer = $this->laciLoadingDariForm($request, true);

        // if($type == 'internal')
        //     $data['distributor_name'] = 'Loading internal';

        if($data['distributor_name'] != null)
        {
            $distributor = Distributor::where('name', $data['distributor_name'])->first();

            if($distributor == null)
            {
                $data_distributor['name'] = $data['distributor_name'];

                $distributor = Distributor::create($data_distributor);
            }
            $data['distributor_id'] = $distributor->id;
        }

        // total_item_price dari form = jumlah harga barang; yang dibayar dikurangi potongan nota
        $discount = $this->potonganNotaDariForm($data, (float) $data['total_item_price']);
        $total_item_price = round((float) $data['total_item_price'] - $discount, 2);
        $data_loading['note']      = $data['note'];
        $data_loading['total_item_price'] = $total_item_price;
        if (GoodLoading::punyaKolomPotongan()) {
            $data_loading['discount'] = $discount;
        }
        if($data['payment'] != '1112')
        {
            if($total_item_price % 1000 > 0 && $total_item_price % 1000 <= 500 && $total_item_price > 1000)
            {
                $data_loading['total_item_price'] = intval($total_item_price / 1000) * 1000 + 500;
                $data_loading['note'] .= " (pembulatan dari " . $total_item_price . ")";
            }
            elseif($total_item_price % 1000 > 500 && $total_item_price > 1000)
            {
                $data_loading['total_item_price'] = intval($total_item_price / 1000) * 1000 + 1000;
                $data_loading['note'] .= " (pembulatan dari " . $total_item_price . ")";
            }
        }

        $data_loading['role']         = $role;
        $data_loading['role_id']      = $role_id;
        $data_loading['checker']      = $data['checker'];
        $data_loading['loading_date'] = $data['loading_date'];
        $data_loading['distributor_id']   = $data['distributor_id'];
        // $data_loading['total_item_price'] = unformatNumber($total_item_price);
        $data_loading['payment']      = $data['payment'];
        $data_loading['type']         = $type;
        if (GoodLoading::punyaKolomLaci()) {
            $data_loading['cash_drawer'] = $cash_drawer;
        }

        // Simpan ganda (Simpan terklik dua kali): kepala DAN isi barang sama persis
        // dengan loading terakhir. Ditolak dengan pesan, bukan diam-diam membuka
        // loading lama; pembelian kedua dengan catatan sama tapi barang beda tetap tersimpan.
        $last_loading = GoodLoading::orderBy('id', 'desc')->first();

        if($last_loading && $last_loading->distributor_id == $data_loading['distributor_id'] && $last_loading->loading_date == $data_loading['loading_date'] && $last_loading->total_item_price == $data_loading['total_item_price'] && $last_loading->note == $data_loading['note'] && $this->isiLoadingSama($last_loading, $data))
        {
            throw ValidationException::withMessages(['ganda' =>
                'Loading tidak disimpan: sama persis dengan loading ID ' . $last_loading->id . ' yang sudah tersimpan (distributor, tanggal, total, catatan, dan semua barangnya sama). '
                . 'Buka /admin/good-loading/' . $last_loading->id . '/detail untuk memeriksanya. Kalau ini memang pembelian kedua, ubah catatannya lalu simpan lagi.']);
        }
        else
        {
            if($type == 'transaction-internal')
            {
                #tabel transaction
                $data_transaction['type'] = '1131';
                $data_transaction['role'] = $role;
                $data_transaction['role_id'] = $role_id;
                $data_transaction['member_id'] = 1;
                $data_transaction['total_item_price'] = unformatNumber($data_loading['total_item_price']);
                $data_transaction['total_discount_price'] = 0;
                $data_transaction['total_sum_price'] = unformatNumber($data_loading['total_item_price']);
                $data_transaction['money_paid'] = unformatNumber($data_loading['total_item_price']);
                $data_transaction['money_returned'] = 0;
                $data_transaction['payment'] = $data_loading['payment'];
                $data_transaction['note']    = $data_loading['note'] ;

                $transaction = Transaction::create($data_transaction);
                $data_detail['transaction_id'] = $transaction->id;
                $hpp = 0;
            }

            $good_loading = GoodLoading::create($data_loading);
            $laba_goods = [];
            $satuan_baru = []; // good_id => id good_unit yang baru dibuat

            for($i = 0; $i < sizeof($data['names']); $i++) 
            { 
                if($data['names'][$i] != null)
                {
                    $good = Good::find($data['names'][$i]);
                    $data_good['code'] = $data['barcodes'][$i];
                    // Nama di tabel loading adalah nama lengkap ("Jenis nama"); simpan tanpa awalan jenisnya.
                    $data_good['name'] = Good::nameWithoutType($good->getType(), $data['name_temps'][$i]);

                    if($type != 'internal')
                    {
                        $data_good['last_distributor_id'] = $data['distributor_id'];
                    }

                    $good->update($data_good);

                    $good_unit = GoodUnit::where('good_id', $data['names'][$i])
                                         ->where('unit_id', $data['units'][$i])
                                         ->first();

                    // Harga beli satuan = harga beli dasar barang (per kg/pcs) x isi satuan.
                    $dasar     = $harga_dasar[(int) $data['names'][$i]];
                    $isi       = (float) Unit::where('id', $data['units'][$i])->value('quantity');
                    $buy_price = \App\Services\HargaBeliDasar::hargaSatuan($dasar['baru'], $isi);

                    // Selisih nilai persediaan dari harga dasar lama ke baru: sekali per barang.
                    if (! in_array($good->id, $laba_goods)) {
                        \App\Services\HargaBeliDasar::jurnalSelisih(
                            $good, $dasar['lama'], $dasar['baru'], (float) $good->getStockWoLastLoad($good_loading->id),
                            'loading barang ' . $good_loading->distributor->name . ' tanggal ' . displayDate($good_loading->loading_date) . ', ID loading ' . $good_loading->id
                        );
                        $laba_goods[] = $good->id;
                    }

                    if($good_unit)
                    {
                        if($good_unit->selling_price != $data['sell_prices'][$i])
                        {
                            $data_price['role']         = $role;
                            $data_price['role_id']      = $role_id;
                            $data_price['good_unit_id'] = $good_unit->id;
                            $data_price['old_buy_price']    = $good_unit->buy_price;
                            $data_price['recent_buy_price'] = $buy_price;
                            $data_price['old_price']    = $good_unit->selling_price;
                            $data_price['recent_price'] = $data['sell_prices'][$i];
                            $data_price['reason']       = 'Diubah saat loading';

                            GoodPrice::create($data_price);
                        }

                        $data_unit['good_id']       = $data['names'][$i];
                        $data_unit['unit_id']       = $data['units'][$i];
                        $data_unit['buy_price']     = $buy_price;
                        $data_unit['selling_price'] = $data['sell_prices'][$i];

                        $good_unit->update($data_unit);
                    }
                    else
                    {
                        $data_unit['good_id']       = $data['names'][$i];
                        $data_unit['unit_id']       = $data['units'][$i];
                        $data_unit['buy_price']     = $buy_price;
                        $data_unit['selling_price'] = $data['sell_prices'][$i];

                        $good_unit = GoodUnit::create($data_unit);
                        $satuan_baru[$good->id][] = $good_unit->id;

                        $data_price['role']         = $role;
                        $data_price['role_id']      = $role_id;
                        $data_price['good_unit_id'] = $good_unit->id;
                        $data_price['old_price']    = $good_unit->selling_price;
                        $data_price['recent_price'] = $data['sell_prices'][$i];
                        $data_price['reason']       = 'Harga pertama';

                        GoodPrice::create($data_price);
                    }

                    $data_detail['good_loading_id'] = $good_loading->id;
                    $data_detail['good_unit_id']    = $good_unit->id;
                    $data_detail['last_stock']      = $data['old_stocks'][$i];
                    $data_detail['quantity']        = $data['quantities'][$i];
                    $data_detail['real_quantity']   = $data['quantities'][$i] * $good_unit->unit->quantity;
                    $data_detail['price']           = $data['prices'][$i];
                    $data_detail['selling_price']   = $data['sell_prices'][$i];
                    $data_detail['expiry_date']     = $data['exp_dates'][$i];

                    GoodLoadingDetail::create($data_detail);


                    if($type == 'transaction-internal')
                    {
                        $data_detail['good_unit_id']   = $good_unit->id;
                        $data_detail['type']           = $request->type;
                        $data_detail['quantity']       = $data_detail['quantity'] ;
                        $data_detail['real_quantity']  = $data_detail['real_quantity'] ;
                        $data_detail['buy_price']      = $data_detail['price'] ;
                        $data_detail['selling_price']  = $data_detail['selling_price'] ;
                        $data_detail['discount_price'] = 0;
                        $data_detail['sum_price']      = $data_detail['quantity'] * $data_detail['buy_price'];

                        TransactionDetail::create($data_detail);

                        $hpp += $data_detail['sum_price'];
                    }

                    // Stok (good_stocks) dihitung ulang dari detail loading/transaksi di atas (lihat StockService).

                    // Barang discontinued yang di-loading lagi (mis. barang musiman) otomatis aktif kembali.
                    // Loading & transaksi internal tidak dihitung: barangnya langsung terpakai, stok tidak bertambah.
                    if ($type != 'transaction-internal' && $good->is_discontinued && $data_detail['real_quantity'] > 0) {
                        $good->update([
                            'is_discontinued'     => 0,
                            'discontinued_at'     => null,
                            'discontinued_reason' => null,
                            'discontinued_by'     => null,
                        ]);
                    }
                }
            }

            // Satuan lain barang itu yang tidak ada di form ikut harga dasar baru.
            foreach ($harga_dasar as $dasar) {
                foreach (GoodUnit::with('unit')->where('good_id', $dasar['good']->id)->get() as $lain) {
                    $isi = (float) optional($lain->unit)->quantity;
                    if ($isi > 0 && abs((float) $lain->buy_price - \App\Services\HargaBeliDasar::hargaSatuan($dasar['baru'], $isi)) >= 0.005) {
                        $lain->update(['buy_price' => \App\Services\HargaBeliDasar::hargaSatuan($dasar['baru'], $isi)]);
                    }
                }
            }

            // Satuan yang ditambahkan lewat form ini langsung ada di semua toko.
            foreach ($satuan_baru as $good_id => $good_unit_ids) {
                \App\Services\HargaBeliDasar::satuanBaruSemuaToko(Good::find($good_id), $good_unit_ids);
            }

            #tabel journal 
            $account = Account::where('code', $data['payment'])->first();

            $data_journal['type']               = 'good_loading';
            $data_journal['type_id']            = $good_loading->id;
            $data_journal['journal_date']       = $data['loading_date'];
            $data_journal['name']               = 'Loading barang ' . $good_loading->distributor->name . ' tanggal ' . displayDate($good_loading->loading_date) . '(ID loading ' . $good_loading->id . ')';
            $data_journal['debit_account_id']   = Account::where('code', '1141')->first()->id;
            $data_journal['debit']              = $this->loadingGoodsValue($good_loading);
            $data_journal['credit_account_id']  = $account->id;
            $data_journal['credit']             = $data_journal['debit'];

            Journal::create($data_journal);
            $this->syncLoadingRoundingJournal($good_loading, $account->id, $data['loading_date']);

            if($type == 'transaction-internal')
            {
               #journal penyusutan barang
                if($request->type == '5215')
                {
                    $data_pb['type']               = 'penyusutan';
                    $data_pb['type_id']            = $transaction->id;
                    $data_pb['journal_date']       = date('Y-m-d');
                    $data_pb['name']               = 'Barang hilang (ID transaksi ' . $transaction->id . ')';
                    $data_pb['debit_account_id']   = Account::where('code', '5215')->first()->id;
                    $data_pb['debit']              = $hpp;
                    $data_pb['credit_account_id']  = Account::where('code', '1141')->first()->id;
                    $data_pb['credit']             = $hpp;

                    Journal::create($data_pb);
                }

                #journal operasional toko
                if($request->type == '5220')
                {
                    $data_op['type']               = 'operasional';
                    $data_op['type_id']            = $transaction->id;
                    $data_op['journal_date']       = date('Y-m-d');
                    $data_op['name']               = 'Biaya operasional toko (ID transaksi' . $transaction->id . ')';
                    $data_op['debit_account_id']   = Account::where('code', '5220')->first()->id;
                    $data_op['debit']              = $hpp;
                    $data_op['credit_account_id']  = Account::where('code', '1141')->first()->id;
                    $data_op['credit']             = $hpp;

                    Journal::create($data_op);
                }

                #journal hutang dagang
                if($request->type == '2101')
                {
                    $distributor = Distributor::find($request->distributor_id);

                    $data_ud['type']               = 'hutang dagang ' . $distributor->id;
                    $data_ud['type_id']            = $transaction->id;
                    $data_ud['journal_date']       = date('Y-m-d');
                    $data_ud['name']               = 'Hutang dagang distributor ' . $distributor->name . ' (ID transaksi ' . $transaction->id . ')';
                    $data_ud['debit_account_id']   = Account::where('code', '2101')->first()->id;
                    $data_ud['debit']              = $hpp;
                    $data_ud['credit_account_id']  = Account::where('code', '1141')->first()->id;
                    $data_ud['credit']             = $hpp;

                    Journal::create($data_ud);
                }

                #journal piutang dagang
                if($request->type == '1131')
                {
                    $distributor = Distributor::find($request->distributor_id);

                    $data_ud['type']               = 'piutang dagang ' . $distributor->id;
                    $data_ud['type_id']            = $transaction->id;
                    $data_ud['journal_date']       = date('Y-m-d');
                    $data_ud['name']               = 'Piutang dagang distributor ' . $distributor->name . ' (ID transaksi ' . $transaction->id . ')';
                    $data_ud['debit_account_id']   = Account::where('code', '1131')->first()->id;
                    $data_ud['debit']              = $hpp;
                    $data_ud['credit_account_id']  = Account::where('code', '1141')->first()->id;
                    $data_ud['credit']             = $hpp;

                    Journal::create($data_ud);
                }

                #journal modal pemilik
                if($request->type == '3001')
                {
                    $data_ud['type']               = 'modal pemilik';
                    $data_ud['type_id']            = $transaction->id;
                    $data_ud['journal_date']       = date('Y-m-d');
                    $data_ud['name']               = 'Modal pemilik transaksi internal (ID transaksi ' . $transaction->id . ')';
                    $data_ud['debit_account_id']   = Account::where('code', '3001')->first()->id;
                    $data_ud['debit']              = $hpp;
                    $data_ud['credit_account_id']  = Account::where('code', '1141')->first()->id;
                    $data_ud['credit']             = $hpp;

                    Journal::create($data_ud);
                } 
            }
            
            return $good_loading;
        }
    }

    public function storeExcelGoodLoadingBase($role, $role_id, Request $request)
    {
        // $data = $request
        if($request->hasFile('file')) 
        {
            $distributor = Distributor::where('name', $request->distributor_name)->first();

            if($distributor == null)
            {
                if($request->distributor_id == null || $request->distributor_id == 'null')
                {
                    $data_distributor['name'] = $request->distributor_name;

                    $distributor = Distributor::create($data_distributor);
                }
                else
                {
                    $distributor = Distributor::find($request->distributor_id);
                }
            }

            $data_loading['role']             = $role;
            $data_loading['role_id']          = $role_id;
            $data_loading['checker']          = "Upload by sistem";
            $data_loading['loading_date']     = date('Y-m-d');
            $data_loading['distributor_id']   = $distributor->id;
            $data_loading['total_item_price'] = parseNumber($request->total_item_price) ?? 0;
            $data_loading['note']             = "Upload by sistem";
            $data_loading['payment']          = "cash";

            $good_loading = GoodLoading::create($data_loading);
            Excel::import(new LoadingImport($role, $role_id, $good_loading->id), $request->file('file'));

            #tabel journal 
            $data_journal['type']               = 'good_loading';
            $data_journal['type_id']            = $good_loading->id;
            $data_journal['journal_date']       = date('Y-m-d');
            $data_journal['name']               = 'Loading barang ' . $good_loading->distributor->name . ' tanggal ' . displayDate($good_loading->loading_date) . ' (ID loading ' . $good_loading->id . ')';
            $data_journal['debit_account_id']   = Account::where('code', '1141')->first()->id;
            $data_journal['debit']              = $this->loadingGoodsValue($good_loading);
            $data_journal['credit_account_id']  = Account::where('code', '3001')->first()->id; #modal awal pas pertama upload barang
            $data_journal['credit']             = $data_journal['debit'];

            Journal::create($data_journal);
            $this->syncLoadingRoundingJournal($good_loading, $data_journal['credit_account_id'], $data_journal['journal_date']);

            return $good_loading;
        }
    }

    public function updateGoodLoadingBase($role, $role_id, $good_loading_id, Request $request)
    {
        // Dokumen toko lain: jalankan untuk toko dokumen (jurnal, stok, kunci periode).
        if ($toko = \App\Services\TokoAktif::tokoLain('good_loadings', $good_loading_id)) {
            return \App\Services\TokoAktif::pakai($toko, fn () => $this->updateGoodLoadingBase($role, $role_id, $good_loading_id, $request));
        }

        \App\Services\StockOpnameService::tolakLoading($good_loading_id);

        $this->normalizeLoadingNumbers($request);
        $data = $request->input();

        // hanya baris yang diubah yang disimpan, jadi hanya baris itu yang dicek
        $rows = [];
        foreach (explode(';', (string) ($data['change'] ?? '')) as $row_number) {
            $j = (int) $row_number - 1;
            if ($row_number === '' || $j < 0 || !isset($data['ids'][$j])) {
                continue;
            }
            $detail = GoodLoadingDetail::find($data['ids'][$j]);
            if ($detail && $detail->good_unit) {
                $rows[$j] = [$data['name_temps'][$j] ?? ('Barang ID ' . $detail->good_unit->good_id), $detail->good_unit->unit_id];
            }
        }
        $this->checkLoadingPrices($data, $rows);

        // total_item_price dari form = jumlah harga barang; yang dibayar dikurangi potongan nota
        $discount = $this->potonganNotaDariForm($data, (float) $data['total_item_price']);
        $total_item_price = round((float) $data['total_item_price'] - $discount, 2);
        $data_loading['note']      = $data['note'];
        $data_loading['total_item_price'] = $total_item_price;
        if (GoodLoading::punyaKolomPotongan()) {
            $data_loading['discount'] = $discount;
        }
        if($data['payment'] != '1112')
        {
            if($total_item_price % 1000 > 0 && $total_item_price % 1000 <= 500 && $total_item_price > 1000)
            {
                $data_loading['total_item_price'] = intval($total_item_price / 1000) * 1000 + 500;
                $data_loading['note'] .= " (pembulatan dari " . $total_item_price . ")";
            }
            elseif($total_item_price % 1000 > 500 && $total_item_price > 1000)
            {
                $data_loading['total_item_price'] = intval($total_item_price / 1000) * 1000 + 1000;
                $data_loading['note'] .= " (pembulatan dari " . $total_item_price . ")";
            }
        }

        $data_loading['checker']      = $data['checker'];
        $data_loading['loading_date'] = $data['loading_date'];
        $data_loading['distributor_id'] = $data['distributor_id'];
        $data_loading['payment']      = $data['payment'];

        $good_loading = GoodLoading::find($good_loading_id);
        if (GoodLoading::punyaKolomLaci()) {
            // Loading lama boleh tanpa laci (tampil "belum dialokasikan ke laci" di Tutup Kasir).
            $data_loading['cash_drawer'] = $this->laciLoadingDariForm($request, false, $good_loading->cash_drawer);
        }
        // untuk catatan siapa yang mengedit dan apa yang berubah (action_logs)
        $jumlah_sebelum = ActionLog::jumlahBaris(GoodLoadingDetail::class, 'good_loading_id', $good_loading->id);
        $total_sebelum  = $good_loading->total_item_price;

        if($good_loading->distributor_id != $data['distributor_id'])
        {
            foreach($good_loading->details as $detail)
            {
                $data_detail['last_distributor_id'] = $data['distributor_id'];

                $good = Good::find($detail->good_unit->good_id);
                $good->update($data_detail);
            }
        }
        $good_loading->update($data_loading);
        $laba_goods = [];

        $change_ids = explode(';', $data['change']);

        $data_good['last_distributor_id'] = $data['distributor_id'];

        for($i = 0; $i < sizeof($change_ids); $i++) 
        { 
            if($change_ids[$i] != null)
            {
                $j = $change_ids[$i] - 1;
                $good_loading_detail = GoodLoadingDetail::find($data['ids'][$j]);

                $good_unit = $good_loading_detail->good_unit;

                $good = Good::find($good_unit->good_id);
                // Nama di tabel loading adalah nama lengkap ("Jenis nama"); simpan tanpa awalan jenisnya.
                $data_good['name'] = Good::nameWithoutType($good->getType(), $data['name_temps'][$j]);

                $good->update($data_good);

                if($good_unit)
                {
                    if($good_unit->selling_price != $data['sell_prices'][$j])
                    {
                        $data_price['role']         = $role;
                        $data_price['role_id']      = $role_id;
                        $data_price['good_unit_id'] = $good_unit->id;
                        $data_price['old_buy_price']    = $good_unit->buy_price;
                        $data_price['recent_buy_price'] = $data['prices'][$j];
                        $data_price['old_price']    = $good_unit->selling_price;
                        $data_price['recent_price'] = $data['sell_prices'][$j];
                        $data_price['reason']       = 'Diubah saat loading';

                        GoodPrice::create($data_price);
                    }

                    #journal penambahan barang kalau harga beli naik
                    if((floatval($good_unit->buy_price) < floatval($data['prices'][$j])) && $good_unit->good->getStockWoLastLoad($good_loading->id) > 0 && !in_array($good_unit->good->id, $laba_goods))
                    {
                        $account_buy = Account::where('code', '1141')->first();

                        $amount = $good_unit->good->getStockWoLastLoad($good_loading->id) * (($data['prices'][$j] - $good_unit->buy_price) / $good_unit->unit->quantity);

                        $data_payment_buy['type']               = 'other_payment';
                        $data_payment_buy['journal_date']       = date('Y-m-d');
                        $data_payment_buy['name']               = 'Laba kenaikan harga barang ' . $good_unit->good->getFullName() . ' id good unit ' . $good_unit->id . ' (Loading barang ' . $good_loading->distributor->name . ' tanggal ' . displayDate($good_loading->loading_date) . ')';
                        $data_payment_buy['debit_account_id']   = $account_buy->id;
                        $data_payment_buy['debit']              = $amount;
                        $data_payment_buy['credit_account_id']  = Account::where('code', '5215')->first()->id;
                        $data_payment_buy['credit']             = $amount;

                        Journal::create($data_payment_buy);

                        array_push($laba_goods, $good_unit->good->id);
                    }
                    elseif((floatval($good_unit->buy_price) > floatval($data['prices'][$j])) && $good_unit->good->getStockWoLastLoad($good_loading->id) > 0 && !in_array($good_unit->good->id, $laba_goods)) #journal penyusutan kalau harga beli turun
                    {
                        $account_buy = Account::where('code', '5215')->first();

                        $amount = $good_unit->good->getStockWoLastLoad($good_loading->id) * (($good_unit->buy_price - $data['prices'][$j]) / $good_unit->unit->quantity);

                        $data_payment_buy['type']               = 'other_payment';
                        $data_payment_buy['journal_date']       = date('Y-m-d');
                        $data_payment_buy['name']               = $account_buy->name . ' (penyusutan harga barang ' . $good_unit->good->getFullName() . ' id good unit ' . $good_unit->id . ' dari loading barang ' . $good_loading->distributor->name . ' tanggal ' . displayDate($good_loading->loading_date) . ')';
                        $data_payment_buy['debit_account_id']   = $account_buy->id;
                        $data_payment_buy['debit']              = $amount;
                        $data_payment_buy['credit_account_id']  = Account::where('code', '1141')->first()->id;
                        $data_payment_buy['credit']             = $amount;

                        Journal::create($data_payment_buy);

                        array_push($laba_goods, $good_unit->good->id);
                    }

                    $data_unit['buy_price']     = $data['prices'][$j];
                    $data_unit['selling_price'] = $data['sell_prices'][$j];

                    $good_unit->update($data_unit);
                }

                $data_detail['quantity']        = $data['quantities'][$j];
                $data_detail['real_quantity']   = $data['quantities'][$j] * $good_unit->unit->quantity;
                $data_detail['price']           = $data['prices'][$j];
                $data_detail['selling_price']   = $data['sell_prices'][$j];

                // Stok (good_stocks) dihitung ulang dari detail yang diubah (lihat StockService).
                $good_loading_detail->update($data_detail);
            }
        }

        $journal = Journal::where('type', 'good_loading')->where('type_id', $good_loading->id)->first();

        $data_journal['journal_date']       = $data['loading_date'];
        $data_journal['name']               = 'Edit loading barang ' . $good_loading->distributor->name . ' tanggal ' . displayDate($good_loading->loading_date) . '(ID loading ' . $good_loading->id . ')';
        $data_journal['debit']              = $this->loadingGoodsValue($good_loading);
        $data_journal['credit']             = $data_journal['debit'];
        $data_journal['credit_account_id']  = Account::where('code', $request->payment)->first()->id;

        if ($journal) {
            $journal->update($data_journal);
        } else {
            // the journal was missing (old data): create it instead of failing
            Journal::create($data_journal + [
                'type'             => 'good_loading',
                'type_id'          => $good_loading->id,
                'debit_account_id' => Account::where('code', '1141')->first()->id,
            ]);
        }
        $this->syncLoadingRoundingJournal($good_loading, $data_journal['credit_account_id'], $data['loading_date']);

        ActionLog::catatEdit('edit_loading', $good_loading, GoodLoadingDetail::class, $jumlah_sebelum,
                             $total_sebelum, $good_loading->total_item_price, $role, $role_id);

       return $good_loading;
    }

    public function deleteGoodLoadingBase($good_loading_id)
    {
        // Dokumen toko lain: jalankan untuk toko dokumen (jurnal, stok, kunci periode).
        if ($toko = \App\Services\TokoAktif::tokoLain('good_loadings', $good_loading_id)) {
            return \App\Services\TokoAktif::pakai($toko, fn () => $this->deleteGoodLoadingBase($good_loading_id));
        }

        \App\Services\StockOpnameService::tolakLoading($good_loading_id);

        $good_loading = GoodLoading::find($good_loading_id);

        // Journals of this loading go with it. Deleting the loading also takes
        // its goods out of stock again (StockService); before, the stock
        // stayed although the journal was gone.
        Journal::whereIn('type', ['good_loading', 'good_loading_rounding'])
               ->where('type_id', $good_loading->id)
               ->get()->each->delete(); // one by one, so the period lock sees each journal

        $good_loading->delete();

        // The deleted loading has no page any more, so the note says what it was.
        // Who deleted it: the account that is logged in.
        ActionLog::catat('hapus_loading', ['good_loading_id' => $good_loading->id],
            'Loading ' . ($good_loading->distributor->name ?? '-') . ' tanggal ' . displayDate($good_loading->loading_date)
            . ', ' . $good_loading->details()->count() . ' baris barang, total ' . showRupiah($good_loading->total_item_price));

        return true;
    }
}
