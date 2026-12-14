<?php

namespace App\Http\Controllers\Base;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

use App\Models\Account;
use App\Models\Good;
use App\Models\GoodLoading;
use App\Models\GoodLoadingDetail;
use App\Models\GoodUnit;
use App\Models\Journal;
use App\Models\ReturItem;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Services\TutupKasir;
use Illuminate\Validation\ValidationException;

trait ReturControllerBase 
{
    /**
     * Daftar barang retur ke distributor.
     * - status 'null'  : belum diretur, dikelompokkan per satuan barang & distributor.
     * - status 'sudah' : sudah diretur (uang & barang); 'uang' / 'barang' hanya
     *   salah satunya. Dikelompokkan per pengembalian (tanggal, barang,
     *   distributor, jurnal/loading), dengan nilai dan kas tujuannya.
     */
    public function indexReturBase($distributor_id, $status, $pagination)
    {
        $kolomKas = ReturItem::punyaKolomKas();

        $q = ReturItem::query()
            ->join('goods', 'goods.id', 'retur_items.good_id')
            ->leftJoin('types', 'types.id', 'goods.type_id')
            ->join('distributors', 'distributors.id', 'retur_items.last_distributor_id')
            ->join('good_units', 'good_units.id', 'retur_items.good_unit_id')
            ->join('units', 'units.id', 'good_units.unit_id');

        if ($distributor_id !== 'all' && $distributor_id !== '' && $distributor_id !== null) {
            $q->where('retur_items.last_distributor_id', $distributor_id);
        }

        // Harga beli toko aktif (multi-toko 3c).
        $beli = GoodUnit::sqlHarga('buy_price');
        $kolomBarang = ['retur_items.good_unit_id', 'retur_items.last_distributor_id', 'distributors.name', 'goods.name', 'types.name', 'units.name', DB::raw($beli)];
        $pilihBarang = 'COUNT(retur_items.id) AS total, MIN(retur_items.created_at) AS created_at, retur_items.good_unit_id AS id,
                        retur_items.last_distributor_id AS distributor_id, distributors.name AS distributor_name,
                        goods.name AS good_name, types.name AS type_name, units.name AS unit_name, ' . $beli . ' AS buy_price';

        if ($status === 'null' || $status === null) {
            $q->whereNull('retur_items.returned_type')
              ->selectRaw($pilihBarang)
              ->groupBy($kolomBarang)
              ->orderByRaw('MIN(retur_items.created_at) DESC');
        } else {
            if ($status === 'uang' || $status === 'barang') {
                $q->where('retur_items.returned_type', $status);
            } else {
                $q->whereNotNull('retur_items.returned_type');
            }

            $kolomKembali = array_merge($kolomBarang, ['retur_items.returned_date', 'retur_items.returned_type']);
            $pilih = $pilihBarang . ', retur_items.returned_date, retur_items.returned_type';
            if ($kolomKas) {
                $q->leftJoin('journals', function ($j) {
                    $j->on('journals.id', '=', 'retur_items.journal_id')->whereNull('journals.deleted_at');
                });
                $kolomKembali = array_merge($kolomKembali, ['retur_items.cash_account', 'retur_items.cash_drawer', 'retur_items.journal_id', 'retur_items.good_loading_id', 'journals.debit']);
                $pilih .= ', retur_items.cash_account, retur_items.cash_drawer, retur_items.journal_id, retur_items.good_loading_id, journals.debit AS journal_amount';
            }
            $q->selectRaw($pilih)
              ->groupBy($kolomKembali)
              ->orderBy('retur_items.returned_date', 'desc')
              ->orderByRaw('MAX(retur_items.id) DESC');
        }

        return $pagination === 'all' ? $q->get() : $q->paginate((int) $pagination);
    }

