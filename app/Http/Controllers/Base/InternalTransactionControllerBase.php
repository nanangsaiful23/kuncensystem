<?php

namespace App\Http\Controllers\Base;

use Illuminate\Http\Request;

use App\Models\Account;
use App\Models\Distributor;
use App\Models\Good;
use App\Models\GoodLoading;
use App\Models\GoodLoadingDetail;
use App\Models\GoodUnit;
use App\Models\Journal;
use App\Models\Member;
use App\Models\PiutangPayment;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Services\StockOutflow;

trait InternalTransactionControllerBase
{
    /**
     * Penyebab barang keluar (hilang / expired / rusak). Hanya berlaku untuk
     * transaksi 5215 - Biaya Penyusutan Barang; jenis lain dikosongkan.
     */
    private function lossReasonData(Request $request): array
    {
        if (! StockOutflow::hasLossReason()) {
            return [];
        }

        return ['loss_reason' => $request->type == '5215' ? StockOutflow::lossReason($request->loss_reason) : null];
    }

    public function indexInternalTransactionBase($role, $role_id, $start_date, $end_date, $pagination)
    {
        if($pagination == 'all')
        {
            if($role_id == 'all')
            {
                $transactions = Transaction::whereDate('transactions.created_at', '>=', $start_date)
                                            ->whereDate('transactions.created_at', '<=', $end_date) 
                                            ->where('type', '!=', 'normal')
                                            ->where('type', '!=', 'retur')
                                            ->where('type', '!=', 'retur_item')
                                            ->where('type', '!=', 'not valid')
                                            ->where('type', '!=', 'deleted')
                                            // ->where('type', '!=', 'stock_opname')
                                            ->orderBy('transactions.created_at','desc')
                                            ->get();
            }
            else
            {
                $transactions = Transaction::whereDate('transactions.created_at', '>=', $start_date)
                                            ->whereDate('transactions.created_at', '<=', $end_date) 
                                            ->where('type', '!=', 'normal')
                                            ->where('type', '!=', 'retur')
                                            ->where('type', '!=', 'retur_item')
                                            ->where('type', '!=', 'not valid')
                                            ->where('type', '!=', 'deleted')
                                            // ->where('type', '!=', 'stock_opname')
                                            ->where('role', $role)
                                            ->where('role_id', $role_id)
                                            ->orderBy('transactions.created_at','desc')
                                            ->get();
            }
        }
        else
        {
            if($role_id == 'all')
            {
                $transactions = Transaction::whereDate('transactions.created_at', '>=', $start_date)
                                            ->whereDate('transactions.created_at', '<=', $end_date)
                                            ->where('type', '!=', 'normal')
                                            ->where('type', '!=', 'retur')
                                            ->where('type', '!=', 'retur_item')
                                            ->where('type', '!=', 'not valid')
                                            ->where('type', '!=', 'deleted')
                                            // ->where('type', '!=', 'stock_opname')
                                            ->orderBy('transactions.created_at','desc')
                                            ->paginate($pagination);
            }
            else
            {
                $transactions = Transaction::whereDate('transactions.created_at', '>=', $start_date)
                                            ->whereDate('transactions.created_at', '<=', $end_date)
                                            ->where('role', $role)
                                            ->where('role_id', $role_id)
                                            ->where('type', '!=', 'normal')  
                                            ->where('type', '!=', 'retur') 
                                            ->where('type', '!=', 'retur_item')
                                            ->where('type', '!=', 'not valid')
                                            ->where('type', '!=', 'deleted')
                                            // ->where('type', '!=', 'stock_opname')
                                            ->orderBy('transactions.created_at','desc')
                                            ->paginate($pagination);
            }
        }

        return $transactions;
    }

