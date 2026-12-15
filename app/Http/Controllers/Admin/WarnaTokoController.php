<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * Pengaturan > Data Toko (superadmin): identitas toko (nama, alamat, telepon,
 * kaki struk), tambah toko baru, serta warna dashboard dan logo tiap
 * toko, supaya admin yang berpindah toko langsung tahu sedang bekerja di toko
 * mana. Dua toko tidak boleh memakai warna yang sama. Logo disimpan di
 * public/assets/toko (tidak ikut git), jadi tidak butuh storage:link.
 */
class WarnaTokoController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(isSuperadmin(), 403, 'Data Toko hanya untuk superadmin.');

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

    /** Identitas cetak toko: nama, alamat, telepon, kaki struk (lihat Store::identitas). */
    public function identitas(Request $request, Store $store)
    {
        $data = $this->validasiIdentitas($request, $store);
        $store->fill($data)->save();

        return redirect()->route('admin.warna-toko.index')->with('warna_toko_ok', "Data {$store->name} disimpan.");
    }

    /**
     * Toko baru. Harga ikut NTN sampai diatur di Harga Toko, stok mulai kosong
     * (Stok Toko > Isi stok awal), warna = warna pilihan pertama yang belum dipakai.
     */
    public function tambah(Request $request)
    {
        $data = $this->validasiIdentitas($request, null);

        $toko = new Store($data);
        $toko->code = strtoupper(trim($request->input('code')));
        $toko->is_active = true;
        if (Schema::hasColumn('stores', 'color')) {
            $dipakai = Store::orderBy('id')->get()->map(fn ($s) => $s->warna())->all();
            $toko->color = collect(array_keys(Store::WARNA_PILIHAN))->first(fn ($w) => ! in_array($w, $dipakai, true));
        }
        $toko->save();

        return redirect()->route('admin.warna-toko.index')->with('warna_toko_ok',
            "Toko {$toko->name} ({$toko->code}) dibuat. Harganya ikut NTN sampai diatur di Harga Toko. Stoknya masih kosong: isi lewat Stok Toko > Isi stok awal atau Transfer Stok. Lalu buat akun kasir dan perangkat untuk toko ini.");
    }

    private function validasiIdentitas(Request $request, ?Store $store): array
    {
        $aturan = [
            'name'           => ['required', 'string', 'max:100', Rule::unique('stores', 'name')->ignore($store?->id)],
            'address'        => ['nullable', 'string', 'max:255'],
            'phone'          => ['nullable', 'string', 'max:30'],
            'receipt_footer' => ['nullable', 'string', 'max:255'],
        ];
        if (! $store) {
            $aturan['code'] = ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/', function ($attr, $nilai, $gagal) {
                if (Store::whereRaw('UPPER(code) = ?', [strtoupper(trim($nilai))])->exists()) {
                    $gagal('Kode toko itu sudah dipakai.');
                }
            }];
        }

        $data = $request->validate($aturan, [
            'name.required' => 'Nama toko wajib diisi.',
            'name.unique'   => 'Nama toko itu sudah dipakai toko lain.',
            'code.required' => 'Kode toko wajib diisi.',
            'code.regex'    => 'Kode toko hanya huruf dan angka, tanpa spasi.',
            'code.max'      => 'Kode toko paling panjang 10 karakter.',
        ]);
        unset($data['code']);

        return array_map(fn ($v) => trim((string) $v) === '' ? null : trim((string) $v), $data);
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
