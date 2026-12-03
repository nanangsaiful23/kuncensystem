<?php

namespace App\Http\Controllers\Base;

use Illuminate\Http\Request;

use App\Models\Account;
use App\Models\Journal;
use App\Services\JurnalSumber;
use App\Services\TutupKasir;

trait JournalControllerBase 
{
    public function indexJournalBase($code, $type, $start_date, $end_date, $sort, $order, $pagination)
    {
        if($code != 'all')
            $whereAcccount = Account::where('code', $code)->first()->id;
        else
            $whereAcccount = '%%';

        if($type == 'all')
            $whereType = '%%';
        else
            $whereType = $type;

        if($sort == 'updated_at')
            $whereDate = 'journals.updated_at';
        else
            $whereDate = 'journals.created_at';

        // Dibuat ATAU diubah di periode ini. Dalam kurung: Laravel menambahkan
        // "AND deleted_at IS NULL" di belakang; tanpa kurung jurnal yang sudah
        // dihapus (mis. tutup kasir yang dibatalkan) ikut tampil.
        $periode = '((DATE(journals.created_at) >= ? AND DATE(journals.created_at) <= ?) OR (DATE(journals.updated_at) >= ? AND DATE(journals.updated_at) <= ?))';
        $tanggal = [$start_date, $end_date, $start_date, $end_date];

        $query = Journal::whereRaw($periode, $tanggal);

        if(!($code == 'all' && $type == 'all'))
            $query->whereRaw("coalesce(journals.type, '') like ? AND (coalesce(journals.debit_account_id, '') like ? OR coalesce(journals.credit_account_id, '') like ? )", [$whereType, $whereAcccount, $whereAcccount]);

        // Kata kunci dari kotak "Cari jurnal" (?q=): nama, ID, tipe ID,
        // nominal, atau kode/nama akun debet/kredit. Tetap dalam filter di atas.
        $keyword = trim((string) request('q', ''));
        if($keyword !== '')
        {
            $like = '%' . $keyword . '%';
            $akun = Account::where('code', 'like', $like)->orWhere('name', 'like', $like)->pluck('id')->all();
            $angka = preg_replace('/[^0-9]/', '', $keyword);

            $query->where(function ($q) use ($like, $akun, $angka) {
                $q->where('journals.name', 'like', $like)
                  ->orWhere('journals.type', 'like', $like);
                if($angka !== '')
                {
                    $q->orWhere('journals.id', $angka)
                      ->orWhere('journals.type_id', $angka)
                      ->orWhere('journals.debit', $angka)
                      ->orWhere('journals.credit', $angka);
                }
                if(count($akun) > 0)
                {
                    $q->orWhereIn('journals.debit_account_id', $akun)
                      ->orWhereIn('journals.credit_account_id', $akun);
                }
            });
        }

        $query->orderBy($sort, $order);

        if($pagination == 'all')
            $journals = $query->get();
        else
            $journals = $query->paginate($pagination)->appends(request()->only('q'));

        return $journals;
    }

    public function storeJournalBase(Request $request)
    {
        $data = $request->input();
        $data['debit'] = unformatNumber($request->debit);
        $data['credit'] = unformatNumber($request->debit);
        $this->validate($request, [
            'debit' => array('required', 'regex:/^-?(?:\d+|\d{1,3}(?:,\d{3})+)(?:(\.|,)\d+)?$/'),
            'credit_account_id' => array('required'),
            'debit_account_id' => array('required'),
            'journal_date' => array('required'),
            // 'credit' => array('required', 'regex:/^[\d\s,]*$/'),
        ]);
        // dd($data);die;

        if(isset($data['add_on_name']))
            $data['name'] = $data['name'] . ' ' . $data['add_on_name'];
        $journal = Journal::create($data);

        return $journal;
    }

    public function updateJournalBase($journal_id, Request $request)
    {
        $data = $request->input();
        $data['debit'] = unformatNumber($request->debit);
        $data['credit'] = unformatNumber($request->debit);
        $this->validate($request, [
            'debit' => array('required', 'regex:/^-?(?:\d+|\d{1,3}(?:,\d{3})+)(?:(\.|,)\d+)?$/'),
            // 'credit' => array('required', 'regex:/^[\d\s,]*$/'),
        ]);

        $journal = Journal::find($journal_id);
        $sebelum = JurnalSumber::sebelum($journal);
        // Transaksi Lain / Biaya Lain: laci = akun penginput, bisa dipindah di sini.
        $laciBaru = TutupKasir::aturLaciJurnal($journal, $request->input('cash_drawer'))
            ? TutupKasir::namaLaci(TutupKasir::laciJurnal($journal)) : null;
        $journal->update($data);

        // Akun pembayaran jurnal loading/penjualan ikut diubah di loading/transaksinya.
        $ikut_diubah = JurnalSumber::sinkron(
            $journal,
            $sebelum,
            JurnalSumber::daftarId($request->input('pindah_transfer')),
            $request->has('cash_drawer') ? (string) $request->input('cash_drawer') : null
        );
        if ($laciBaru !== null) {
            $ikut_diubah[] = 'laci jadi ' . $laciBaru;
        }

        return [$journal, $ikut_diubah];
    }
}