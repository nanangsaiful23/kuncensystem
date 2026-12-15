<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan > Warna Toko (superadmin): warna header dashboard tiap toko,
 * supaya admin yang berpindah toko langsung tahu sedang bekerja di toko mana.
 * Dua toko tidak boleh memakai warna yang sama.
 */
class WarnaTokoController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(isSuperadmin(), 403, 'Warna Toko hanya untuk superadmin.');

            return $next($request);
        });
    }

    public function index()
    {
        $toko = Store::orderBy('id')->get();

        return view('admin.warna-toko', [
            'toko'    => $toko,
            'pilihan' => Store::WARNA_PILIHAN,
            'dipakai' => $toko->mapWithKeys(fn ($s) => [$s->id => $s->warna()])->all(),
            'siap'    => Schema::hasColumn('stores', 'color'),
        ]);
    }

    public function update(Request $request, Store $store)
    {
        abort_unless(Schema::hasColumn('stores', 'color'), 409,
            'Kolom warna belum ada. Jalankan migrasi 2026_12_19_000001_add_color_to_stores.php dulu.');

        $data = $request->validate([
            'color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ], [
            'color.required' => 'Pilih warna dulu.',
            'color.regex'    => 'Warna harus berbentuk #RRGGBB.',
        ]);
        $warna = strtoupper($data['color']);

        $sama = Store::where('id', '!=', $store->id)->orderBy('id')->get()->first(fn ($s) => $s->warna() === $warna);
        if ($sama) {
            return back()->withErrors(['color' => "Warna ini sudah dipakai {$sama->name}. Pilih warna lain supaya toko tidak tertukar."]);
        }

        $store->color = $warna;
        $store->save();

        return redirect()->route('admin.warna-toko.index')->with('warna_toko_ok', "Warna {$store->name} disimpan.");
    }
}