    public function storeInternalTransactionBase($role, $role_id, Request $request)
    {
        $request->total_sum_price = unformatNumber($request->total_sum_price);

        #tabel transaction
        $data_transaction['type'] = $request->type;
        $data_transaction['role'] = $role;
        $data_transaction['role_id'] = $role_id;
        $data_transaction['member_id'] = 1;
        $data_transaction['total_discount_price'] = unformatNumber($request->total_discount_price);
        $data_transaction['total_sum_price'] = unformatNumber($request->total_sum_price);
        $data_transaction['money_paid'] = unformatNumber($request->money_paid);
        $data_transaction['money_returned'] = unformatNumber($request->money_returned);
        $data_transaction['store']   = config('app.name');
        $data_transaction['payment'] = $request->payment;
        $data_transaction['note']    = $request->note;
        $data_transaction += $this->lossReasonData($request);

        if($data_transaction['payment'] != '1112')
        {
            if($request->total_sum_price % 1000 > 0 && $request->total_sum_price % 1000 <= 500 && $request->total_sum_price > 1000)
            {
                $data_transaction['total_sum_price'] = intval($request->total_sum_price / 1000) * 1000 + 500;
                $data_transaction['note'] .= " (pembulatan dari " . $request->total_sum_price . ")";
            }
            elseif($request->total_sum_price % 1000 > 500 && $request->total_sum_price > 1000)
            {
                $data_transaction['total_sum_price'] = intval($request->total_sum_price / 1000) * 1000 + 1000;
                $data_transaction['note'] .= " (pembulatan dari " . $request->total_sum_price . ")";
            }
        }

        $data_transaction['total_item_price'] = $data_transaction['total_sum_price'];

        $transaction = Transaction::create($data_transaction);

        #tabel transaction detail
        $data_detail['transaction_id'] = $transaction->id;

        for ($i = 0; $i < sizeof($request->barcodes); $i++) 
        { 
            if($request->barcodes[$i] != null)
            {
                $good_unit = GoodUnit::find($request->barcodes[$i]);
                $data_detail['good_unit_id']   = $good_unit->id;
                $data_detail['type']           = $request->type;
                $data_detail['quantity']       = $request->quantities[$i];
                $data_detail['real_quantity']  = $request->quantities[$i] * $good_unit->unit->quantity;
                $data_detail['last_stock']     = $good_unit->good->getStock();
                $data_detail['buy_price'] = unformatNumber($request->buy_prices[$i]);
                $data_detail['selling_price'] = unformatNumber($request->prices[$i]);
                $data_detail['discount_price'] = unformatNumber($request->discounts[$i]);
                $data_detail['sum_price'] = unformatNumber($request->sums[$i]);

                TransactionDetail::create($data_detail);

                $good = $good_unit->good;

                $data_good['total_transaction'] = $good->total_transaction + round($data_detail['real_quantity'] / $good->base_unit()->unit->quantity, 3);
                $data_good['last_stock']        = $good->total_loading - $data_good['total_transaction'];
                $data_good['last_transaction']  = date('Y-m-d');
                $good->update($data_good);
            }
        }

        #journal penyusutan barang
        if($request->type == '5215')
        {
            $data_pb['type']               = 'penyusutan';
            $data_pb['type_id']            = $transaction->id;
            $data_pb['journal_date']       = date('Y-m-d');
            $data_pb['name']               = 'Barang ' . StockOutflow::lossReason($request->loss_reason) . ' (ID transaksi ' . $transaction->id . ')';
            $data_pb['debit_account_id']   = Account::where('code', '5215')->first()->id;
            $data_pb['debit']              = $data_transaction['total_sum_price'];
            $data_pb['credit_account_id']  = Account::where('code', '1141')->first()->id;
            $data_pb['credit']             = $data_transaction['total_sum_price'];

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
            $data_op['debit']              = $data_transaction['total_sum_price'];
            $data_op['credit_account_id']  = Account::where('code', '1141')->first()->id;
            $data_op['credit']             = $data_transaction['total_sum_price'];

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
            $data_ud['debit']              = $data_transaction['total_sum_price'];
            $data_ud['credit_account_id']  = Account::where('code', '1141')->first()->id;
            $data_ud['credit']             = $data_transaction['total_sum_price'];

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
            $data_ud['debit']              = $data_transaction['total_sum_price'];
            $data_ud['credit_account_id']  = Account::where('code', '1141')->first()->id;
            $data_ud['credit']             = $data_transaction['total_sum_price'];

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
            $data_ud['debit']              = $data_transaction['total_sum_price'];
            $data_ud['credit_account_id']  = Account::where('code', '1141')->first()->id;
            $data_ud['credit']             = $data_transaction['total_sum_price'];

            Journal::create($data_ud);
        }

        #journal biaya dapur
        if($request->type == '5225')
        {
            $data_op['type']               = 'operasional';
            $data_op['type_id']            = $transaction->id;
            $data_op['journal_date']       = date('Y-m-d');
            $data_op['name']               = 'Biaya dapur & pasar (ID transaksi' . $transaction->id . ')';
            $data_op['debit_account_id']   = Account::where('code', '5225')->first()->id;
            $data_op['debit']              = $data_transaction['total_sum_price'];
            $data_op['credit_account_id']  = Account::where('code', '1141')->first()->id;
            $data_op['credit']             = $data_transaction['total_sum_price'];

            Journal::create($data_op);
        }

        return $transaction;
    }

