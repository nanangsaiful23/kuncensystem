<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Good;
use App\Models\Store;
use App\Services\PencocokanBarang;
use App\Services\TokoAktif;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pengaturan > Pencocokan Barang (superadmin, multi-toko tahap 5): pratinjau
 * pencocokan barang toko lama (Jadigrosir) ke barang NTN, setuju/tolak usulan,
 * dan unduh daftar. Tidak mengubah barang, stok, atau harga; stok baru ditulis
 * oleh alat pemindahan (tahap 6). Aturan: App\Services\PencocokanBarang.
 */
class PencocokanBarangController extends Controller
{
    private const FILTER = ['status', 'cara', 'penanda', 'cari', 'skor_maks', 'urut'];

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(isSuperadmin(), 403, 'Pencocokan Barang hanya untuk superadmin.');
            abort_unless(PencocokanBarang::tabelAda(), 503,
                'Tabel pencocokan barang belum ada. Jalankan migrasi 2026_12_18_000001_pencocokan_barang.php.');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $tokoLain = Store::aktif()->where('id', '!=', TokoAktif::BAWAAN)->values();
        $toko = $this->toko($request, $tokoLain);
        $filter = $this->filter($request);

        $sumberError = PencocokanBarang::cekSumber();
        $ntnCari = collect();
        if (trim((string) $request->get('cari_ntn')) !== '') {
            $ntnCari = $this->cariNtn((string) $request->get('cari_ntn'));
        }

