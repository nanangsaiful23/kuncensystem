<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Good;
use App\Services\BroadcastHarga;
use Illuminate\Http\Request;

/**
 * Barang > Broadcast Harga WA: pilih barang (beras, telur, gula, ...) sekali,
 * lalu tiap pagi tinggal salin pesan harganya ke grup WA.
 */
class BroadcastHargaController extends Controller
{
    public function __construct()
    {
        $this->middleware('admin');
    }

    private function cekAkses(): void
    {
        abort_unless(canMenu('barang.broadcast_harga'), 403);
    }

    public function index()
    {
        $this->cekAkses();
        BroadcastHarga::siapkan();
        $toko = tokoAktif();

        return view('admin.broadcast-harga', [
            'default'    => ['page_name' => 'Broadcast Harga WA'],
            'pengaturan' => BroadcastHarga::pengaturan($toko),
            'daftar'     => BroadcastHarga::daftar($toko),
            'pesan'      => BroadcastHarga::pesan($toko),
            'tautan'     => url('/harga-wa') . ($toko === 1 ? '' : '?toko=' . $toko),
            'tautanApi'  => url('/api/widget/harga-wa') . ($toko === 1 ? '' : '?toko=' . $toko),
        ]);
    }

    public function simpan(Request $request)
    {
        $this->cekAkses();
        BroadcastHarga::siapkan();
        $items = json_decode((string) $request->input('items', '[]'), true);

        BroadcastHarga::simpan(tokoAktif(), (string) $request->input('header', ''), (string) $request->input('footer', ''),
            is_array($items) ? $items : []);

        return redirect()->route('admin.broadcast-harga')->with('success', 'Daftar broadcast harga disimpan.');
    }

    /** Cari barang + satuannya untuk ditambahkan ke daftar (harga toko aktif). */
    public function cari(Request $request)
    {
        $this->cekAkses();
        $q = trim((string) $request->get('q'));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $goods = Good::with(['type', 'good_units.unit'])
            ->where(fn ($w) => $w->where('name', 'like', '%' . $q . '%')->orWhere('code', $q))
            ->orderBy('name')->limit(20)->get();

        $hasil = [];
        foreach ($goods as $good) {
            foreach ($good->good_units as $unit) {
                $hasil[] = [
                    'good_unit_id' => $unit->id,
                    'nama'         => BroadcastHarga::namaBawaan($unit->setRelation('good', $good)),
                    'harga'        => (float) $unit->selling_price,
                ];
            }
        }

        return response()->json($hasil);
    }
}
