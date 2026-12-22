<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\BiayaTambahan;
use Illuminate\Http\Request;

/**
 * Transaksi > Biaya Tambahan: pilihan cepat biaya tambahan di halaman kasir
 * (Kantong plastik Rp500, Jasa bungkus kado Rp5.000, ...), per toko.
 */
class BiayaTambahanController extends Controller
{
    public function __construct()
    {
        $this->middleware('admin');
    }

    public function index()
    {
        abort_unless(canMenu('transaksi.biaya_tambahan'), 403);
        BiayaTambahan::siapkan();

        return view('admin.biaya-tambahan', [
            'default' => ['page_name' => 'Biaya Tambahan'],
            'pilihan' => BiayaTambahan::pilihan(),
        ]);
    }

    public function simpan(Request $request)
    {
        abort_unless(canMenu('transaksi.biaya_tambahan'), 403);

        $nama = (array) $request->input('names', []);
        $nominal = (array) $request->input('nominals', []);
        $baris = [];
        foreach ($nama as $i => $n) {
            $baris[] = ['name' => $n, 'nominal' => $nominal[$i] ?? '0'];
        }
        $jumlah = BiayaTambahan::simpanPilihan($baris);

        return redirect()->route('admin.biaya-tambahan')->with('success', 'Tersimpan: ' . $jumlah . ' pilihan biaya tambahan.');
    }
}
