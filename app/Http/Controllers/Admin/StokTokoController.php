<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\StokToko;
use Illuminate\Http\Request;

/**
 * Pengaturan > Stok Toko (superadmin): baris stok (good_stocks) tiap toko.
 * Tombol "Isi stok awal" membuat baris stok 0 untuk barang yang belum punya
 * baris di toko itu dan menyamakan yang punya riwayat. Pengganti
 * `php artisan stock:isi-toko` untuk server tanpa terminal.
 */
class StokTokoController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(isSuperadmin(), 403, 'Stok Toko hanya untuk superadmin.');

            return $next($request);
        });
    }

    public function index()
    {
        return view('admin.stok-toko', ['ringkasan' => StokToko::ringkasan()]);
    }

    public function isi(Request $request)
    {
        $data = $request->validate(['store_id' => ['required', 'integer', Store::aturanAktif()]],
            ['store_id.exists' => 'Toko tidak ditemukan atau sudah nonaktif.']);

        $hasil = StokToko::isiAwal((int) $data['store_id']);
        $nama = Store::find($data['store_id'])?->name ?? 'Toko ' . $data['store_id'];

        return redirect()->route('admin.stok-toko.index')->with('stok_toko_ok',
            "$nama: {$hasil['dibuat']} baris stok dibuat, {$hasil['disamakan']} barang disamakan dengan riwayat loading/transaksi.");
    }
}