    public function storeReturBase($role, $role_id, Request $request)
    {  
        for ($i = 0; $i < sizeof($request->names) ; $i++) 
        { 
            if($request->names[$i] != null)
            {
                $good = Good::find($request->names[$i]);

                $good_unit = GoodUnit::where('good_id', $request->names[$i])
                                     ->where('unit_id', $request->units[$i])
                                     ->first();  

                $data_transaction['role']             = $role;
                $data_transaction['role_id']          = $role_id;
                $data_transaction['member_id']        = null;
                $data_transaction['type']             = 'retur_item';
                $data_transaction['total_item_price'] = unformatNumber($good_unit->selling_price * $request->quantities[$i]);
                $data_transaction['total_discount_price'] = unformatNumber(0);
                $data_transaction['total_sum_price'] = $data_transaction['total_item_price'];
                $data_transaction['money_paid'] = unformatNumber(0);
                $data_transaction['money_returned'] = unformatNumber(0);
                $data_transaction['store']   = 'ntn getasan';
                $data_transaction['payment'] = 'cash';
                $data_transaction['note']    = 'Tambah barang retur';

                $transaction = Transaction::create($data_transaction);

                $data_detail_retur['transaction_id'] = $transaction->id;
                $data_detail_retur['good_unit_id']   = $good_unit->id;
                $data_detail_retur['type']           = $data_transaction['type'];
                $data_detail_retur['quantity']       = $request->quantities[$i];
                $data_detail_retur['real_quantity']  = $request->quantities[$i] * $good_unit->unit->quantity;
                $data_detail_retur['buy_price']      = unformatNumber($good_unit->buy_price);
                $data_detail_retur['selling_price']  = unformatNumber($good_unit->selling_price);
                $data_detail_retur['discount_price'] = unformatNumber(0);
                $data_detail_retur['sum_price']      = unformatNumber($data_transaction['total_item_price']);

                TransactionDetail::create($data_detail_retur);

                $data_good['total_transaction'] = $good->total_transaction + round($data_detail_retur['real_quantity'] / $good->base_unit()->unit->quantity, 3);
                $data_good['last_stock']        = $good->total_loading - $data_good['total_transaction'];
                $data_good['last_transaction']  = date('Y-m-d');
                $good->update($data_good);


                for($j = 0; $j < $data_detail_retur['quantity']; $j++)
                {
                    $data_retur['good_id'] = $good->id;
                    $data_retur['good_unit_id'] = $good_unit->id;
                    $data_retur['last_distributor_id'] = $request->distributor_id;

                    ReturItem::create($data_retur);
                }
            }
        }

        return true;
    }