        return view('admin.pencocokan-barang', [
            'tokoLain'    => $tokoLain,
            'toko'        => $toko,
            'filter'      => $filter,
            'sumberError' => $sumberError,
            'sumber'      => $sumberError === null ? PencocokanBarang::infoSumber() : null,
            'ringkasan'   => $toko ? PencocokanBarang::ringkasan($toko->id) : null,
            'rows'        => $toko ? PencocokanBarang::daftar($toko->id, $filter)->paginate(50)->withQueryString() : null,
            'ntnCari'     => $ntnCari,
            'cariNtn'     => (string) $request->get('cari_ntn', ''),
            'namaAdmin'   => DB::table('admins')->pluck('name', 'id')->all(),
        ]);
    }

    public function jalankan(Request $request)
    {
        $data = $request->validate([
            'store_id' => ['required', 'integer', Store::aturanAktif(), Rule::notIn([TokoAktif::BAWAAN])],
            'ulang'    => ['nullable', 'boolean'],
        ], [
            'store_id.exists' => 'Toko tidak ditemukan atau sudah nonaktif.',
            'store_id.not_in' => 'Toko 1 adalah sumber daftar barang.',
        ]);

        $mulai = microtime(true);
        $hasil = PencocokanBarang::jalankan((int) $data['store_id'], (bool) ($data['ulang'] ?? false));

        return redirect()->route('admin.pencocokan-barang.index', ['toko' => $data['store_id']])->with('pencocokan_ok', sprintf(
            '%s barang berstok dicocokkan (%.1f detik). Keputusan sebelumnya yang dipertahankan: %d%s.',
            number_format($hasil['jumlah'], 0, ',', '.'), microtime(true) - $mulai, $hasil['dipertahankan'],
            $hasil['dibuang'] ? ", yang tidak berlaku lagi: {$hasil['dibuang']}" : ''
        ));
    }

    public function setuju(Request $request, int $id)
    {
        $data = $request->validate([
            'good_id'   => ['nullable', 'integer'],
            'ntn_kode'  => ['nullable', 'string', 'max:255'],
            'stok'      => ['nullable', 'numeric', 'min:0'],
        ]);

        $goodId = $data['good_id'] ?? null;
        if (! empty($data['ntn_kode'])) {
            $goodId = $this->idDariKode($data['ntn_kode']);
        }

        $row = PencocokanBarang::setujui($id, $goodId ? (int) $goodId : null, $data['stok'] ?? null, Auth::id());

        return $this->kembali($request, (int) $row->store_id, 'Disetujui: ' . $row->sumber_name . '.');
    }

    public function tolak(Request $request, int $id)
    {
        $row = PencocokanBarang::tolak($id, Auth::id());

        return $this->kembali($request, (int) $row->store_id, 'Ditolak: ' . $row->sumber_name . ' (stoknya diisi lewat stok opname).');
    }

    public function batal(Request $request, int $id)
    {
        $row = PencocokanBarang::batalkan($id);

        return $this->kembali($request, (int) $row->store_id, 'Keputusan dibatalkan: ' . $row->sumber_name . '.');
    }

    /** Setujui / tolak beberapa usulan sekaligus (centang di daftar). */
    public function massal(Request $request)
    {
        $data = $request->validate([
            'ids'   => ['required', 'array'],
            'ids.*' => ['integer'],
            'aksi'  => ['required', Rule::in(['setuju', 'tolak'])],
        ], ['ids.required' => 'Centang minimal satu baris.']);

        $rows = DB::table('pencocokan_barang')->whereIn('id', $data['ids'])->get(['id', 'store_id', 'status']);
        $toko = (int) ($rows->first()->store_id ?? 0);
        $ok = $lewat = 0;
        DB::transaction(function () use ($rows, $data, &$ok, &$lewat) {
            foreach ($rows as $r) {
                try {
                    $data['aksi'] === 'setuju'
                        ? PencocokanBarang::setujui((int) $r->id, null, null, Auth::id(), false)
                        : PencocokanBarang::tolak((int) $r->id, Auth::id(), false);
                    $ok++;
                } catch (ValidationException $e) {
                    $lewat++;
                }
            }
        });
        if ($toko) {
            PencocokanBarang::tandaiDobel($toko);
        }

        $pesan = ($data['aksi'] === 'setuju' ? 'Disetujui' : 'Ditolak') . ": $ok baris."
            . ($lewat ? " $lewat baris dilewati (satuan tidak bisa dikonversi atau tidak ada barang NTN-nya): setujui satu per satu dengan mengisi stok." : '');

        return $this->kembali($request, $toko, $pesan);
    }

    public function unduh(Request $request)
    {
        $tokoLain = Store::aktif()->where('id', '!=', TokoAktif::BAWAAN)->values();
        $toko = $this->toko($request, $tokoLain) ?? abort(404);
        $rows = PencocokanBarang::daftar($toko->id, $this->filter($request))->get();
        $namaAdmin = DB::table('admins')->pluck('name', 'id')->all();

        return response()->streamDownload(function () use ($rows, $namaAdmin) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID lama', 'Barcode lama', 'Nama lama', 'Satuan lama', 'Stok lama', 'Harga beli lama', 'Nilai stok lama',
                'ID NTN', 'Barcode NTN', 'Nama NTN', 'Satuan NTN', 'Konversi', 'Stok ditulis', 'Cara', 'Skor', 'Status',
                'Penanda', 'Catatan', 'Diputuskan oleh', 'Diputuskan pada']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->sumber_good_id, $r->sumber_code, $r->sumber_name, $r->sumber_unit, (float) $r->sumber_stock,
                    (float) $r->sumber_buy_price, round((float) $r->sumber_stock * (float) $r->sumber_buy_price, 2),
                    $r->good_id, $r->ntn_code, $r->good_id ? Good::formatName($r->ntn_jenis, $r->ntn_name) : '', $r->ntn_unit,
                    $r->konversi === null ? '' : (float) $r->konversi,
                    $r->stok_manual ?? $r->stok ?? '', $r->cara, $r->skor, $r->status, $r->penanda, $r->catatan,
                    $r->diputuskan_oleh ? ($namaAdmin[$r->diputuskan_oleh] ?? $r->diputuskan_oleh) : '', $r->diputuskan_at,
                ]);
            }
            fclose($out);
        }, 'pencocokan-barang-' . strtolower($toko->code ?: $toko->id) . '-' . date('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ------------------------------------------------------------------

    /** Toko tujuan: ?toko=, bawaan toko berkode JG, lalu toko aktif pertama selain toko 1. */
    private function toko(Request $request, $tokoLain): ?Store
    {
        if ($request->filled('toko')) {
            return $tokoLain->firstWhere('id', (int) $request->get('toko')) ?? abort(404);
        }

        return $tokoLain->firstWhere('code', 'JG') ?? $tokoLain->first();
    }

    private function filter(Request $request): array
    {
        $f = $request->only(self::FILTER);
        $f['status'] = in_array($f['status'] ?? '', ['terbawa', PencocokanBarang::OTOMATIS, PencocokanBarang::SETUJU,
            PencocokanBarang::USULAN, PencocokanBarang::TOLAK, PencocokanBarang::TIDAK], true) ? $f['status'] : '';
        $f['cara'] = in_array($f['cara'] ?? '', [PencocokanBarang::CARA_BARCODE, PencocokanBarang::CARA_NAMA,
            PencocokanBarang::CARA_MIRIP, PencocokanBarang::CARA_MANUAL, PencocokanBarang::CARA_TIDAK], true) ? $f['cara'] : '';
        $f['penanda'] = isset(PencocokanBarang::PENANDA[$f['penanda'] ?? '']) ? $f['penanda'] : '';
        $f['skor_maks'] = is_numeric($f['skor_maks'] ?? null) ? $f['skor_maks'] : '';
        $f['urut'] = in_array($f['urut'] ?? '', ['nilai', 'skor', 'nama'], true) ? $f['urut'] : 'nilai';
        $f['cari'] = trim((string) ($f['cari'] ?? ''));

        return $f;
    }

    /** Barang NTN dari barcode, atau "#id" / id kalau tidak ada barcode seperti itu. */
    private function idDariKode(string $kode): int
    {
        $kode = trim($kode);
        $id = null;
        if (! str_starts_with($kode, '#')) {
            $id = DB::table('goods')->whereNull('deleted_at')->where('code', $kode)->value('id');
        }
        $angka = ltrim($kode, '#');
        if ($id === null && ctype_digit($angka)) {
            $id = DB::table('goods')->whereNull('deleted_at')->where('id', (int) $angka)->value('id');
        }
        if ($id === null) {
            throw ValidationException::withMessages(['ntn_kode' => "Barang NTN dengan barcode/ID \"$kode\" tidak ditemukan."]);
        }

        return (int) $id;
    }

    /** Cari barang NTN (nama lengkap atau barcode) untuk dipilih manual. */
    private function cariNtn(string $cari)
    {
        $q = DB::table('goods as g')->leftJoin('types as t', 't.id', '=', 'g.type_id')
            ->leftJoin('good_units as gu', 'gu.id', '=', 'g.base_unit_id')
            ->leftJoin('units as u', 'u.id', '=', 'gu.unit_id')
            ->whereNull('g.deleted_at');
        foreach (preg_split('/\s+/', trim($cari), -1, PREG_SPLIT_NO_EMPTY) as $kata) {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $kata) . '%';
            $q->where(fn ($w) => $w->where('g.name', 'like', $like)->orWhere('t.name', 'like', $like)->orWhere('g.code', 'like', $like));
        }

        return $q->orderBy('g.name')->limit(30)->get(['g.id', 'g.code', 'g.name', 't.name as jenis', 'u.code as unit'])
            ->map(fn ($g) => (object) ['id' => $g->id, 'code' => $g->code, 'nama' => Good::formatName($g->jenis, $g->name), 'unit' => $g->unit]);
    }

    private function kembali(Request $request, int $toko, string $pesan)
    {
        $params = array_filter(['toko' => $toko] + $request->only(array_merge(self::FILTER, ['page'])), fn ($v) => $v !== null && $v !== '');

        return redirect()->to(route('admin.pencocokan-barang.index', $params) . '#hasil')->with('pencocokan_ok', $pesan);
    }
}
