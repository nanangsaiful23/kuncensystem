<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\TokoAktif;
use Illuminate\Http\Request;

/** Pilihan toko di header admin (hanya untuk admin semua toko). */
class TokoAktifController extends Controller
{
    public function pilih(Request $request)
    {
        $data = $request->validate(['store_id' => 'required|integer']);

        TokoAktif::pilih((int) $data['store_id']);

        return redirect()->back()->with('toko_ok', 'Sekarang bekerja di toko ' . TokoAktif::nama() . '.');
    }
}