    /**
     * Kembalikan barang retur dari distributor, dalam bentuk uang atau barang.
     * Retur uang: pilih uangnya masuk ke kas mana (1111 Kas di Tangan + laci
     * kasirnya, 1112, 1113); jurnal debit kas itu, kredit 1141 Persediaan.
     * Laci 1111 yang dipilih ikut bertambah perkiraannya di Tutup Kasir.
     */
    public function returItemReturBase($item_id, Request $request)
    {
        $type = $request->input('type');
        if (! in_array($type, ['uang', 'barang'], true)) {
            throw ValidationException::withMessages(['type' => 'Pilih retur uang atau retur barang.']);
        }

        $kolomKas = ReturItem::punyaKolomKas();
        $qty = (int) unformatNumber((string) $request->input('qty-' . $type . '-' . $item_id, $request->input('qty')));

        $sisa = ReturItem::where('good_unit_id', $item_id)
                         ->whereNull('returned_date')
                         ->when($request->filled('distributor_id'), fn ($q) => $q->where('last_distributor_id', $request->input('distributor_id')))
                         ->orderBy('id', 'asc');
        $tersedia = (clone $sisa)->count();

        if ($qty < 1) {
            throw ValidationException::withMessages(['qty' => 'Jumlah barang yang diretur minimal 1.']);
        }
        if ($qty > $tersedia) {
            throw ValidationException::withMessages(['qty' => 'Jumlah yang diretur (' . $qty . ') melebihi barang yang belum diretur (' . $tersedia . ').']);
        }

        $items = $sisa->limit($qty)->get();
        $item  = $items->first();

        $data_item['returned_date'] = date('Y-m-d');
        $data_item['returned_type'] = $type;

        if ($type == 'uang') {
            [$akun, $laci] = $this->kasTujuanReturDariForm($request, $kolomKas);

            $data_journal['type']               = 'retur';
            $data_journal['journal_date']       = date('Y-m-d');
            $data_journal['name']               = 'Retur barang ' . $item->good->getFullName() . ' (' . $qty . ' ' . optional($item->good_unit->unit)->name . ') ke ' . optional($item->last_distributor)->name . ' dengan uang'
                                                . ($laci ? ', masuk laci ' . TutupKasir::namaLaci($laci) : '') . ' tanggal ' . displayDate(date('Y-m-d'));
            $data_journal['debit_account_id']   = Account::where('code', $akun)->first()->id;
            $data_journal['debit']              = $item->good_unit->buy_price * $qty;
            $data_journal['credit_account_id']  = Account::where('code', '1141')->first()->id;
            $data_journal['credit']             = $data_journal['debit'];

            $journal = Journal::create($data_journal);

            if ($kolomKas) {
                $data_item['cash_account'] = $akun;
                $data_item['cash_drawer']  = $laci;
                $data_item['journal_id']   = $journal->id;
            }
        }
        else
        {
            $distributor_id = $item->last_distributor_id ?: optional(optional(optional($item->good->getLastBuy())->good_loading)->distributor)->id;

            $data_loading['role']         = 'admin';
            $data_loading['role_id']      = \Auth::user()->id;
            $data_loading['checker']      = 'Load by sistem';
            $data_loading['loading_date'] = date('Y-m-d');
            $data_loading['distributor_id']   = $distributor_id;
            $data_loading['total_item_price'] = unformatNumber($item->good_unit->buy_price * $qty);
            $data_loading['note']             = 'Loading barang retur ' . $item->good->getFullName() . ' (berupa barang)';
            $data_loading['payment']          = 'cash';

            $good_loading = GoodLoading::create($data_loading);

            $data_detail['good_loading_id'] = $good_loading->id;
            $data_detail['good_unit_id']    = $item->good_unit->id;
            $data_detail['last_stock']      = $item->good->getStock();
            $data_detail['quantity']        = $qty;
            $data_detail['real_quantity']   = $qty * $item->good_unit->unit->quantity;
            $data_detail['price']           = unformatNumber($item->good_unit->buy_price);
            $data_detail['selling_price']   = unformatNumber($item->good_unit->selling_price);
            $data_detail['expiry_date']     = null;

            GoodLoadingDetail::create($data_detail);

            $good = $item->good;

            $data_good['total_loading']     = $good->total_loading + round($data_detail['real_quantity'] / $good->base_unit()->unit->quantity, 3);
            $data_good['last_stock']        = $data_good['total_loading'] - $good->total_transaction;
            $data_good['last_loading']      = $data_loading['loading_date'];
            $good->update($data_good);

            $data_journal_loading_retur['type']               = 'good_loading';
            $data_journal_loading_retur['type_id']            = $good_loading->id;
            $data_journal_loading_retur['journal_date']       = date('Y-m-d');
            $data_journal_loading_retur['name']               = 'Loading barang retur ' . $item->good->getFullName() . ' (dari distributor berupa barang) tanggal ' . displayDate(date('Y-m-d'));
            $data_journal_loading_retur['debit_account_id']   = Account::where('code', '1141')->first()->id;
            $data_journal_loading_retur['debit']              = unformatNumber($data_loading['total_item_price']);
            $data_journal_loading_retur['credit_account_id']  = Account::where('code', '1141')->first()->id;
            $data_journal_loading_retur['credit']             = unformatNumber($data_loading['total_item_price']);

            Journal::create($data_journal_loading_retur);

            if ($kolomKas) {
                $data_item['good_loading_id'] = $good_loading->id;
            }
        }

        ReturItem::whereIn('id', $items->pluck('id'))->update($data_item);

        return true;
    }

    /**
     * Kas tujuan uang retur dari form: [kode akun, kunci laci|null]. Laci wajib
     * kalau uangnya masuk 1111 Kas di Tangan.
     *
     * @param  string|null  $laciTersimpan  laci yang sudah tersimpan (tetap boleh dipilih walau kasirnya sudah tidak aktif)
     */
    private function kasTujuanReturDariForm(Request $request, bool $kolomKas, ?string $laciTersimpan = null): array
    {
        $akun = (string) $request->input('cash_account', TutupKasir::KAS_DI_TANGAN);
        if (! array_key_exists($akun, ReturItem::AKUN_UANG)) {
            throw ValidationException::withMessages(['cash_account' => 'Pilih uang retur masuk ke kas mana.']);
        }
        $laci = null;
        if ($akun === TutupKasir::KAS_DI_TANGAN && $kolomKas) {
            $laci = trim((string) $request->input('cash_drawer', ''));
            if ($laci === '' || ! array_key_exists($laci, TutupKasir::pilihanLaci($laciTersimpan))) {
                throw ValidationException::withMessages(['cash_drawer' => 'Pilih uang retur masuk ke laci/kasir mana: perkiraan isi laci itu di Tutup Kasir ikut bertambah.']);
            }
        }

        return [$akun, $laci];
    }

