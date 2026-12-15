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

class MainController extends Controller
{
    /**
     * Halaman CARI BARANG. Memakai PencarianBarang (sama dengan chatbot): urutan
     * kata bebas, jenis/merek ikut dicari, satuan disamakan, salah ketik kecil
     * masih ketemu. Hasil diurutkan dari yang paling cocok, lalu menurut nama
     * (Wajan SP 14, 16, 26 berurutan); barang discontinue tidak ditampilkan.
     */
    public function search($query, PencarianBarang $pencarian)
    {
        $default['page_name'] = 'CARI BARANG';

        $hasil = $pencarian->cari((string) $query, 100, false, true);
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

        // Admin semua toko yang sedang login: stok & harga semua toko di tiap barang.
        $semua = null;
        if (\App\Services\SemuaToko::tampil() && $goods->isNotEmpty()) {
            $ids   = $goods->pluck('id');
            $semua = ['stok' => \App\Services\SemuaToko::stok($ids), 'harga' => \App\Services\SemuaToko::harga($ids)];
        }

        return view('layout.good-search-gpt', compact('default', 'goods', 'query', 'cocok', 'kataDiabaikan', 'semua'));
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