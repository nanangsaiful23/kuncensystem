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
 * Pengaturan > Kasir HP > Cek Stok Rutin (superadmin): satu toko boleh punya beberapa tugas
 * (mis. Rokok, Sembako); pegawai memilih mau mengerjakan yang mana. Pegawai berlaku untuk semua tugas toko.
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

        $semua = $siap ? StockCheckSchedule::semuaToko($storeId) : collect();

        // Formulir tampil untuk ?tugas=<id>, ?tugas=baru, atau kalau toko belum punya tugas.
        $jadwal   = $semua->firstWhere('id', (int) $request->get('tugas'));
        $formulir = $jadwal !== null || $semua->isEmpty() || $request->get('tugas') === 'baru';

        $tetap   = [];
        $tetapId = array_map('intval', (array) old('fixed_good_ids', $jadwal ? $jadwal->barangTetap() : []));
        if ($tetapId) {
            $goods = Good::whereIn('id', $tetapId)->get()->keyBy('id');
            foreach ($tetapId as $id) {
                if ($g = $goods->get($id)) {
                    $tetap[] = ['id' => $g->id, 'code' => $g->code, 'name' => $g->getFullName()];
                }
            }
        }

        return view('admin.cek-stok-rutin', [
            'siap'     => $siap,
            'banyak'   => $siap && SkemaCekStokRutin::banyakTugas(),
            'toko'     => $tokoAll,
            'storeId'  => $storeId,
            'semua'    => $semua,
            'jadwal'   => $jadwal,
            'formulir' => $formulir,
            'tetap'    => $tetap,
            'pegawai'  => $this->pegawaiToko($storeId),
            'riwayat'  => $this->riwayat($storeId, $semua),
        ]);
    }

    public function update(Request $request)
    {
        abort_unless(SkemaCekStokRutin::ada(), 422, 'Buka halaman Cek Stok Rutin sekali dulu supaya tabelnya dibuat.');

        $data = $request->validate([
            'store_id'       => ['required', 'integer', Store::aturanAktif()],
            'id'             => 'nullable|integer',
            'name'           => 'nullable|string|max:50',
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
        $semua   = StockCheckSchedule::semuaToko($storeId);
        $jadwal  = new StockCheckSchedule(['store_id' => $storeId]);
        if (! empty($data['id'])) {
            $jadwal = $semua->firstWhere('id', (int) $data['id']);
            abort_if($jadwal === null, 404, 'Tugas tidak ditemukan di toko ini.');
        } elseif ($pesan = $this->tolakTambah($semua->count())) {
            return back()->withInput()->withErrors(['name' => $pesan]);
        }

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

        $jadwal->fill([
            'is_active'      => $request->boolean('is_active'),
            'check_time'     => $data['check_time'],
            'days'           => implode(',', $days),
            'fixed_good_ids' => $tetap,
            'random_count'   => (int) $data['random_count'],
            'cashier_ids'    => $pegawai,
        ]);
        if (SkemaCekStokRutin::banyakTugas()) {
            $jadwal->name = trim((string) ($data['name'] ?? '')) ?: ($jadwal->name ?: 'Tugas ' . ($semua->count() + 1));
        }
        $jadwal->save();
        // Daftar pegawai sama untuk semua tugas toko ini.
        StockCheckSchedule::where('store_id', $storeId)->update(['cashier_ids' => json_encode($pegawai)]);

        $pesan = 'Tugas ' . $jadwal->namaTugas() . ' di ' . (Store::find($storeId)?->name ?? '') . ' disimpan. HP kasir mengikuti saat terhubung ke internet.';
        if (! $pegawai) {
            $pesan .= ' Belum ada pegawai yang dicentang, jadi menu Cek Stok belum muncul di HP.';
        }

        return redirect()->route('admin.cek-stok-rutin.index', ['toko' => $storeId])->with('cek_stok_ok', $pesan);
    }

    /** Bagi barang tetap satu tugas rata menjadi beberapa tugas (jam, hari, pegawai sama). */
    public function bagi(Request $request, $id)
    {
        $data = $request->validate(['jumlah' => 'required|integer|between:2,' . StockCheckSchedule::MAX_TUGAS]);

        return \DB::transaction(function () use ($data, $id) {
            $jadwal = StockCheckSchedule::lockForUpdate()->findOrFail($id);
            $barang = $jadwal->barangTetap();
            $jumlah = (int) $data['jumlah'];
            if (count($barang) < $jumlah) {
                return back()->withErrors(['jumlah' => 'Tugas ini hanya punya ' . count($barang) . ' barang tetap, tidak bisa dibagi ' . $jumlah . '.']);
            }
            $ada = StockCheckSchedule::where('store_id', $jadwal->store_id)->count();
            if ($pesan = $this->tolakTambah($ada + $jumlah - 2)) {
                return back()->withErrors(['jumlah' => $pesan]);
            }

            $nama = mb_substr($jadwal->namaTugas(), 0, 46);
            $acak = $jadwal->random_count;
            $dari = 0;
            for ($i = 0; $i < $jumlah; $i++) {
                // Sisa pembagian masuk ke tugas-tugas pertama, mis. 11 barang jadi 3 = 4, 4, 3.
                $isi    = intdiv(count($barang), $jumlah) + ($i < count($barang) % $jumlah ? 1 : 0);
                $bagian = $i === 0 ? $jadwal : $jadwal->replicate();
                $bagian->fill([
                    'name'           => $nama . ' ' . ($i + 1),
                    'fixed_good_ids' => array_slice($barang, $dari, $isi),
                    'random_count'   => intdiv($acak, $jumlah) + ($i < $acak % $jumlah ? 1 : 0),
                ])->save();
                $dari += $isi;
            }

            return redirect()->route('admin.cek-stok-rutin.index', ['toko' => $jadwal->store_id])
                ->with('cek_stok_ok', $nama . ' dibagi menjadi ' . $jumlah . ' tugas. Ubah nama, jam, atau harinya lewat tombol Ubah. Kalau tugas lama sudah dibuka hari ini, daftarnya hari ini tetap yang lama.');
        });
    }

    public function destroy($id)
    {
        $jadwal = StockCheckSchedule::findOrFail($id);
        $jadwal->delete();

        return redirect()->route('admin.cek-stok-rutin.index', ['toko' => $jadwal->store_id])
            ->with('cek_stok_ok', 'Tugas ' . $jadwal->namaTugas() . ' dihapus. Hasil yang sudah ada tetap tersimpan di Sidak Stok.');
    }

    /** Alasan tidak bisa menambah tugas kalau toko sudah punya $ada tugas, atau null. */
    private function tolakTambah(int $ada): ?string
    {
        if ($ada >= 1 && ! SkemaCekStokRutin::banyakTugas()) {
            return 'Tabelnya belum bisa menyimpan beberapa tugas. Muat ulang halaman ini, lalu coba lagi.';
        }

        return $ada >= StockCheckSchedule::MAX_TUGAS ? 'Paling banyak ' . StockCheckSchedule::MAX_TUGAS . ' tugas per toko.' : null;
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

    /** Hasil HARI_RIWAYAT hari terakhir: semua tugas toko per tanggal, termasuk hari jadwal yang tidak dikerjakan. */
    private function riwayat(int $storeId, $semua): array
    {
        if ($semua->isEmpty()) {
            return [];
        }
        $now   = now();
        $mulai = $now->copy()->subDays(self::HARI_RIWAYAT - 1)->startOfDay();

        $tugas = TokoAktif::pakai($storeId, fn () => StockInspection::with('details')->withCount('targets')
            ->whereIn('stock_check_schedule_id', $semua->pluck('id'))
            ->where('task_date', '>=', $mulai->toDateString())
            ->get())->keyBy(fn ($t) => $t->stock_check_schedule_id . '|' . substr((string) $t->task_date, 0, 10));

        $baris = [];
        for ($d = $now->copy()->startOfDay(); $d->gte($mulai); $d->subDay()) {
            foreach ($semua as $jadwal) {
                $tgl = $d->toDateString();
                $t   = $tugas->get($jadwal->id . '|' . $tgl);
                if ($t === null) {
                    $lewat = $tgl < $now->toDateString() || $jadwal->sudahJam($now);
                    if (! $jadwal->hariJadwal($d) || ! $lewat || $d->lt(Carbon::parse($jadwal->created_at)->startOfDay())) {
                        continue;
                    }
                    $baris[] = ['tanggal' => $d->copy(), 'nama' => $jadwal->namaTugas(), 'status' => 'tidak', 'tugas' => null];
                    continue;
                }
                $baris[] = [
                    'tanggal' => $d->copy(),
                    'nama'    => $jadwal->namaTugas(),
                    'status'  => $t->isFinished() ? 'selesai' : ($tgl === $now->toDateString() ? 'berjalan' : 'terlewat'),
                    'tugas'   => $t,
                    'jumlah'  => $t->targets_count,
                    'ringkas' => $t->summary(),
                ];
            }
        }

        return $baris;
    }
}