    public function updateTransactionBase($role, $role_id, $transaction_id, Request $request)
    {
        // Dokumen toko lain: jalankan untuk toko dokumen (jurnal, stok, kunci periode).
        if ($toko = \App\Services\TokoAktif::tokoLain('transactions', $transaction_id)) {
            return \App\Services\TokoAktif::pakai($toko, fn () => $this->updateTransactionBase($role, $role_id, $transaction_id, $request));
        }

        \App\Services\StockOpnameService::tolakTransaksi($transaction_id);

        $transaction = Transaction::find($transaction_id);

        #tabel transaction
        $data_transaction['type'] = $request->type;
        $data_transaction['total_item_price'] = unformatNumber($request->total_item_price);
        $data_transaction['total_sum_price'] = unformatNumber($request->total_sum_price);
        $data_transaction['money_paid'] = unformatNumber($request->money_paid);
        $data_transaction['money_returned'] = unformatNumber($request->money_returned);
        $data_transaction['store']   = config('app.name');
        $data_transaction['payment']    = $transaction->payment;
        $data_transaction['member_id'] = $transaction->member_id;
        $data_transaction['note']    = $request->note;
        $data_transaction += $this->lossReasonData($request);
        
        $last_sum = $transaction->total_sum_price;
        $transaction->update($data_transaction);

        for($i = 0; $i < sizeof($transaction->details); $i++) 
        { 
            if($request->ids[$i] != null)
            {
                $transaction_detail = TransactionDetail::find($request->ids[$i]);

                $good_unit = $transaction_detail->good_unit;

                if($good_unit)
                {
                    $data_detail['quantity']       = $request->quantities[$i];
                    $data_detail['real_quantity']  = $request->quantities[$i] * $good_unit->unit->quantity;
                    $data_detail['sum_price']      = unformatNumber($request->sum_prices[$i]);

                    $good = $good_unit->good;

                    $data_good['total_transaction'] = $good->total_transaction - round($transaction_detail->real_quantity / $good->base_unit()->unit->quantity, 3) + round($data_detail['real_quantity'] / $good->base_unit()->unit->quantity, 3);
                    $data_good['last_stock']        = $good->total_loading - $data_good['total_transaction'];
                    $data_good['last_transaction']  = date('Y-m-d');
                    $good->update($data_good);

                    $transaction_detail->update($data_detail);
                }
            }
        }

        // jurnal stock opname memakai type_id = id stock opname, bukan id transaksi
        $journal = Journal::where('type_id', $transaction->id)
                          ->whereNotIn('type', ['good_loading', \App\Services\StockOpnameService::JURNAL])
                          ->first();
                          // dd($journal);die;

        if($journal != null)
        {
            $data_journal['debit_account_id']   = Account::where('code', $request->type)->first()->id;
            $data_journal['debit'] = $transaction->total_sum_price;
            $data_journal['credit'] = $data_journal['debit'];

            $journal->update($data_journal);
        }
        else
        {
            #journal penyusutan barang
            if($request->type == '5215')
            {
                $data_pb['type']               = 'penyusutan';
                $data_pb['type_id']            = $transaction->id;
                $data_pb['journal_date']       = date('Y-m-d');
                $data_pb['name']               = 'Barang ' . StockOutflow::lossReason($request->loss_reason) . ' (ID transaksi ' . $transaction->id . ')';
                $data_pb['debit_account_id']   = Account::where('code', '5215')->first()->id;
                $data_pb['debit']              = $data_transaction['total_sum_price'];
                $data_pb['credit_account_id']  = Account::where('code', '1141')->first()->id;
                $data_pb['credit']             = $data_transaction['total_sum_price'];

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
                $data_op['debit']              = $data_transaction['total_sum_price'];
                $data_op['credit_account_id']  = Account::where('code', '1141')->first()->id;
                $data_op['credit']             = $data_transaction['total_sum_price'];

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
                $data_ud['debit']              = $data_transaction['total_sum_price'];
                $data_ud['credit_account_id']  = Account::where('code', '1141')->first()->id;
                $data_ud['credit']             = $data_transaction['total_sum_price'];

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
                $data_ud['debit']              = $data_transaction['total_sum_price'];
                $data_ud['credit_account_id']  = Account::where('code', '1141')->first()->id;
                $data_ud['credit']             = $data_transaction['total_sum_price'];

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
                $data_ud['debit']              = $data_transaction['total_sum_price'];
                $data_ud['credit_account_id']  = Account::where('code', '1141')->first()->id;
                $data_ud['credit']             = $data_transaction['total_sum_price'];

                Journal::create($data_ud);
            }

            #journal biaya dapur
            if($request->type == '5225')
            {
                $data_op['type']               = 'operasional';
                $data_op['type_id']            = $transaction->id;
                $data_op['journal_date']       = date('Y-m-d');
                $data_op['name']               = 'Biaya dapur & pasar (ID transaksi' . $transaction->id . ')';
                $data_op['debit_account_id']   = Account::where('code', '5225')->first()->id;
                $data_op['debit']              = $data_transaction['total_sum_price'];
                $data_op['credit_account_id']  = Account::where('code', '1141')->first()->id;
                $data_op['credit']             = $data_transaction['total_sum_price'];

                Journal::create($data_op);
            }
        }


       return $transaction; 
    }

