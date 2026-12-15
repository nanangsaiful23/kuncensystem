<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan > Warna & Logo Toko (superadmin): warna dashboard dan logo tiap
 * toko, supaya admin yang berpindah toko langsung tahu sedang bekerja di toko
 * mana. Dua toko tidak boleh memakai warna yang sama. Logo disimpan di
 * public/assets/toko (tidak ikut git), jadi tidak butuh storage:link.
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
            'siapLogo' => Schema::hasColumn('stores', 'logo'),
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

    public function logo(Request $request, Store $store)
    {
        abort_unless(Schema::hasColumn('stores', 'logo'), 409,
            'Kolom logo belum ada. Jalankan migrasi 2026_12_20_000001_add_logo_to_stores.php dulu.');

        $request->validate([
            // SVG tidak diterima: bisa berisi skrip.
            'logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:max_width=2000,max_height=2000'],
        ], [
            'logo.required'   => 'Pilih berkas logo dulu.',
            'logo.mimes'      => 'Logo harus berupa gambar PNG, JPG, atau WEBP.',
            'logo.max'        => 'Ukuran logo paling besar 1 MB.',
            'logo.dimensions' => 'Gambar logo paling besar 2000 x 2000 piksel.',
        ]);

        $file = $request->file('logo');
        $folder = public_path(Store::FOLDER_LOGO);
        if (! is_dir($folder)) {
            mkdir($folder, 0755, true);
        }
        $nama = 'logo-' . $store->id . '-' . time() . '.' . strtolower($file->guessExtension() ?: 'png');
        $file->move($folder, $nama);
        @chmod($folder . '/' . $nama, 0644);

        $this->hapusBerkas($store);
        $store->logo = Store::FOLDER_LOGO . '/' . $nama;
        $store->save();

        return redirect()->route('admin.warna-toko.index')->with('warna_toko_ok', "Logo {$store->name} disimpan.");
    }

    public function hapusLogo(Store $store)
    {
        abort_unless(Schema::hasColumn('stores', 'logo'), 409, 'Kolom logo belum ada.');

        $this->hapusBerkas($store);
        $store->logo = null;
        $store->save();

        return redirect()->route('admin.warna-toko.index')->with('warna_toko_ok', "Logo {$store->name} dihapus, kembali ke logo bawaan.");
    }

    private function hapusBerkas(Store $store): void
    {
        if ($store->punyaLogo()) {
            @unlink(public_path($store->getAttribute('logo')));
        }
    }
}
