<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Good;
use App\Models\Store;
use App\Services\PemindahanBarang;
use App\Services\PencocokanBarang;
use App\Services\TokoAktif;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Pengaturan > Pemindahan Toko (superadmin, multi-toko tahap 6): tulis stok
 * awal toko tujuan dari hasil Pencocokan Barang, hapus untuk mengulang, dan
 * laporan pemeriksaan. Aturan: App\Services\PemindahanBarang.
 */
class PemindahanTokoController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(isSuperadmin(), 403, 'Pemindahan Toko hanya untuk superadmin.');
            abort_unless(PemindahanBarang::tabelAda() && PencocokanBarang::tabelAda(), 503,
                'Tabel pemindahan belum ada. Jalankan migrasi 2026_12_19_000002_pemindahan_barang.php.');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $tokoLain = Store::aktif()->where('id', '!=', TokoAktif::BAWAAN)->values();
        $toko = $this->toko($request, $tokoLain);
        $periksa = $toko ? PemindahanBarang::periksa($toko->id) : null;
        $p = $periksa['pemindahan'] ?? null;

        $log = null;
        if ($p) {
            $q = DB::table('pemindahan_barang as pb')
                ->leftJoin('goods as g', 'g.id', '=', 'pb.good_id')
                ->leftJoin('types as t', 't.id', '=', 'g.type_id')
                ->leftJoin('good_units as gu', 'gu.id', '=', 'pb.good_unit_id')
                ->leftJoin('units as u', 'u.id', '=', 'gu.unit_id')
                ->where('pb.pemindahan_id', $p->id)
                ->select('pb.*', 'g.name as ntn_name', 'g.code as ntn_code', 't.name as ntn_jenis', 'u.code as ntn_unit');
            if ($request->get('lihat') === 'dilewati') {
                $q->where('pb.ditulis', 0);
            } elseif ($request->get('lihat') === 'nilai') {
                $q->orderByDesc('pb.nilai');
            }
            if (($cari = trim((string) $request->get('cari'))) !== '') {
                $q->where(fn ($w) => $w->where('pb.sumber_name', 'like', "%$cari%")->orWhere('g.name', 'like', "%$cari%")
                    ->orWhere('pb.sumber_code', $cari)->orWhere('g.code', $cari));
            }
            $log = $q->orderBy('pb.id')->paginate(50)->withQueryString();
        }

        return view('admin.pemindahan-toko', [
            'tokoLain'   => $tokoLain,
            'toko'       => $toko,
            'periksa'    => $periksa,
            'pemindahan' => $p,
            'peringatan' => $toko && ! $p ? PemindahanBarang::peringatan($toko->id) : [],
            'takWajar'   => $toko && ! $p ? PemindahanBarang::hargaTakWajar($toko->id) : [],
            'ringkasan'  => $toko ? PencocokanBarang::ringkasan($toko->id) : null,
            'log'        => $log,
            'namaAdmin'  => DB::table('admins')->pluck('name', 'id')->all(),
            'namaBarang' => $periksa && $periksa['selisih']
                ? Good::withTrashed()->whereIn('id', array_slice(array_column($periksa['selisih'], 'good_id'), 0, 200))->get()->keyBy('id') : collect(),
        ]);
    }

    public function jalankan(Request $request)
    {
        $data = $this->validasi($request);
        @set_time_limit(600);

        $p = PemindahanBarang::jalankan((int) $data['store_id'], 'admin', Auth::id());

        return redirect()->route('admin.pemindahan-toko.index', ['toko' => $data['store_id']])->with('pemindahan_ok', sprintf(
            'Pemindahan #%d selesai (%.1f detik): %s barang ditulis ke loading ID %d, %s dilewati, nilai %s. Baca laporan pemeriksaan di bawah.',
            $p->id, $p->detik, number_format($p->jumlah_ditulis, 0, ',', '.'), $p->good_loading_id,
            number_format($p->jumlah_dilewati, 0, ',', '.'), \App\Services\StockOpnameService::rupiah((float) $p->nilai)
        ));
    }

    public function hapus(Request $request)
    {
        $data = $this->validasi($request);
        $request->validate(['konfirmasi' => ['required', 'in:HAPUS']], ['konfirmasi.*' => 'Ketik HAPUS (huruf besar) untuk menghapus pemindahan.']);
        @set_time_limit(600);

        $h = PemindahanBarang::hapus((int) $data['store_id'], 'admin', Auth::id());

        return redirect()->route('admin.pemindahan-toko.index', ['toko' => $data['store_id']])->with('pemindahan_ok', sprintf(
            'Pemindahan #%d dihapus: loading ID %d (%d baris barang), jurnalnya, dan %d baris log. Stok toko kembali seperti sebelum pemindahan.',
            $h['id'], $h['loading'], $h['detail'], $h['log']
        ));
    }

    public function unduh(Request $request)
    {
        $tokoLain = Store::aktif()->where('id', '!=', TokoAktif::BAWAAN)->values();
        $toko = $this->toko($request, $tokoLain) ?? abort(404);
        $p = PemindahanBarang::aktif($toko->id) ?? abort(404);
        $rows = DB::table('pemindahan_barang as pb')
            ->leftJoin('goods as g', 'g.id', '=', 'pb.good_id')
            ->leftJoin('types as t', 't.id', '=', 'g.type_id')
            ->leftJoin('good_units as gu', 'gu.id', '=', 'pb.good_unit_id')
            ->leftJoin('units as u', 'u.id', '=', 'gu.unit_id')
            ->where('pb.pemindahan_id', $p->id)->orderBy('pb.id')
            ->get(['pb.*', 'g.name as ntn_name', 'g.code as ntn_code', 't.name as ntn_jenis', 'u.code as ntn_unit']);
        $namaAdmin = DB::table('admins')->pluck('name', 'id')->all();

        return response()->streamDownload(function () use ($rows, $namaAdmin) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID lama', 'Barcode lama', 'Nama lama', 'Satuan lama', 'Stok lama', 'Harga beli lama', 'Nilai lama',
                'ID NTN', 'Barcode NTN', 'Nama NTN', 'Satuan NTN', 'Konversi', 'Stok ditulis', 'Harga beli toko', 'Nilai ditulis',
                'Ditulis', 'Catatan', 'Cara', 'Status', 'Disetujui oleh', 'Disetujui pada']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->sumber_good_id, $r->sumber_code, $r->sumber_name, $r->sumber_unit, (float) $r->sumber_stock,
                    (float) $r->sumber_buy_price, (float) $r->nilai_lama,
                    $r->good_id, $r->ntn_code, $r->good_id ? Good::formatName($r->ntn_jenis, $r->ntn_name) : '', $r->ntn_unit,
                    $r->konversi === null ? '' : (float) $r->konversi, (float) $r->stok, (float) $r->harga_beli, (float) $r->nilai,
                    $r->ditulis ? 'ya' : 'tidak', $r->catatan, $r->cara, $r->status,
                    $r->diputuskan_oleh ? ($namaAdmin[$r->diputuskan_oleh] ?? $r->diputuskan_oleh) : '', $r->diputuskan_at,
                ]);
            }
            fclose($out);
        }, 'pemindahan-' . strtolower($toko->code ?: $toko->id) . '-' . date('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ------------------------------------------------------------------

    private function validasi(Request $request): array
    {
        return $request->validate([
            'store_id' => ['required', 'integer', Store::aturanAktif(), Rule::notIn([TokoAktif::BAWAAN])],
        ], [
            'store_id.exists' => 'Toko tidak ditemukan atau sudah nonaktif.',
            'store_id.not_in' => 'Toko 1 adalah sumber daftar barang.',
        ]);
    }

    /** Toko tujuan: ?toko=, bawaan toko berkode JG, lalu toko aktif pertama selain toko 1. */
    private function toko(Request $request, $tokoLain): ?Store
    {
        if ($request->filled('toko')) {
            return $tokoLain->firstWhere('id', (int) $request->get('toko')) ?? abort(404);
        }

        return $tokoLain->firstWhere('code', 'JG') ?? $tokoLain->first();
    }
}
