<?php

namespace App\Http\Controllers\Admin;

use App\Cashier;
use App\Http\Controllers\Controller;
use App\Models\Good;
use App\Models\GoodUnit;
use App\Models\StockCheckSchedule;
use App\Models\StockInspection;
use App\Models\Store;
use App\Services\SkemaCekStokRutin;
use App\Services\TokoAktif;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Pengaturan > Kasir HP > Cek Stok Rutin (superadmin): satu jadwal per toko.
 * Diatur sekali, berulang setiap hari jadwal sampai diubah/dimatikan.
 * Pegawai yang dicentang bisa membuka menu Cek Stok di aplikasi Kasir HP.
 */
class CekStokRutinController extends Controller
{
    public const HARI_RIWAYAT = 14;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(isSuperadmin(), 403, 'Cek Stok Rutin hanya untuk superadmin.');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $siap    = SkemaCekStokRutin::pastikan();
        $tokoAll = Store::aktif();
        $storeId = (int) ($request->get('toko') ?: TokoAktif::id());
        if (! $tokoAll->contains('id', $storeId)) {
            $storeId = (int) optional($tokoAll->first())->id;
        }

        $jadwal = $siap ? StockCheckSchedule::untukToko($storeId) : null;

        $tetap = [];
        if ($jadwal && $jadwal->barangTetap()) {
            $goods = Good::whereIn('id', $jadwal->barangTetap())->get()->keyBy('id');
            foreach ($jadwal->barangTetap() as $id) {
                if ($g = $goods->get($id)) {
                    $tetap[] = ['id' => $g->id, 'code' => $g->code, 'name' => $g->getFullName()];
                }
            }
        }

        return view('admin.cek-stok-rutin', [
            'siap'    => $siap,
            'toko'    => $tokoAll,
            'storeId' => $storeId,
            'jadwal'  => $jadwal,
            'tetap'   => $tetap,
            'pegawai' => $this->pegawaiToko($storeId),
            'riwayat' => $jadwal ? $this->riwayat($jadwal) : [],
        ]);
    }

    public function update(Request $request)
    {
        abort_unless(SkemaCekStokRutin::ada(), 422, 'Buka halaman Cek Stok Rutin sekali dulu supaya tabelnya dibuat.');

        $data = $request->validate([
            'store_id'       => ['required', 'integer', Store::aturanAktif()],
            'is_active'      => 'nullable|boolean',
            'check_time'     => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'days'           => 'required|array|min:1',
            'days.*'         => 'integer|between:1,7',
            'fixed_good_ids' => 'nullable|array|max:' . StockCheckSchedule::MAX_FIXED,
            'fixed_good_ids.*' => 'integer',
            'random_count'   => 'required|integer|min:0|max:' . StockCheckSchedule::MAX_RANDOM,
            'cashier_ids'    => 'nullable|array',
            'cashier_ids.*'  => 'integer',
        ], [
            'days.required'    => 'Centang minimal satu hari.',
            'check_time.regex' => 'Jam harus berformat JJ:MM, mis. 20:30.',
        ]);

        $storeId = (int) $data['store_id'];
        $tetap   = array_values(array_unique(array_map('intval', $data['fixed_good_ids'] ?? [])));
        if ($tetap) {
            $ada   = array_flip(Good::whereIn('id', $tetap)->whereIn('id', GoodUnit::select('good_id'))->pluck('id')->all());
            $tetap = array_values(array_filter($tetap, fn ($id) => isset($ada[$id])));
        }
        if (! $tetap && (int) $data['random_count'] === 0) {
            return back()->withInput()->withErrors(['random_count' => 'Daftar kosong: pilih barang tetap atau isi jumlah barang acak.']);
        }

        // Hanya pegawai aktif toko ini (kasir maupun non-kasir) yang bisa dicentang.
        $bolehIds = $this->pegawaiToko($storeId)->pluck('id')->all();
        $pegawai  = array_values(array_intersect($bolehIds, array_map('intval', $data['cashier_ids'] ?? [])));

        $days = array_values(array_unique(array_map('intval', $data['days'])));
        sort($days);

        StockCheckSchedule::updateOrCreate(['store_id' => $storeId], [
            'is_active'      => $request->boolean('is_active'),
            'check_time'     => $data['check_time'],
            'days'           => implode(',', $days),
            'fixed_good_ids' => $tetap,
            'random_count'   => (int) $data['random_count'],
            'cashier_ids'    => $pegawai,
        ]);

        $pesan = 'Jadwal cek stok ' . (Store::find($storeId)?->name ?? '') . ' disimpan. HP kasir mengikuti saat terhubung ke internet.';
        if (! $pegawai) {
            $pesan .= ' Belum ada pegawai yang dicentang, jadi menu Cek Stok belum muncul di HP.';
        }

        return redirect()->route('admin.cek-stok-rutin.index', ['toko' => $storeId])->with('cek_stok_ok', $pesan);
    }

    /** Cari barang untuk daftar tetap (nama / kode / barcode). */
    public function cariBarang(Request $request)
    {
        $q = trim((string) $request->get('q'));
        if (mb_strlen($q) < 2) {
            return response()->json(['goods' => []]);
        }

        $goods = Good::where(fn ($w) => $w->where('name', 'like', '%' . $q . '%')->orWhere('code', 'like', '%' . $q . '%'))
            ->whereIn('id', GoodUnit::select('good_id'))
            ->orderBy('name')->limit(20)->get();

        return response()->json(['goods' => $goods->map(fn ($g) => ['id' => $g->id, 'code' => $g->code, 'name' => $g->getFullName()])->values()]);
    }

    /** Pegawai aktif (kasir & non-kasir) yang bekerja di toko ini (toko utama atau toko tambahan). */
    private function pegawaiToko(int $storeId)
    {
        return Cashier::whereNull('deleted_at')->where('is_active', 1)->orderBy('name')->get()
            ->filter(fn ($c) => $c->bolehDiToko($storeId))->values();
    }

    /** Hasil HARI_RIWAYAT hari terakhir: tugas per tanggal, termasuk hari jadwal yang tidak dikerjakan. */
    private function riwayat(StockCheckSchedule $jadwal): array
    {
        $now   = now();
        $mulai = $now->copy()->subDays(self::HARI_RIWAYAT - 1)->startOfDay();

        $tugas = TokoAktif::pakai((int) $jadwal->store_id, fn () => StockInspection::with('details')
            ->where('stock_check_schedule_id', $jadwal->id)
            ->where('task_date', '>=', $mulai->toDateString())
            ->get())->keyBy(fn ($t) => substr((string) $t->task_date, 0, 10));

        $baris = [];
        for ($d = $now->copy()->startOfDay(); $d->gte($mulai); $d->subDay()) {
            $tgl = $d->toDateString();
            $t   = $tugas->get($tgl);
            if ($t === null) {
                $lewat = $tgl < $now->toDateString() || $jadwal->sudahJam($now);
                if (! $jadwal->hariJadwal($d) || ! $lewat || $d->lt(Carbon::parse($jadwal->created_at)->startOfDay())) {
                    continue;
                }
                $baris[] = ['tanggal' => $d->copy(), 'status' => 'tidak', 'tugas' => null];
                continue;
            }
            $baris[] = [
                'tanggal' => $d->copy(),
                'status'  => $t->isFinished() ? 'selesai' : ($tgl === $now->toDateString() ? 'berjalan' : 'terlewat'),
                'tugas'   => $t,
                'jumlah'  => $t->targets()->count(),
                'ringkas' => $t->summary(),
            ];
        }

        return $baris;
    }
}
