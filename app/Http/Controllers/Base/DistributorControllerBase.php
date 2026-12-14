<?php

namespace App\Http\Controllers\Base;

use Illuminate\Http\Request;

use App\Models\Distributor;
use App\Models\DistributorLedger;

trait DistributorControllerBase 
{
    public function indexDistributorBase($order, $sort, $pagination)
    {
        // Aset/untung/rugi toko aktif (distributor_totals), bisa diurutkan dengan nama kolom lama.
        if($pagination == 'all')
           $distributors = Distributor::denganTotalToko()->orderBy($order, $sort)->get();
        else
           $distributors = Distributor::denganTotalToko()->orderBy($order, $sort)->paginate($pagination);

        return $distributors;
    }

    public function searchDistributorBase($keyword)
    {
        $distributors = Distributor::denganTotalToko()->where('distributors.name', 'like', '%' . $keyword . '%')
                                   ->get();

        // Aset/untung/rugi hanya untuk yang boleh melihat laba (Hak Akses Menu).
        if (! canMenu('info.laba')) {
            return $distributors->makeHidden(['total_aset', 'total_profit', 'total_rugi']);
        }

        foreach($distributors as $distributor)
        {
            $distributor->aset   = showRupiah($distributor->getAsset());
            $distributor->untung = $distributor->totalUntung('all')[0]->total;
            $distributor->rugi   = $distributor->totalRugi('all')[0]->total;

            if($distributor->untung == 0) 
                $distributor->percentage = '0%';
            else 
                $distributor->percentage = round($distributor->rugi/$distributor->untung * 100, 2) . '%';

            $distributor->untung = showRupiah($distributor->untung);
            $distributor->rugi   = showRupiah($distributor->rugi);
        }

        return $distributors;
    }

    public function storeDistributorBase(Request $request)
    {
        $data = $request->input();

        $distributor = Distributor::create($data);

        return $distributor;
    }

    public function updateDistributorBase($distributor_id, Request $request)
    {
        $data = $request->input();

        $distributor = Distributor::find($distributor_id);
        $distributor->update($data);

        return $distributor;
    }

    public function deleteDistributorBase($distributor_id)
    {
        $distributor = Distributor::find($distributor_id);
        $distributor->delete();
    }

    public function storeLedgerDistributorBase($distributor_id, Request $request)
    {
        $data = $request->input();

        $data_ledger['distributor_id'] = $distributor_id;

        for($i = 0; $i < sizeof($data['names']); $i++)
        {
            $data_ledger['name'] = $data['names'][$i];
            $data_ledger['nominal'] = $data['nominals'][$i];

            DistributorLedger::create($data_ledger);
        }

        return true;
    }

    public function ledgerDistributorBase($distributor_id, $type, $start_date, $end_date)
    {
        $types = [];
        foreach (DistributorLedger::select('name')->groupBy('name')->orderBy('name', 'asc')->get() as $data) {
            $types = \Illuminate\Support\Arr::add($types, $data->name, $data->name);
        }

        $ledgers = DistributorLedger::whereDate('created_at', '>=', $start_date)
                            ->whereDate('created_at', '<=', $end_date) 
                            ->where('name', $type)
                            ->where('distributor_id', $distributor_id)
                            ->get();


        return [$ledgers, $types];
    }
}
