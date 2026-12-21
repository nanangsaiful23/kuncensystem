<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Services\TokoAktif;
use Illuminate\Http\Request;

/** Pilihan toko di header kasir web (hanya pegawai yang bekerja di beberapa toko). */
class TokoAktifController extends Controller
{
    public function pilih(Request $request)
    {
        $data = $request->validate(['store_id' => 'required|integer']);

        TokoAktif::pilih((int) $data['store_id']);

        return redirect()->back()->with('toko_ok', 'Sekarang berjualan di toko ' . TokoAktif::nama() . '.');
    }
}