    /**
     * Ubah kas/laci tujuan uang retur yang sudah dikembalikan (satu baris di
     * daftar "Sudah diretur": barang, distributor, tanggal retur, jurnal).
     * Akun debit jurnalnya ikut diubah kalau kasnya diganti.
     *
     * Retur lama (sebelum ada pilihan laci) belum tercatat jurnalnya: dicari
     * jurnal retur bertanggal sama dengan nama barang itu yang belum dipakai
     * retur lain. Kalau ada beberapa (retur barang yang sama berkali-kali di
     * hari itu), barangnya dibagi ke tiap jurnal sesuai nominalnya.
     */
    public function ubahKasReturBase($item_id, Request $request)
    {
        if (! ReturItem::punyaKolomKas()) {
            throw ValidationException::withMessages(['cash_account' => 'Kolom kas retur belum ada: buka dulu menu Barang Retur, lalu ulangi.']);
        }

        $journalId = $request->filled('journal_id') ? (int) $request->input('journal_id') : null;
        $items = ReturItem::where('good_unit_id', $item_id)
                          ->where('returned_type', 'uang')
                          ->where('last_distributor_id', $request->input('distributor_id'))
                          ->where('returned_date', $request->input('returned_date'))
                          ->when($journalId, fn ($q) => $q->where('journal_id', $journalId), fn ($q) => $q->whereNull('journal_id'))
                          ->orderBy('id')
                          ->get();
        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['cash_account' => 'Data retur tidak ditemukan (mungkin sudah diubah). Muat ulang halaman.']);
        }

        [$akun, $laci] = $this->kasTujuanReturDariForm($request, true, $items->first()->cash_drawer);

        $pasangan = $journalId ? [$journalId => $items] : $this->jurnalReturLama($items);
        if ($pasangan === []) {
            throw ValidationException::withMessages(['cash_account' => 'Jurnal retur ' . $items->first()->good->getFullName() . ' tanggal '
                . displayDate($items->first()->returned_date) . ' tidak ditemukan (mungkin sudah dihapus atau namanya diubah). Perbaiki lewat menu Jurnal.']);
        }

        $akunId = Account::where('code', $akun)->value('id');
        foreach ($pasangan as $id => $bagian) {
            $journal = Journal::find($id);
            if ($journal !== null && (int) $journal->debit_account_id !== (int) $akunId) {
                $journal->debit_account_id = $akunId;
                $journal->save();
            }
            ReturItem::whereIn('id', $bagian->pluck('id'))->update([
                'cash_account' => $akun,
                'cash_drawer'  => $laci,
                'journal_id'   => $id,
            ]);
        }

        return true;
    }

    /**
     * Pasangan jurnal => barang retur untuk retur uang lama yang belum tercatat
     * jurnalnya. Jurnal lama bernama "Retur barang <nama barang> dengan uang
     * tanggal ...", bertanggal sama dengan tanggal retur.
     *
     * @param  \Illuminate\Support\Collection<int, ReturItem>  $items
     * @return array<int, \Illuminate\Support\Collection<int, ReturItem>>
     */
    private function jurnalReturLama($items): array
    {
        $first = $items->first();
        $nama  = addcslashes('Retur barang ' . $first->good->getFullName() . ' dengan uang', '\\%_');

        $journals = Journal::where('type', 'retur')
                           ->where('journal_date', $first->returned_date)
                           ->where('name', 'like', $nama . '%')
                           ->whereNotIn('id', ReturItem::whereNotNull('journal_id')->select('journal_id'))
                           ->orderBy('id')
                           ->get();

        $harga = (float) optional($first->good_unit)->buy_price;
        $sisa  = $items->values();
        $hasil = [];
        foreach ($journals as $i => $journal) {
            if ($sisa->isEmpty()) {
                break;
            }
            if ($i === $journals->count() - 1) {
                $n = $sisa->count(); // jurnal terakhir mendapat sisanya
            } else {
                $n = $harga > 0 ? (int) round((float) $journal->debit / $harga) : 0;
                if ((float) $journal->debit > 0) {
                    $n = max(1, $n);
                }
            }
            if ($n <= 0) {
                continue;
            }
            $hasil[$journal->id] = $sisa->take($n);
            $sisa = $sisa->slice($n)->values();
        }

        return $hasil;
    }
}
