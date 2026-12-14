<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\HargaToko;
use App\Services\TokoAktif;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Pengaturan > Harga Toko (superadmin): harga per toko (good_unit_prices).
 * Tombol "Salin harga NTN" mengisi harga toko lain dari harga toko 1 untuk
 * satuan yang belum punya harga di toko itu; harga yang sudah ada tidak
 * ditimpa. Pengganti `php artisan harga:salin-toko` untuk server tanpa terminal.
 */
class HargaTokoController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(isSuperadmin(), 403, 'Harga Toko hanya untuk superadmin.');

            return $next($request);
        });
    }

    public function index()
    {
        return view('admin.harga-toko', [
            'ringkasan' => HargaToko::ringkasan(),
            'sumber'    => TokoAktif::toko(TokoAktif::BAWAAN)?->name ?? 'Toko 1',
        ]);
    }

    public function salin(Request $request)
    {
        $data = $request->validate([
            'store_id' => ['required', 'integer', Store::aturanAktif(), Rule::notIn([TokoAktif::BAWAAN])],
        ], [
            'store_id.exists' => 'Toko tidak ditemukan atau sudah nonaktif.',
            'store_id.not_in' => 'Toko 1 adalah sumber harga.',
        ]);

        $hasil = HargaToko::salinDariToko1((int) $data['store_id']);
        $nama = Store::find($data['store_id'])?->name ?? 'Toko ' . $data['store_id'];

        return redirect()->route('admin.harga-toko.index')->with('harga_toko_ok',
            "$nama: harga {$hasil['disalin']} satuan disalin dari " . (TokoAktif::toko(TokoAktif::BAWAAN)?->name ?? 'toko 1')
            . '. Harga yang sudah ada di toko ini tidak diubah.');
    }
}
