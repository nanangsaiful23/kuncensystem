<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Response;

use App\Models\Good;
use App\Services\PencarianBarang;
use App\Services\SemuaToko;
use App\Services\TokoAktif;

class MainController extends Controller
{
    /**
     * Halaman CARI BARANG. Memakai PencarianBarang (sama dengan chatbot): urutan
     * kata bebas, jenis/merek ikut dicari, satuan disamakan, salah ketik kecil
     * masih ketemu. Hasil diurutkan dari yang paling cocok, lalu menurut nama
     * (Wajan SP 14, 16, 26 berurutan); barang discontinue tidak ditampilkan.
     */
    public function search(Request $request, $query, PencarianBarang $pencarian)
    {
        // ?toko=<id/kode>: siapa saja boleh melihat harga & stok toko lain (hanya membaca).
        // Tanpa itu: toko akun yang login (kasir/admin), tamu toko 1.
        $pilih = $this->tokoDariAlamat((string) $request->query('toko', ''));
        // Dihitung di luar pakai(): di dalamnya bisaPilih() selalu false.
        $adminSemua = SemuaToko::tampil();

        // Halaman dirender di dalam pakai(): stok/harga di view (getStock, harga satuan) ikut toko itu.
        $tampilkan = fn () => $this->halamanCari($request, (string) $query, $pencarian, $adminSemua)->render();

        return response($pilih ? TokoAktif::pakai($pilih, $tampilkan) : $tampilkan());
    }

    /** Id toko aktif dari ?toko= (id atau kode, huruf kecil boleh); null bila kosong/tidak dikenal. */
    private function tokoDariAlamat(string $pilih): ?int
    {
        $pilih = trim($pilih);
        if ($pilih === '') {
            return null;
        }

        $toko = SemuaToko::toko()->first(fn ($t) => ctype_digit($pilih)
            ? (int) $t->id === (int) $pilih
            : mb_strtolower((string) $t->code) === mb_strtolower($pilih));

        return $toko ? (int) $toko->id : null;
    }

    private function halamanCari(Request $request, string $query, PencarianBarang $pencarian, bool $adminSemua)
    {
        $default['page_name'] = 'CARI BARANG';

        $hasil = $pencarian->cari($query, 100, false, true);
        $cocok = array_column($hasil['barang'], 'cocok', 'id');   // id barang => tepat/mirip/sebagian
        $kataDiabaikan = $hasil['kata_diabaikan'];

        $urutan = array_flip(array_keys($cocok));
        $goods  = $cocok
            ? Good::with(['type', 'good_units.unit'])
                  ->whereIntegerInRaw('id', array_keys($cocok))
                  ->get()
                  ->sortBy(fn ($g) => $urutan[$g->id])
                  ->values()
            : collect();

        // Stok semua toko: siapa saja lewat ?semua=1; admin semua toko selalu.
        // Harga semua toko hanya untuk admin semua toko (SemuaToko::tampil()).
        $stokSemua  = SemuaToko::toko()->count() > 1 && ($adminSemua || $request->boolean('semua'));
        $semua = null;
        if ($stokSemua && $goods->isNotEmpty()) {
            $ids   = $goods->pluck('id');
            $semua = ['stok' => SemuaToko::stok($ids), 'harga' => $adminSemua ? SemuaToko::harga($ids) : []];
        }

        // Alamat halaman ini dengan pilihan toko/stok lain, untuk tombol di header.
        $alamat = function (array $ubah) use ($request, $query) {
            $param = array_filter(array_merge($request->only(['toko', 'semua']), $ubah), fn ($v) => $v !== null && $v !== '');

            return url('/search/' . rawurlencode($query)) . ($param ? '?' . http_build_query($param) : '');
        };

        return view('layout.good-search-gpt', compact('default', 'goods', 'query', 'cocok', 'kataDiabaikan', 'semua', 'adminSemua', 'stokSemua', 'alamat'));
    }

    public function getImage($directory, $url)
    {
        // Flysystem 3 (Laravel 9+) removed getAdapter()->applyPathPrefix().
        // Route segments can't contain "/", but block ".." so the path stays
        // inside storage/app/public.
        if ($directory === '..' || $url === '..') {
            abort(404);
        }

        $path = Storage::disk('public')->path($directory . '/' . $url);

        if (!File::exists($path)) {
            abort(404);
        }

        $file = File::get($path);
        $type = File::mimeType($path);

        $response = Response::make($file, 200);
        $response->header("Content-Type", $type);

        return $response;
    }

    public function searchGuzzle($query)
    {
        // Stok (last_stock, total_loading, ...) dari good_stocks toko aktif, seperti dulu dari kolom goods.
        $goods = Good::leftjoin('types', 'goods.type_id', 'types.id')
                     ->denganStokToko()
                     // ->whereRaw("goods.code like ? OR goods.name like ? OR types.name like ? ", ['%'. $query . '%', '%'. $query . '%', '%'. $query . '%'])
                     ->where('goods.code', 'like', '%'. $query . '%')
                     ->orWhere('goods.name', 'like', '%'. $query . '%')
                     ->orWhere('types.name', 'like', '%'. $query . '%')
                     ->where('goods.deleted_at', '=', null)
                     ->orderBy('types.name')
                     ->orderBy('goods.name')
                     ->get();

       return api_response("success", "ok", 200, $goods);
    }
}