    /**
     * Delete an internal transaction (biaya operasional, barang hilang,
     * hutang/piutang dagang, modal pemilik...).
     *
     * The goods come back to stock and every inventory journal the
     * transaction wrote is mirrored, so both sides move by the same amount.
     * Before, the reversal booked Penjualan/HPP instead of the original
     * accounts.
     */
    public function reverseTransactionBase($role, $role_id, $status, $transaction_id)
    {
        // Dokumen toko lain: jalankan untuk toko dokumen (jurnal, stok, kunci periode).
        if ($toko = \App\Services\TokoAktif::tokoLain('transactions', $transaction_id)) {
            return \App\Services\TokoAktif::pakai($toko, fn () => $this->reverseTransactionBase($role, $role_id, $status, $transaction_id));
        }

        \App\Services\StockOpnameService::tolakTransaksi($transaction_id);

        $transaction = Transaction::lockForUpdate()->find($transaction_id);

        if ($transaction == null || in_array($transaction->type, ['not valid', 'deleted'])) {
            return true;
        }

        $journal_status = $status == 'deleted' ? 'delete' : 'reverse';
        $persediaan_id  = Account::where('code', '1141')->first()->id;

        foreach ($transaction->details as $detail) {
            $good_unit = GoodUnit::withTrashed()->find($detail->good_unit_id);
            $good      = $good_unit ? Good::withTrashed()->find($good_unit->good_id) : null;

            $good_loading = GoodLoading::create([
                'role'             => $role,
                'role_id'          => $role_id,
                'checker'          => 'Created by system',
                'loading_date'     => date('Y-m-d'),
                'distributor_id'   => $good ? $good->last_distributor_id : null,
                'total_item_price' => $detail->quantity * $detail->buy_price,
                'note'             => 'Reverse transaction id ' . $transaction->id,
                'payment'          => 'cash',
            ]);

            GoodLoadingDetail::create([
                'good_loading_id' => $good_loading->id,
                'good_unit_id'    => $detail->good_unit_id,
                'last_stock'      => $good ? $good->getStock() : 0,
                'quantity'        => $detail->quantity,
                'real_quantity'   => $detail->real_quantity,
                'price'           => $detail->buy_price,
                'selling_price'   => $detail->selling_price,
            ]);

            $detail->update(['type' => $status]);
        }

        // Mirror the journals that took the goods out of inventory.
        $journals = Journal::where('type_id', $transaction->id)
                           ->where('credit_account_id', $persediaan_id)
                           ->whereNotIn('type', ['transaction', 'hpp', 'good_loading', \App\Services\StockOpnameService::JURNAL])
                           ->get();

        foreach ($journals as $journal) {
            Journal::create([
                'type'              => $journal->type,
                'type_id'           => $transaction->id,
                'journal_date'      => date('Y-m-d'),
                'name'              => 'Batal (' . $journal_status . ') ' . $journal->name,
                'debit_account_id'  => $persediaan_id,
                'debit'             => $journal->credit,
                'credit_account_id' => $journal->debit_account_id,
                'credit'            => $journal->debit,
            ]);
        }

        $transaction->update(['type' => $status]);

        return true;
    }

}