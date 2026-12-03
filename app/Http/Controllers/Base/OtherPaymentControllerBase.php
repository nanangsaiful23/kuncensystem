<?php

namespace App\Http\Controllers\Base;

use Illuminate\Http\Request;

use App\Models\Account;
use App\Models\Journal;
use App\Services\TutupKasir;

trait OtherPaymentControllerBase 
{
    public function indexOtherPaymentBase($start_date, $end_date, $pagination)
    {
        // Sama dengan "Total biaya lain" di Resume Transaksi Total (Journal::queryBiayaLain()).
        $query = Journal::queryBiayaLain($start_date, $end_date);

        return $pagination == 'all' ? $query->get() : $query->paginate($pagination);
    }

    public function storeOtherPaymentBase(Request $request)
    {
        $request->money = unformatNumber($request->money);
        $this->validate($request, [
            'money' => array('required', 'regex:/^[\d\s,]*$/'),
        ]);
        // Biaya Rp0 tidak berarti apa-apa (contoh lama: "Santri" Rp0) dan hanya mengotori daftar.
        if (! ($request->money > 0)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['money' => 'Jumlah uang biaya lain harus lebih dari Rp0.']);
        }

        // Admin memilih laci tempat uang tunainya diambil; kasir selalu lacinya sendiri.
        $laci = \Auth::user() instanceof \App\Admin ? trim((string) $request->input('cash_drawer')) : '';
        if ($laci !== '' && ! array_key_exists($laci, TutupKasir::pilihanLaci())) {
            throw \Illuminate\Validation\ValidationException::withMessages(['cash_drawer' => 'Laci/kasir yang dipilih tidak dikenal. Pilih ulang dari daftar.']);
        }

        if($request->payment == 'cash')
        {
            $data_payment['credit_account_id']   = Account::where('code', '1111')->first()->id;
        }
        elseif($request->payment == 'transfer')
        {
            $data_payment['credit_account_id']   = Account::where('code', '1112')->first()->id;
        }

        $account = Account::find($request->debit_account_id);

        if($account == null)
        {
            $account = Account::where('code', $request->debit_account_id)->first();
        }

        // $payment = Journal::whereDate('journal_date', date('Y-m-d'))->where('debit_account_id', $request->debit_account_id)->where('credit_account_id', $data_payment['credit_account_id'])->first();

        // if($payment != null)
        // {
        //     $data_payment['debit'] = floatval($payment->debit) + floatval($request->money);
        //     $data_payment['credit'] = floatval($payment->credit) + floatval($request->money);

        //     $payment->update($data_payment);
        // }
        // else
        // {
            $data_payment['type']               = 'other_payment';
            $data_payment['journal_date']       = date('Y-m-d');
            $data_payment['name']               = $account->name . ' ' . $request->notes . ' (' . $request->payment . ')';
            $data_payment['debit_account_id']   = $account->id;
            $data_payment['debit']              = $request->money;
            $data_payment['credit']             = $request->money;

            $journal = Journal::create($data_payment);
        // }

        if ($request->payment == 'cash' && TutupKasir::aturLaciJurnal($journal, $laci)) {
            $journal->save();
        }

        return true;
    }
}
