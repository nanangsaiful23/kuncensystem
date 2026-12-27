<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Good;
use App\Services\HargaBeliDasar;
use App\Services\PencarianBarang;
use App\Services\SemuaToko;
use App\Services\UbahHargaMassal;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Barang > Ubah Harga Massal (App\Services\UbahHargaMassal): harga beli bal
 * banyak barang sekaligus, satuan lain ikut, usulan harga jual dengan batas
 * margin, riwayat per perubahan dan tombol kembalikan.
 */
class UbahHargaMassalController extends Controller
{
    public function __construct()
    {
        $this->middleware('admin');
    }

    private function cekAkses(): void
    {
        abort_unless(canMenu('barang.ubah_harga_massal') && canMenu('info.harga_beli'), 403);
        UbahHargaMassal::siapkan();
    }

    public function index()
    {
        $this->cekAkses();

        return view('admin.ubah-harga-massal', [
            'default'     => ['page_name' => 'Ubah Harga Massal'],
            'aturan'      => UbahHargaMassal::aturan(),
            'riwayat'     => UbahHargaMassal::riwayat(),
            'toko'        => SemuaToko::tampil() ? SemuaToko::toko() : collect(),
            'batasPersen' => HargaBeliDasar::batasPersen(),
        ]);
    }

    /** Cari barang (sama dengan halaman Cari Barang), maksimal 30. */
    public function cari(Request $request)
    {
        $this->cekAkses();
        $q = trim((string) $request->get('q'));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $ids = array_column(app(PencarianBarang::class)->cari($q, 30, false, true)['barang'], 'id');
        if (! $ids) {
            return response()->json([]);
        }
        $urutan = array_flip($ids);

        return response()->json(Good::with('type')->whereIntegerInRaw('id', $ids)->get(['id', 'name', 'code', 'type_id'])
            ->sortBy(fn ($g) => $urutan[$g->id])
            ->map(fn ($g) => ['id' => $g->id, 'nama' => $g->getFullName(), 'kode' => $g->code])
            ->values());
    }

    /** Data satu atau beberapa barang (?ids=1,2,3) untuk tabel. */
    public function barang(Request $request)
    {
        $this->cekAkses();
        $ids = array_slice(array_filter(array_map('intval', explode(',', (string) $request->get('ids')))), 0, 100);

        return response()->json(array_values(array_filter(array_map(fn ($id) => UbahHargaMassal::barang($id), $ids))));
    }

    public function simpan(Request $request)
    {
        $this->cekAkses();
        $request->validate(['alasan' => ['required', 'string', 'max:200'], 'rows_json' => ['required', 'string']],
            ['alasan.required' => 'Isi alasan atau nomor nota perubahan harga.']);

        $baris = json_decode((string) $request->input('rows_json'), true);
        if (! is_array($baris)) {
            throw ValidationException::withMessages(['rows' => 'Data barang tidak terbaca, muat ulang halaman.']);
        }

        $tokoIds = [tokoAktif()];
        if (SemuaToko::tampil()) {
            $valid = SemuaToko::toko()->pluck('id')->map(fn ($id) => (int) $id)->all();
            $request->validate(['toko_ids' => ['required', 'array', 'min:1'], 'toko_ids.*' => ['integer', \Illuminate\Validation\Rule::in($valid)]],
                ['toko_ids.required' => 'Pilih minimal satu toko.']);
            $tokoIds = array_map('intval', $request->input('toko_ids'));
        }

        $hasil = UbahHargaMassal::simpan($baris, $tokoIds, (string) $request->input('alasan'), 'admin', (int) \Auth::id(), $request->boolean('konfirmasi_harga'));

        $pesan = 'Perubahan #' . $hasil['id'] . ' tersimpan: ' . $hasil['barang'] . ' barang, ' . $hasil['satuan'] . ' satuan'
            . ($hasil['jurnal'] ? ', ' . $hasil['jurnal'] . ' jurnal selisih persediaan' : '') . '.';
        session()->flash('success', $pesan);

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'pesan' => $pesan, 'redirect' => route('admin.ubah-harga-massal')])
            : redirect()->route('admin.ubah-harga-massal');
    }

    public function kembalikan($id)
    {
        $this->cekAkses();
        $change = \DB::table('price_changes')->where('id', (int) $id)->first();
        abort_unless($change && UbahHargaMassal::bolehKembalikan($change), 403);

        try {
            $hasil = UbahHargaMassal::kembalikan((int) $id, 'admin', (int) \Auth::id());
        } catch (ValidationException $e) {
            return redirect()->route('admin.ubah-harga-massal')->with('gagal', collect($e->errors())->flatten()->implode(' '));
        }

        $pesan = 'Perubahan #' . $id . ' dikembalikan (perubahan #' . $hasil['id'] . ', ' . $hasil['barang'] . ' barang).';
        if ($hasil['dilewati']) {
            $pesan .= ' Dilewati karena harganya sudah diubah lagi: ' . implode(', ', $hasil['dilewati']) . '.';
        }

        return redirect()->route('admin.ubah-harga-massal')->with('success', $pesan);
    }

    public function pengaturan(Request $request)
    {
        $this->cekAkses();
        UbahHargaMassal::simpanAturan((array) $request->input('aturan', []));

        return redirect()->route('admin.ubah-harga-massal')->with('success', 'Pengaturan usulan harga jual disimpan.');
    }
}
